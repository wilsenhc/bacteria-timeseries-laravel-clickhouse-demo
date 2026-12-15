<?php

declare(strict_types=1);

use App\Models\Lab;
use App\Models\Sample;
use App\Services\LabMap\ClickHouseLabMapService;
use App\Services\LabMap\ClickHouseSnapshotLabMapService;
use App\Services\LabMap\PostgresLabMapService;
use App\Support\ObservationWeek;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Mockery as M;

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-12 12:00:00', 'UTC'));

    $this->clickhouse = M::mock(Connection::class)->shouldIgnoreMissing();
    $this->clickhouse->shouldReceive('setReadWriteType')->andReturnSelf();
    $this->clickhouse->shouldReceive('selectOne')->andReturn(['1' => 1]);

    DB::purge('clickhouse');
    DB::extend('clickhouse', fn () => $this->clickhouse);
});

test('the snapshot engine returns nothing for an empty sample selection', function () {
    $lab = Lab::factory()->create();

    expect(app(ClickHouseSnapshotLabMapService::class)->summariesForSamples($lab, CarbonImmutable::now(), []))->toBeEmpty();
});

test('the snapshot engine queries weekly summaries for the given samples', function () {
    $lab = Lab::factory()->create();
    $weekEnd = CarbonImmutable::now();
    $weekStart = ObservationWeek::for($weekEnd, $lab->organization->timezone)->startDate;

    $this->clickhouse->shouldReceive('select')
        ->once()
        ->withArgs(fn (string $sql, array $bindings): bool => str_contains($sql, 'FROM lab_weekly_summaries')
            && str_contains($sql, 'FORMAT JSONCompact')
            && $bindings === [$lab->id, $weekStart, 1])
        ->andReturn([[1, 2, 1, 1, 'low', 1200, 0, '', 'none', -1, 0, -1]]);

    $summaries = app(ClickHouseSnapshotLabMapService::class)->summariesForSamples($lab, $weekEnd, [1]);

    expect($summaries)->toHaveKey(1)
        ->and($summaries[1])->toMatchArray([
            'present_count' => 2,
            'level_count' => 1,
            'count_count' => 1,
            'highest_level' => 'low',
            'max_count' => 1200,
            'single' => null,
        ]);
});

test('the snapshot engine delegates bacterial states and filters to the raw engine', function () {
    $lab = Lab::factory()->create();
    $sample = Sample::factory()->for($lab)->create();

    $raw = M::mock(ClickHouseLabMapService::class);
    $raw->shouldReceive('sampleBacteria')->andReturn([]);
    $raw->shouldReceive('sampleFilter')->andReturnNull();

    $service = new ClickHouseSnapshotLabMapService($raw);

    expect($service->sampleBacteria($sample, CarbonImmutable::now()))->toBeEmpty()
        ->and($service->sampleFilter($sample, CarbonImmutable::now()))->toBeNull();
});

test('the raw clickhouse engine reports its engine and empty selections', function () {
    $lab = Lab::factory()->create();
    $engine = app(ClickHouseLabMapService::class);

    expect($engine->engine()->value)->toBe('clickhouse')
        ->and($engine->summariesForSamples($lab, CarbonImmutable::now(), []))->toBeEmpty();
});

test('the postgres engine summarises an explicit sample selection', function () {
    $lab = Lab::factory()->create();
    $sample = Sample::factory()->for($lab)->create();

    expect(app(PostgresLabMapService::class)->summariesForSamples($lab, CarbonImmutable::now(), [$sample->id]))
        ->toBeArray();
});
