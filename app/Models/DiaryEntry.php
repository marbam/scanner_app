<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * One "what did you do?" note for a day, tagged with an area of life. A day
 * can have any number, added as they happen or written up in the evening.
 *
 * @property CarbonInterface $date
 * @property string $area
 * @property string $body
 */
class DiaryEntry extends Model
{
    public const WORK = 'work';

    public const FAMILY = 'family';

    public const OTHER = 'other';

    /** Area keys and their labels, in display order. */
    public const AREAS = [
        self::WORK => 'Work',
        self::FAMILY => 'Family',
        self::OTHER => 'Other',
    ];

    /** Flux badge colour for each area. */
    public const AREA_COLOURS = [
        self::WORK => 'sky',
        self::FAMILY => 'rose',
        self::OTHER => 'zinc',
    ];

    public const MAX_LENGTH = 2000;

    protected $fillable = [
        'date',
        'area',
        'body',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function areaLabel(): string
    {
        return __(self::AREAS[$this->area] ?? ucfirst($this->area));
    }

    public function areaColour(): string
    {
        return self::AREA_COLOURS[$this->area] ?? 'zinc';
    }
}
