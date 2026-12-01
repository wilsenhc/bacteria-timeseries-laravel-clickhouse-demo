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
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Mockery as M;

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-12 12:00:00', 'UTC'));

    $this->clickhouse = M::mock(Connection::class)->shouldIgnoreMissing();
    $this->clickhouse->shouldReceive('setReadWriteType')->andReturnSelf();
    $this->clickhouse->shouldReceive('selectOne')->andReturn(['1' => 1]);
    $this->clickhouse->shouldReceive('select')->andReturn([]);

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

    DB::purge('clickhouse');
    DB::extend('clickhouse', function () use ($lab, $weekStart) {
        $connection = new SQLiteConnection(new PDO('sqlite::memory:'));
        $connection->statement('create table lab_weekly_summaries (lab_id integer, week_start text, sample_id integer, present_count integer, level_count integer, count_count integer, highest_level text, max_count integer, single_id integer, single_observation_type text, single_growth_level text, single_count integer, filter_id integer, filter_value integer)');
        $connection->statement(
            'insert into lab_weekly_summaries (lab_id, week_start, sample_id, present_count, level_count, count_count, max_count) values (?, ?, ?, 1, 0, 0, 0)',
            [$lab->id, $weekStart, 1],
        );

        return $connection;
    });

    expect(app(ClickHouseSnapshotLabMapService::class)->summariesForSamples($lab, $weekEnd, [1]))->toBeArray();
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
