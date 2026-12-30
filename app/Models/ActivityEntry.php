<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A record of one request a Staff member made to js-crm and the answer it got. Input and output hold JSON text that may
 * be cut at 64 KB, so they are not cast.
 */
class ActivityEntry extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'method', 'route_name', 'address', 'status', 'duration_ms', 'input', 'output', 'trimmed',
        'truncated', 'ip_address', 'user_agent', 'trace_id',
    ];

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
