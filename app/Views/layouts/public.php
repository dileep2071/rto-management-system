<?php
$route = (string) ($_GET['r'] ?? 'home');
$currentUser = null;
try { $currentUser = Auth::user(); } catch (Throwable $ignored) { }
$active = static fn(string $name): string => $route === $name ? ' active' : '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="RTO Connect is an educational PHP and MySQL mobility-service management simulation with vehicle, licence, appointment and challan workflows.">
    <meta name="theme-color" content="#651f2b">
    <title><?= e($pageTitle ?? 'Mobility services') ?> · RTO Connect</title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body class="public-body">
<a class="skip-link" href="#main-content">Skip to main content</a>
<header class="public-header">
    <div class="public-container nav-wrap">
        <a class="brand" href="<?= e(url('home')) ?>" aria-label="RTO Connect home">
            <img class="brand-emblem" src="<?= e(asset('images/rto-emblem.png')) ?>" alt="">
            <span class="brand-copy"><strong>RTO <span>CONNECT</span></strong><small>MOBILITY SERVICE DESK</small></span>
        </a>
        <button class="icon-button public-menu-button" type="button" data-public-menu aria-label="Toggle navigation" aria-expanded="false" aria-controls="public-navigation"><?= icon('menu') ?></button>
        <nav class="public-nav" id="public-navigation" data-public-nav aria-label="Public navigation">
            <a class="<?= e($active('home')) ?>" href="<?= e(url('home')) ?>">Home</a>
            <a class="<?= e($active('services')) ?>" href="<?= e(url('services')) ?>">Services</a>
            <a class="<?= e($active('track')) ?>" href="<?= e(url('track')) ?>">Track record</a>
            <a class="<?= e($active('contact')) ?>" href="<?= e(url('contact')) ?>">Contact</a>
            <div class="public-nav-account">
                <?php if ($currentUser): ?><a class="button button-small button-outline" href="<?= e(url($currentUser['role'] === 'admin' ? 'admin-dashboard' : 'dashboard')) ?>">Open dashboard <?= icon('arrow', 16) ?></a>
                <?php else: ?><a class="text-link" href="<?= e(url('login')) ?>">Sign in</a><a class="button button-small button-primary" href="<?= e(url('register')) ?>">Create demo profile <?= icon('arrow', 16) ?></a><?php endif; ?>
            </div>
        </nav>
        <div class="nav-actions">
            <?php if ($currentUser): ?><a class="button button-small button-outline" href="<?= e(url($currentUser['role'] === 'admin' ? 'admin-dashboard' : 'dashboard')) ?>">Open dashboard <?= icon('arrow', 16) ?></a>
            <?php else: ?><a class="text-link" href="<?= e(url('login')) ?>">Sign in</a><a class="button button-small button-primary" href="<?= e(url('register')) ?>">Create demo profile <?= icon('arrow', 16) ?></a><?php endif; ?>
        </div>
    </div>
</header>
<?php $publicFlashes = flashes(); if ($publicFlashes): ?><div class="public-container public-flashes"><?php foreach ($publicFlashes as $flash): ?><div class="alert alert-<?= e(statusClass($flash['type'])) ?>" role="status"><?= icon($flash['type'] === 'success' ? 'check' : 'info', 19) ?><p><?= e($flash['message']) ?></p><button type="button" data-dismiss aria-label="Dismiss">×</button></div><?php endforeach; ?></div><?php endif; ?>
<main id="main-content" tabindex="-1"><?= $content ?></main>
<footer class="public-footer">
    <div class="public-container footer-grid">
        <div class="footer-brand"><a class="brand brand-light" href="<?= e(url('home')) ?>"><img class="brand-emblem" src="<?= e(asset('images/rto-emblem.png')) ?>" alt=""><span class="brand-copy"><strong>RTO <span>CONNECT</span></strong><small>MOBILITY SERVICE DESK</small></span></a><p>A clearer way to explore vehicle, licence, appointment and challan workflows.</p><span class="demo-stamp"><?= icon('shield', 16) ?> Educational simulation</span></div>
        <div><h3>Explore</h3><a href="<?= e(url('services')) ?>">All services</a><a href="<?= e(url('track')) ?>">Track a record</a><a href="<?= e(url('register')) ?>">Create a profile</a></div>
        <div><h3>Customer desk</h3><a href="<?= e(url('vehicle-application')) ?>">Vehicle registration</a><a href="<?= e(url('licence-application')) ?>">Driving licence</a><a href="<?= e(url('book-appointment')) ?>">Book a slot</a></div>
        <div class="footer-notice"><h3>Important</h3><p>RTO Connect is a fictional training project. It is not affiliated with any government or transport authority. No official document, real payment or external verification is produced.</p></div>
    </div>
    <div class="public-container footer-bottom"><span>© <?= date('Y') ?> RTO Connect Demo</span><span>PHP · MySQL · Local generated imagery</span></div>
</footer>
</body>
</html>
