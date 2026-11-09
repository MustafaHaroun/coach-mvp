<?php

namespace App\Services;

use App\Enums\CheckInStatus;
use App\Models\CheckIn;
use App\Models\IntakeResponse;
use App\Models\Photo;
use App\Models\Report;
use App\Models\Target;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Builds a PDF progress report for a period: weight trend, adherence,
 * nutrition, first-vs-last photos, the coach's check-in replies and an
 * optional summary note. Private client notes are never included.
 *
 * Rendered from resources/views/reports/progress.blade.php with dompdf.
 * The weight chart is drawn here as SVG (dompdf runs no JavaScript).
 */
class ReportBuilder
{
    public function __construct(private Nutrition $nutrition) {}

    public function build(Report $report): void
    {
        $pdf = $this->pdf($this->html($report));

        $path = PhotoStorage::clientDirectory($report->coach_id, $report->client_id).'/reports/'.Str::uuid().'.pdf';
        Storage::put($path, $pdf, ['visibility' => 'private', 'ContentType' => 'application/pdf']);

        $report->forceFill(['status' => 'ready', 'path' => $path, 'size_bytes' => strlen($pdf)])->save();
    }

    public function html(Report $report): string
    {
        return view('reports.progress', $this->data($report))->render();
    }

    /** Everything the report shows, in display-ready form. */
    public function data(Report $report): array
    {
        $client = $report->client()->withoutGlobalScopes()->with('coach')->firstOrFail();
        $coach = $client->coach;
        $from = CarbonImmutable::parse($report->period_from->toDateString());
        $to = CarbonImmutable::parse($report->period_to->toDateString());
        $imperial = $coach->unit_system === 'imperial';

        /** @var Collection<int, CheckIn> $checkIns oldest first */
        $checkIns = CheckIn::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereDate('due_date', '>=', $from->toDateString())
            ->whereDate('due_date', '<=', $to->toDateString())
            ->orderBy('due_date')
            ->get();
        $answered = $checkIns->filter(fn (CheckIn $c) => in_array($c->status, [CheckInStatus::Submitted, CheckInStatus::Reviewed], true));

        $points = $answered->filter(fn (CheckIn $c) => $c->weight_kg !== null)
            ->map(fn (CheckIn $c) => ['date' => $c->due_date->toDateString(), 'kg' => (float) $c->weight_kg])
            ->values();
        $intake = IntakeResponse::withoutGlobalScopes()->where('client_id', $client->id)->oldest()->first();
        if ($intake && $intake->created_at->between($from->startOfDay(), $to->endOfDay())) {
            $points->prepend(['date' => $intake->created_at->toDateString(), 'kg' => (float) $intake->weight_kg]);
        }

        $adherence = $answered->pluck('adherence')->filter(fn ($a) => $a !== null);
        $target = Target::withoutGlobalScopes()->where('client_id', $client->id)
            ->where('approved_at', '<=', $to->endOfDay())->latest('approved_at')->latest('id')->first();

        $weight = fn (?float $kg) => $kg === null ? '—' : ($imperial ? round($kg * 2.20462, 1).' lb' : round($kg, 1).' kg');
        $first = $points->first();
        $last = $points->last();

        return [
            'coachName' => $coach->displayName(),
            'clientName' => $client->name,
            'from' => $from,
            'to' => $to,
            'createdAt' => now(),
            'summary' => $report->summary,
            'stats' => [
                'start' => $weight($first['kg'] ?? null),
                'end' => $weight($last['kg'] ?? null),
                'change' => $first && $last && $points->count() > 1
                    ? (($d = $last['kg'] - $first['kg']) > 0 ? '+' : ($d < 0 ? '−' : '±')).ltrim($weight(abs($d)), '-')
                    : '—',
                'checkIns' => $answered->count().' of '.$checkIns->count(),
                'adherence' => $adherence->isEmpty() ? '—' : number_format($adherence->avg(), 1).' / 10',
                'calories' => ($n = $this->nutrition->rangeAverage($client, $from, $to)) && $n['calories']
                    ? number_format($n['calories']).' kcal'
                    : '—',
            ],
            'target' => $target,
            'chart' => $points->count() >= 2 ? $this->chart($points, $imperial) : null,
            'weeks' => $answered->map(fn (CheckIn $c) => [
                'date' => $c->due_date,
                'weight' => $weight($c->weight_kg !== null ? (float) $c->weight_kg : null),
                'adherence' => $c->adherence !== null ? $c->adherence.'/10' : '—',
                'calories' => ($n = $this->nutrition->rangeAverage(
                    $client, CarbonImmutable::parse($c->due_date->toDateString())->subDays(6), CarbonImmutable::parse($c->due_date->toDateString())
                )) && $n['calories'] ? number_format($n['calories']) : '—',
            ])->values(),
            'photos' => $this->photos($answered),
            'replies' => $answered->filter(fn (CheckIn $c) => filled($c->coach_reply))
                ->map(fn (CheckIn $c) => ['date' => $c->due_date, 'text' => $c->coach_reply])->values(),
        ];
    }

    /** First and last check-ins in the period that have photos, as pose => [before, after] image data. */
    private function photos(Collection $checkIns): ?array
    {
        $withPhotos = $checkIns->filter(fn (CheckIn $c) => $c->photos()->withoutGlobalScopes()->exists())->values();
        if ($withPhotos->count() < 1) {
            return null;
        }

        $before = $withPhotos->first();
        $after = $withPhotos->count() > 1 ? $withPhotos->last() : null;
        $load = fn (?CheckIn $c) => $c
            ? Photo::withoutGlobalScopes()->where('check_in_id', $c->id)->get()->keyBy(fn ($p) => $p->pose->value)
            : collect();
        [$b, $a] = [$load($before), $load($after)];

        $poses = [];
        foreach (['front', 'side', 'back'] as $pose) {
            if (! $b->has($pose) && ! $a->has($pose)) {
                continue;
            }
            $poses[$pose] = [
                'before' => $b->has($pose) ? $this->dataUri($b[$pose]) : null,
                'after' => $a->has($pose) ? $this->dataUri($a[$pose]) : null,
            ];
        }

        return $poses ? ['beforeDate' => $before->due_date, 'afterDate' => $after?->due_date, 'poses' => $poses] : null;
    }

    private function dataUri(Photo $photo): ?string
    {
        $bytes = Storage::get($photo->path);

        return $bytes ? 'data:image/jpeg;base64,'.base64_encode($bytes) : null;
    }

    /** A simple line chart as an SVG data URI. */
    private function chart(Collection $points, bool $imperial): string
    {
        [$w, $h, $padL, $padR, $padT, $padB] = [680, 220, 52, 16, 14, 30];
        $values = $points->map(fn ($p) => $imperial ? $p['kg'] * 2.20462 : $p['kg']);
        $min = floor($values->min() - 0.5);
        $max = ceil($values->max() + 0.5);
        $range = max($max - $min, 1);
        $n = $points->count();

        $x = fn (int $i) => $padL + ($w - $padL - $padR) * ($n === 1 ? 0.5 : $i / ($n - 1));
        $y = fn (float $v) => $padT + ($h - $padT - $padB) * (1 - ($v - $min) / $range);

        $line = $values->values()->map(fn ($v, $i) => round($x($i), 1).','.round($y($v), 1))->implode(' ');
        $dots = $values->values()->map(fn ($v, $i) => sprintf('<circle cx="%.1f" cy="%.1f" r="3.5" fill="#1f7a5a"/>', $x($i), $y($v)))->implode('');
        $unit = $imperial ? 'lb' : 'kg';

        $grid = '';
        foreach ([0, 0.5, 1] as $f) {
            $v = $min + $range * $f;
            $gy = $y($v);
            $grid .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" stroke="#dde2e8" stroke-width="1"/>', $padL, $gy, $w - $padR, $gy);
            $grid .= sprintf('<text x="%d" y="%.1f" font-size="11" fill="#5e6a7a" text-anchor="end">%s %s</text>', $padL - 6, $gy + 4, round($v, 1), $unit);
        }
        $label = fn (int $i) => CarbonImmutable::parse($points[$i]['date'])->format('j M');
        $grid .= sprintf('<text x="%d" y="%d" font-size="11" fill="#5e6a7a">%s</text>', $padL, $h - 8, $label(0));
        $grid .= sprintf('<text x="%d" y="%d" font-size="11" fill="#5e6a7a" text-anchor="end">%s</text>', $w - $padR, $h - 8, $label($n - 1));

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d">%s<polyline points="%s" fill="none" stroke="#1f7a5a" stroke-width="2.5"/>%s</svg>',
            $w, $h, $w, $h, $grid, $line, $dots,
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private function pdf(string $html): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);   // only embedded images; never fetch URLs
        $options->set('defaultFont', 'DejaVu Sans');
        $options->setChroot(resource_path('views'));

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
