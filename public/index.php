<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/schedule.php';
require __DIR__ . '/app/appointments.php';
require __DIR__ . '/app/lists.php';

ini_set('session.use_strict_mode', '1');
$secureCookies = getenv('SHOP_SECURE_COOKIES') === '1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $secureCookies]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
header('Cache-Control: no-store');

$user = null;
$setupError = false;
$setupKey = getenv('SHOP_SETUP_KEY');
if ($setupKey === false) {
    $setupKey = shopConfiguration()['setup_key'] ?? '';
}
try {
    $db = database();
    $hours = row($db, 'SELECT * FROM shop_settings WHERE id = 1');
    if (!$hours) {
        throw new RuntimeException('Missing shop settings.');
    }
    if (isset($_SESSION['user_id'])) {
        $user = row($db, 'SELECT id, name, role FROM users WHERE id = ? AND active = TRUE', [$_SESSION['user_id']]);
    }
} catch (Throwable $error) {
    error_log($error->getMessage());
    $setupError = true;
    http_response_code(503);
}

$navigation = match ($user['role'] ?? null) {
    'owner' => ['overview' => 'Overview', 'requests' => 'Appointments', 'schedule' => 'Schedule', 'team' => 'Accounts'],
    'mechanic' => ['repairs' => 'Assigned repairs'],
    'customer' => ['appointments' => 'My appointments', 'book' => 'Book a service'],
    default => [],
};
$requestedPage = $_GET['page'] ?? null;
$page = is_string($requestedPage) && isset($navigation[$requestedPage]) ? $requestedPage : array_key_first($navigation);
$jobId = requestId($_GET['job'] ?? null);
$listCriteria = listCriteria($_GET);
$period = in_array($_GET['period'] ?? '', ['today', 'week', 'month'], true) ? $_GET['period'] : 'today';
$setup = !$setupError && !$user && isset($_GET['setup']) && $setupKey !== ''
    && !row($db, "SELECT id FROM users WHERE role = 'owner' LIMIT 1");

if (!$setupError && isset($_GET['calendar'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (($user['role'] ?? '') !== 'owner') {
        http_response_code(403);
        echo '[]';
        exit;
    }
    $start = is_string($_GET['start'] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d', substr($_GET['start'], 0, 10)) : false;
    $end = is_string($_GET['end'] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d', substr($_GET['end'], 0, 10)) : false;
    if (!$start || !$end || $end <= $start || $start->diff($end)->days > 100) {
        http_response_code(400);
        echo '[]';
        exit;
    }
    $events = rows($db, APPOINTMENT_SELECT . " WHERE a.booking_status = 'confirmed'
        AND a.scheduled_at < ? AND GREATEST(a.scheduled_end, COALESCE(a.estimated_finish_at, a.scheduled_end)) > ?", [
        $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s'),
    ]);
    echo json_encode(array_map(static function (array $event): array {
        return [
            'title' => $event['service'],
            'start' => (new DateTimeImmutable($event['scheduled_at']))->format(DATE_ATOM),
            'end' => (new DateTimeImmutable(max($event['scheduled_end'], $event['estimated_finish_at'] ?? '')))->format(DATE_ATOM),
            'url' => 'index.php?page=schedule&job=' . $event['id'],
            'color' => $event['schedule_warning'] ? '#9a4319' : ($event['completed_at'] ? '#277555' : '#34568f'),
        ];
    }, $events), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!$setupError && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $returnPage = $_POST['return_page'] ?? '';
    $id = requestId($_POST['job_id'] ?? null);
    $destination = is_string($returnPage) && isset($navigation[$returnPage]) ? listPageUrl($returnPage, $listCriteria, $id) : 'index.php';
    try {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            throw new DomainException('Your form expired. Please try again.');
        }
        $action = requestText('action', 30, true);
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if ($action === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            redirect();
        }
        if ($action === 'login') {
            $account = row($db, 'SELECT id, password_hash FROM users WHERE email = ? AND active = TRUE', [strtolower(requestText('email', 190, true))]);
            if (!$account || !password_verify($password, $account['password_hash'])) {
                throw new DomainException('The email or password is incorrect.');
            }
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $_SESSION['user_id'] = $account['id'];
            redirect();
        }
        if ($action === 'register') {
            $destination = 'index.php?register=1';
            createUser($db, requestText('name', 100, true), requestText('email', 190, true), $password, 'customer');
            saveFlash('Account created. You can now sign in.');
            redirect();
        }
        if ($action === 'setup') {
            $destination = 'index.php?setup=1';
            if (!$setup || !hash_equals($setupKey, requestText('setup_key', 255, true))) {
                throw new DomainException('The setup key is invalid or the owner account already exists.');
            }
            $db->beginTransaction();
            try {
                row($db, 'SELECT id FROM shop_settings WHERE id = 1 FOR UPDATE');
                if (row($db, "SELECT id FROM users WHERE role = 'owner' LIMIT 1")) {
                    throw new DomainException('An owner account already exists.');
                }
                createUser($db, requestText('name', 100, true), requestText('email', 190, true), $password, 'owner');
                $db->commit();
            } catch (Throwable $error) {
                $db->rollback();
                throw $error;
            }
            saveFlash('Owner account created. You can now sign in.');
            redirect();
        }
        if (!$user) {
            throw new DomainException('Please sign in again.');
        }
        switch ($action) {
            case 'book':
                requestAppointment($db, $user);
                $destination = 'index.php?page=appointments';
                saveFlash('Request sent to the shop for review.');
                break;
            case 'add_mechanic':
                requireRole($user, 'owner');
                createUser($db, requestText('name', 100, true), requestText('email', 190, true), $password, 'mechanic');
                saveFlash('Mechanic account added.');
                break;
            case 'change_account':
                requireRole($user, 'owner');
                changeAccountAvailability($db, requestId($_POST['account_id'] ?? null), ($_POST['active'] ?? '') === 'yes');
                saveFlash('Account access updated.');
                break;
            case 'appointment_decision':
            case 'proposal_response':
            case 'repair_update':
                changeAppointment($db, $user, $id, $action);
                saveFlash('Appointment updated.');
                break;
            default:
                throw new DomainException('Unknown action.');
        }
    } catch (DomainException $error) {
        saveFlash($error->getMessage(), true);
    } catch (Throwable $error) {
        error_log($error->getMessage());
        saveFlash('The change could not be saved. Try again.', true);
    }
    redirect($destination);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
define('GARAGE_DESK_ENTRY', true);
require __DIR__ . '/app/view.php';
