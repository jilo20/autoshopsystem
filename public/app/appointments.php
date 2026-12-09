<?php
declare(strict_types=1);

const APPOINTMENT_SELECT = "SELECT a.*, v.customer_id, v.plate, v.vehicle_type, v.make, v.model,
    s.name AS service, c.name AS customer, m.name AS mechanic, b.name AS bay
    FROM appointments a JOIN vehicles v ON v.id = a.vehicle_id JOIN services s ON s.id = a.service_id
    JOIN users c ON c.id = v.customer_id LEFT JOIN users m ON m.id = a.mechanic_id
    LEFT JOIN service_bays b ON b.id = a.bay_id";

function appointmentAccess(array $user): array
{
    return match ($user['role']) {
        'customer' => ['v.customer_id = ?', [$user['id']]],
        'mechanic' => ["a.mechanic_id = ? AND a.booking_status = 'confirmed'", [$user['id']]],
        'owner' => ['1 = 1', []],
    };
}

function requestAppointment(ShopDatabase $db, array $user): void
{
    requireRole($user, 'customer');
    $service = row($db, 'SELECT id, duration_minutes FROM services WHERE id = ?', [requestId($_POST['service_id'] ?? null)]);
    if (!$service) {
        throw new DomainException('Choose a service from the list.');
    }
    $time = requestTime('requested_at')->format('Y-m-d H:i:s');
    $problem = requestText('reported_problem', 1000, true);
    $vehicle = [$user['id'], mb_strtoupper(requestText('plate', 20, true)), requestText('vehicle_type', 40, true),
        requestText('make', 50, true), requestText('model', 50, true)];
    $db->beginTransaction();
    try {
        $onDuplicate = $db->usesPostgres() ? 'ON CONFLICT (customer_id, plate) DO NOTHING' : 'ON DUPLICATE KEY UPDATE id = id';
        $db->execute("INSERT INTO vehicles (customer_id, plate, vehicle_type, make, model) VALUES (?, ?, ?, ?, ?) $onDuplicate", $vehicle);
        $vehicleId = row($db, 'SELECT id FROM vehicles WHERE customer_id = ? AND plate = ?', [$vehicle[0], $vehicle[1]])['id'];
        $db->execute('INSERT INTO appointments (vehicle_id, service_id, requested_at, duration_minutes, reported_problem)
            VALUES (?, ?, ?, ?, ?)', [$vehicleId, $service['id'], $time, $service['duration_minutes'], $problem]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function changeAppointment(ShopDatabase $db, array $user, int $id, string $action): void
{
    $db->beginTransaction();
    try {
        // Serialize changes that reserve or release shop time, then recheck the latest schedule.
        row($db, 'SELECT id FROM shop_settings WHERE id = 1 FOR UPDATE');
        $appointment = row($db, APPOINTMENT_SELECT . ' WHERE a.id = ?', [$id]);
        if (!$appointment) {
            throw new DomainException('Appointment not found.');
        }
        match ($action) {
            'appointment_decision' => decideAppointment($db, $user, $appointment),
            'proposal_response' => respondToProposal($db, $user, $appointment),
            'repair_update' => updateRepair($db, $user, $appointment),
        };
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function decideAppointment(ShopDatabase $db, array $user, array $appointment): void
{
    requireRole($user, 'owner');
    $decision = requestText('decision', 12, true);
    $id = (int) $appointment['id'];
    $note = requestText('owner_note', 500);
    if ($decision === 'cancel' && $appointment['booking_status'] === 'confirmed' && !$appointment['arrived_at']) {
        $db->execute("UPDATE appointments SET booking_status = 'cancelled', owner_note = ?, cancelled_at = NOW() WHERE id = ?", [$note, $id]);
        return;
    }
    if (!in_array($appointment['booking_status'], ['pending', 'proposed'], true)) {
        throw new DomainException('This appointment already has a decision.');
    }
    if ($decision === 'decline') {
        $db->execute("UPDATE appointments SET booking_status = 'declined', owner_note = ? WHERE id = ?", [$note, $id]);
        return;
    }
    if (!in_array($decision, ['confirm', 'propose'], true)) {
        throw new DomainException('Choose an appointment decision.');
    }
    $start = requestTime('scheduled_at');
    $duration = filter_var($_POST['duration_minutes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 15, 'max_range' => 1440]]);
    if ($duration === false) {
        throw new DomainException('Enter an estimated duration between 15 and 1,440 minutes.');
    }
    $mechanic = requestId($_POST['mechanic_id'] ?? null);
    $bay = requestId($_POST['bay_id'] ?? null);
    $schedule = shopSchedule($db);
    if (!in_array($mechanic, array_column($schedule['mechanics'], 'id')) || !in_array($bay, array_column($schedule['bays'], 'id'))) {
        throw new DomainException('Choose an active mechanic and a service bay.');
    }
    $availability = availabilityAt($schedule, $start, $duration, $id);
    $warnings = $availability['warnings'];
    if (!in_array($mechanic, $availability['mechanics']) || !in_array($bay, $availability['bays'])) {
        $warnings[] = 'The assigned mechanic or bay is already booked.';
    }
    if ($warnings) {
        throw new DomainException(implode(' ', $warnings) . ' Choose an available slot before scheduling.');
    }
    $confirmed = $decision === 'confirm';
    $db->execute('UPDATE appointments SET scheduled_at = ?, scheduled_end = ?, duration_minutes = ?, mechanic_id = ?, bay_id = ?,
        booking_status = ?, repair_status = ?, owner_note = ? WHERE id = ?', [
        $start->format('Y-m-d H:i:s'), $start->modify("+$duration minutes")->format('Y-m-d H:i:s'), $duration, $mechanic, $bay,
        $confirmed ? 'confirmed' : 'proposed', $confirmed ? 'confirmed' : null, $note, $id,
    ]);
    if ($confirmed) {
        recordRepairStage($db, $id, (int) $user['id'], 'confirmed');
    }
}

function respondToProposal(ShopDatabase $db, array $user, array $appointment): void
{
    requireRole($user, 'customer');
    if ((int) $appointment['customer_id'] !== (int) $user['id'] || $appointment['booking_status'] !== 'proposed') {
        throw new DomainException('This appointment has no proposal you can respond to.');
    }
    $id = (int) $appointment['id'];
    $decision = requestText('decision', 12, true);
    if ($decision === 'decline') {
        $db->execute("UPDATE appointments SET booking_status = 'cancelled', cancelled_at = NOW() WHERE id = ?", [$id]);
        return;
    }
    $start = new DateTimeImmutable($appointment['scheduled_at']);
    $availability = availabilityAt(shopSchedule($db), $start, (int) $appointment['duration_minutes'], $id);
    if ($decision !== 'confirm' || $start <= new DateTimeImmutable() || $availability['warnings']
        || !in_array($appointment['mechanic_id'], $availability['mechanics']) || !in_array($appointment['bay_id'], $availability['bays'])) {
        throw new DomainException('That slot is no longer available. Ask the shop for a new time.');
    }
    $db->execute("UPDATE appointments SET booking_status = 'confirmed', repair_status = 'confirmed' WHERE id = ?", [$id]);
    recordRepairStage($db, $id, (int) $user['id'], 'confirmed');
}

function updateRepair(ShopDatabase $db, array $user, array $appointment): void
{
    requireRole($user, 'mechanic');
    if ((int) $appointment['mechanic_id'] !== (int) $user['id'] || $appointment['booking_status'] !== 'confirmed' || $appointment['completed_at']) {
        throw new DomainException('You cannot update this repair.');
    }
    $current = $appointment['repair_status'];
    $stages = array_keys(REPAIR_STAGES);
    $next = $stages[array_search($current, $stages, true) + 1] ?? null;
    $stage = requestText('repair_status', 30, true);
    if ($stage !== $current && $stage !== $next) {
        throw new DomainException('Refresh the page and choose the next repair stage.');
    }
    $diagnosis = requestText('diagnosis', 2000);
    $recommendation = requestText('recommended_service', 500);
    $duration = (int) $appointment['duration_minutes'];
    if (array_search($stage, $stages, true) >= 3 && ($diagnosis === '' || $recommendation === '')) {
        throw new DomainException('Enter a diagnosis and recommended service before completing diagnosis.');
    }
    $now = new DateTimeImmutable();
    $nowValue = $now->format('Y-m-d H:i:s');
    $changed = $stage !== $current;
    $started = $appointment['repair_started_at'] ?? ($stage === 'repairing' ? $nowValue : null);
    $finish = null;
    if (array_search($stage, $stages, true) >= 3) {
        $finish = $stage === 'completed' ? $appointment['estimated_finish_at']
            : ($started ? new DateTimeImmutable($started) : $now)->modify("+$duration minutes")->format('Y-m-d H:i:s');
    }
    $db->execute('UPDATE appointments SET repair_status = ?, diagnosis = ?, recommended_service = ?,
        arrived_at = ?, inspection_started_at = ?, repair_started_at = ?, estimated_finish_at = ?, completed_at = ? WHERE id = ?', [
        $stage, $diagnosis, $recommendation,
        $appointment['arrived_at'] ?? ($stage === 'waiting_inspection' ? $nowValue : null),
        $appointment['inspection_started_at'] ?? ($stage === 'inspecting' ? $nowValue : null),
        $started, $finish, $stage === 'completed' ? $nowValue : null, $appointment['id'],
    ]);
    if ($changed) {
        recordRepairStage($db, (int) $appointment['id'], (int) $user['id'], $stage);
    }
}

function recordRepairStage(ShopDatabase $db, int $appointment, int $user, string $status): void
{
    $db->execute('INSERT INTO repair_history (appointment_id, changed_by, status) VALUES (?, ?, ?)', [$appointment, $user, $status]);
}
