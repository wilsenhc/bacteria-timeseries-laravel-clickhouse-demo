<?php

declare(strict_types=1);

use App\Data\LabMap\LabMapHierarchy;
use App\Data\LabMap\WeekOption;
use App\Models\Lab;
use App\Services\LabMap\ClickHouseLabMapService;
use App\Services\LabMap\ClickHouseSnapshotLabMapService;
use App\Services\LabMap\LabMapService;
use App\Services\LabMap\PostgresLabMapService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Mockery as M;

beforeEach(function () {
    $this->clickhouse = M::mock(Connection::class)->shouldIgnoreMissing();
    $this->clickhouse->shouldReceive('setReadWriteType')->andReturnSelf();
    $this->clickhouse->shouldReceive('setEventDispatcher');
    $this->clickhouse->shouldReceive('selectOne')->andReturn(['1' => 1]);
    $this->clickhouse->shouldReceive('select')->andReturn([]);
    $this->clickhouse->shouldReceive('statement')->andReturnTrue();

    DB::purge('clickhouse');
    DB::extend('clickhouse', fn () => $this->clickhouse);
});

function benchmarkMapService(): M\MockInterface
{
    $week = new WeekOption('2026-W48', 'W48', true);

    $map = M::mock(LabMapService::class);
    $map->shouldReceive('weekOptions')->andReturn([$week]);
    $map->shouldReceive('selectedWeek')->andReturn($week);
    $map->shouldReceive('weekEnd')->andReturn(CarbonImmutable::parse('2026-11-30'));
    $map->shouldReceive('hierarchy')->andReturn(new LabMapHierarchy(new Collection, [1, 2]));

    return $map;
}

it('benchmarks the three engines at scale 1', function () {
    Lab::factory()->create();

    $this->app->instance(LabMapService::class, benchmarkMapService());

    foreach ([PostgresLabMapService::class, ClickHouseLabMapService::class, ClickHouseSnapshotLabMapService::class] as $engine) {
        $fake = M::mock($engine);
        $fake->shouldReceive('summaries')->andReturn([['present_count' => 2]]);
        $this->app->instance($engine, $fake);
    }

    $this->artisan('clickhouse:bench', ['--iterations' => 1])->assertSuccessful();
});

it('builds synthetic 5x tables at scale 5', function () {
    Lab::factory()->create();

    $this->app->instance(LabMapService::class, benchmarkMapService());

    $this->artisan('clickhouse:bench', ['--iterations' => 1, '--scale' => 5])->assertSuccessful();

    $this->clickhouse->shouldHaveReceived('statement')
        ->withArgs(fn (string $sql): bool => str_contains($sql, 'lab_observations_bench'));
});

it('reports engine failures without stopping the benchmark', function () {
    Lab::factory()->create();

    $this->app->instance(LabMapService::class, benchmarkMapService());

    foreach ([PostgresLabMapService::class, ClickHouseLabMapService::class, ClickHouseSnapshotLabMapService::class] as $engine) {
        $fake = M::mock($engine);
        $fake->shouldReceive('summaries')->andThrow(new RuntimeException('engine exploded'));
        $this->app->instance($engine, $fake);
    }

    $this->artisan('clickhouse:bench', ['--iterations' => 1])->assertSuccessful();
});

it('rejects a scale other than 1 or 5', function () {
    $this->artisan('clickhouse:bench', ['--scale' => 3])->assertExitCode(1);
});

it('fails when there is no lab to benchmark', function () {
    $this->artisan('clickhouse:bench')->assertExitCode(1);
});

it('benchmarks a specific lab when one is passed', function () {
    $lab = Lab::factory()->create();
    Lab::factory()->create();

    $this->app->instance(LabMapService::class, benchmarkMapService());

    foreach ([PostgresLabMapService::class, ClickHouseLabMapService::class, ClickHouseSnapshotLabMapService::class] as $engine) {
        $fake = M::mock($engine);
        $fake->shouldReceive('summaries')->andReturn([]);
        $this->app->instance($engine, $fake);
    }

    $this->artisan('clickhouse:bench', ['--lab' => $lab->id, '--iterations' => 1])->assertSuccessful();
});

it('fails when the synthetic 5x tables cannot be built', function () {
    Lab::factory()->create();

    $this->app->instance(LabMapService::class, benchmarkMapService());

    $throwing = M::mock(Connection::class)->shouldIgnoreMissing();
    $throwing->shouldReceive('setReadWriteType')->andReturnSelf();
    $throwing->shouldReceive('statement')->andThrow(new RuntimeException('bench explode'));

    DB::purge('clickhouse');
    DB::extend('clickhouse', fn () => $throwing);

    $this->artisan('clickhouse:bench', ['--iterations' => 1, '--scale' => 5])->assertExitCode(1);
});
