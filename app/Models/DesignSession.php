<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DesignSession extends Model
{
    use HasUuids;

    protected $fillable = [
        'room_code',
        'city',
        'center_lat',
        'center_lng',
    ];

    protected function casts(): array
    {
        return [
            'center_lat' => 'float',
            'center_lng' => 'float',
        ];
    }

    public function solarProjects(): HasMany
    {
        return $this->hasMany(SolarProject::class, 'session_id');
    }
}
