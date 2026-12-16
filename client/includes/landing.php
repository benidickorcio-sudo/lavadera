<?php
$landingMachines=[];
try{$landingDb()->query("UPDATE washing_machines m SET m.status='In Use',m.cycle_started_at=COALESCE(m.cycle_started_at,CURRENT_TIMESTAMP),m.cycle_finished_at=NULL WHERE m.status<> 'Maintenance' AND (m.sensor_vibration_active=1 OR EXISTS (SELECT 1 FROM laundry_orders o WHERE o.machine_id=m.machine_id AND o.order_status IN ('Washing','Drying')));");$landingDb()->query("UPDATE washing_machines m SET m.status='Available',m.cycle_started_at=NULL,m.cycle_finished_at=NULL WHERE m.status='In Use' AND m.sensor_vibration_active=0 AND NOT EXISTS (SELECT 1 FROM laundry_orders o WHERE o.machine_id=m.machine_id AND o.order_status IN ('Washing','Drying'))");$landingMachines=$landingDb()->query("SELECT m.machine_id,m.machine_name,m.machine_type,m.status,m.picture,(SELECT COUNT(*) FROM laundry_orders o WHERE o.machine_id=m.machine_id AND o.order_status NOT IN ('Completed','Cancelled')) reservation_count FROM washing_machines m ORDER BY m.machine_id")->fetch_all(MYSQLI_ASSOC);}catch(Throwable $e){error_log('Landing machine availability failed: '.$e->getMessage());}
$landingAvailableCount=0;
foreach($landingMachines as $landingMachine){if(in_array(strtolower(str_replace(['_','-'],' ',trim((string)($landingMachine['status']??'')))),['available','idle','ready'],true))$landingAvailableCount++;}
$landingReviews=[];
try{$landingReviews=$landingDb()->query("SELECT o.feedback_rating,o.feedback_comment,o.feedback_at,u.full_name,s.service_name FROM laundry_orders o JOIN users u ON u.user_id=o.user_id JOIN services s ON s.service_id=o.service_id WHERE o.order_status='Completed' AND o.feedback_rating IS NOT NULL ORDER BY o.feedback_at DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);}catch(Throwable $e){error_log('Landing reviews unavailable: '.$e->getMessage());}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#f4f8fb">
    <meta name="description" content="Lavadera Laundry Shop: laundry services, clear prices, and a preview of machine availability.">
    <title>Lavadera Laundry Shop | Laundry, made easier</title>
    <link rel="stylesheet" href="<?= $landingAsset('assets/css/bootstrap.css') ?>">
    <link rel="stylesheet" href="<?= $landingAsset('assets/css/global.css') ?>">
    <link rel="stylesheet" href="<?= $landingAsset('assets/css/index.css') ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <script defer src="<?= $landingAsset('assets/js/bootstrap.bundle.js') ?>"></script>
    <script defer src="<?= $landingAsset('assets/js/index.js') ?>"></script>
</head>
<body class="home-page landing-page">
    <header class="home-header landing-header">
        <nav class="navbar home-navbar container landing-navbar" aria-label="Main navigation">
            <a class="home-brand landing-brand" href="<?= $landingSiteUrl('/') ?>"><img src="<?= $landingAsset('img/logo.jpg') ?>" class="landing-navbar-logo" alt="Lavadera Laundry Shop"><span>Lavadera<span class="home-brand-period">.</span></span></a>
            <div class="landing-nav-center"><a href="#machines">Machines</a><a href="#services">Services</a><?php if($landingReviews): ?><a href="#reviews">Reviews</a><?php endif ?><a href="#about">About</a></div>
            <div class="home-nav-actions landing-nav-actions">
                <?php if ($landingIsSignedIn): ?><a class="home-nav-signin" href="<?= $landingSiteUrl('account') ?>"><?= $isAdmin ? 'Admin dashboard' : 'My account' ?></a><?php else: ?><a class="home-nav-signin" href="<?= $landingSiteUrl('login') ?>">Login</a><a class="home-nav-cta" href="<?= $landingSiteUrl('signup') ?>">Create account <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a><?php endif ?>
            </div>
        </nav>
    </header>

    <main>
                <section class="landing-hero" aria-labelledby="hero-title">
            <img class="landing-cover" src="<?= $landingAsset('img/cover-photo.jpg') ?>" alt="Lavadera Laundry Shop" fetchpriority="high">
            <div class="landing-hero-wash" aria-hidden="true"></div>
            <div class="container landing-hero-grid">
                <div class="landing-hero-copy">
                    <p class="landing-kicker"><span></span> LAVADERA LAUNDRY SHOP</p>
                    <h1 id="hero-title">Fresh laundry.<br><em>More time for you.</em></h1>
                    <p class="landing-intro">Explore laundry services, review prices, and check live machine availability before you visit.</p>
                    <div class="landing-hero-actions"><a class="home-btn-primary" href="#services">Explore services <i class="bi bi-arrow-right" aria-hidden="true"></i></a><span class="landing-action-note">Thoughtful care for every load.</span></div>
                    <div class="landing-hero-index"><span>01</span><span class="landing-index-rule"></span><span>WASH · DRY · FOLD</span></div>
                </div>
                <div class="landing-machine-wrap"><img class="landing-machine" src="<?= $landingAsset('img/machine.png') ?>" alt="Commercial washing machines at Lavadera Laundry Shop"><div class="landing-machine-label"><span class="landing-caption-mark"><i class="bi bi-droplet-half" aria-hidden="true"></i></span><span><strong>Care you can count on</strong><small>See our services and pricing below.</small></span></div></div>
            </div>
            <div class="landing-ticker" aria-label="Lavadera laundry services"><div class="container"><span>WASH &amp; FOLD</span><i class="bi bi-droplet-fill" aria-hidden="true"></i><span>BEDDING CARE</span><i class="bi bi-droplet-fill" aria-hidden="true"></i><span>OPTIONAL EXTRAS</span><i class="bi bi-droplet-fill" aria-hidden="true"></i><span>MACHINE STATUS</span></div></div>
        </section>
        <section class="machine-availability" id="machines" aria-labelledby="machines-title">
    <div class="container">
        <div class="availability-heading">
            <div>
                <p class="landing-kicker"><span></span> MACHINE AVAILABILITY</p>
                <h2 id="machines-title">Machine status at a glance.</h2>
                <p class="availability-intro">Check the status of each machine before you visit.</p>
            </div>
            <div class="availability-readout">
                <span class="availability-refresh-label"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Auto-refreshes every 5 seconds</span>
                <strong id="availability-count"><?= count($landingMachines) ? (int)$landingAvailableCount.' of '.count($landingMachines).' available' : 'Loading machines…' ?></strong>
                <span id="availability-updated"><?= count($landingMachines) ? 'Showing latest saved status' : 'Waiting for the first update' ?></span>
            </div>
        </div>
        <div id="machine-availability-grid" class="availability-grid" data-url="<?= $landingSiteUrl('api/machines') ?>" data-image-base="<?= $landingAsset() ?>" data-has-snapshot="<?= $landingMachines ? 'true' : 'false' ?>" aria-live="off">
            <?php if(!$landingMachines): ?>
                <p class="availability-empty">Loading machine status…</p>
            <?php else: foreach($landingMachines as $machine):
                $statusKey=strtolower(str_replace(['_','-'],' ',trim((string)($machine['status']??''))));
                [$statusLabel,$statusClass]=match($statusKey){'available','idle','ready'=>['Available','is-available'],'in use','occupied','running','busy'=>['In use','is-in-use'],'maintenance'=>['Maintenance','is-maintenance'],'offline','error'=>['Offline','is-offline'],default=>['Status unknown','is-unknown']};
                $machineId=(string)($machine['machine_id']??'');
            ?>
                <article class="availability-card">
                    <div class="availability-picture-wrap"><img class="availability-picture" src="<?= $landingEscape($landingAsset('img/machine.png')) ?>" alt="" loading="lazy"><span class="availability-status <?= $landingEscape($statusClass) ?>"><i aria-hidden="true"></i><?= $landingEscape($statusLabel) ?></span></div>
                    <div class="availability-card-copy"><p class="availability-unit">MACHINE <?= $landingEscape(str_pad($machineId,2,'0',STR_PAD_LEFT)) ?></p><h3><?= $landingEscape($machine['machine_name']?:'Machine '.$machineId) ?></h3><p class="availability-type">Washer / Dryer</p><?php if(!empty($machine['reservation_count'])): ?><p class="availability-type"><?= (int)$machine['reservation_count'] ?> reservation<?= (int)$machine['reservation_count']===1?'':'s' ?> in queue</p><?php endif ?></div>
                </article>
            <?php endforeach; endif ?>
        </div>
        <p id="availability-message" class="availability-preview-note" role="status" aria-live="polite">Status shown here comes from the machine records in the database.</p>
    </div>
</section>
<section class="landing-services section-padding" id="services" aria-labelledby="services-title">
            <div class="container">
                <div class="landing-section-head" id="pricing">
                    <div><p class="landing-kicker"><span></span> THE SERVICE MENU</p><h2 id="services-title">Laundry care,<br><em>your way.</em></h2></div>
                    <p>Start with the kind of laundry you have. Compare the service details and pricing, then choose any extras you need.</p>
                </div>
                <div id="services-list" class="row g-3 landing-service-grid" data-url="<?= $landingSiteUrl('api/services') ?>" aria-live="polite"><p class="home-catalog-status">Loading services…</p></div>
                <div class="landing-extras">
                    <div class="landing-extras-title"><span class="landing-extras-icon"><i class="bi bi-plus-lg" aria-hidden="true"></i></span><span><small>THE FINISHING TOUCH</small><strong>Optional extras</strong></span></div>
                    <div id="service-addons-list" class="home-addons-list" data-url="<?= $landingSiteUrl('api/addons') ?>" aria-live="polite"><p class="home-catalog-status">Loading extras…</p></div>
                </div>
            </div>
        </section>

        <?php if($landingReviews): ?><section class="landing-reviews section-padding" id="reviews" aria-labelledby="reviews-title"><div class="container"><div class="landing-section-head"><div><p class="landing-kicker"><span></span> CUSTOMER REVIEWS</p><h2 id="reviews-title">From our customers.</h2></div><p>Reviews shared after completed laundry orders.</p></div><div class="row g-3"><?php foreach($landingReviews as $review): ?><div class="col-md-6 col-xl-4"><article class="home-service-card p-4 h-100"><p class="mb-2" aria-label="<?= (int)$review['feedback_rating'] ?> out of 5 stars" style="color:#d39a36;letter-spacing:.12em"><?= str_repeat('★',(int)$review['feedback_rating']).str_repeat('☆',5-(int)$review['feedback_rating']) ?></p><h3 class="h5"><?= $landingEscape($review['full_name']) ?></h3><p><?= $landingEscape($review['feedback_comment'] ?: 'Rated the service '.$review['feedback_rating'].' out of 5.') ?></p><small><?= $landingEscape($review['service_name']) ?> · <?= $landingEscape(date('M j, Y',strtotime($review['feedback_at']))) ?></small></article></div><?php endforeach ?></div></div></section><?php endif ?>

        <section class="landing-process" id="about" aria-labelledby="process-title">
            <div class="container landing-process-layout">
                <div class="landing-process-intro"><p class="landing-kicker"><span></span> SIMPLE FROM THE START</p><h2 id="process-title">Laundry care,<br><em>made simple.</em></h2><p>Explore the services and check live machine availability. Create an account to get started with Lavadera.</p><a class="landing-underlined-link" href="<?= $landingSiteUrl($landingIsSignedIn ? 'account' : 'signup') ?>"><?= $landingIsSignedIn ? ($isAdmin ? 'Open admin dashboard' : 'Open your account') : 'Set up your account' ?> <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></div>
                <div class="landing-process-list">
                    <article><span>01</span><div><h3>Explore the services</h3><p>Review the laundry options and pricing above.</p></div><b aria-hidden="true"><i class="bi bi-arrow-right"></i></b></article>
                    <article><span>02</span><div><h3>Check machine status</h3><p>See machine availability from the latest database update.</p></div><b aria-hidden="true"><i class="bi bi-arrow-right"></i></b></article>
                    <article><span>03</span><div><h3>Create an account</h3><p>Sign up to get started with Lavadera.</p></div><b aria-hidden="true"><i class="bi bi-check2"></i></b></article>
                </div>
            </div>
        </section>

        <section class="landing-booking">
            <div class="container landing-booking-inner"><div><p class="landing-kicker"><span></span> LAVADERA LAUNDRY SHOP</p><h2>Laundry information,<br><em>at a glance.</em></h2></div><div><p>Explore the services and check the machine status board, refreshed from the shop database every five seconds.</p><a class="landing-booking-link" href="<?= $landingSiteUrl($landingIsSignedIn ? 'account' : 'signup') ?>"><?= $landingIsSignedIn ? ($isAdmin ? 'Open admin dashboard' : 'Open your account') : 'Create an account' ?> <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></div><span class="landing-booking-seal" aria-hidden="true"><i class="bi bi-droplet-half"></i></span></div>
        </section>
    </main>

    <footer class="landing-footer"><div class="container landing-footer-inner"><a class="home-brand landing-brand" href="<?= $landingSiteUrl('/') ?>"><img src="<?= $landingAsset('img/logo.jpg') ?>" class="landing-navbar-logo" alt="Lavadera Laundry Shop"><span>Lavadera<span class="home-brand-period">.</span></span></a><span>Thoughtful laundry care for everyday life.</span><nav aria-label="Footer navigation"><a href="#services">Services</a><a href="#about">How it works</a><a href="<?= $landingSiteUrl($landingIsSignedIn ? 'account' : 'login') ?>"><?= $landingIsSignedIn ? ($isAdmin ? 'Admin dashboard' : 'My account') : 'Sign in' ?></a></nav><small>© <?= date('Y') ?> Lavadera Laundry Shop</small></div></footer>
</body>
</html>













