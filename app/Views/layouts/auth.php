<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Sign in to the fictional RTO Connect mobility-service workspace.">
    <meta name="theme-color" content="#651f2b">
    <title><?= e($pageTitle ?? 'Account') ?> · RTO Connect</title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body class="auth-body">
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="auth-shell">
    <aside class="auth-visual" aria-label="RTO document services">
        <img src="<?= e(asset('images/rto-documents.jpg')) ?>" alt="Fictional vehicle documents, a car key and a model car on a burgundy desk">
        <div class="auth-visual-overlay"></div>
        <a class="brand brand-light auth-brand" href="<?= e(url('home')) ?>"><img class="brand-emblem" src="<?= e(asset('images/rto-emblem.png')) ?>" alt=""><span class="brand-copy"><strong>RTO <span>CONNECT</span></strong><small>MOBILITY SERVICE DESK</small></span></a>
        <div class="auth-visual-copy"><span class="eyebrow light">YOUR RECORDS, IN ONE PLACE</span><h2>Every journey<br>starts with clarity.</h2><p>Track applications, reserve a service slot and explore every status change in one fictional workspace.</p><div class="auth-proof"><span><?= icon('shield', 18) ?> Role-protected records</span><span><?= icon('clock', 18) ?> Transparent timelines</span></div></div>
        <small class="auth-image-note">Generated demonstration imagery · No official documents</small>
    </aside>
    <main class="auth-main" id="main-content" tabindex="-1">
        <div class="auth-top"><a href="<?= e(url('home')) ?>">← Back to website</a><span>Educational demo</span></div>
        <div class="auth-form-wrap">
            <?php foreach (flashes() as $flash): ?><div class="alert alert-<?= e(statusClass($flash['type'])) ?>" role="status"><?= icon($flash['type'] === 'success' ? 'check' : 'info', 19) ?><p><?= e($flash['message']) ?></p><button type="button" data-dismiss aria-label="Dismiss">×</button></div><?php endforeach; ?>
            <?= $content ?>
        </div>
        <div class="auth-footer">© <?= date('Y') ?> RTO Connect · Fictional records only</div>
    </main>
</div>
</body>
</html>
