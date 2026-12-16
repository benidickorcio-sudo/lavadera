<?php
require_once __DIR__.'/../includes/auth.php';
client_require_customer();
$name=(string)($_SESSION['full_name']??'Customer');
$machines=[];
try{$machines=client_db()->query('SELECT machine_id,machine_name,machine_type,status,picture FROM washing_machines ORDER BY machine_id')->fetch_all(MYSQLI_ASSOC);}catch(Throwable $e){error_log('Machine page failed: '.$e->getMessage());}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f4f8fb">
    <title>Customer dashboard test | Lavadera</title>
    <link rel="stylesheet" href="<?=base_url('assets/css/bootstrap.css')?>"><link rel="stylesheet" href="<?=base_url('assets/css/global.css')?>"><link rel="stylesheet" href="<?=base_url('assets/css/index.css')?>"><link rel="stylesheet" href="<?=base_url('assets/css/account.css')?>">
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" as="style" onload="this.onload=null;this.rel='stylesheet'"><noscript><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css"></noscript>
</head>
<body class="account-page customer-app home-page landing-page">
    <?php $activePage='machines';include __DIR__.'/../includes/navbar.php'; ?>
    <main class="container account-shell customer-shell">
        <section class="account-welcome customer-welcome">
            <div><p class="account-kicker home-eyebrow">YOUR LAVADERA ACCOUNT</p><h1>Welcome back, <?=client_e($name)?>.</h1><p>Choose a service and any add-ons to place a pending booking. We’ll weigh your laundry and confirm the amount when you arrive.</p></div>
            <button class="customer-welcome-link home-btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#serviceBookingModal">Book a service <i class="bi bi-arrow-up-right" aria-hidden="true"></i></button>
        </section>
        <section class="customer-machine-section" id="machine-status" aria-labelledby="machines-title">
            <div class="customer-machine-section-heading"><div><p class="account-kicker home-eyebrow">SHOP STATUS</p><h2 id="machines-title">Available Machines</h2><p>Availability reflects the latest status set by the shop team.</p></div></div>
            <div id="customer-machine-grid" class="customer-machine-grid" data-url="<?=site_url('api/machines')?>" data-services="<?=site_url('api/services')?>" data-addons="<?=site_url('api/addons')?>" data-preview="<?=site_url('api/booking-preview')?>" data-book="<?=site_url('api/book')?>" data-image-base="<?=base_url()?>" aria-live="off">
                <?php if(!$machines):?><p class="customer-machine-message">Machine statuses will appear here.</p><?php else:foreach($machines as $machine):$key=strtolower(str_replace(['_','-'],' ',trim((string)$machine['status'])));[$label,$class]=match($key){'available','idle','ready'=>['Available','is-available'],'in use','occupied','running','busy'=>['In use','is-in-use'],'maintenance'=>['Maintenance','is-maintenance'],'offline','error'=>['Offline','is-offline'],default=>['Status unknown','is-unknown']};?>
                    <article class="customer-machine-item"><img class="customer-machine-picture" src="<?=client_e(base_url('img/machine.png'))?>" alt="" loading="lazy"><div class="customer-machine-details"><strong><?=client_e($machine['machine_name']?:'Machine '.$machine['machine_id'])?></strong><span class="customer-machine-type"><?=client_e($machine['machine_type']?:'Laundry machine')?></span><span class="customer-machine-pill <?=client_e($class)?>"><i aria-hidden="true"></i><?=client_e($label)?></span></div></article>
                <?php endforeach;endif ?>
            </div>
            <p id="customer-machine-message" class="customer-machine-footnote" role="status" aria-live="polite">Availability is set by the shop team.</p>
        </section>
        <section class="customer-bottom-note"><span class="customer-bottom-icon"><i class="bi bi-receipt" aria-hidden="true"></i></span><p>Need to check a booking? <a href="<?=site_url('account/orders')?>">Go to your orders</a>.</p></section>
    </main>

    <?php include __DIR__.'/../includes/booking_modal.php'; ?>
    <script src="<?=base_url('assets/js/bootstrap.bundle.js')?>" defer></script><script src="<?=base_url('assets/js/machines.js')?>" defer></script>
</body>
</html>
