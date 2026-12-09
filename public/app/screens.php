<?php
declare(strict_types=1);

function actionFields(string $action, string $page = '', int $jobId = 0): string
{
    return csrfField() . '<input type="hidden" name="action" value="' . escape($action) . '">'
        . '<input type="hidden" name="return_page" value="' . escape($page) . '">'
        . ($jobId ? '<input type="hidden" name="job_id" value="' . $jobId . '">' : '');
}

function showFlash(?array $flash): void
{
    if ($flash): ?>
        <p class="notice <?= $flash['error'] ? 'notice-error' : 'notice-success' ?>" role="<?= $flash['error'] ? 'alert' : 'status' ?>"><?= escape($flash['message']) ?></p>
    <?php endif;
}

function appBrand(string $classes = ''): void
{ ?>
    <a class="brand <?= escape($classes) ?>" href="index.php">
        <span class="brand-mark"><img src="assets/repair-tool-logo.png" alt="" width="28" height="28"></span>
        <span>Auto Repair Shop</span>
    </a>
<?php }

function listSearchForm(string $page, array $criteria, string $placeholder, array $filters): void
{ ?>
    <form class="form-stack list-search" role="search" action="index.php" method="get">
        <input type="hidden" name="page" value="<?= escape($page) ?>">
        <label class="list-search-term">Search<input type="search" name="q" maxlength="100" value="<?= escape($criteria['q']) ?>" placeholder="<?= escape($placeholder) ?>"></label>
        <?php foreach ($filters as $field => [$label, $any, $options]): ?>
            <label><?= escape($label) ?><select name="<?= escape($field) ?>">
                <option value=""><?= escape($any) ?></option>
                <?php foreach ($options as $value => $option): ?>
                    <option value="<?= escape($value) ?>" <?= (string) $criteria[$field] === (string) $value ? 'selected' : '' ?>><?= escape($option) ?></option>
                <?php endforeach ?>
            </select></label>
        <?php endforeach ?>
        <div class="button-row"><button class="button button-primary" type="submit">Apply</button><a class="button button-secondary" href="<?= escape(listPageUrl($page)) ?>">Clear</a></div>
    </form>
<?php }

function listPagination(string $page, array $criteria, array $results): void
{ ?>
    <div class="list-meta">
        <p><?= $results['total'] ? "Showing {$results['first']}–{$results['last']} of {$results['total']}" : '0 results' ?></p>
        <?php if ($results['pages'] > 1): ?>
            <nav class="button-row" aria-label="Pagination">
                <?php if ($results['page'] > 1): ?><a class="button button-secondary" href="<?= escape(listPageUrl($page, ['p' => $results['page'] - 1] + $criteria)) ?>">Previous</a><?php endif ?>
                <span>Page <?= $results['page'] ?> of <?= $results['pages'] ?></span>
                <?php if ($results['page'] < $results['pages']): ?><a class="button button-secondary" href="<?= escape(listPageUrl($page, ['p' => $results['page'] + 1] + $criteria)) ?>">Next</a><?php endif ?>
            </nav>
        <?php endif ?>
    </div>
<?php }

function appointmentListScreen(ShopDatabase $db, array $user, string $page, array $criteria, array $hours): void
{
    [$heading, $description] = match ($page) {
        'requests' => ['All appointments', 'Review incoming requests and open an appointment to manage it.'],
        'repairs' => ['Your service queue', 'Open a job to record the diagnosis or update progress.'],
        'appointments' => ['Your service history', 'Open an appointment to see the shop’s decision and repair progress.'],
    };
    $services = array_column(rows($db, 'SELECT id, name FROM services ORDER BY name'), 'name', 'id');
    $filters = [
        'status' => ['Status', 'All statuses', $page === 'repairs' ? REPAIR_STAGES : REQUEST_STATUSES + REPAIR_STAGES],
        'service' => ['Service', 'All services', $services],
    ];
    if ($page === 'requests') {
        $filters['warning'] = ['Warnings', 'All appointments', ['yes' => 'With warnings']];
    }
    $results = findAppointmentPage($db, $user, $criteria, $hours);
    $criteria['p'] = $results['page'];
    ?>
    <section class="panel">
        <div class="panel-heading"><h2><?= escape($heading) ?></h2><p><?= escape($description) ?></p></div>
        <?php listSearchForm($page, $criteria, $page === 'appointments' ? 'Plate, vehicle, or service' : 'Plate, vehicle, service, or customer', $filters); ?>
        <?php if ($results['records']): ?>
            <?php appointmentTable($results['records'], $page, $page !== 'appointments', $criteria); ?>
        <?php else: ?><p class="empty-state">No appointments match these filters.</p><?php endif ?>
        <?php listPagination($page, $criteria, $results); ?>
    </section>
<?php }

function appointmentTable(array $appointments, string $page, bool $showCustomer = false, array $criteria = []): void
{
    if (!$appointments): ?>
        <p class="empty-state">No appointments to display yet.</p>
        <?php return;
    endif; ?>
    <div class="table-scroll" role="region" aria-label="Appointment results" tabindex="0"><table role="table">
        <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Vehicle / Service</th><?php if ($showCustomer): ?><th scope="col" role="columnheader">Customer</th><?php endif ?><th scope="col" role="columnheader">Date and time</th><th scope="col" role="columnheader">Status</th><th scope="col" role="columnheader">Details</th></tr></thead>
        <tbody role="rowgroup"><?php foreach ($appointments as $item): ?>
            <tr role="row">
                <td role="cell" class="appointment-vehicle"><strong><?= escape($item['plate']) ?></strong><small><?= escape($item['service']) ?></small></td>
                <?php if ($showCustomer): ?><td role="cell" class="appointment-customer"><?= escape($item['customer']) ?></td><?php endif ?>
                <td role="cell" class="appointment-time"><?= escape(formatDate($item['scheduled_at'] ?? $item['requested_at'])) ?></td>
                <td role="cell" class="appointment-status"><span class="status-chip" data-status="<?= escape($item['booking_status'] === 'confirmed' ? $item['repair_status'] : $item['booking_status']) ?>"><?= escape(appointmentStatus($item)) ?></span></td>
                <td role="cell" class="appointment-action"><a class="text-link" aria-label="View appointment for <?= escape($item['plate']) ?>" href="<?= escape(listPageUrl($page, $criteria, (int) $item['id'])) ?>">View</a></td>
            </tr>
        <?php endforeach ?></tbody>
    </table></div>
<?php }

function ownerOverview(ShopDatabase $db, array $schedule, string $period): void
{
    $today = new DateTimeImmutable('today');
    [$from, $through] = match ($period) {
        'week' => [$today->modify('monday this week'), $today->modify('monday next week')],
        'month' => [$today->modify('first day of this month'), $today->modify('first day of next month')],
        default => [$today, $today->modify('+1 day')],
    };
    $range = [$from->format('Y-m-d'), $through->format('Y-m-d')];
    $todayRange = [$today->format('Y-m-d'), $today->modify('+1 day')->format('Y-m-d')];
    $minutesBetween = $db->usesPostgres()
        ? static fn (string $start, string $end): string => "TRUNC(EXTRACT(EPOCH FROM ($end - $start)) / 60)"
        : static fn (string $start, string $end): string => "TIMESTAMPDIFF(MINUTE, $start, $end)";
    $waitMinutes = $minutesBetween('arrived_at', 'inspection_started_at');
    $repairMinutes = $minutesBetween('repair_started_at', 'completed_at');
    $estimateError = $minutesBetween('estimated_finish_at', 'completed_at');
    $bookedMinutes = $minutesBetween('scheduled_at', 'scheduled_end');
    $completedInPeriod = 'completed_at >= ? AND completed_at < ?';
    $metrics = row($db, "SELECT
        COUNT(CASE WHEN booking_status = 'confirmed' AND scheduled_at >= ? AND scheduled_at < ? THEN 1 END) AS today,
        COUNT(CASE WHEN booking_status = 'confirmed' AND arrived_at IS NOT NULL AND completed_at IS NULL THEN 1 END) AS ongoing,
        COUNT(CASE WHEN completed_at >= ? AND completed_at < ? THEN 1 END) AS completed,
        COUNT(CASE WHEN booking_status = 'pending' THEN 1 END) AS pending,
        COUNT(CASE WHEN $completedInPeriod THEN 1 END) AS visited,
        ROUND(AVG(CASE WHEN $completedInPeriod THEN $waitMinutes END)) AS wait_minutes,
        ROUND(AVG(CASE WHEN $completedInPeriod THEN $repairMinutes END)) AS repair_minutes,
        ROUND(AVG(CASE WHEN $completedInPeriod THEN ABS($estimateError) END)) AS estimate_error,
        COUNT(CASE WHEN cancelled_at >= ? AND cancelled_at < ? THEN 1 END) AS cancellations,
        COUNT(CASE WHEN booking_status = 'confirmed' AND scheduled_at >= ? AND scheduled_at < ? AND schedule_warning LIKE '%booked%' THEN 1 END) AS conflicts,
        COALESCE(SUM(CASE WHEN booking_status = 'confirmed' AND scheduled_at >= ? AND scheduled_at < ?
            THEN $bookedMinutes ELSE 0 END), 0) AS booked_minutes FROM appointments",
        [...$todayRange, ...$todayRange, ...$range, ...$range, ...$range, ...$range, ...$range, ...$range, ...$range]);
    $requests = rows($db, APPOINTMENT_SELECT . " WHERE a.booking_status = 'pending' ORDER BY a.requested_at LIMIT 5");
    $warnings = rows($db, APPOINTMENT_SELECT . ' WHERE ' . scheduleWarningCondition($db) . ' ORDER BY a.scheduled_at LIMIT 5', [$schedule['hours']['closes_at']]);
    $mechanicCount = count($schedule['mechanics']);
    $bayCount = count($schedule['bays']);
    $available = availabilityAt($schedule, new DateTimeImmutable(), 15);
    $remaining = $available['warnings'] ? 0 : min(count($available['mechanics']), count($available['bays']));
    $hours = $schedule['hours'];
    $dailyMinutes = (strtotime($hours['closes_at']) - strtotime($hours['opens_at'])) / 60;
    $room = 0;
    for ($day = $from; $day < $through; $day = $day->modify('+1 day')) {
        if (str_contains($hours['working_days'], $day->format('N'))) {
            $room += $dailyMinutes * min($mechanicCount, $bayCount);
        }
    }
    ?>
    <div class="metric-grid">
        <?php foreach (['today' => 'Scheduled today', 'ongoing' => 'Ongoing repairs', 'completed' => 'Completed today', 'pending' => 'Pending requests'] as $key => $label): ?>
            <div class="panel metric" data-metric="<?= escape($key) ?>"><span><?= escape($label) ?></span><strong><?= (int) $metrics[$key] ?></strong></div>
        <?php endforeach ?>
    </div>
    <div class="overview-layout">
        <section class="panel">
            <div class="panel-heading split"><div><h2>Pending requests</h2><p>Appointments waiting for an owner decision.</p></div><a class="text-link text-sm" href="<?= escape(listPageUrl('requests', ['status' => 'pending'])) ?>">View pending requests</a></div>
            <?php appointmentTable($requests, 'requests', true, ['status' => 'pending']); ?>
        </section>
        <div class="overview-side">
            <section class="panel capacity-strip">
                <div class="panel-heading"><h2>Shop capacity</h2><p><?= $mechanicCount ?> active <?= $mechanicCount === 1 ? 'mechanic' : 'mechanics' ?> · <?= $bayCount ?> service <?= $bayCount === 1 ? 'bay' : 'bays' ?></p></div>
                <p class="capacity-count"><?= $remaining ?> available now</p>
            </section>
            <?php if ($warnings): ?>
                <section class="panel warning-panel">
                    <div class="panel-heading split"><h2>Scheduling warnings</h2><a class="text-link text-sm" href="<?= escape(listPageUrl('requests', ['warning' => 'yes'])) ?>">View all warnings</a></div>
                    <ul class="record-list"><?php foreach ($warnings as $item): ?><li>
                        <div><strong><?= escape($item['plate']) ?></strong><small><?= escape($item['schedule_warning'] ?: 'The current repair estimate extends past closing.') ?></small></div>
                        <a class="text-link text-sm" href="<?= escape(listPageUrl('requests', ['warning' => 'yes'], (int) $item['id'])) ?>">View appointment</a>
                    </li><?php endforeach ?></ul>
                </section>
            <?php endif ?>
        </div>
    </div>
    <section class="panel">
        <div class="panel-heading split"><div><h2>Service report</h2><p>Calendar totals and actual repair times.</p></div>
            <nav class="segmented" aria-label="Report period"><?php foreach (['today', 'week', 'month'] as $choice): ?><a href="index.php?period=<?= $choice ?>" <?= $choice === $period ? 'aria-current="page"' : '' ?>><?= ucfirst($choice) ?></a><?php endforeach ?></nav>
        </div>
        <dl class="report-grid">
            <div><dt>Vehicles serviced</dt><dd><?= (int) $metrics['visited'] ?></dd></div>
            <div><dt>Average wait</dt><dd><?= escape(formatMinutes($metrics['wait_minutes'] === null ? null : (int) $metrics['wait_minutes'])) ?></dd></div>
            <div><dt>Average repair</dt><dd><?= escape(formatMinutes($metrics['repair_minutes'] === null ? null : (int) $metrics['repair_minutes'])) ?></dd></div>
            <div><dt>Average estimate error</dt><dd><?= escape(formatMinutes($metrics['estimate_error'] === null ? null : (int) $metrics['estimate_error'])) ?></dd></div>
            <div><dt>Booking utilization</dt><dd><?= $room > 0 ? round((int) $metrics['booked_minutes'] / $room * 100) . '%' : '—' ?></dd></div>
            <div><dt>Accepted conflicts</dt><dd><?= (int) $metrics['conflicts'] ?></dd></div>
            <div><dt>Cancellations</dt><dd><?= (int) $metrics['cancellations'] ?></dd></div>
        </dl>
    </section>
<?php }

function teamScreen(ShopDatabase $db, string $page, array $criteria): void
{
    $results = findAccountPage($db, $criteria);
    $criteria['p'] = $results['page']; ?>
    <div class="grid grid-cols-1 gap-5">
        <section class="panel"><div class="panel-heading"><h2>Shop accounts</h2><p>Mechanics and customers registered at the shop.</p></div>
            <?php listSearchForm($page, $criteria, 'Name or email', [
                'role' => ['Role', 'All roles', ACCOUNT_ROLES], 'access' => ['Access', 'All access states', ACCOUNT_ACCESS],
            ]); ?>
            <?php if (!$results['records']): ?><p class="empty-state">No accounts match these filters.</p><?php else: ?>
                <ul class="record-list"><?php foreach ($results['records'] as $account): ?>
                    <li>
                        <div><strong><?= escape($account['name']) ?></strong><small><?= escape($account['email']) ?> · <?= escape(ucfirst($account['role'])) ?></small></div>
                        <form method="post" class="button-row">
                            <?= actionFields('change_account', $page) ?>
                            <input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                            <button class="button button-secondary" name="active" value="<?= $account['active'] ? 'no' : 'yes' ?>" aria-label="<?= $account['active'] ? 'Disable ' : 'Enable ' ?><?= escape($account['name']) ?>"><?= $account['active'] ? 'Disable' : 'Enable' ?></button>
                        </form>
                    </li>
                <?php endforeach ?></ul>
            <?php endif ?>
            <?php listPagination($page, $criteria, $results); ?>
        </section>
        <section class="panel"><div class="panel-heading"><h2>Add a mechanic</h2></div>
            <form method="post" class="form-stack">
                <?= actionFields('add_mechanic', $page) ?>
                <label>Full name<input name="name" required maxlength="100"></label>
                <label>Email address<input type="email" name="email" required maxlength="190"></label>
                <label>Password<input type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required></label>
                <button type="submit" class="button button-primary">Create mechanic account</button>
            </form>
        </section>
    </div>
<?php }

function bookingForm(string $page, array $services, array $hours): void
{ ?>
    <section class="panel form-panel"><div class="panel-heading"><h2>Request an appointment</h2><p><?= escape(shopHoursLabel($hours)) ?> · Philippine time</p></div>
        <form method="post" class="form-stack">
            <?= actionFields('book', $page) ?>
            <fieldset>
                <legend>Vehicle details</legend>
                <div class="form-grid">
                    <label>Plate number<input name="plate" required maxlength="20"></label>
                    <label>Vehicle type<select name="vehicle_type" required><option value="">Choose type</option><option>Car</option><option>SUV</option><option>Van</option><option>Pickup</option><option>Truck</option><option>Other</option></select></label>
                    <label>Make<input name="make" required maxlength="50"></label>
                    <label>Model<input name="model" required maxlength="50"></label>
                </div>
            </fieldset>
            <fieldset>
                <legend>Service and appointment time</legend>
                <div class="form-grid">
                    <label>Service<select name="service_id" required><option value="">Choose service</option><?php foreach ($services as $service): ?><option value="<?= (int) $service['id'] ?>"><?= escape($service['name']) ?></option><?php endforeach ?></select></label>
                    <label>Preferred date and time<input type="datetime-local" name="requested_at" min="<?= date('Y-m-d\TH:i', time() + 60) ?>" required></label>
                </div>
                <label>What needs attention?<textarea name="reported_problem" required maxlength="1000" rows="4"></textarea></label>
            </fieldset>
            <p class="muted text-sm">The shop will review your request and confirm a time.</p>
            <button class="button button-primary self-start" type="submit">Send request</button>
        </form>
    </section>
<?php }

function appointmentScreen(ShopDatabase $db, array $user, string $page, int $id, array $hours, array $criteria): void
{
    [$filter, $parameters] = appointmentAccess($user);
    $job = row($db, APPOINTMENT_SELECT . " WHERE a.id = ? AND $filter", [$id, ...$parameters]);
    if (!$job): ?>
        <section class="panel"><p class="empty-state">This appointment is unavailable.</p></section>
        <?php return;
    endif;
    $role = $user['role'];
    $status = $job['booking_status'];
    $history = rows($db, 'SELECT status, changed_at FROM repair_history WHERE appointment_id = ? ORDER BY id DESC', [$id]);
    $minutes = (int) $job['duration_minutes'];
    $now = new DateTimeImmutable();
    $requested = new DateTimeImmutable($job['requested_at']);
    $pending = in_array($status, ['pending', 'proposed'], true);
    $estimatedSlot = null;
    $wait = null;
    if ($role !== 'mechanic' && ($pending || ($status === 'confirmed' && $job['repair_status'] === 'confirmed'))) {
        $schedule = shopSchedule($db, $hours);
        $from = max($now, new DateTimeImmutable($job['scheduled_at'] ?? $job['requested_at']));
        $slotSchedule = $schedule;
        $slotSchedule['bookings'] = array_filter($schedule['bookings'], fn ($booking) => (int) $booking['id'] !== $id);
        if ($status === 'confirmed') {
            $slotSchedule['mechanics'] = array_filter($schedule['mechanics'], fn ($mechanic) => $mechanic['id'] == $job['mechanic_id']);
            $slotSchedule['bays'] = array_filter($schedule['bays'], fn ($bay) => $bay['id'] == $job['bay_id']);
        }
        $estimatedSlot = nextAvailableSlot($slotSchedule, $from, $minutes);
        if ($estimatedSlot) {
            $baseline = new DateTimeImmutable($job['scheduled_at'] ?? $job['requested_at']);
            $wait = (int) ceil(max(0, $estimatedSlot->getTimestamp() - max($baseline, $now)->getTimestamp()) / 60);
        }
    }
    ?>
    <a class="text-link inline-flex mb-4" href="<?= escape(listPageUrl($page, $criteria)) ?>"><?= $page === 'schedule' ? 'Back to schedule' : 'Back to list' ?></a>
    <div class="two-panels">
        <div class="detail-stack">
            <section class="panel">
                <div class="panel-heading split"><div><h2><?= escape($job['plate']) ?></h2><p><?= escape("{$job['make']} {$job['model']} · {$job['vehicle_type']}") ?></p></div><span class="status-chip" data-status="<?= escape($status === 'confirmed' ? $job['repair_status'] : $status) ?>"><?= escape(appointmentStatus($job)) ?></span></div>
                <dl class="details">
                    <div><dt>Service</dt><dd><?= escape($job['service']) ?></dd></div>
                    <?php if ($role !== 'customer'): ?><div><dt>Customer</dt><dd><?= escape($job['customer']) ?></dd></div><?php endif ?>
                    <div><dt>Requested time</dt><dd><?= escape(formatDate($job['requested_at'])) ?></dd></div>
                    <?php if ($job['scheduled_at'] && !in_array($status, ['cancelled', 'declined'], true)): ?><div><dt><?= $status === 'proposed' ? 'Proposed time' : 'Scheduled time' ?></dt><dd><?= escape(formatDate($job['scheduled_at'])) ?></dd></div><?php endif ?>
                    <?php if ($status === 'confirmed' && $job['mechanic']): ?><div><dt>Mechanic / Bay</dt><dd><?= escape($job['mechanic'] . ' · ' . $job['bay']) ?></dd></div><?php endif ?>
                    <?php if ($estimatedSlot && $role === 'customer'): ?><div><dt>Estimated wait at requested or scheduled time</dt><dd><?= escape(formatMinutes($wait)) ?></dd></div><?php endif ?>
                    <div><dt>Estimated duration</dt><dd><?= escape(formatMinutes($minutes)) ?></dd></div>
                    <?php if ($status === 'confirmed'): ?><div><dt><?= $job['completed_at'] ? 'Completed at' : 'Estimated completion' ?></dt><dd><?= escape(formatDate($job['completed_at'] ?? $job['estimated_finish_at'] ?? $job['scheduled_end'])) ?></dd></div><?php endif ?>
                </dl>
                <?php if ($role === 'owner' && $job['schedule_warning'] && $status === 'confirmed'): ?><p class="notice notice-warning mt-4"><?= escape($job['schedule_warning']) ?></p><?php endif ?>
                <?php if ($job['owner_note']): ?><div class="detail-note"><h3>Note from the shop</h3><p><?= escape($job['owner_note']) ?></p></div><?php endif ?>
                <div class="detail-note"><h3>Reported problem</h3><p><?= escape($job['reported_problem']) ?></p></div>
                <?php if ($job['diagnosis'] && ($role !== 'customer' || in_array($job['repair_status'], ['diagnosed', 'waiting_repair', 'repairing', 'completed'], true))): ?>
                    <div class="detail-note"><h3>Diagnosis</h3><p><?= escape($job['diagnosis']) ?></p></div>
                    <div class="detail-note"><h3>Recommended service</h3><p><?= escape($job['recommended_service']) ?></p></div>
                <?php endif ?>
            </section>
            <?php if ($history): ?>
                <section class="panel"><div class="panel-heading"><h2>Repair activity</h2></div>
                    <ol class="record-list"><?php foreach ($history as $entry): ?><li><span><?= escape(REPAIR_STAGES[$entry['status']]) ?></span><small><?= escape(formatDate($entry['changed_at'])) ?></small></li><?php endforeach ?></ol>
                </section>
            <?php endif ?>
        </div>
        <?php if ($role === 'owner' && $pending): ?>
            <?php $target = new DateTimeImmutable($job['scheduled_at'] ?? $job['requested_at']);
            $availability = availabilityAt($schedule, $target, $minutes, $id);
            appointmentDecisionForm($job, $page, $schedule, $availability, $estimatedSlot, $target); ?>
        <?php elseif ($role === 'owner' && $status === 'confirmed' && !$job['arrived_at']): ?>
            <section class="panel"><div class="panel-heading"><h2>Manage appointment</h2></div>
                <form method="post" class="form-stack">
                    <?= actionFields('appointment_decision', $page, $id) ?>
                    <label>Cancellation note<textarea name="owner_note" rows="3" maxlength="500"></textarea></label>
                    <button class="button button-danger self-start" name="decision" value="cancel">Cancel appointment</button>
                </form>
            </section>
        <?php elseif ($role === 'customer' && $status === 'proposed'): ?>
            <section class="panel"><div class="panel-heading"><h2>Respond to the proposed time</h2><p><?= escape(formatDate($job['scheduled_at'])) ?></p></div>
                <form method="post" class="button-row"><?= actionFields('proposal_response', $page, $id) ?>
                    <button class="button button-primary" name="decision" value="confirm">Accept new time</button>
                    <button class="button button-secondary" name="decision" value="decline">Decline</button>
                </form>
            </section>
        <?php elseif ($role === 'mechanic' && !$job['completed_at']): ?>
            <?php repairUpdateForm($job, $page); ?>
        <?php endif ?>
    </div>
<?php }

function appointmentDecisionForm(array $job, string $page, array $schedule, array $availability, ?DateTimeImmutable $estimatedSlot, DateTimeImmutable $target): void
{
    $id = (int) $job['id'];
    $selectedMechanic = $job['mechanic_id'] ?? $availability['mechanics'][0] ?? '';
    $selectedBay = $job['bay_id'] ?? $availability['bays'][0] ?? '';
    ?>
    <section class="panel">
        <div class="panel-heading"><h2>Review request</h2><p><?= escape(shopHoursLabel($schedule['hours'])) ?></p></div>
        <?php if ($availability['warnings']): ?><p class="notice notice-warning" role="status"><?= escape(implode(' ', $availability['warnings'])) ?></p><?php endif ?>
        <?php if ($estimatedSlot && $estimatedSlot > $target): ?><p class="muted mb-4">Next estimated slot: <?= escape(formatDate($estimatedSlot->format('Y-m-d H:i:s'))) ?></p><?php endif ?>
        <?php if (!$schedule['mechanics']): ?><p class="notice notice-warning">Add a mechanic in Accounts before scheduling a job.</p><?php endif ?>
        <form method="post" class="form-stack">
            <?= actionFields('appointment_decision', $page, $id) ?>
            <label>Scheduled date and time<input type="datetime-local" name="scheduled_at" required value="<?= escape($target->format('Y-m-d\TH:i')) ?>" min="<?= date('Y-m-d\TH:i', time() + 60) ?>"></label>
            <label>Estimated duration (minutes)<input name="duration_minutes" type="number" min="15" max="1440" value="<?= (int) $job['duration_minutes'] ?>" required></label>
            <label>Mechanic<select name="mechanic_id" required><option value="">Choose mechanic</option><?php foreach ($schedule['mechanics'] as $mechanic): ?><option value="<?= (int) $mechanic['id'] ?>" <?= $selectedMechanic == $mechanic['id'] ? 'selected' : '' ?>><?= escape($mechanic['name']) ?></option><?php endforeach ?></select></label>
            <label>Service bay<select name="bay_id" required><option value="">Choose bay</option><?php foreach ($schedule['bays'] as $bay): ?><option value="<?= (int) $bay['id'] ?>" <?= $selectedBay == $bay['id'] ? 'selected' : '' ?>><?= escape($bay['name']) ?></option><?php endforeach ?></select></label>
            <label>Note to the customer<textarea name="owner_note" maxlength="500" rows="3"><?= escape($job['owner_note']) ?></textarea></label>
            <div class="button-row"><button class="button button-primary" name="decision" value="confirm">Confirm</button><button class="button button-secondary" name="decision" value="propose">Propose new time</button><button class="button button-danger" name="decision" value="decline" formnovalidate>Decline</button></div>
        </form>
    </section>
<?php }

function repairUpdateForm(array $job, string $page): void
{
    $stages = array_keys(REPAIR_STAGES);
    $current = $job['repair_status'];
    $next = $stages[array_search($current, $stages, true) + 1]; ?>
    <section class="panel"><div class="panel-heading"><h2>Update repair</h2><p>Record your findings and move the job to the next stage.</p></div>
        <form method="post" class="form-stack">
            <?= actionFields('repair_update', $page, (int) $job['id']) ?>
            <label>Repair stage<select name="repair_status"><option value="<?= escape($current) ?>"><?= escape(REPAIR_STAGES[$current]) ?></option><option value="<?= escape($next) ?>"><?= escape(REPAIR_STAGES[$next]) ?></option></select></label>
            <label>Diagnosis<textarea name="diagnosis" maxlength="2000" rows="4"><?= escape($job['diagnosis']) ?></textarea></label>
            <label>Recommended service<textarea name="recommended_service" maxlength="500" rows="2"><?= escape($job['recommended_service']) ?></textarea></label>
            <button class="button button-primary self-start">Save update</button>
        </form>
    </section>
<?php }
