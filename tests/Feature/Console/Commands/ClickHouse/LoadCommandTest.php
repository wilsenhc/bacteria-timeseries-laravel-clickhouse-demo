<?php

declare(strict_types=1);

use App\Models\Lab;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Mockery as M;

beforeEach(function () {
    $this->clickhouse = M::mock(Connection::class)->shouldIgnoreMissing();
    $this->clickhouse->shouldReceive('setReadWriteType')->andReturnSelf();
    $this->clickhouse->shouldReceive('setEventDispatcher');

    DB::purge('clickhouse');
    DB::extend('clickhouse', fn () => $this->clickhouse);
});

function clickhouseSchema(bool $hasTable): M\MockInterface
{
    $schema = M::mock();
    $schema->shouldReceive('hasTable')->andReturn($hasTable);

    return $schema;
}

it('loads the dataset and builds weekly snapshots', function () {
    Lab::factory()->create();

    $this->clickhouse->shouldReceive('getSchemaBuilder')->andReturn(clickhouseSchema(true));
    $this->clickhouse->shouldReceive('select')->with('SELECT 1')->andReturn([['1' => 1]]);
    $this->clickhouse->shouldReceive('statement')->andReturnTrue();
    $this->clickhouse->shouldReceive('selectOne')->andReturnUsing(
        fn (string $sql): array => str_contains($sql, 'system.parts')
            ? ['rows' => 12, 'size' => '4.00 KiB']
            : ['first_week' => '2026-01-05'],
    );

    $this->artisan('clickhouse:load')->assertSuccessful();

    $this->clickhouse->shouldHaveReceived('statement')
        ->withArgs(fn (string $sql): bool => str_contains($sql, 'TRUNCATE TABLE'));
});

it('fails when ClickHouse never accepts connections', function () {
    Sleep::fake();
    config(['database.connections.pgsql.password' => 'top-secret']);

    $this->clickhouse->shouldReceive('select')->andThrow(new RuntimeException('refused with top-secret'));

    $this->artisan('clickhouse:load')->assertExitCode(1);

    Sleep::assertSleptTimes(59);
});

it('fails when the ClickHouse schema is missing', function () {
    $this->clickhouse->shouldReceive('select')->andReturn([['1' => 1]]);
    $this->clickhouse->shouldReceive('getSchemaBuilder')->andReturn(clickhouseSchema(false));

    $this->artisan('clickhouse:load')->assertExitCode(1);

    $this->clickhouse->shouldNotHaveReceived('statement');
});

it('fails when truncating the ClickHouse tables fails', function () {
    $this->clickhouse->shouldReceive('select')->andReturn([['1' => 1]]);
    $this->clickhouse->shouldReceive('getSchemaBuilder')->andReturn(clickhouseSchema(true));
    $this->clickhouse->shouldReceive('statement')->andThrow(new RuntimeException('truncate exploded'));

    $this->artisan('clickhouse:load')->assertExitCode(1);
});

it('fails when the insert statements fail', function () {
    $this->clickhouse->shouldReceive('select')->andReturn([['1' => 1]]);
    $this->clickhouse->shouldReceive('getSchemaBuilder')->andReturn(clickhouseSchema(true));
    $this->clickhouse->shouldReceive('statement')
        ->withArgs(fn (string $sql): bool => str_contains($sql, 'TRUNCATE TABLE'))
        ->andReturnTrue();
    $this->clickhouse->shouldReceive('statement')
        ->withArgs(fn (string $sql): bool => str_contains($sql, 'INSERT INTO'))
        ->andThrow(new RuntimeException('insert exploded'));

    $this->artisan('clickhouse:load')->assertExitCode(1);
});

it('fails when building the weekly snapshots fails', function () {
    Lab::factory()->create();

    $this->clickhouse->shouldReceive('select')->andReturn([['1' => 1]]);
    $this->clickhouse->shouldReceive('getSchemaBuilder')->andReturn(clickhouseSchema(true));
    $this->clickhouse->shouldReceive('statement')->andReturnTrue();
    $this->clickhouse->shouldReceive('selectOne')->andReturnUsing(
        fn (string $sql): array => str_contains($sql, 'system.parts')
            ? ['rows' => 0, 'size' => '0 B']
            : throw new RuntimeException('snapshot exploded'),
    );

    $this->artisan('clickhouse:load')->assertExitCode(1);
});
