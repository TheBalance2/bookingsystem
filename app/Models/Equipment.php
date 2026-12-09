<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Equipment extends Model
{
    protected $table = 'equipments';

    protected $fillable = [
        'name',
        'visibility',
        'max_qty',
        'status',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'max_qty' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function bookingEquipments(): HasMany
    {
        return $this->hasMany(BookingEquipment::class);
    }
}
