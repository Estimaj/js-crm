<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A record of one request a Staff member made to js-crm and the answer it got. Input and output hold JSON text that may
 * be cut at 64 KB, so they are not cast.
 */
class ActivityEntry extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Older entries are deleted by the daily `model:prune` in routes/console.php. */
    public const KEEP_DAYS = 30;

    protected $fillable = [
        'user_id', 'method', 'route_name', 'address', 'status', 'duration_ms', 'input', 'output', 'trimmed',
        'truncated', 'ip_address', 'user_agent', 'trace_id',
    ];

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'status' => 'integer',
            'duration_ms' => 'integer',
            'trimmed' => 'boolean',
            'truncated' => 'boolean',
        ];
    }
}
