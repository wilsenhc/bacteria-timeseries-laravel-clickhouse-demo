<?php

namespace App\Services\LabMap;

use App\Data\LabMap\BacteriaState;
use App\Data\LabMap\SampleFilter;
use App\Enums\BacteriaObservationType;
use App\Enums\GrowthLevel;
use App\Enums\LabMapEngine;
use App\Models\Lab;
use App\Models\Sample;
use App\Services\LabMap\Concerns\ProvidesLabMapPageData;
use App\Support\ObservationWeek;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type StateRow object{
 *     sample_id: int|string,
 *     bacteria_id: int|string,
 *     growth_level: string|null,
 *     count: int|string|null,
 *     name: string,
 *     short_name: string,
 *     color: string,
 *     icon: string,
 *     observation_type: string
 * }
 */
class PostgresLabMapService implements LabMapService
{
    use ProvidesLabMapPageData;

    #[\Override]
    public function engine(): LabMapEngine
    {
        return LabMapEngine::Postgres;
    }

    /**
     * @return array<int, array{present_count: int, level_count: int, count_count: int, highest_level: string|null, max_count: int|null, single: array{id: int, observation_type: string, growth_level: string|null, count: int|null}|null, filter?: array{value: int|null}}>
     */
    #[\Override]
    protected function querySummaries(Lab $lab, CarbonImmutable $weekEnd): array
    {
        return $this->summariesFromStates(
            $this->currentStates($lab, $weekEnd),
            $this->weekFilters($lab, $this->weekStart($lab, $weekEnd)),
        );
    }

    /**
     * @param  array<int, int>  $sampleIds
     * @return array<int, array{present_count: int, level_count: int, count_count: int, highest_level: string|null, max_count: int|null, single: array{id: int, observation_type: string, growth_level: string|null, count: int|null}|null, filter?: array{value: int|null}}>
     */
    #[\Override]
    protected function querySummariesForSamples(Lab $lab, CarbonImmutable $weekEnd, array $sampleIds): array
    {
        return $this->summariesFromStates(
            $this->currentStates($lab, $weekEnd, $sampleIds),
            $this->weekFilters($lab, $this->weekStart($lab, $weekEnd), $sampleIds),
        );
    }

    /**
     * @return array<int, BacteriaState>
     */
    #[\Override]
    public function sampleBacteria(Sample $sample, CarbonImmutable $weekEnd): array
    {
        $bacteria = [];

        foreach ($this->sampleStates($sample, $weekEnd) as $state) {
            if ($this->isPresent($state)) {
                $bacteria[] = $this->bacteriumState($state);
            }
        }

        return $bacteria;
    }

    #[\Override]
    public function sampleFilter(Sample $sample, CarbonImmutable $weekEnd): ?SampleFilter
    {
        $sample->loadMissing('lab.organization');

        $weekStart = $this->weekStart($sample->lab, $weekEnd);

        $row = DB::table('filters as f')
            ->leftJoin('filter_observations as fo', function ($join) use ($weekStart): void {
                $join->on('fo.filter_id', '=', 'f.id')
                    ->where('fo.week_start', '=', $weekStart);
            })
            ->where('f.sample_id', $sample->id)
            ->where('f.week_start', '<=', $weekStart)
            ->select('f.iso_year', 'f.iso_week', 'f.placed_at', 'fo.value')
            ->latest('fo.observed_at')
            ->orderByDesc('fo.id')
            ->first();

        if ($row === null) {
            return null;
        }

        return new SampleFilter(
            sprintf('%d-W%02d', (int) $row->iso_year, (int) $row->iso_week),
            CarbonImmutable::parse((string) $row->placed_at)->toIso8601String(),
            $row->value !== null ? (int) $row->value : null,
        );
    }

    /**
     * @param  array<int, StateRow>  $states
     * @param  array<int, array{value: int|null}>  $filters
     * @return array<int, array{present_count: int, level_count: int, count_count: int, highest_level: string|null, max_count: int|null, single: array{id: int, observation_type: string, growth_level: string|null, count: int|null}|null, filter?: array{value: int|null}}>
     */
    private function summariesFromStates(array $states, array $filters): array
    {
        $summaries = [];

        foreach ($states as $state) {
            if (! $this->isPresent($state)) {
                continue;
            }

            $sampleId = (int) $state->sample_id;
            $observationType = (string) $state->observation_type;
            $summary = $summaries[$sampleId] ?? $this->emptySummary();
            $summary['present_count']++;

            if ($observationType === BacteriaObservationType::Level->value) {
                $summary['level_count']++;
                $growthLevel = GrowthLevel::tryFrom((string) $state->growth_level);

                if ($growthLevel !== null) {
                    $current = $summary['highest_level'] !== null
                        ? GrowthLevel::tryFrom($summary['highest_level'])
                        : null;

                    if ($current === null || $growthLevel->rank() > $current->rank()) {
                        $summary['highest_level'] = $growthLevel->value;
                    }
                }
            } else {
                $summary['count_count']++;
                $count = (int) $state->count;

                if ($summary['max_count'] === null || $count > $summary['max_count']) {
                    $summary['max_count'] = $count;
                }
            }

            $summary['single'] = $summary['present_count'] === 1
                ? [
                    'id' => (int) $state->bacteria_id,
                    'observation_type' => $observationType,
                    'growth_level' => $observationType === BacteriaObservationType::Level->value ? (string) $state->growth_level : null,
                    'count' => $observationType === BacteriaObservationType::Count->value ? (int) $state->count : null,
                ]
                : null;

            $summaries[$sampleId] = $summary;
        }

        foreach ($filters as $sampleId => $filter) {
            $summaries[$sampleId] = ($summaries[$sampleId] ?? $this->emptySummary()) + ['filter' => $filter];
        }

        return $summaries;
    }

    /**
     * @param  array<int, int>  $sampleIds
     * @return array<int, array{value: int|null}>
     */
    private function weekFilters(Lab $lab, string $weekStart, array $sampleIds = []): array
    {
        return DB::table('filters as f')
            ->leftJoin('filter_observations as fo', function ($join) use ($weekStart): void {
                $join->on('fo.filter_id', '=', 'f.id')
                    ->where('fo.week_start', '=', $weekStart);
            })
            ->where('f.lab_id', $lab->id)
            ->when($sampleIds !== [], fn ($query) => $query->whereIn('f.sample_id', $sampleIds))
            ->where('f.week_start', '<=', $weekStart)
            ->select('f.sample_id', 'fo.value')
            ->orderBy('f.sample_id')
            ->latest('fo.observed_at')
            ->orderByDesc('fo.id')
            ->distinct('f.sample_id')
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                (int) $row->sample_id => ['value' => $row->value !== null ? (int) $row->value : null],
            ])
            ->all();
    }

    private function weekStart(Lab $lab, CarbonImmutable $weekEnd): string
    {
        return ObservationWeek::for($weekEnd, $lab->organization->timezone)->startDate;
    }

    /**
     * @param  array<int, int>  $sampleIds
     * @return array<int, StateRow>
     */
    private function currentStates(Lab $lab, CarbonImmutable $weekEnd, array $sampleIds = []): array
    {
        return $this->statesQuery($weekEnd, $lab->id, null, $sampleIds);
    }

    /**
     * @return array<int, StateRow>
     */
    private function sampleStates(Sample $sample, CarbonImmutable $weekEnd): array
    {
        return $this->statesQuery($weekEnd, null, $sample->id);
    }

    /**
     * One row per sample+bacterium with the latest state before the week end.
     *
     * `bacteria_observations` carries a denormalized sample_id/observed_at and
     * the state index, so each (sample, bacterium) is one index probe instead
     * of a full scan plus a 20M-row sort. The metadata columns stay in the
     * select list because trimming them makes Postgres choose a slower join
     * order for the lab-wide map query.
     *
     * @param  array<int, int>  $sampleIds
     * @return array<int, StateRow>
     */
    private function statesQuery(
        CarbonImmutable $weekEnd,
        ?int $labId = null,
        ?int $sampleId = null,
        array $sampleIds = [],
    ): array {
        if ($sampleIds !== []) {
            $scope = 's.id IN ('.implode(', ', array_fill(0, count($sampleIds), '?')).')';
            $bindings = [$weekEnd, ...$sampleIds];
        } elseif ($sampleId !== null) {
            $scope = 's.id = ?';
            $bindings = [$weekEnd, $sampleId];
        } else {
            $scope = 's.lab_id = ?';
            $bindings = [$weekEnd, $labId];
        }

        return DB::select(sprintf(<<<'SQL'
SELECT
    s.id AS sample_id,
    b.id AS bacteria_id,
    x.growth_level,
    x.count,
    b.name,
    b.short_name,
    b.color,
    b.icon,
    b.observation_type
FROM samples AS s
CROSS JOIN bacteria AS b
INNER JOIN LATERAL (
    SELECT bo.growth_level, bo.count
    FROM bacteria_observations AS bo
    WHERE bo.sample_id = s.id
      AND bo.bacteria_id = b.id
      AND bo.observed_at < ?
    ORDER BY bo.observed_at DESC, bo.id DESC
    LIMIT 1
) AS x ON TRUE
WHERE %s
  AND (CASE WHEN b.observation_type = 'count' THEN x.count > 0 ELSE x.growth_level IN ('low', 'medium', 'high') END)
ORDER BY s.id, b.id
SQL, $scope), $bindings);
    }

    /**
     * @param  StateRow  $state
     */
    private function isPresent(object $state): bool
    {
        if ($state->observation_type === BacteriaObservationType::Count->value) {
            return (int) $state->count > 0;
        }

        return in_array($state->growth_level, [
            GrowthLevel::High->value,
            GrowthLevel::Medium->value,
            GrowthLevel::Low->value,
        ], true);
    }

    /**
     * @param  StateRow  $state
     */
    private function bacteriumState(object $state): BacteriaState
    {
        return new BacteriaState(
            (int) $state->bacteria_id,
            (string) $state->name,
            (string) $state->short_name,
            (string) $state->color,
            (string) $state->icon,
            (string) $state->observation_type,
            $state->growth_level !== null ? (string) $state->growth_level : null,
            $state->count !== null ? (int) $state->count : null,
        );
    }
}
