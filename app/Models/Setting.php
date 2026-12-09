<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'key',
        'value',
        'updated_by_user_id',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
            'updated_at' => 'datetime',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public static function getValue(string $key, array $default = []): array
    {
        $setting = static::find($key);

        if (! $setting || ! is_array($setting->value)) {
            return $default;
        }

        return $setting->value;
    }

    public static function putValue(string $key, array $value, ?int $userId = null): self
    {
        return static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'updated_by_user_id' => $userId,
                'updated_at' => now(),
            ]
        );
    }
}
