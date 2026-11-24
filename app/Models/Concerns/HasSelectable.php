<?php

namespace App\Models\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * For soft-deleted records Staff can pick from in a form: the ones not
 * archived, plus the ones the record being edited already uses.
 *
 * @mixin Model
 */
trait HasSelectable
{
    /**
     * @param  Builder<static>  $query
     * @param  int|list<int|null>|null  $kept  Archived ids that stay selectable
     */
    public function scopeSelectable(Builder $query, int|array|null $kept = null): void
    {
        $query->withTrashed()->where(self::keepSelectable($kept));
    }

    /**
     * The same rule for validation: the id exists and is selectable.
     *
     * @param  int|list<int|null>|null  $kept  Archived ids that stay valid
     */
    public static function selectableExists(int|array|null $kept = null): Exists
    {
        return Rule::exists((new self)->getTable(), 'id')->where(self::keepSelectable($kept));
    }

    /**
     * @param  int|list<int|null>|null  $kept
     */
    private static function keepSelectable(int|array|null $kept): Closure
    {
        $ids = array_values(array_filter(Arr::wrap($kept), fn ($id) => $id !== null));

        return fn ($query) => $query->whereNull('deleted_at')->orWhereIn('id', $ids);
    }
}
