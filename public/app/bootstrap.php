<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/database.php';

const REPAIR_STAGES = [
    'confirmed' => 'Appointment confirmed',
    'waiting_inspection' => 'Waiting for inspection',
    'inspecting' => 'Under inspection',
    'diagnosed' => 'Diagnosis completed',
    'waiting_repair' => 'Waiting for repair',
    'repairing' => 'Under repair',
    'completed' => 'Completed',
];

function escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function requestText(string $field, int $max, bool $required = false): string
{
    $value = $_POST[$field] ?? '';
    $text = is_string($value) ? trim($value) : '';
    if (($required && $text === '') || mb_strlen($text) > $max) {
        throw new DomainException('Check the ' . str_replace('_', ' ', $field) . ' field.');
    }
    return $text;
}

function requestId(mixed $value): int
{
    return is_string($value) && ctype_digit($value) ? (int) $value : 0;
}

function requestTime(string $field): DateTimeImmutable
{
    $value = requestText($field, 16, true);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    if (!$date || $date->format('Y-m-d\TH:i') !== $value || $date < new DateTimeImmutable('now')) {
        throw new DomainException('Choose a valid future date and time.');
    }
    return $date;
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . escape($_SESSION['csrf']) . '">';
}

function redirect(string $path = 'index.php'): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function saveFlash(string $message, bool $error = false): void
{
    $_SESSION['flash'] = ['message' => $message, 'error' => $error];
}

function createUser(ShopDatabase $db, string $name, string $email, string $password, string $role): void
{
    if ($name === '' || mb_strlen($name) > 100 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Enter a valid name and email address.');
    }
    if (strlen($password) < 10 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Use a password between 10 and 72 bytes.');
    }
    try {
        $db->execute('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)', [
            $name, strtolower($email), password_hash($password, PASSWORD_DEFAULT), $role,
        ]);
    } catch (mysqli_sql_exception|PDOException $error) {
        if (($error instanceof mysqli_sql_exception && $error->getCode() === 1062)
            || ($error instanceof PDOException && $error->getCode() === '23505')) {
            throw new DomainException('That email address already has an account.');
        }
        throw $error;
    }
}

function requireRole(?array $user, string $role): void
{
    if (($user['role'] ?? null) !== $role) {
        throw new DomainException('You do not have access to that action.');
    }
}

function changeAccountAvailability(ShopDatabase $db, int $accountId, bool $active): void
{
    $db->beginTransaction();
    try {
        row($db, 'SELECT id FROM shop_settings WHERE id = 1 FOR UPDATE');
        $account = row($db, "SELECT role FROM users WHERE id = ? AND role IN ('mechanic', 'customer')", [$accountId]);
        if (!$account) {
            throw new DomainException('Shop account not found.');
        }
        if (!$active && $account['role'] === 'mechanic' && row($db, "SELECT id FROM appointments WHERE mechanic_id = ?
            AND booking_status IN ('confirmed', 'proposed') AND completed_at IS NULL LIMIT 1", [$accountId])) {
            throw new DomainException('Complete or cancel this mechanic’s open appointments before disabling the account.');
        }
        $db->execute('UPDATE users SET active = CASE WHEN ? = 1 THEN TRUE ELSE FALSE END WHERE id = ?', [(int) $active, $accountId]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function formatDate(?string $value): string
{
    return $value ? (new DateTimeImmutable($value))->format('M j, Y · g:i A') : '—';
}

function formatMinutes(?int $minutes): string
{
    if ($minutes === null) {
        return '—';
    }
    return $minutes < 60 ? "$minutes min" : intdiv($minutes, 60) . ' hr' . ($minutes % 60 ? ' ' . $minutes % 60 . ' min' : '');
}

function appointmentStatus(array $appointment): string
{
    return $appointment['booking_status'] === 'confirmed'
        ? REPAIR_STAGES[$appointment['repair_status']]
        : match ($appointment['booking_status']) {
            'pending' => 'Pending review',
            'proposed' => 'New time proposed',
            'declined' => 'Declined',
            'cancelled' => 'Cancelled',
        };
}
