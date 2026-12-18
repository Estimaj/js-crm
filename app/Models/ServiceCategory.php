<?php

namespace App\Models;

use App\Concerns\HasSelectable;
use App\Support\CategoryPalette;
use Database\Factories\ServiceCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A group of Services (Categoria de serviço). Its name is unique among active
 * categories. Archiving is a soft delete.
 */
class ServiceCategory extends Model
{
    /** @use HasFactory<ServiceCategoryFactory> */
    use HasFactory;

    use HasSelectable;
    use SoftDeletes;

    protected $fillable = ['name', 'background_colour', 'text_colour'];

    /**
     * A category is never saved without a colour: a new one takes the next colour of the palette, counting the colours
     * of archived categories as used. A colour set on purpose (a test, an import) is kept.
     */
    protected static function booted(): void
    {
        static::creating(function (ServiceCategory $category): void {
            if ($category->getAttribute('background_colour') !== null && $category->getAttribute('text_colour') !== null) {
                return;
            }

            $colour = CategoryPalette::next(
                self::query()->withTrashed()->pluck('background_colour')->all(),
            );

            $category->background_colour = $colour['background'];
            $category->text_colour = $colour['text'];
        });
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
