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

    public const DEFAULT_BOOKING_POLICY = [
        'enforceWorkingHours' => true,
        'enforceAdvanceNotice' => true,
        'allowBackdateBooking' => false,
    ];

    public static function normalizeBookingPolicy(array $stored): array
    {
        $hasNewKeys = array_key_exists('enforceWorkingHours', $stored)
            || array_key_exists('enforceAdvanceNotice', $stored)
            || array_key_exists('allowBackdateBooking', $stored);

        if (! $hasNewKeys && array_key_exists('testingMode', $stored)) {
            $legacyTestingMode = (bool) $stored['testingMode'];

            return [
                'enforceWorkingHours' => ! $legacyTestingMode,
                'enforceAdvanceNotice' => ! $legacyTestingMode,
                'allowBackdateBooking' => $legacyTestingMode,
            ];
        }

        return [
            'enforceWorkingHours' => array_key_exists('enforceWorkingHours', $stored)
                ? (bool) $stored['enforceWorkingHours']
                : self::DEFAULT_BOOKING_POLICY['enforceWorkingHours'],
            'enforceAdvanceNotice' => array_key_exists('enforceAdvanceNotice', $stored)
                ? (bool) $stored['enforceAdvanceNotice']
                : self::DEFAULT_BOOKING_POLICY['enforceAdvanceNotice'],
            'allowBackdateBooking' => array_key_exists('allowBackdateBooking', $stored)
                ? (bool) $stored['allowBackdateBooking']
                : self::DEFAULT_BOOKING_POLICY['allowBackdateBooking'],
        ];
    }

    public static function getBookingPolicy(): array
    {
        return static::normalizeBookingPolicy(static::getValue('system', []));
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
