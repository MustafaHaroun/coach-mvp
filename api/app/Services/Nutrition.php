<?php

namespace App\Services;

use App\Models\Client;
use App\Models\NutritionEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Calories and macros clients type in on their personal page.
 *
 * - Weeks run Monday to Sunday in the client's time zone.
 * - A client logs day by day, or one weekly average. If a week has a weekly
 *   average, that is the week's number; otherwise it is the mean of the days
 *   logged (days not logged are left out, not counted as zero).
 * - Clients can log or correct the last EDIT_DAYS days (today included).
 */
class Nutrition
{
    public const EDIT_DAYS = 14;

    private const MACROS = ['protein_g', 'carbs_g', 'fat_g'];

    public function today(Client $client): CarbonImmutable
    {
        return CarbonImmutable::now($client->effectiveTimezone())->startOfDay();
    }

    public function earliestEditable(Client $client): CarbonImmutable
    {
        return $this->today($client)->subDays(self::EDIT_DAYS - 1);
    }

    /** A calendar date (e.g. from the client) as midnight in the client's time zone. */
    public function localDate(Client $client, CarbonImmutable $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date->toDateString(), $client->effectiveTimezone());
    }

    public static function weekStart(CarbonImmutable $date): CarbonImmutable
    {
        return $date->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
    }

    /** One week for the client page: the 7 days, any weekly average, and the week's average. */
    public function week(Client $client, CarbonImmutable $weekStart): array
    {
        $weekStart = self::weekStart($this->localDate($client, $weekStart));
        $weekEnd = $weekStart->addDays(6);
        $today = $this->today($client);
        $earliest = $this->earliestEditable($client);

        $days = $this->entries($client, NutritionEntry::DAY, $weekStart, $weekEnd)->keyBy(fn ($e) => $e->date->toDateString());
        $weekly = $this->entries($client, NutritionEntry::WEEK, $weekStart, $weekStart)->first();

        return [
            'week_start' => $weekStart->toDateString(),
            'mode' => $weekly ? 'week' : 'day',
            'days' => collect(range(0, 6))->map(function (int $i) use ($weekStart, $days, $today, $earliest) {
                $date = $weekStart->addDays($i);
                $entry = $days->get($date->toDateString());

                return [
                    'date' => $date->toDateString(),
                    'logged' => $entry !== null,
                    'editable' => $date->betweenIncluded($earliest, $today),
                    ...($entry ? $this->values($entry) : []),
                ];
            })->all(),
            'weekly' => $weekly ? $this->values($weekly) : null,
            'weekly_editable' => $weekEnd->gte($earliest) && $weekStart->lte($today),
            'days_logged' => $days->count(),
            'average' => $weekly ? $this->values($weekly) : $this->average($days),
        ];
    }

    /**
     * The average over a date range (e.g. the 7 days before a check-in).
     * Uses the days logged in the range; if there are none, the weekly averages
     * of the weeks the range touches.
     */
    public function rangeAverage(Client $client, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $days = $this->entries($client, NutritionEntry::DAY, $from, $to);
        if ($days->isNotEmpty()) {
            return ['source' => 'days', 'days_logged' => $days->count(), ...$this->average($days)];
        }

        $weeks = $this->entries($client, NutritionEntry::WEEK, self::weekStart($from), $to);
        if ($weeks->isNotEmpty()) {
            return ['source' => 'weekly_average', 'days_logged' => 0, ...$this->average($weeks)];
        }

        return null;
    }

    /** The last few weeks (newest first) plus daily calories, for the coach. */
    public function recent(Client $client, int $weeks = 4): array
    {
        $thisWeek = self::weekStart($this->today($client));
        $from = $thisWeek->subWeeks($weeks - 1);

        return [
            'weeks' => collect(range(0, $weeks - 1))
                ->map(fn (int $i) => $this->week($client, $thisWeek->subWeeks($i)))
                ->map(fn (array $w) => [
                    'week_start' => $w['week_start'],
                    'mode' => $w['mode'],
                    'days_logged' => $w['days_logged'],
                    'average' => $w['average'],
                ])->all(),
            'daily' => $this->entries($client, NutritionEntry::DAY, $from, $this->today($client))
                ->map(fn ($e) => ['date' => $e->date->toDateString(), ...$this->values($e)])
                ->values()->all(),
        ];
    }

    /**
     * Saves (or corrects) a day or a weekly average.
     *
     * @throws ValidationException when the date can't be logged
     */
    public function save(Client $client, string $kind, CarbonImmutable $date, array $values): NutritionEntry
    {
        $date = $this->localDate($client, $date);
        $date = $kind === NutritionEntry::WEEK ? self::weekStart($date) : $date;
        $this->assertEditable($client, $kind, $date);

        // Correcting an existing day replaces it.
        $entry = NutritionEntry::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('kind', $kind)
            ->whereDate('date', $date->toDateString())
            ->first()
            ?? new NutritionEntry(['client_id' => $client->id, 'kind' => $kind, 'date' => $date->toDateString()]);
        $entry->coach_id = $client->coach_id;
        $entry->fill([
            'calories' => $values['calories'],
            'protein_g' => $values['protein_g'] ?? null,
            'carbs_g' => $values['carbs_g'] ?? null,
            'fat_g' => $values['fat_g'] ?? null,
        ])->save();

        return $entry;
    }

    public function delete(Client $client, string $kind, CarbonImmutable $date): void
    {
        $date = $this->localDate($client, $date);
        $date = $kind === NutritionEntry::WEEK ? self::weekStart($date) : $date;
        $this->assertEditable($client, $kind, $date);

        NutritionEntry::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('kind', $kind)
            ->whereDate('date', $date->toDateString())
            ->delete();
    }

    private function assertEditable(Client $client, string $kind, CarbonImmutable $date): void
    {
        $today = $this->today($client);
        $earliest = $this->earliestEditable($client);

        $ok = $kind === NutritionEntry::WEEK
            ? $date->addDays(6)->gte($earliest) && $date->lte($today)
            : $date->betweenIncluded($earliest, $today);

        if (! $ok) {
            throw ValidationException::withMessages([
                'date' => 'You can log the last '.self::EDIT_DAYS.' days, up to today.',
            ]);
        }
    }

    /** @return Collection<int, NutritionEntry> */
    private function entries(Client $client, string $kind, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return NutritionEntry::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('kind', $kind)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->orderBy('date')
            ->get();
    }

    private function values(NutritionEntry $entry): array
    {
        return [
            'calories' => $entry->calories,
            'protein_g' => $entry->protein_g,
            'carbs_g' => $entry->carbs_g,
            'fat_g' => $entry->fat_g,
        ];
    }

    /** Mean of each number, leaving out empty values; null when nothing was logged. */
    private function average(Collection $entries): ?array
    {
        if ($entries->isEmpty()) {
            return null;
        }

        $mean = function (string $key) use ($entries) {
            $values = $entries->pluck($key)->filter(fn ($v) => $v !== null);

            return $values->isEmpty() ? null : (int) round($values->avg());
        };

        return [
            'calories' => $mean('calories'),
            ...collect(self::MACROS)->mapWithKeys(fn ($m) => [$m => $mean($m)])->all(),
        ];
    }
}
