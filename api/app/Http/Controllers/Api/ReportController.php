<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateReport;
use App\Models\Client;
use App\Models\Report;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** PDF progress reports: create, download, share with the client, delete. */
class ReportController extends Controller
{
    public function index(Client $client): JsonResponse
    {
        $this->authorize('view', $client);

        $reports = Report::query()->where('client_id', $client->id)->latest()->limit(30)->get();

        return response()->json(['data' => $reports->map(fn (Report $r) => $this->resource($r))]);
    }

    public function store(Request $request, Client $client): JsonResponse
    {
        $this->authorize('update', $client);
        $client->load('coach');

        $data = $request->validate([
            'period' => ['required', Rule::in(['4w', '12w', 'all', 'custom'])],
            'from' => ['required_if:period,custom', 'nullable', 'date'],
            'to' => ['required_if:period,custom', 'nullable', 'date', 'after_or_equal:from'],
            'summary' => ['nullable', 'string', 'max:5000'],
        ]);

        $today = CarbonImmutable::now($client->effectiveTimezone())->startOfDay();
        [$from, $to] = match ($data['period']) {
            '4w' => [$today->subWeeks(4)->addDay(), $today],
            '12w' => [$today->subWeeks(12)->addDay(), $today],
            'all' => [CarbonImmutable::parse(($client->start_date ?? $client->created_at)->toDateString()), $today],
            'custom' => [CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to'])],
        };

        $report = Report::create([
            'client_id' => $client->id,
            'period_from' => $from->toDateString(),
            'period_to' => $to->toDateString(),
            'summary' => $data['summary'] ?? null,
        ]);

        GenerateReport::dispatch($report);

        return response()->json(['data' => $this->resource($report->fresh())], 202);
    }

    public function show(Report $report): JsonResponse
    {
        $this->authorize('view', $report);

        return response()->json(['data' => $this->resource($report)]);
    }

    /** A 10-minute download link. */
    public function download(Report $report): JsonResponse
    {
        $this->authorize('view', $report);
        abort_unless($report->status === 'ready', 409, 'This report is not ready yet.');

        return response()->json(['data' => ['url' => $report->downloadUrl()]]);
    }

    public function share(Report $report): JsonResponse
    {
        $this->authorize('update', $report);
        abort_unless($report->status === 'ready', 409, 'This report is not ready yet.');

        $report->update(['shared_at' => now()]);

        return response()->json(['data' => $this->resource($report)]);
    }

    public function unshare(Report $report): JsonResponse
    {
        $this->authorize('update', $report);

        $report->update(['shared_at' => null]);

        return response()->json(['data' => $this->resource($report)]);
    }

    public function destroy(Report $report): Response
    {
        $this->authorize('delete', $report);

        if ($report->path) {
            Storage::delete($report->path);
        }
        $report->delete();

        return response()->noContent();
    }

    private function resource(Report $r): array
    {
        return [
            'id' => $r->id,
            'period_from' => $r->period_from->toDateString(),
            'period_to' => $r->period_to->toDateString(),
            'summary' => $r->summary,
            'status' => $r->status,
            'size_bytes' => $r->size_bytes,
            'shared_at' => $r->shared_at?->toIso8601String(),
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }
}
