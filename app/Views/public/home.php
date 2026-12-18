<section class="hero">
    <img class="hero-media" src="<?= e(asset('images/rto-hero.jpg')) ?>" alt="Modern SUV inside a premium vehicle service centre">
    <div class="hero-shade"></div>
    <div class="public-container hero-inner">
        <div class="hero-copy">
            <span class="eyebrow light"><span class="eyebrow-line"></span> DIGITAL RTO SERVICE DESK</span>
            <h1>Move forward.<br><em>We’ll handle the record.</em></h1>
            <p>Vehicle registration, driving licences, appointments and challans—brought together in one clear, professional workflow.</p>
            <div class="hero-actions"><a class="button button-gold" href="<?= e(url('services')) ?>">Explore services <?= icon('arrow', 18) ?></a><a class="button button-glass" href="<?= e(url('book-appointment')) ?>"><?= icon('calendar', 18) ?> Book an appointment</a></div>
            <div class="hero-assurances"><span><?= icon('check', 16) ?> Live status tracking</span><span><?= icon('check', 16) ?> Transparent slot capacity</span><span><?= icon('check', 16) ?> Secure demo records</span></div>
        </div>
        <div class="hero-desk-card"><div class="desk-card-top"><span class="desk-icon"><?= icon('road', 24) ?></span><span class="live-pill"><span class="live-dot"></span> DEMO DESK ONLINE</span></div><strong>Mon–Sat · 09:00–17:00</strong><p>Seven daily slots with live remaining capacity.</p><a href="<?= e(url('track')) ?>">Track an existing record <?= icon('arrow', 16) ?></a></div>
    </div>
</section>
<section class="stats-strip"><div class="public-container stats-grid">
    <div><strong><?= e($stats['applications']) ?></strong><span>Demo applications</span></div><div><strong><?= e($stats['vehicles']) ?></strong><span>Registered vehicles</span></div><div><strong><?= e($stats['licences']) ?></strong><span>Issued licences</span></div><div><strong><?= e($stats['appointments']) ?></strong><span>Service appointments</span></div>
</div></section>
<section class="section public-container" id="services">
    <div class="section-heading split-heading"><div><span class="eyebrow">ONE DESK. EVERY MILE.</span><h2>Services built around<br>real-world routines.</h2></div><p>From the first application to the final record, each step has an owner, a status and a visible history.</p></div>
    <div class="service-grid">
        <a class="service-card" href="<?= e(url('vehicle-application')) ?>"><span class="service-number">01</span><span class="service-icon"><?= icon('car', 28) ?></span><h3>Vehicle registration</h3><p>Submit chassis and vehicle details, follow review and receive a fictional registration record.</p><span class="card-link">Start application <?= icon('arrow', 17) ?></span></a>
        <a class="service-card" href="<?= e(url('licence-application')) ?>"><span class="service-number">02</span><span class="service-icon"><?= icon('licence', 28) ?></span><h3>Driving licences</h3><p>Explore learner, permanent and renewal applications with class details and expiry tracking.</p><span class="card-link">View licence services <?= icon('arrow', 17) ?></span></a>
        <a class="service-card" href="<?= e(url('book-appointment')) ?>"><span class="service-number">03</span><span class="service-icon"><?= icon('calendar', 28) ?></span><h3>Appointments</h3><p>Choose a future slot, see remaining capacity and cancel with an automatic slot release.</p><span class="card-link">Find a time <?= icon('arrow', 17) ?></span></a>
        <a class="service-card" href="<?= e(url('challans')) ?>"><span class="service-number">04</span><span class="service-icon"><?= icon('challan', 28) ?></span><h3>Challan desk</h3><p>Review fictional violations, due dates and simulated payments with a single demo receipt.</p><span class="card-link">Open challan desk <?= icon('arrow', 17) ?></span></a>
    </div>
</section>
<section class="document-feature"><div class="public-container document-feature-grid">
    <div class="document-photo"><img src="<?= e(asset('images/rto-documents.jpg')) ?>" alt="Fictional blank records, car key and model car on a burgundy desk"><span class="photo-caption"><?= icon('shield', 16) ?> Generated imagery · Fictional documents</span></div>
    <div class="document-copy"><span class="eyebrow light">LESS CHASING. MORE CLARITY.</span><h2>Your paperwork has<br>a progress path.</h2><p>Every submission creates a reference and timeline. Administrators review the same record, so customers always know what happens next.</p><ul class="check-list"><li><?= icon('check', 18) ?><span><strong>Submit once</strong><small>Validated vehicle or licence details</small></span></li><li><?= icon('check', 18) ?><span><strong>Review visibly</strong><small>Notes, decisions and timestamps in one timeline</small></span></li><li><?= icon('check', 18) ?><span><strong>Receive a demo record</strong><small>Registration, licence or receipt number on approval</small></span></li></ul><a class="button button-gold" href="<?= e(url('register')) ?>">Create your demo profile <?= icon('arrow', 18) ?></a></div>
</div></section>
<section class="section public-container process-section"><div class="section-heading centered"><span class="eyebrow">A SIMPLER ROUTE</span><h2>From application to approval.</h2><p>Four visible stages. No mysterious back-office jumps.</p></div><div class="process-grid">
    <div class="process-card"><span>01</span><div class="process-icon"><?= icon('file', 24) ?></div><h3>Choose a service</h3><p>Start with the vehicle or licence workflow that matches your demo need.</p></div>
    <div class="process-card"><span>02</span><div class="process-icon"><?= icon('shield', 24) ?></div><h3>Submit details</h3><p>Server-side validation checks every required field before a record is created.</p></div>
    <div class="process-card"><span>03</span><div class="process-icon"><?= icon('calendar', 24) ?></div><h3>Reserve a slot</h3><p>Link the application to an appointment with live capacity protection.</p></div>
    <div class="process-card"><span>04</span><div class="process-icon"><?= icon('check', 24) ?></div><h3>Track the outcome</h3><p>Follow every review event and receive a clearly labelled fictional record.</p></div>
</div></section>
<section class="public-container security-banner"><div class="security-icon"><?= icon('shield', 34) ?></div><div><span class="eyebrow light">BUILT FOR LEARNING</span><h2>Professional workflows. Honest boundaries.</h2><p>Prepared queries, role checks, CSRF protection and transactional updates are real. The institution, records and payments are not.</p></div><a class="button button-glass" href="<?= e(url('contact')) ?>">Ask the demo desk <?= icon('arrow', 17) ?></a></section>
