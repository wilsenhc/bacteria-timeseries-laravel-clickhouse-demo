<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Mockery as M;

test('the clickhouse health check reports an unreachable server', function () {
    $connection = M::mock(Connection::class)->shouldIgnoreMissing();
    $connection->shouldReceive('setReadWriteType')->andReturnSelf();
    $connection->shouldReceive('getConfig')->andReturn(['host' => '127.0.0.1', 'port' => 8123]);
    $connection->shouldReceive('selectOne')->andThrow(new RuntimeException('connection refused'));

    DB::purge('clickhouse');
    DB::extend('clickhouse', fn () => $connection);

    $this->artisan('clickhouse:health')->assertExitCode(1);
});
