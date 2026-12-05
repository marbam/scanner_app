<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A highlight of a day: a short free-text note of something good. A day can
 * have several, added from Your Day or the Add highlight page.
 *
 * @property CarbonInterface $date
 * @property string $body
 */
class DayHighlight extends Model
{
    public const MAX_LENGTH = 2000;

    protected $fillable = [
        'date',
        'body',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
