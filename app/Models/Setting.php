<?php

namespace App\Models;

use App\Enums\Weekday;
use Illuminate\Database\Eloquent\Model;

/**
 * Salon-wide configuration. The app keeps exactly one row.
 *
 * Holds the Hourly rate and the Client hours: opening_time, lunch_start,
 * lunch_end and closing_time as "HH:MM", and an open_<weekday> flag per day.
 */
class Setting extends Model
{
    protected $fillable = [
        'hourly_rate',
        'opening_time',
        'lunch_start',
        'lunch_end',
        'closing_time',
        'open_monday',
        'open_tuesday',
        'open_wednesday',
        'open_thursday',
        'open_friday',
        'open_saturday',
        'open_sunday',
    ];

    /** The first-run Client hours, the same as the migration's column defaults. */
    protected $attributes = [
        'opening_time' => '09:00',
        'lunch_start' => '12:00',
        'lunch_end' => '13:00',
        'closing_time' => '19:00',
        'open_monday' => true,
        'open_tuesday' => true,
        'open_wednesday' => false,
        'open_thursday' => true,
        'open_friday' => true,
        'open_saturday' => true,
        'open_sunday' => false,
    ];

    protected function casts(): array
    {
        return [
            'hourly_rate' => 'integer',
            'open_monday' => 'boolean',
            'open_tuesday' => 'boolean',
            'open_wednesday' => 'boolean',
            'open_thursday' => 'boolean',
            'open_friday' => 'boolean',
            'open_saturday' => 'boolean',
            'open_sunday' => 'boolean',
        ];
    }

    /**
     * The single settings row, created on first use if it is missing.
     */
    public static function current(): self
    {
        return self::query()->firstOrCreate([], ['hourly_rate' => 0]);
    }

    /**
     * The ISO day numbers (Monday 1 to Sunday 7) the salon operates on, in order.
     *
     * @return list<int>
     */
    public function operatingDays(): array
    {
        $days = [];

        foreach (Weekday::cases() as $day) {
            if ($this->getAttribute(self::flag($day))) {
                $days[] = $day->value;
            }
        }

        return $days;
    }

    /** The column that says whether the salon operates on a weekday. */
    public static function flag(Weekday $day): string
    {
        return 'open_'.strtolower($day->name);
    }
}
