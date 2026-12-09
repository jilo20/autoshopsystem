<?php
declare(strict_types=1);

function shopSchedule(ShopDatabase $db, ?array $hours = null): array
{
    $occupiedUntil = $db->usesPostgres() ? "LOCALTIMESTAMP(0) + INTERVAL '15 minutes'" : 'DATE_ADD(NOW(), INTERVAL 15 MINUTE)';
    return [
        'hours' => $hours ?? row($db, 'SELECT * FROM shop_settings WHERE id = 1'),
        'mechanics' => rows($db, "SELECT id, name FROM users WHERE role = 'mechanic' AND active = TRUE ORDER BY name"),
        'bays' => rows($db, 'SELECT id, name FROM service_bays ORDER BY id'),
        'bookings' => rows($db, "SELECT id, mechanic_id, bay_id,
            LEAST(scheduled_at, COALESCE(inspection_started_at, scheduled_at)) AS starts_at,
            GREATEST(scheduled_end, COALESCE(estimated_finish_at, scheduled_end),
                CASE WHEN arrived_at IS NOT NULL THEN $occupiedUntil ELSE scheduled_end END) AS ends_at
            FROM appointments WHERE booking_status = 'confirmed' AND completed_at IS NULL
            AND (scheduled_end >= CURRENT_DATE OR arrived_at IS NOT NULL)"),
    ];
}

function availabilityAt(array $schedule, DateTimeImmutable $start, int $minutes, int $ignoreId = 0): array
{
    $end = $start->modify("+$minutes minutes");
    $day = $start->format('Y-m-d');
    $startsAt = $start->format('Y-m-d H:i:s');
    $endsAt = $end->format('Y-m-d H:i:s');
    $hours = $schedule['hours'];
    $warnings = [];
    if (!str_contains($hours['working_days'], $start->format('N'))) {
        $warnings[] = 'The shop is closed that day.';
    } elseif ($startsAt < "$day {$hours['opens_at']}" || $endsAt > "$day {$hours['closes_at']}") {
        $warnings[] = 'This job extends outside shop hours.';
    }

    $busyMechanics = $busyBays = [];
    foreach ($schedule['bookings'] as $booking) {
        if ((int) $booking['id'] !== $ignoreId && $booking['starts_at'] < $endsAt && $booking['ends_at'] > $startsAt) {
            $busyMechanics[] = $booking['mechanic_id'];
            $busyBays[] = $booking['bay_id'];
        }
    }
    $mechanics = array_values(array_diff(array_column($schedule['mechanics'], 'id'), $busyMechanics));
    $bays = array_values(array_diff(array_column($schedule['bays'], 'id'), $busyBays));
    if (!$mechanics || !$bays) {
        $warnings[] = 'A mechanic and a bay are not both free for this slot.';
    }
    return ['mechanics' => $mechanics, 'bays' => $bays, 'warnings' => $warnings];
}

function nextAvailableSlot(array $schedule, DateTimeImmutable $from, int $minutes): ?DateTimeImmutable
{
    if (!$schedule['mechanics'] || !$schedule['bays']) {
        return null;
    }
    $hours = $schedule['hours'];
    for ($day = 0; $day < 7; $day++) {
        $date = $from->modify("+$day days")->format('Y-m-d');
        $open = new DateTimeImmutable("$date {$hours['opens_at']}");
        if (!str_contains($hours['working_days'], $open->format('N'))) {
            continue;
        }
        $close = new DateTimeImmutable("$date {$hours['closes_at']}");
        for ($slot = max($open, $from); $slot->modify("+$minutes minutes") <= $close; $slot = $slot->modify('+15 minutes')) {
            if (!availabilityAt($schedule, $slot, $minutes)['warnings']) {
                return $slot;
            }
        }
    }
    return null;
}

function shopHoursLabel(array $hours): string
{
    $days = array_filter(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        fn ($label, $index) => str_contains($hours['working_days'], (string) ($index + 1)), ARRAY_FILTER_USE_BOTH);
    return implode(', ', $days) . ' · ' . date('g:i A', strtotime($hours['opens_at'])) . '–' . date('g:i A', strtotime($hours['closes_at']));
}
