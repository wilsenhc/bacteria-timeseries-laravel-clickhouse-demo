<?php

namespace App\Models\ClickHouse;

use ClickHouse\Laravel\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;

/**
 * @mixin IdeHelperLabWeeklySummary
 */
#[Connection('clickhouse')]
#[Unguarded]
#[WithoutTimestamps]
class LabWeeklySummary extends Model
{
    public const TABLE = 'lab_weekly_summaries';

    #[\Override]
    protected $table = self::TABLE;

    #[\Override]
    protected $primaryKey = 'sample_id';

    /**
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'present_count' => 'integer',
            'level_count' => 'integer',
            'count_count' => 'integer',
            'max_count' => 'integer',
            'single_id' => 'integer',
            'single_count' => 'integer',
            'filter_id' => 'integer',
            'filter_value' => 'integer',
        ];
    }
}
