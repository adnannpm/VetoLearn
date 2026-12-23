<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $kind
 * @property int $target_id
 * @property string $title
 * @property Carbon $event_at
 * @property Carbon|null $read_at
 */
class StudentNotification extends Model
{
    public $timestamps = false;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['event_at' => 'datetime', 'read_at' => 'datetime'];
    }
}
