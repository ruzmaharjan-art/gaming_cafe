<?php
/**
 * Date/time aware station availability helpers for the customer booking page.
 */

function customerBookingStartTimes(): array
{
    return [
        '9:00 AM', '10:00 AM', '11:00 AM', '12:00 PM', '1:00 PM', '2:00 PM',
        '3:00 PM', '4:00 PM', '5:00 PM', '6:00 PM', '7:00 PM', '8:00 PM', '9:00 PM'
    ];
}

/**
 * Choose the first real-time slot that can still be booked right now.
 */
function getDefaultBookingSlot(): array
{
    $now = new DateTime();
    $today = $now->format('Y-m-d');
    $nowMinutes = ((int)$now->format('G')) * 60 + (int)$now->format('i');

    foreach (customerBookingStartTimes() as $slot) {
        $slotObject = DateTime::createFromFormat('!g:i A', $slot);
        if (!$slotObject) {
            continue;
        }
        $slotMinutes = ((int)$slotObject->format('G')) * 60 + (int)$slotObject->format('i');
        if ($slotMinutes > $nowMinutes) {
            return ['date' => $today, 'start' => $slot];
        }
    }

    $tomorrow = (new DateTime('tomorrow'))->format('Y-m-d');
    return ['date' => $tomorrow, 'start' => customerBookingStartTimes()[0]];
}

function parseBookingTime(string $value): ?DateTime
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    $formats = [
        ['!g:i A', strtoupper($value)],
        ['!G:i', $value],
        ['!H:i', $value],
        ['!H:i:s', $value],
    ];

    foreach ($formats as [$format, $input]) {
        $parsed = DateTime::createFromFormat($format, $input);
        $errors = DateTime::getLastErrors();
        $hasErrors = is_array($errors)
            && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);
        if ($parsed !== false && !$hasErrors) {
            return $parsed;
        }
    }

    return null;
}

function normalizeSqlTime(?string $value): ?string
{
    if ($value === null) {
        return null;
    }
    $value = trim($value);
    if (preg_match('/^\d{1,2}:\d{2}$/', $value)) {
        $value .= ':00';
    }
    if (!preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
        $parts = explode(':', $value);
        if (count($parts) < 2) {
            return null;
        }
        $value = sprintf('%02d:%02d:%02d', (int)$parts[0], (int)$parts[1], (int)($parts[2] ?? 0));
    }
    return $value;
}

/**
 * Compute which stations are available for a given date, start time and duration.
 * - Maintenance stations are never available.
 * - Stations with an overlapping Pending/Confirmed booking are unavailable.
 * - Stations marked "busy" (in use right now) are unavailable only for today.
 * - Past dates or start times that already passed are unavailable.
 */
function getStationAvailability(mysqli $conn, string $date, string $startInput, int $duration): array
{
    $today = date('Y-m-d');
    $nowTime = date('H:i:s');

    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date) {
        return [
            'valid' => false,
            'error' => 'Choose a valid date.',
            'date' => $date,
            'start_time' => null,
            'end_time' => null,
            'slot_passed' => true,
            'stations' => [],
            'available_count' => 0,
            'total' => 0,
        ];
    }

    if ($duration < 1 || $duration > 12) {
        return [
            'valid' => false,
            'error' => 'Duration must be between 1 and 12 hours.',
            'date' => $date,
            'start_time' => null,
            'end_time' => null,
            'slot_passed' => true,
            'stations' => [],
            'available_count' => 0,
            'total' => 0,
        ];
    }

    $startObject = parseBookingTime($startInput);
    if (!$startObject) {
        return [
            'valid' => false,
            'error' => 'Choose a valid start time.',
            'date' => $date,
            'start_time' => null,
            'end_time' => null,
            'slot_passed' => true,
            'stations' => [],
            'available_count' => 0,
            'total' => 0,
        ];
    }

    $startTime = $startObject->format('H:i:s');
    $endObject = clone $startObject;
    $endObject->modify('+' . $duration . ' hours');
    $endTime = $endObject->format('H:i:s');

    $slotPassed = ($date < $today) || ($date === $today && $startTime <= $nowTime);
    $isToday = ($date === $today);

    // Find stations that already have an overlapping active booking for this date.
    $conflicts = [];
    if (!$slotPassed) {
        $bookingStmt = mysqli_prepare(
            $conn,
            "SELECT customer, station, start_time, end_time, status FROM bookings
             WHERE date = ? AND status IN ('Pending', 'Confirmed')
             ORDER BY FIELD(status, 'Confirmed', 'Pending'), start_time ASC"
        );
        if ($bookingStmt) {
            mysqli_stmt_bind_param($bookingStmt, 's', $date);
            mysqli_stmt_execute($bookingStmt);
            $bookingResult = mysqli_stmt_get_result($bookingStmt);
            while ($booking = mysqli_fetch_assoc($bookingResult)) {
                $bookedStart = normalizeSqlTime($booking['start_time']);
                $bookedEnd = normalizeSqlTime($booking['end_time']);
                if ($bookedStart !== null && $bookedEnd !== null && $bookedStart < $endTime && $bookedEnd > $startTime) {
                    if (!isset($conflicts[$booking['station']])) {
                        $conflicts[$booking['station']] = [
                            'customer' => $booking['customer'],
                            'start_time' => $bookedStart,
                            'end_time' => $bookedEnd,
                            'status' => $booking['status'],
                        ];
                    }
                }
            }
        }
    }

    $stations = [];
    $availableCount = 0;
    $stationsResult = mysqli_query($conn, 'SELECT id, name, type, status, user FROM stations ORDER BY id ASC');
    if ($stationsResult) {
        while ($station = mysqli_fetch_assoc($stationsResult)) {
            $reason = null;
            if ($slotPassed) {
                $reason = 'past';
            } elseif ($station['status'] === 'maint') {
                $reason = 'maintenance';
            } elseif (isset($conflicts[$station['name']])) {
                $reason = 'booked';
            } elseif ($isToday && $station['status'] === 'busy') {
                $reason = 'busy';
            }

            $available = $reason === null;
            if ($available) {
                $availableCount++;
            }

            $stations[] = [
                'id' => (int)$station['id'],
                'name' => $station['name'],
                'type' => $station['type'],
                'status' => $station['status'],
                'user' => $station['user'] ?? '-',
                'available' => $available,
                'reason' => $reason,
                'booking' => $conflicts[$station['name']] ?? null,
            ];
        }
    }

    return [
        'valid' => true,
        'error' => null,
        'date' => $date,
        'start_time' => $startTime,
        'end_time' => $endTime,
        'slot_passed' => $slotPassed,
        'stations' => $stations,
        'available_count' => $availableCount,
        'total' => count($stations),
    ];
}

/**
 * Format a SQL time (HH:MM:SS) for display, e.g. "5:00 PM".
 */
function formatSlotClock(?string $sqlTime): string
{
    if ($sqlTime === null || trim($sqlTime) === '') {
        return '';
    }
    $timestamp = strtotime($sqlTime);
    return $timestamp !== false ? date('g:i A', $timestamp) : $sqlTime;
}

/**
 * Live station snapshot for the admin panel.
 *
 * A station is unavailable in admin whenever a customer could find it
 * unavailable in the seat picker for any upcoming slot:
 *   - maintenance stations are always unavailable;
 *   - "busy" (in use) stations are unavailable;
 *   - stations held by an ongoing or upcoming Pending/Confirmed booking
 *     are unavailable.
 * Only stations with none of those holds are reported as available.
 */
function getLiveStationAvailability(mysqli $conn): array
{
    $today = date('Y-m-d');
    $nowTime = date('H:i:s');

    // Collect the nearest active (ongoing or upcoming) booking for each station.
    $bookingsByStation = [];
    $bookingStmt = mysqli_prepare(
        $conn,
        "SELECT customer, station, date, start_time, end_time, status FROM bookings
         WHERE status IN ('Pending', 'Confirmed') AND (date > ? OR (date = ? AND end_time > ?))
         ORDER BY date ASC, start_time ASC"
    );
    if ($bookingStmt) {
        mysqli_stmt_bind_param($bookingStmt, 'sss', $today, $today, $nowTime);
        mysqli_stmt_execute($bookingStmt);
        $bookingResult = mysqli_stmt_get_result($bookingStmt);
        while ($booking = mysqli_fetch_assoc($bookingResult)) {
            $startSql = normalizeSqlTime($booking['start_time']);
            $endSql = normalizeSqlTime($booking['end_time']);
            if ($startSql === null || $endSql === null) {
                continue;
            }
            if (!isset($bookingsByStation[$booking['station']])) {
                $bookingsByStation[$booking['station']] = [
                    'customer' => $booking['customer'],
                    'date' => $booking['date'],
                    'start_time' => $startSql,
                    'end_time' => $endSql,
                    'status' => $booking['status'],
                ];
            }
        }
    }

    $stations = [];
    $availableCount = 0;
    $stationsResult = mysqli_query($conn, 'SELECT id, name, type, status, user FROM stations ORDER BY id ASC');
    if ($stationsResult) {
        while ($station = mysqli_fetch_assoc($stationsResult)) {
            $rawStatus = $station['status'] ?? 'free';
            $booking = $bookingsByStation[$station['name']] ?? null;
            $available = false;

            if ($rawStatus === 'maint') {
                $state = 'maintenance';
                $label = 'Maintenance';
                $detail = 'Under maintenance';
            } elseif ($rawStatus === 'busy') {
                $state = 'busy';
                $label = 'In Use';
                $user = trim((string)($station['user'] ?? '-'));
                $detail = ($user !== '' && $user !== '-') ? $user : 'Currently in use';
            } elseif ($booking !== null) {
                $state = 'booked';
                $label = 'Booked';
                $dateLabel = $booking['date'] === $today
                    ? 'Today'
                    : date('D, M j', strtotime($booking['date']));
                $range = trim(formatSlotClock($booking['start_time']) . ' – ' . formatSlotClock($booking['end_time']));
                $detail = $booking['customer'] . ' · ' . $dateLabel . ($range !== '' ? ' · ' . $range : '') . ' (' . $booking['status'] . ')';
            } else {
                $available = true;
                $state = 'available';
                $label = 'Available';
                $detail = 'Open for booking';
            }

            if ($available) {
                $availableCount++;
            }

            $stations[] = [
                'id' => (int)$station['id'],
                'name' => $station['name'],
                'type' => $station['type'],
                'status' => $rawStatus,
                'raw_status' => $rawStatus,
                'user' => $station['user'] ?? '-',
                'available' => $available,
                'reason' => $available ? null : ($state === 'maintenance' ? 'maintenance' : ($state === 'busy' ? 'busy' : 'booked')),
                'booking' => $booking,
                'live_state' => $state,
                'live_label' => $label,
                'live_detail' => $detail,
            ];
        }
    }

    return [
        'valid' => true,
        'error' => null,
        'stations' => $stations,
        'available_count' => $availableCount,
        'total' => count($stations),
        'slot' => null,
    ];
}
