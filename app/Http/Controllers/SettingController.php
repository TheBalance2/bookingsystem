<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SettingController extends Controller
{
    private const ALLOWED_KEYS = ['bookingId', 'signatories', 'system'];

    private const DEFAULT_FIC_CONTACT_EMAIL = 'rgantalao@sic.edu.ph';

    /**
     * Return a public configuration setting merged with safe defaults.
     */
    public function show(string $key): JsonResponse
    {
        if (! in_array($key, self::ALLOWED_KEYS, true)) {
            abort(404);
        }

        $defaults = $this->defaultsFor($key);
        $stored = Setting::getValue($key, []);
        $setting = array_merge($defaults, $stored);

        if ($key === 'bookingId') {
            $setting['prefix'] = (string) ($setting['prefix'] ?? 'SIC');
            $setting['year'] = (string) ($setting['year'] ?? date('Y'));
            $setting['nextSequence'] = max(1, (int) ($setting['nextSequence'] ?? 1));
        } elseif ($key === 'system') {
            $setting = Setting::normalizeBookingPolicy($stored);
        } elseif ($key === 'signatories') {
            $email = trim((string) ($setting['ficContactEmail'] ?? ''));
            $setting['ficContactEmail'] = $email !== '' ? $email : self::DEFAULT_FIC_CONTACT_EMAIL;
        }

        return response()->json([
            'setting' => $setting,
        ]);
    }

    /**
     * Update PDF signatories & FIC contact email (active staff: Admin or Facility-In-Charge).
     */
    public function updateSignatories(Request $request): JsonResponse
    {
        $raw = $this->extractAliasedInputs($request, [
            'facilitiesInCharge' => ['facilitiesInCharge'],
            'comptroller' => ['comptroller'],
            'generalAdminCoordinator' => ['generalAdminCoordinator'],
            'vpAdminFinance' => ['vpAdminFinance'],
            'ficContactEmail' => ['ficContactEmail'],
        ]);

        foreach (['facilitiesInCharge', 'comptroller', 'generalAdminCoordinator', 'vpAdminFinance'] as $field) {
            if (array_key_exists($field, $raw)) {
                $raw[$field] = $this->trimIfString($raw[$field]);
            }
        }

        if (array_key_exists('ficContactEmail', $raw)) {
            if ($raw['ficContactEmail'] === null || (is_string($raw['ficContactEmail']) && trim($raw['ficContactEmail']) === '')) {
                $raw['ficContactEmail'] = null;
            } else {
                $raw['ficContactEmail'] = $this->trimIfString($raw['ficContactEmail']);
            }
        }

        $validated = Validator::make($raw, [
            'facilitiesInCharge' => ['sometimes', 'nullable', 'string', 'max:200'],
            'comptroller' => ['sometimes', 'nullable', 'string', 'max:200'],
            'generalAdminCoordinator' => ['sometimes', 'nullable', 'string', 'max:200'],
            'vpAdminFinance' => ['sometimes', 'nullable', 'string', 'max:200'],
            'ficContactEmail' => ['sometimes', 'nullable', 'string', 'email', 'max:191'],
        ])->validate();

        $current = array_merge($this->defaultsFor('signatories'), Setting::getValue('signatories', []));

        foreach (['facilitiesInCharge', 'comptroller', 'generalAdminCoordinator', 'vpAdminFinance'] as $field) {
            if (array_key_exists($field, $validated)) {
                $current[$field] = $validated[$field] ?? '';
            }
        }

        if (array_key_exists('ficContactEmail', $validated)) {
            $email = $validated['ficContactEmail'] ?? '';
            $current['ficContactEmail'] = $email !== '' ? $email : self::DEFAULT_FIC_CONTACT_EMAIL;
        }

        Setting::putValue('signatories', $current, $request->user()?->id);

        return response()->json([
            'setting' => $current,
        ]);
    }

    /**
     * Update sequential Booking ID prefix, year segment, and nextSequence (True Admin only).
     */
    public function updateBookingId(Request $request): JsonResponse
    {
        $raw = $this->extractAliasedInputs($request, [
            'prefix' => ['prefix'],
            'year' => ['year'],
            'nextSequence' => ['nextSequence'],
        ]);

        if (array_key_exists('prefix', $raw) && is_string($raw['prefix'])) {
            $raw['prefix'] = strtoupper(trim($raw['prefix']));
        }

        if (array_key_exists('year', $raw)) {
            if (is_string($raw['year'])) {
                $raw['year'] = strtoupper(trim($raw['year']));
            } elseif (is_int($raw['year'])) {
                $raw['year'] = (string) $raw['year'];
            }
        }

        if (array_key_exists('nextSequence', $raw)) {
            $raw['nextSequence'] = $this->rejectBooleanForInteger($raw['nextSequence']);
        }

        $validated = Validator::make($raw, [
            'prefix' => ['sometimes', 'required', 'string', 'max:20', 'regex:/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/'],
            'year' => ['sometimes', 'required', 'string', 'max:20', 'regex:/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/'],
            'nextSequence' => ['sometimes', 'required', 'integer', 'min:1'],
        ])->validate();

        $current = array_merge($this->defaultsFor('bookingId'), Setting::getValue('bookingId', []));

        if (array_key_exists('prefix', $validated)) {
            $current['prefix'] = $validated['prefix'];
        }
        if (array_key_exists('year', $validated)) {
            $current['year'] = $validated['year'];
        }
        if (array_key_exists('nextSequence', $validated)) {
            $current['nextSequence'] = (int) $validated['nextSequence'];
        }

        Setting::putValue('bookingId', $current, $request->user()?->id);

        return response()->json([
            'setting' => $current,
        ]);
    }

    /**
     * Update booking policy controls (True Admin only).
     */
    public function updateSystem(Request $request): JsonResponse
    {
        $all = $request->all();
        $allowedFields = ['enforceWorkingHours', 'enforceAdvanceNotice', 'allowBackdateBooking'];
        $raw = [];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $all)) {
                $raw[$field] = $all[$field];
            }
        }

        if ($raw === []) {
            throw ValidationException::withMessages([
                'policy' => ['At least one booking policy setting is required.'],
            ]);
        }

        $validated = Validator::make($raw, [
            'enforceWorkingHours' => ['sometimes', 'required', 'boolean'],
            'enforceAdvanceNotice' => ['sometimes', 'required', 'boolean'],
            'allowBackdateBooking' => ['sometimes', 'required', 'boolean'],
        ])->validate();

        $updated = DB::transaction(function () use ($allowedFields, $validated, $request): array {
            $row = Setting::query()->where('key', 'system')->lockForUpdate()->first();
            $stored = ($row && is_array($row->value)) ? $row->value : [];
            $current = Setting::normalizeBookingPolicy($stored);

            foreach ($allowedFields as $field) {
                if (array_key_exists($field, $validated)) {
                    $current[$field] = (bool) $validated[$field];
                }
            }

            Setting::putValue('system', $current, $request->user()?->id);

            return $current;
        });

        return response()->json([
            'setting' => $updated,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultsFor(string $key): array
    {
        return match ($key) {
            'bookingId' => [
                'prefix' => 'SIC',
                'year' => date('Y'),
                'nextSequence' => 1,
            ],
            'signatories' => [
                'facilitiesInCharge' => '',
                'comptroller' => '',
                'generalAdminCoordinator' => '',
                'vpAdminFinance' => '',
                'ficContactEmail' => self::DEFAULT_FIC_CONTACT_EMAIL,
            ],
            'system' => Setting::DEFAULT_BOOKING_POLICY,
            default => [],
        };
    }
}
