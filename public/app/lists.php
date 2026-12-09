<?php
declare(strict_types=1);

const ACCOUNT_ROLES = ['mechanic' => 'Mechanic', 'customer' => 'Customer'];
const ACCOUNT_ACCESS = ['active' => 'Active', 'disabled' => 'Disabled'];
const REQUEST_STATUSES = ['pending' => 'Pending review', 'proposed' => 'New time proposed', 'declined' => 'Declined', 'cancelled' => 'Cancelled'];

function scheduleWarningCondition(ShopDatabase $db): string
{
    $closingTime = $db->usesPostgres() ? 'CAST(a.scheduled_at AS date) + CAST(? AS time)' : 'TIMESTAMP(DATE(a.scheduled_at), ?)';
    return "a.booking_status = 'confirmed' AND a.completed_at IS NULL
        AND (a.schedule_warning <> '' OR a.estimated_finish_at > ($closingTime))";
}

function listCriteria(array $input): array
{
    $query = is_string($input['q'] ?? null) ? mb_substr(trim($input['q']), 0, 100) : '';
    $criteria = ['q' => $query];
    foreach (['role' => ACCOUNT_ROLES, 'access' => ACCOUNT_ACCESS, 'status' => REQUEST_STATUSES + REPAIR_STAGES, 'warning' => ['yes' => true]] as $field => $choices) {
        $value = $input[$field] ?? null;
        $criteria[$field] = is_string($value) && isset($choices[$value]) ? $value : '';
    }
    $criteria['service'] = requestId($input['service'] ?? null);
    $criteria['p'] = max(1, requestId($input['p'] ?? null));
    return $criteria;
}

function listPageUrl(string $page, array $criteria = [], int $jobId = 0): string
{
    $fields = match ($page) {
        'team' => ['q', 'role', 'access', 'p'],
        'requests' => ['q', 'status', 'service', 'warning', 'p'],
        'repairs', 'appointments' => ['q', 'status', 'service', 'p'],
        default => [],
    };
    $query = ['page' => $page];
    foreach ($fields as $field) {
        if (!empty($criteria[$field]) && ($field !== 'p' || $criteria[$field] > 1)) {
            $query[$field] = $criteria[$field];
        }
    }
    if ($jobId) {
        $query['job'] = $jobId;
    }
    return 'index.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

function searchPattern(string $query): string
{
    return '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

function paginateRecords(ShopDatabase $db, string $select, string $order, array $parameters, int $requestedPage): array
{
    $pageSize = 10;
    $total = (int) row($db, "SELECT COUNT(*) AS total FROM ($select) AS matches", $parameters)['total'];
    $pages = max(1, (int) ceil($total / $pageSize));
    $page = min($requestedPage, $pages);
    $offset = ($page - 1) * $pageSize;
    return [
        'records' => $total ? rows($db, "$select ORDER BY $order LIMIT $pageSize OFFSET $offset", $parameters) : [],
        'page' => $page,
        'pages' => $pages,
        'total' => $total,
        'first' => $total ? $offset + 1 : 0,
        'last' => min($offset + $pageSize, $total),
    ];
}

function findAccountPage(ShopDatabase $db, array $criteria): array
{
    $where = ["role IN ('mechanic', 'customer')"];
    $parameters = [];
    if ($criteria['q'] !== '') {
        $operator = $db->usesPostgres() ? 'ILIKE' : 'LIKE';
        $where[] = "(name $operator ? ESCAPE '!' OR email $operator ? ESCAPE '!')";
        $parameters = array_fill(0, 2, searchPattern($criteria['q']));
    }
    if ($criteria['role'] !== '') {
        $where[] = 'role = ?';
        $parameters[] = $criteria['role'];
    }
    if ($criteria['access'] !== '') {
        $where[] = $criteria['access'] === 'active' ? 'active = TRUE' : 'active = FALSE';
    }
    $select = 'SELECT id, name, email, role, active FROM users WHERE ' . implode(' AND ', $where);
    return paginateRecords($db, $select, 'role, name, id', $parameters, $criteria['p']);
}

function findAppointmentPage(ShopDatabase $db, array $user, array $criteria, array $hours): array
{
    [$access, $parameters] = appointmentAccess($user);
    $where = [$access];
    $owner = $user['role'] === 'owner';
    if ($criteria['q'] !== '') {
        $fields = ['v.plate', "CONCAT_WS(' ', v.make, v.model)", 's.name'];
        if ($user['role'] !== 'customer') {
            $fields[] = 'c.name';
        }
        $operator = $db->usesPostgres() ? 'ILIKE' : 'LIKE';
        $where[] = '(' . implode(" $operator ? ESCAPE '!' OR ", $fields) . " $operator ? ESCAPE '!')";
        $parameters = array_merge($parameters, array_fill(0, count($fields), searchPattern($criteria['q'])));
    }
    $status = $criteria['status'];
    if (isset(REPAIR_STAGES[$status])) {
        $where[] = "a.booking_status = 'confirmed' AND a.repair_status = ?";
        $parameters[] = $status;
    } elseif (isset(REQUEST_STATUSES[$status]) && $user['role'] !== 'mechanic') {
        $where[] = 'a.booking_status = ?';
        $parameters[] = $status;
    }
    if ($criteria['service']) {
        $where[] = 'a.service_id = ?';
        $parameters[] = $criteria['service'];
    }
    if ($owner && $criteria['warning'] === 'yes') {
        $where[] = scheduleWarningCondition($db);
        $parameters[] = $hours['closes_at'];
    }
    $select = APPOINTMENT_SELECT . ' WHERE ' . implode(' AND ', $where);
    $order = $owner ? "CASE a.booking_status WHEN 'pending' THEN 1 WHEN 'proposed' THEN 2 WHEN 'confirmed' THEN 3
        WHEN 'declined' THEN 4 ELSE 5 END, a.requested_at DESC, a.id DESC"
        : 'a.created_at DESC, a.id DESC';
    return paginateRecords($db, $select, $order, $parameters, $criteria['p']);
}
