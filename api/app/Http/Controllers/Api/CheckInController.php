<?php

namespace App\Http\Controllers\Api;

use App\Enums\CheckInStatus;
use App\Enums\LinkPurpose;
use App\Http\Controllers\Controller;
use App\Http\Resources\CheckInResource;
use App\Mail\CheckInReply;
use App\Mail\CheckInRequest;
use App\Models\CheckIn;
use App\Models\Client;
use App\Services\CheckInScheduler;
use App\Services\ClientLinks;
use App\Services\Nutrition;
use App\Http\Resources\TargetResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class CheckInController extends Controller
{
    /** The inbox: submitted check-ins first (oldest waiting first), or reviewed ones. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['submitted', 'reviewed'])],
        ]);
        $status = CheckInStatus::from($data['status'] ?? 'submitted');

        $checkIns = CheckIn::query()
            ->where('status', $status)
            ->whereHas('client', fn ($q) => $q->whereNull('archived_at'))
            ->with('client:id,name')
            ->withCount('photos')
            ->when(
                $status === CheckInStatus::Submitted,
                fn ($q) => $q->orderBy('submitted_at'),
                fn ($q) => $q->orderByDesc('reviewed_at'),
            )
            ->paginate(50);

        return CheckInResource::collection($checkIns);
    }

    /**
     * One check-in with everything needed to review it: photos (signed URLs),
     * the client's weight history for the chart, and earlier check-ins with
     * photos for side-by-side comparison.
     */
    public function show(CheckIn $checkIn, Nutrition $nutrition): JsonResponse
    {
        $this->authorize('view', $checkIn);
        $checkIn->load(['client.coach', 'photos']);

        $history = $this->history($checkIn->client);

        $earlierWithPhotos = CheckIn::query()
            ->where('client_id', $checkIn->client_id)
            ->where('due_date', '<', $checkIn->due_date)
            ->whereHas('photos')
            ->with('photos')
            ->orderByDesc('due_date')
            ->limit(12)
            ->get();

        // Nutrition logged in the 7 days up to the check-in day.
        $due = CarbonImmutable::parse($checkIn->due_date->toDateString());
        $nutritionWeek = $nutrition->rangeAverage($checkIn->client, $due->subDays(6), $due);
        $target = $checkIn->client->currentTarget;

        return response()->json([
            'data' => new CheckInResource($checkIn),
            'weight_history' => $history,
            'compare_with' => CheckInResource::collection($earlierWithPhotos),
            'nutrition' => $nutritionWeek,
            'target' => $target ? new TargetResource($target) : null,
        ]);
    }

    /** All check-ins of one client, newest first, plus the weight history and the schedule. */
    public function forClient(Client $client, CheckInScheduler $scheduler): JsonResponse
    {
        $this->authorize('view', $client);

        $checkIns = $client->checkIns()->withCount('photos')->orderByDesc('due_date')->limit(52)->get();

        return response()->json([
            'data' => CheckInResource::collection($checkIns),
            'weight_history' => $this->history($client),
            'schedule' => $this->schedule($client, $scheduler),
        ]);
    }

    /**
     * "Send check-in now": creates this week's check-in straight away and
     * emails the link, ahead of the weekly schedule (which does not change).
     */
    public function sendNow(Client $client, CheckInScheduler $scheduler): JsonResponse
    {
        $this->authorize('update', $client);
        $client->load('coach');

        try {
            $checkIn = $scheduler->sendNow($client);
        } catch (\DomainException $e) {
            abort(409, $e->getMessage());
        }

        return response()->json([
            'data' => new CheckInResource($checkIn),
            'schedule' => $this->schedule($client, $scheduler),
        ], 201);
    }

    /** What the coach app needs to explain the schedule next to the "Send now" button. */
    private function schedule(Client $client, CheckInScheduler $scheduler): array
    {
        $client->loadMissing('coach');
        $next = $scheduler->nextScheduled($client);
        $reason = $scheduler->cannotSendNowReason($client);

        return [
            'check_in_day' => $client->check_in_day,
            'timezone' => $client->effectiveTimezone(),
            'send_hour' => CheckInScheduler::SEND_HOUR,
            // Local wall-clock time in the client's time zone, e.g. "2026-11-11T08:00:00+01:00".
            'next_at' => $next ? $next['at']->toIso8601String() : null,
            'next_is_today' => $next['today'] ?? false,
            'can_send_now' => $reason === null,
            'cannot_send_reason' => $reason,
        ];
    }

    /** Mark as reviewed, optionally with a reply that is emailed to the client. */
    public function review(Request $request, CheckIn $checkIn): CheckInResource
    {
        $this->authorize('update', $checkIn);
        abort_if($checkIn->status === CheckInStatus::Pending || $checkIn->status === CheckInStatus::Missed, 409,
            'Only submitted check-ins can be reviewed.');

        $data = $request->validate([
            'reply' => ['nullable', 'string', 'max:5000'],
        ]);
        $reply = trim((string) ($data['reply'] ?? ''));

        $checkIn->update([
            'status' => CheckInStatus::Reviewed,
            'reviewed_at' => $checkIn->reviewed_at ?? now(),
            'coach_reply' => $reply !== '' ? $reply : $checkIn->coach_reply,
        ]);

        if ($reply !== '') {
            $checkIn->load('client.coach');
            Mail::to($checkIn->client->email)->queue(new CheckInReply($checkIn));
            $checkIn->update(['reply_sent_at' => now()]);
        }

        return new CheckInResource($checkIn->load('photos'));
    }

    /** Emails the client a fresh link for a check-in they haven't filled in yet. */
    public function resend(CheckIn $checkIn, ClientLinks $links): JsonResponse
    {
        $this->authorize('update', $checkIn);
        abort_unless($checkIn->isOpen(), 409, 'This check-in is no longer open.');

        $checkIn->load('client.coach');
        $url = $links->home($checkIn->client);
        Mail::to($checkIn->client->email)->queue(new CheckInRequest($checkIn, $url, isReminder: true));

        return response()->json(['data' => ['url' => $url]]);
    }

    /** @return list<array{date:string, weight_kg:float, source:string}> oldest first */
    private function history(Client $client): array
    {
        $points = $client->checkIns()
            ->whereNotNull('weight_kg')
            ->orderBy('due_date')
            ->get(['due_date', 'weight_kg'])
            ->map(fn (CheckIn $c) => [
                'date' => $c->due_date->toDateString(),
                'weight_kg' => (float) $c->weight_kg,
                'source' => 'check_in',
            ]);

        $intake = $client->intakeResponses()->oldest()->first(['created_at', 'weight_kg']);
        if ($intake) {
            $points->prepend([
                'date' => $intake->created_at->toDateString(),
                'weight_kg' => (float) $intake->weight_kg,
                'source' => 'intake',
            ]);
        }

        return $points->values()->all();
    }
}
