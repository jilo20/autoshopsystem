<?php
if (!defined('GARAGE_DESK_ENTRY')) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/screens.php';

$title = $navigation[$page] ?? 'Sign in';
$dateLabel = date('l, F j, Y');
$serviceList = !$setupError && (!$user || $page === 'book') ? rows($db, 'SELECT * FROM services ORDER BY name') : [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#142238">
    <title><?= escape($title) ?> · Auto Repair Shop</title>
    <link rel="icon" type="image/png" href="assets/repair-tool-logo.png">
    <link rel="apple-touch-icon" href="assets/app-180.png">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="stylesheet" href="assets/app.css">
    <script defer src="assets/pwa.js"></script>
    <?php if ($page === 'schedule' && !$jobId): ?>
        <link rel="stylesheet" href="assets/fullcalendar/skeleton.css">
        <link rel="stylesheet" href="assets/fullcalendar/theme.css">
        <link rel="stylesheet" href="assets/fullcalendar/palette.css">
        <script defer src="assets/fullcalendar/fullcalendar.global.js"></script>
        <script defer src="assets/fullcalendar/global.js"></script>
        <script defer src="assets/calendar.js"></script>
    <?php elseif ($user && !$setupError): ?>
        <script defer src="assets/navigation.js"></script>
    <?php endif ?>
</head>
<body>
<?php if ($setupError): ?>
    <main class="auth-shell"><div class="panel auth-error">
        <h1>Database setup required</h1>
        <p class="muted mt-3">Import the shop schema and enter valid database credentials, then reload this page.</p>
    </div></main>
<?php elseif (!$user): ?>
    <?php $register = !$setup && isset($_GET['register']); ?>
    <main class="auth-shell">
        <div class="auth-layout">
            <section class="auth-panel" aria-labelledby="auth-heading">
                <?php appBrand('mb-6 lg:hidden'); ?>
                <div class="auth-intro">
                    <h1 id="auth-heading"><?= $setup ? 'Create the owner account' : ($register ? 'Create your account' : 'Sign in') ?></h1>
                    <p><?= $setup ? 'Enter the setup key from your configuration.' : ($register ? 'Create a customer account to book a service.' : 'Access your appointments or shop workspace.') ?></p>
                </div>
                <?php showFlash($flash); ?>
                <form method="post" class="form-stack">
                    <?= actionFields($setup ? 'setup' : ($register ? 'register' : 'login')) ?>
                    <?php if ($setup): ?><label>Setup key<input type="password" name="setup_key" required maxlength="255"></label><?php endif ?>
                    <?php if ($register || $setup): ?><label>Full name<input name="name" autocomplete="name" required maxlength="100"></label><?php endif ?>
                    <label>Email address<input type="email" name="email" autocomplete="email" placeholder="you@example.com" required maxlength="190"></label>
                    <label>Password<input type="password" name="password" autocomplete="<?= $register || $setup ? 'new-password' : 'current-password' ?>" <?= $register || $setup ? 'minlength="10" maxlength="72"' : '' ?> required></label>
                    <button class="button button-primary" type="submit"><?= $register || $setup ? 'Create account' : 'Sign in' ?></button>
                </form>
                <?php if (!$setup): ?>
                    <p class="muted mt-6 text-sm"><?= $register ? 'Already have an account?' : 'New customer?' ?> <a class="text-link" href="<?= $register ? 'index.php' : 'index.php?register=1' ?>"><?= $register ? 'Sign in' : 'Create an account' ?></a></p>
                <?php endif ?>
            </section>
            <section class="auth-info" aria-labelledby="service-heading">
                <?php appBrand('hidden lg:inline-flex'); ?>
                <div>
                    <h2 class="auth-title" id="service-heading">Book and track your vehicle service.</h2>
                    <p>Request an appointment and follow your vehicle through inspection and repair.</p>
                </div>
                <div class="auth-services">
                    <h3>Shop hours</h3><p><?= escape(shopHoursLabel($hours)) ?></p>
                    <h3>Services</h3>
                    <ul>
                    <?php foreach ($serviceList as $service): ?>
                        <li><span><?= escape($service['name']) ?></span><span><?= escape(formatMinutes((int) $service['duration_minutes'])) ?></span></li>
                    <?php endforeach ?>
                    </ul>
                </div>
            </section>
            </div>
    </main>
<?php else: ?>
    <div class="app-shell">
        <aside class="sidebar">
            <?php appBrand(); ?>
            <nav aria-label="Main navigation">
                <?php foreach ($navigation as $key => $label): ?>
                    <a href="index.php?page=<?= escape($key) ?>" <?= $key === $page ? 'aria-current="page"' : '' ?>><?= escape($label) ?></a>
                <?php endforeach ?>
            </nav>
            <div class="sidebar-account">
                <div><strong><?= escape($user['name']) ?></strong><span><?= escape(ucfirst($user['role'])) ?></span></div>
                <form action="index.php" method="post"><?= actionFields('logout') ?><button type="submit">Sign out</button></form>
            </div>
        </aside>
        <main class="workspace"<?= $flash ? ' data-has-flash' : '' ?>>
            <header class="workspace-header">
                <div><p class="date-label"><?= escape($dateLabel) ?></p><h1><?= escape($jobId ? 'Appointment details' : ($page === 'overview' ? 'Shop overview' : $title)) ?></h1></div>
                <?php if ($page === 'appointments' && !$jobId): ?><a class="button button-primary" href="index.php?page=book">Book a service</a><?php endif ?>
            </header>
            <?php showFlash($flash); ?>

            <?php if ($jobId): ?>
                <?php appointmentScreen($db, $user, $page, $jobId, $hours, $listCriteria); ?>
            <?php elseif ($page === 'overview'): ?>
                <?php ownerOverview($db, shopSchedule($db, $hours), $period); ?>
            <?php elseif ($page === 'schedule'): ?>
                <section class="panel">
                    <div class="panel-heading"><h2>Shop calendar</h2><p><?= escape(shopHoursLabel($hours)) ?> · Philippine time</p></div>
                    <p id="calendar-error" class="notice notice-error" hidden>Calendar could not load. Refresh the page or open Appointments.</p>
                    <div class="calendar-scroll"><div id="shop-calendar" data-opens="<?= escape($hours['opens_at']) ?>" data-closes="<?= escape($hours['closes_at']) ?>" data-days="<?= escape($hours['working_days']) ?>"></div></div>
                    <noscript><p class="muted">Enable JavaScript to view the calendar grid. <a class="text-link" href="index.php?page=requests">Open appointments</a>.</p></noscript>
                </section>
            <?php elseif ($page === 'team'): ?>
                <?php teamScreen($db, $page, $listCriteria); ?>
            <?php elseif ($page === 'book'): ?>
                <?php bookingForm($page, $serviceList, $hours); ?>
            <?php else: ?>
                <?php appointmentListScreen($db, $user, $page, $listCriteria, $hours); ?>
            <?php endif ?>
        </main>
    </div>
<?php endif ?>
</body>
</html>
