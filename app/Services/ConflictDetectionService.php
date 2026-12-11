<?php

namespace App\Services;

use App\Models\Booking;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class ConflictDetectionService
{
    /**
     * Normalize facility names for conflict matching, mirroring frontend BookingModel.normalizeFacilityForConflict.
     */
    public function normalizeFacility(?string $name): string
    {
        $clean = mb_strtolower(trim((string) $name));
        $clean = preg_replace('/\s*\/\s*/', '/', $clean) ?? '';
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';

        if ($clean === '') {
            return '';
        }

        if (in_array($clean, ['conference room', 'smdc conference room', 'sdmc conference room'], true)) {
            return 'sdmc conference room';
        }

        if (preg_match('/^class\s*rooms?\z/i', $clean) === 1) {
            return 'classroom';
        }

        return $clean;
    }

    /**
     * Find all non-archived bookings matching the given statuses that overlap the target schedule
     * on the same facility, exact classroom, shared vehicle, or assigned driver.
     *
     * @param  array<string, mixed>  $target
     * @param  list<string>  $statuses
     * @return list<array{booking: Booking, reasons: list<string>}>
     */
    public function findConflicts(
        array $target,
        ?int $excludeBookingId = null,
        array $statuses = ['Approved'],
        bool $lockForUpdate = false
    ): array {
        if ($statuses === []) {
            return [];
        }

        $tStartDate = $this->extractDateString($target['startDate'] ?? $target['start_date'] ?? $target['date'] ?? null);
        $tEndDate = $this->extractDateString($target['endDate'] ?? $target['end_date'] ?? null) ?: $tStartDate;
        $tStartTime = $this->normalizeTimeString($target['startTime'] ?? $target['start_time'] ?? null);
        $tEndTime = $this->normalizeTimeString($target['endTime'] ?? $target['end_time'] ?? null);

        $tStartTs = $this->toTimestamp($tStartDate, $tStartTime);
        $tEndTs = $this->toTimestamp($tEndDate, $tEndTime);

        if ($tStartTs === null || $tEndTs === null || $tEndTs <= $tStartTs) {
            return [];
        }

        $effectiveExcludeId = $excludeBookingId;
        if ($effectiveExcludeId === null && isset($target['id']) && is_numeric($target['id'])) {
            $effectiveExcludeId = (int) $target['id'];
        }

        $tRawFacility = trim((string) ($target['facility'] ?? $target['facility_name'] ?? ''));
        $tNormFacility = $this->normalizeFacility($tRawFacility);
        $tHasFacility = $tNormFacility !== '' && $tNormFacility !== 'vehicle';
        $tIsClassroom = $tHasFacility && $tNormFacility === 'classroom';
        $tNormRoom = mb_strtolower(trim((string) ($target['classroom'] ?? $target['classroom_name'] ?? '')));

        $tVehicles = $this->extractVehicleList($target['vehicle'] ?? $target['vehicles'] ?? []);
        $tVehiclesLower = array_map(fn (string $v): string => mb_strtolower($v), $tVehicles);

        $tDriverId = trim((string) ($target['assignedDriverId'] ?? $target['assigned_driver_id'] ?? ''));
        $tDriverName = trim((string) ($target['assignedDriverName'] ?? $target['assigned_driver_name'] ?? ''));
        $tDriverNameLower = mb_strtolower($tDriverName);

        $query = Booking::query()
            ->with(['vehicles', 'equipments'])
            ->where('archived', false)
            ->whereIn('status', $statuses)
            ->whereDate('start_date', '<=', $tEndDate)
            ->whereDate('end_date', '>=', $tStartDate);

        if ($effectiveExcludeId !== null) {
            $query->where('id', '!=', $effectiveExcludeId);
        }

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $candidates = $query->get();
        $conflicts = [];

        foreach ($candidates as $other) {
            $oStartDate = $this->extractDateString($other->start_date);
            $oEndDate = $this->extractDateString($other->end_date) ?: $oStartDate;
            $oStartTime = $this->normalizeTimeString($other->start_time);
            $oEndTime = $this->normalizeTimeString($other->end_time);

            $oStartTs = $this->toTimestamp($oStartDate, $oStartTime);
            $oEndTs = $this->toTimestamp($oEndDate, $oEndTime);

            if ($oStartTs === null || $oEndTs === null || $oEndTs <= $oStartTs) {
                continue;
            }

            // Strict half-open interval overlap (back-to-back bookings do not conflict)
            if (! ($tStartTs < $oEndTs && $tEndTs > $oStartTs)) {
                continue;
            }

            $reasons = [];

            // 1. Facility / exact Classroom check
            $oRawFacility = trim((string) ($other->facility_name ?? ''));
            $oNormFacility = $this->normalizeFacility($oRawFacility);
            if ($tHasFacility && $oNormFacility !== '' && $oNormFacility !== 'vehicle' && $tNormFacility === $oNormFacility) {
                if ($tIsClassroom) {
                    $oNormRoom = mb_strtolower(trim((string) ($other->classroom_name ?? '')));
                    if ($tNormRoom !== '' && $oNormRoom !== '' && $tNormRoom === $oNormRoom) {
                        $roomLabel = $other->classroom_name ?: ($target['classroom'] ?? $target['classroom_name'] ?? '');
                        $reasons[] = 'Same Classroom: ' . $roomLabel;
                    }
                } else {
                    $facLabel = $oRawFacility !== '' ? $oRawFacility : $tRawFacility;
                    $reasons[] = 'Same Facility: ' . $facLabel;
                }
            }

            // 2. Vehicle overlap check
            if ($tVehiclesLower !== []) {
                $oVehicles = $other->vehicles
                    ->pluck('vehicle_name')
                    ->map(fn ($v): string => trim((string) $v))
                    ->filter(fn (string $v): bool => $v !== '')
                    ->values()
                    ->all();

                $sharedVehicles = array_values(array_filter(
                    $oVehicles,
                    fn (string $v): bool => in_array(mb_strtolower($v), $tVehiclesLower, true)
                ));

                if ($sharedVehicles !== []) {
                    $reasons[] = 'Same Vehicle: ' . implode(', ', $sharedVehicles);
                }
            }

            // 3. Assigned Driver overlap check
            $oDriverId = $other->assigned_driver_id !== null ? (string) $other->assigned_driver_id : '';
            $oDriverName = trim((string) ($other->assigned_driver_name ?? ''));
            $driverIdMatch = $tDriverId !== '' && $oDriverId !== '' && $tDriverId === $oDriverId;
            $driverNameMatch = $tDriverNameLower !== '' && $oDriverName !== '' && $tDriverNameLower === mb_strtolower($oDriverName);

            if ($driverIdMatch || $driverNameMatch) {
                $reasons[] = 'Same Driver: ' . ($oDriverName !== '' ? $oDriverName : $tDriverName);
            }

            if ($reasons !== []) {
                $conflicts[] = [
                    'booking' => $other,
                    'reasons' => $reasons,
                    'startTs' => $oStartTs,
                ];
            }
        }

        usort($conflicts, function (array $a, array $b): int {
            if ($a['startTs'] !== $b['startTs']) {
                return $a['startTs'] <=> $b['startTs'];
            }

            return $a['booking']->id <=> $b['booking']->id;
        });

        return array_map(
            fn (array $item): array => [
                'booking' => $item['booking'],
                'reasons' => $item['reasons'],
            ],
            $conflicts
        );
    }

    private function extractDateString(mixed $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        if (! is_string($value)) {
            return '';
        }

        $trimmed = trim($value);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        return '';
    }

    private function normalizeTimeString(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $trimmed = trim($value);
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?\z/', $trimmed, $matches) === 1) {
            return str_pad($matches[1], 2, '0', STR_PAD_LEFT) . ':' . $matches[2];
        }

        return '';
    }

    private function toTimestamp(string $date, string $time): ?int
    {
        if ($date === '' || $time === '') {
            return null;
        }

        try {
            $dt = Carbon::createFromFormat('!Y-m-d H:i', "{$date} {$time}", 'Asia/Manila');
        } catch (\Throwable) {
            return null;
        }

        if (! $dt instanceof CarbonInterface || $dt->format('Y-m-d H:i') !== "{$date} {$time}") {
            return null;
        }

        return $dt->getTimestamp();
    }

    /**
     * @return list<string>
     */
    private function extractVehicleList(mixed $value): array
    {
        if (is_string($value)) {
            return array_values(array_filter(
                array_map('trim', explode(',', $value)),
                fn (string $v): bool => $v !== ''
            ));
        }

        if (! is_array($value)) {
            return [];
        }

        $vehicles = [];
        foreach ($value as $item) {
            if (is_string($item)) {
                $clean = trim($item);
                if ($clean !== '') {
                    $vehicles[] = $clean;
                }
            } elseif (is_array($item) && isset($item['vehicle_name']) && is_string($item['vehicle_name'])) {
                $clean = trim($item['vehicle_name']);
                if ($clean !== '') {
                    $vehicles[] = $clean;
                }
            }
        }

        return $vehicles;
    }
}
