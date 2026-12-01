<?php

namespace App\Models\ClickHouse;

use ClickHouse\Laravel\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;

/**
 * @mixin IdeHelperLabObservation
 */
#[Connection('clickhouse')]
#[Unguarded]
#[WithoutTimestamps]
class LabObservation extends Model
{
    public const TABLE = 'lab_observations';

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
            'observed_at' => 'datetime',
            'week_start' => 'date',
            'iso_year' => 'integer',
            'iso_week' => 'integer',
            'count' => 'integer',
        ];
    }
}
