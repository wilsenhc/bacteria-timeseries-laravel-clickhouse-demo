<?php

namespace App\Services\LabMap;

use App\Data\LabMap\BacteriaState;
use App\Data\LabMap\LabMapHierarchy;
use App\Data\LabMap\SampleFilter;
use App\Enums\LabMapEngine;
use App\Models\ClickHouse\LabWeeklySummary;
use App\Models\Lab;
use App\Models\Sample;
use App\Services\LabMap\Concerns\MapsClickHouseRows;
use App\Services\LabMap\Concerns\ProvidesLabMapPageData;
use App\Support\ObservationWeek;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ClickHouseSnapshotLabMapService implements LabMapService
{
    use MapsClickHouseRows;
    use ProvidesLabMapPageData;

    public function __construct(
        private readonly ClickHouseLabMapService $raw,
        private readonly string $table = LabWeeklySummary::TABLE,
    ) {}

    #[\Override]
    public function engine(): LabMapEngine
    {
        return LabMapEngine::ClickHouseSnapshot;
    }

    /**
     * @return array<int, array{present_count: int, level_count: int, count_count: int, highest_level: string|null, max_count: int|null, single: array{id: int, observation_type: string, growth_level: string|null, count: int|null}|null, filter?: array{value: int|null}}>
     */
    #[\Override]
    protected function querySummaries(Lab $lab, CarbonImmutable $weekEnd): array
    {
        $weekStart = ObservationWeek::for($weekEnd, $lab->organization->timezone)->startDate;

        $rows = $this->selectSummaries($lab, $weekStart);

        if ($rows === []) {
            if ($this->isBeyondSnapshotHorizon($weekStart)) {
                return $this->raw->summaries($lab, $weekEnd, new LabMapHierarchy(new Collection, []));
            }

            $this->ensureLoaded();
        }

        return $this->mapSummaries($rows);
    }

    /**
     * @param  array<int, int>  $sampleIds
     * @return array<int, array{present_count: int, level_count: int, count_count: int, highest_level: string|null, max_count: int|null, single: array{id: int, observation_type: string, growth_level: string|null, count: int|null}|null, filter?: array{value: int|null}}>
     */
    #[\Override]
    protected function querySummariesForSamples(Lab $lab, CarbonImmutable $weekEnd, array $sampleIds): array
    {
        if ($sampleIds === []) {
            return [];
        }

        $weekStart = ObservationWeek::for($weekEnd, $lab->organization->timezone)->startDate;

        $rows = $this->selectSummaries($lab, $weekStart, $sampleIds);

        if ($rows === []) {
            if ($this->isBeyondSnapshotHorizon($weekStart)) {
                return $this->raw->summariesForSamples($lab, $weekEnd, $sampleIds);
            }

            $this->ensureLoaded();
        }

        return $this->mapSummaries($rows);
    }

    /**
     * @return array<int, BacteriaState>
     */
    #[\Override]
    public function sampleBacteria(Sample $sample, CarbonImmutable $weekEnd): array
    {
        return $this->raw->sampleBacteria($sample, $weekEnd);
    }

    #[\Override]
    public function sampleFilter(Sample $sample, CarbonImmutable $weekEnd): ?SampleFilter
    {
        return $this->raw->sampleFilter($sample, $weekEnd);
    }

    /**
     * @param  array<int, int>  $sampleIds
     * @return array<int, array<int, mixed>>
     */
    private function selectSummaries(Lab $lab, string $weekStart, array $sampleIds = []): array
    {
        $sql = sprintf(<<<'SQL'
SELECT
    sample_id,
    present_count,
    level_count,
    count_count,
    highest_level,
    max_count,
    single_id,
    single_observation_type,
    single_growth_level,
    single_count,
    filter_id,
    filter_value
FROM %s
WHERE lab_id = ?
  AND week_start = ?
SQL, $this->table);
        $bindings = [$lab->id, $weekStart];

        if ($sampleIds !== []) {
            $sql .= ' AND sample_id IN ('.implode(', ', array_fill(0, count($sampleIds), '?')).')';
            $bindings = [...$bindings, ...$sampleIds];
        }

        return DB::connection('clickhouse')->select($sql.' FORMAT JSONCompact', $bindings);
    }

    private function isBeyondSnapshotHorizon(string $weekStart): bool
    {
        $row = DB::connection('clickhouse')->selectOne(
            'SELECT max(week_start) AS max_week FROM '.$this->table.' HAVING count() > 0',
        );

        if ($row === null) {
            return false;
        }

        return (string) $row['max_week'] < $weekStart;
    }

    private function ensureLoaded(): void
    {
        if (DB::connection('clickhouse')->selectOne('SELECT 1 FROM '.$this->table.' LIMIT 1') === null) {
            throw new RuntimeException('ClickHouse lab map data is not loaded.');
        }
    }
}
