<?php

namespace App\Models\ClickHouse;

use ClickHouse\Laravel\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;

/**
 * @mixin IdeHelperLabFilter
 */
#[Connection('clickhouse')]
#[Unguarded]
#[WithoutTimestamps]
class LabFilter extends Model
{
    public const TABLE = 'lab_filters';

    #[\Override]
    protected $table = self::TABLE;

    #[\Override]
    protected $primaryKey = 'filter_id';

    /**
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'placed_at' => 'datetime',
            'placed_week' => 'date',
            'placed_iso_year' => 'integer',
            'placed_iso_week' => 'integer',
        ];
    }
}
