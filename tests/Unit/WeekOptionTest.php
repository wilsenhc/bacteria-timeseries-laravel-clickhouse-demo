<?php

declare(strict_types=1);

use App\Data\LabMap\WeekOption;

test('a week option serializes to the page payload', function () {
    $week = new WeekOption('2026-W46', 'Week 46', true);

    expect($week->toArray())->toBe([
        'value' => '2026-W46',
        'label' => 'Week 46',
        'is_current' => true,
    ]);
});
