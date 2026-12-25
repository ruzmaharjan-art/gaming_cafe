<?php
/**
 * Session billing helpers shared by the admin sessions API.
 *
 * Session cost is ALWAYS derived from duration on the server:
 *   cost = (duration in minutes / 60) * SESSION_HOURLY_RATE
 * The admin form shows the same calculation live, but never trusts a posted cost.
 */
if (!defined('SESSION_HOURLY_RATE')) {
    define('SESSION_HOURLY_RATE', 10.0); // Rs per hour
}
if (!defined('SESSION_MAX_MINUTES')) {
    define('SESSION_MAX_MINUTES', 24 * 60); // 24 hours
}

/** Add sessions.date to older databases automatically. */
function ensureSessionSchema($conn) {
    static $checked = false;
    if ($checked) return;
    $column = mysqli_query($conn, "SHOW COLUMNS FROM sessions LIKE 'date'");
    if ($column && mysqli_num_rows($column) === 0) {
        @mysqli_query($conn, "ALTER TABLE sessions ADD COLUMN date DATE NULL AFTER station");
        @mysqli_query($conn, "UPDATE sessions SET date = CURDATE() WHERE date IS NULL");
        @mysqli_query($conn, "ALTER TABLE sessions MODIFY date DATE NOT NULL");
    }
    $checked = true;
}

/**
 * Convert a duration ("2 Hours", "1h 42m", "90 min", "2 Hours 30 Minutes") to minutes.
 * Bare numbers are rejected because they are ambiguous (hours or minutes?).
 */
function sessionDurationMinutes($value) {
    $raw = strtolower(trim((string)$value));
    if ($raw === '') return 0.0;

    // Compact form such as "1h 42m", "2h17m", "2 Hours 30 Minutes".
    if (preg_match('/^(\d+(?:\.\d+)?)\s*h(?:ours?|rs?)?(?:\s*(\d+(?:\.\d+)?)\s*m(?:in(?:utes?|s)?)?)?$/i', $raw, $match)) {
        $hours = (float)$match[1];
        $mins = isset($match[2]) && $match[2] !== '' ? (float)$match[2] : 0.0;
        return $hours * 60.0 + $mins;
    }

    $minutes = 0.0;
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:hours?|hrs?|h)\b/i', $raw, $hours)) {
        $minutes += ((float)$hours[1]) * 60.0;
    }
    if (preg_match('/(\d+(?:\.\d+)?)\s*(?:minutes?|mins?|m)\b/i', $raw, $mins)) {
        $minutes += (float)$mins[1];
    }
    return $minutes;
}

/** Canonical duration label shown in the admin table, e.g. "1 Hour 42 Minutes". */
function formatSessionDuration($minutes) {
    $minutes = max(0, (int)round((float)$minutes));
    $hours = intdiv($minutes, 60);
    $mins = $minutes % 60;
    if ($hours > 0 && $mins > 0) {
        return $hours . ' Hour' . ($hours === 1 ? '' : 's') . ' ' . $mins . ' Minute' . ($mins === 1 ? '' : 's');
    }
    if ($hours > 0) {
        return $hours . ' Hour' . ($hours === 1 ? '' : 's');
    }
    return $mins . ' Minute' . ($mins === 1 ? '' : 's');
}

/** Automatic session cost for a whole number of minutes. */
function sessionCostForMinutes($minutes) {
    if (!($minutes > 0)) return 0.0;
    return round(((float)$minutes / 60.0) * SESSION_HOURLY_RATE, 2);
}

/** Automatic session cost for a duration string. */
function sessionCostForDuration($duration) {
    return sessionCostForMinutes(sessionDurationMinutes($duration));
}

/**
 * Normalise "13:05", "1:05 PM", "1 PM" etc. to HH:MM for
 * <input type="time"> and storage. Returns '' for invalid values.
 */
function normalizeSessionTime($value) {
    $raw = trim((string)$value);
    if (!preg_match('/^(\d{1,2})(?::(\d{2}))?(?::(\d{2}))?\s*(am|pm)?$/i', $raw, $match)) {
        return '';
    }
    $hours = (int)$match[1];
    $mins = isset($match[2]) && $match[2] !== '' ? (int)$match[2] : 0;
    $period = strtolower(isset($match[4]) ? $match[4] : '');
    if ($period !== '') {
        if ($hours < 1 || $hours > 12) return '';
        if ($period === 'pm' && $hours < 12) $hours += 12;
        if ($period === 'am' && $hours === 12) $hours = 0;
    }
    if ($hours > 23 || $mins > 59) return '';
    return sprintf('%02d:%02d', $hours, $mins);
}
