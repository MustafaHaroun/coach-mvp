<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\MessageTemplate;
use App\Models\ScheduledMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Saved replies / nudge texts, and one-off emails scheduled for one or more
 * clients. Texts can use {first_name} and {coach_name}.
 */
class MessageController extends Controller
{
    // --- Templates -------------------------------------------------------

    public function templates(): JsonResponse
    {
        return response()->json(['data' => MessageTemplate::query()->orderBy('name')->get(['id', 'name', 'body'])]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $template = MessageTemplate::create($this->templateData($request));

        return response()->json(['data' => $template->only('id', 'name', 'body')], 201);
    }

    public function updateTemplate(Request $request, MessageTemplate $template): JsonResponse
    {
        $this->authorize('update', $template);
        $template->update($this->templateData($request));

        return response()->json(['data' => $template->only('id', 'name', 'body')]);
    }

    public function destroyTemplate(MessageTemplate $template): Response
    {
        $this->authorize('delete', $template);
        $template->delete();

        return response()->noContent();
    }

    // --- Scheduled emails -------------------------------------------------

    public function scheduled(): JsonResponse
    {
        $messages = ScheduledMessage::query()
            ->with('recipients:id,name')
            ->orderByRaw("case when status = 'scheduled' then 0 else 1 end")
            ->orderByDesc('send_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $messages->map(fn (ScheduledMessage $m) => $this->resource($m))]);
    }

    public function schedule(Request $request): JsonResponse
    {
        $coach = $request->user();
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'send_at' => ['required', 'date', 'after:-5 minutes'],
            'client_ids' => ['required', 'array', 'min:1', 'max:500'],
            // Only this coach's own, non-archived clients.
            'client_ids.*' => ['integer', 'distinct', Rule::exists('clients', 'id')->where('coach_id', $coach->id)->whereNull('archived_at')],
        ], [
            'client_ids.required' => 'Choose at least one client.',
            'client_ids.*.exists' => 'One of the chosen clients is not available.',
            'send_at.after' => 'Choose a time in the future.',
        ]);

        $message = DB::transaction(function () use ($data) {
            $message = ScheduledMessage::create([
                'subject' => $data['subject'],
                'body' => $data['body'],
                'send_at' => $data['send_at'],
            ]);
            $message->recipients()->attach($data['client_ids']);

            return $message;
        });

        return response()->json(['data' => $this->resource($message->load('recipients:id,name'))], 201);
    }

    public function cancel(ScheduledMessage $message): JsonResponse
    {
        $this->authorize('update', $message);
        abort_unless($message->status === 'scheduled', 409, 'This message has already been sent.');

        $message->forceFill(['status' => 'cancelled'])->save();

        return response()->json(['data' => $this->resource($message->load('recipients:id,name'))]);
    }

    private function templateData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
    }

    private function resource(ScheduledMessage $m): array
    {
        return [
            'id' => $m->id,
            'subject' => $m->subject,
            'body' => $m->body,
            'send_at' => $m->send_at->toIso8601String(),
            'status' => $m->status,
            'sent_at' => $m->sent_at?->toIso8601String(),
            'recipients' => $m->recipients->map(fn (Client $c) => ['id' => $c->id, 'name' => $c->name])->values(),
        ];
    }
}
