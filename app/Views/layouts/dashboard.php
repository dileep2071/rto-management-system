<?php
$route = (string) ($_GET['r'] ?? 'dashboard');
$currentUser = $user;
$unreadCount = (int) (Database::fetchOne('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0', [$currentUser['id']])['total'] ?? 0);
$isActive = static fn(array $routes): string => in_array($route, $routes, true) ? ' active' : '';
$homeRoute = $currentUser['role'] === 'admin' ? 'admin-dashboard' : 'dashboard';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="RTO Connect educational mobility-service management workspace.">
    <meta name="theme-color" content="#651f2b">
    <title><?= e($pageTitle ?? 'Dashboard') ?> · RTO Connect</title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body class="dashboard-body">
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="app-frame">
    <div class="sidebar-overlay" data-sidebar-close aria-hidden="true"></div>
    <aside class="sidebar" id="app-sidebar" aria-label="Workspace navigation">
        <div class="sidebar-brand"><a class="brand brand-light" href="<?= e(url($homeRoute)) ?>"><img class="brand-emblem" src="<?= e(asset('images/rto-emblem.png')) ?>" alt=""><span class="brand-copy"><strong>RTO <span>CONNECT</span></strong><small><?= $currentUser['role'] === 'admin' ? 'ADMIN CONSOLE' : 'CUSTOMER WORKSPACE' ?></small></span></a><button class="icon-button sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><?= icon('close') ?></button></div>
        <div class="workspace-label"><span><?= $currentUser['role'] === 'admin' ? 'SERVICE OPERATIONS' : 'MY MOBILITY DESK' ?></span><span class="live-dot"></span></div>
        <nav class="sidebar-nav">
            <?php if ($currentUser['role'] === 'admin'): ?>
                <p class="nav-section">Overview</p>
                <a class="nav-link<?= $isActive(['admin-dashboard']) ?>" href="<?= e(url('admin-dashboard')) ?>"><?= icon('grid') ?><span>Command centre</span></a>
                <a class="nav-link<?= $isActive(['admin-reports']) ?>" href="<?= e(url('admin-reports')) ?>"><?= icon('chart') ?><span>Reports & insights</span></a>
                <p class="nav-section">Service desk</p>
                <a class="nav-link<?= $isActive(['admin-applications', 'admin-application']) ?>" href="<?= e(url('admin-applications')) ?>"><?= icon('file') ?><span>Applications</span></a>
                <a class="nav-link<?= $isActive(['admin-appointments']) ?>" href="<?= e(url('admin-appointments')) ?>"><?= icon('calendar') ?><span>Appointments</span></a>
                <a class="nav-link<?= $isActive(['admin-challans', 'admin-new-challan', 'admin-challan-details']) ?>" href="<?= e(url('admin-challans')) ?>"><?= icon('challan') ?><span>Challans</span></a>
                <p class="nav-section">Records</p>
                <a class="nav-link<?= $isActive(['admin-customers', 'admin-customer']) ?>" href="<?= e(url('admin-customers')) ?>"><?= icon('users') ?><span>Customers</span></a>
                <a class="nav-link<?= $isActive(['admin-vehicles']) ?>" href="<?= e(url('admin-vehicles')) ?>"><?= icon('car') ?><span>Vehicle registry</span></a>
                <a class="nav-link<?= $isActive(['admin-licences']) ?>" href="<?= e(url('admin-licences')) ?>"><?= icon('licence') ?><span>Licence registry</span></a>
                <p class="nav-section">Configuration</p>
                <a class="nav-link<?= $isActive(['admin-messages']) ?>" href="<?= e(url('admin-messages')) ?>"><?= icon('mail') ?><span>Support inbox</span></a>
                <a class="nav-link<?= $isActive(['admin-settings']) ?>" href="<?= e(url('admin-settings')) ?>"><?= icon('settings') ?><span>Office settings</span></a>
                <a class="nav-link<?= $isActive(['admin-activity']) ?>" href="<?= e(url('admin-activity')) ?>"><?= icon('clock') ?><span>Activity log</span></a>
            <?php else: ?>
                <p class="nav-section">Overview</p>
                <a class="nav-link<?= $isActive(['dashboard']) ?>" href="<?= e(url('dashboard')) ?>"><?= icon('grid') ?><span>Dashboard</span></a>
                <a class="nav-link<?= $isActive(['applications', 'application-details', 'application-edit']) ?>" href="<?= e(url('applications')) ?>"><?= icon('file') ?><span>My applications</span></a>
                <a class="nav-link<?= $isActive(['appointments', 'book-appointment']) ?>" href="<?= e(url('appointments')) ?>"><?= icon('calendar') ?><span>Appointments</span></a>
                <a class="nav-link<?= $isActive(['challans', 'challan-details']) ?>" href="<?= e(url('challans')) ?>"><?= icon('challan') ?><span>My challans</span></a>
                <p class="nav-section">New service</p>
                <a class="nav-link<?= $isActive(['vehicle-application']) ?>" href="<?= e(url('vehicle-application')) ?>"><?= icon('car') ?><span>Register vehicle</span></a>
                <a class="nav-link<?= $isActive(['licence-application']) ?>" href="<?= e(url('licence-application')) ?>"><?= icon('licence') ?><span>Apply for licence</span></a>
                <a class="nav-link<?= $isActive(['book-appointment']) ?>" href="<?= e(url('book-appointment')) ?>"><?= icon('plus') ?><span>Book a slot</span></a>
                <p class="nav-section">My records</p>
                <a class="nav-link<?= $isActive(['vehicles']) ?>" href="<?= e(url('vehicles')) ?>"><?= icon('car') ?><span>My vehicles</span></a>
                <a class="nav-link<?= $isActive(['licences']) ?>" href="<?= e(url('licences')) ?>"><?= icon('licence') ?><span>My licences</span></a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-bottom"><div class="simulation-note"><?= icon('info', 18) ?><div><strong>Simulation only</strong><span>No official records or real payments.</span></div></div><a class="sidebar-profile<?= $isActive(['profile']) ?>" href="<?= e(url('profile')) ?>"><span class="avatar avatar-small"><?= e(initials($currentUser['name'])) ?></span><span><strong><?= e($currentUser['name']) ?></strong><small><?= e(ucfirst($currentUser['role'])) ?> account</small></span><?= icon('settings', 17) ?></a></div>
    </aside>
    <div class="workspace">
        <header class="topbar"><div class="topbar-title"><button class="icon-button menu-toggle" type="button" data-sidebar-open aria-label="Open navigation" aria-controls="app-sidebar"><?= icon('menu') ?></button><div><span class="eyebrow">RTO CONNECT / <?= $currentUser['role'] === 'admin' ? 'ADMIN' : 'CUSTOMER' ?></span><strong><?= e($pageTitle ?? 'Dashboard') ?></strong></div></div><div class="topbar-actions"><span class="environment-pill"><span class="live-dot"></span> Demo environment</span><a class="icon-button notification-button" href="<?= e(url('notifications')) ?>" aria-label="Notifications, <?= $unreadCount ?> unread"><?= icon('bell') ?><?php if ($unreadCount): ?><span class="notification-count"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span><?php endif; ?></a><form method="post" action="<?= e(url('logout')) ?>"><?= csrfField() ?><button class="icon-button" type="submit" aria-label="Sign out" title="Sign out"><?= icon('logout') ?></button></form></div></header>
        <main class="main-content" id="main-content" tabindex="-1">
            <?php foreach (flashes() as $flash): ?><div class="alert alert-<?= e(statusClass($flash['type'])) ?>" role="status"><?= icon($flash['type'] === 'success' ? 'check' : 'info', 19) ?><p><?= e($flash['message']) ?></p><button type="button" data-dismiss aria-label="Dismiss">×</button></div><?php endforeach; ?>
            <?= $content ?>
            <footer class="app-footer"><span>© <?= date('Y') ?> RTO Connect educational simulation</span><span>PHP · MySQL · Fictional mobility records</span></footer>
        </main>
    </div>
</div>
</body>
</html>
