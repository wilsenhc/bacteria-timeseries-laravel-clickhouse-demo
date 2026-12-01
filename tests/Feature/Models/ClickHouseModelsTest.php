<?php

declare(strict_types=1);

use App\Models\ClickHouse\LabFilter;
use App\Models\ClickHouse\LabFilterObservation;
use App\Models\ClickHouse\LabObservation;
use App\Models\ClickHouse\LabWeeklySummary;

test('clickhouse models resolve the clickhouse connection and their casts', function () {
    foreach ([LabObservation::class, LabFilter::class, LabFilterObservation::class, LabWeeklySummary::class] as $class) {
        $model = new $class;

        expect($model->getConnectionName())->toBe('clickhouse')
            ->and($model->getCasts())->toBeArray();
    }
});
