<?php
require_once __DIR__.'/../includes/auth.php';client_require_customer();
$activePage='orders';$orders=[];$queryError=false;$machines=[];
try{$machines=client_db()->query('SELECT machine_id,machine_name,machine_type,status,picture FROM washing_machines ORDER BY machine_id')->fetch_all(MYSQLI_ASSOC);}catch(Throwable $e){error_log('Machine list failed: '.$e->getMessage());}
try{$id=(int)$_SESSION['user_id'];$s=client_db()->prepare("SELECT o.*,s.service_name,COALESCE(oa.addon_names,'') addon_names,wm.machine_name washer_name,dm.machine_name dryer_name,COALESCE(sr.rating,0) feedback_rating,sr.review_text feedback_comment FROM laundry_orders o JOIN services s ON s.service_id=o.service_id LEFT JOIN (SELECT order_id,GROUP_CONCAT(addon_name ORDER BY addon_name SEPARATOR ', ') addon_names FROM laundry_order_addons GROUP BY order_id) oa ON oa.order_id=o.order_id LEFT JOIN washing_machines wm ON wm.machine_id=o.washer_machine_id LEFT JOIN washing_machines dm ON dm.machine_id=o.dryer_machine_id LEFT JOIN service_ratings sr ON sr.order_id=o.order_id WHERE o.user_id=? ORDER BY o.created_at DESC,o.order_id DESC");$s->bind_param('i',$id);$s->execute();$orders=$s->get_result()->fetch_all(MYSQLI_ASSOC);}catch(Throwable $e){error_log('Order history failed: '.$e->getMessage());$queryError=true;}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f4f8fb"><title>My orders | Lavadera</title><link rel="stylesheet" href="<?=base_url('assets/css/bootstrap.css')?>"><link rel="stylesheet" href="<?=base_url('assets/css/global.css')?>"><link rel="stylesheet" href="<?=base_url('assets/css/index.css')?>"><link rel="stylesheet" href="<?=base_url('assets/css/account.css')?>"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css"></head>
<body class="account-page customer-app home-page landing-page">
    <?php include __DIR__.'/../includes/navbar.php'; ?>
    <main class="container account-shell customer-shell">
        <section class="account-welcome customer-welcome customer-welcome-compact"><div><p class="account-kicker home-eyebrow">YOUR LAVADERA ACCOUNT</p><h1>My orders</h1><p>Follow your booking, confirmed laundry weight, amount, and processing updates.</p></div><button class="customer-welcome-link home-btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#serviceBookingModal">Book a service <i class="bi bi-arrow-up-right" aria-hidden="true"></i></button></section>
        <?php if($queryError): ?><section class="account-panel"><p class="mb-0">Your order history is temporarily unavailable.</p></section>
        <?php elseif(!$orders): ?><section class="account-card customer-card home-service-card customer-empty-state text-center"><span class="customer-empty-icon"><i class="bi bi-receipt" aria-hidden="true"></i></span><p class="account-kicker home-eyebrow">NO BOOKINGS YET</p><h2>Your order history is empty.</h2><p class="account-muted mt-2">Once you place a booking, its tracking number and status will appear here.</p><a class="btn account-book-button customer-book-button home-btn-primary mt-2" href="<?=site_url('account')?>">Book a service <i class="bi bi-arrow-right" aria-hidden="true"></i></a></section>
        <?php else: ?><div class="customer-orders-list">
            <?php foreach($orders as $order):
                $status=(string)$order['order_status'];$statusClass=match(strtolower($status)){'completed'=>'is-completed','cancelled'=>'is-cancelled','washing','drying','folding','waiting for dryer'=>'is-processing',default=>'is-pending'};
                $steps=['Booking placed','Weight and price confirmed'];if((int)$order['needs_washer']===1)$steps[]='Washing';if((int)$order['needs_dryer']===1)$steps[]='Drying';if((int)$order['needs_folding']===1)$steps[]='Folding';$ready=$order['delivery_method']==='Delivery'?'Ready for Delivery':'Ready for Pickup';$steps[]=$ready;$completionStep=$order['delivery_method']==='Delivery'?'Delivered':'Picked up';$steps[]=$completionStep;$currentIndex=match($status){'Pending'=>0,'Confirmed'=>1,'Washing'=>array_search('Washing',$steps,true)?:1,'Waiting for Dryer'=>array_search('Drying',$steps,true)?:1,'Drying'=>array_search('Drying',$steps,true)?:1,'Folding'=>array_search('Folding',$steps,true)?:1,'Ready for Pickup','Ready for Delivery'=>count($steps)-2,'Completed'=>count($steps)-1,default=>-1};
            ?>
                <article class="account-card customer-card home-service-card customer-order-card">
                    <div class="customer-order-main"><div class="customer-order-heading"><div><p class="account-kicker home-eyebrow">TRACKING NUMBER</p><h2><?=client_e($order['tracking_no'])?></h2></div><span class="customer-order-status <?=client_e($statusClass)?>"><?=client_e($status)?></span></div>
                        <div class="customer-order-details"><span><i class="bi bi-basket2" aria-hidden="true"></i> <?=client_e($order['service_name'])?></span><?php if($order['addon_names']!==''): ?><span><i class="bi bi-plus-circle" aria-hidden="true"></i> <?=client_e($order['addon_names'])?></span><?php endif ?><span><i class="bi bi-box-seam" aria-hidden="true"></i> <?=client_e($order['delivery_method'])?><?= $order['delivery_method']==='Delivery'&&$order['delivery_address']?' · '.client_e($order['delivery_address']):'' ?></span>
                            <?php if($order['washer_name']): ?><span><i class="bi bi-gear" aria-hidden="true"></i> Washer: <?=client_e($order['washer_name'])?></span><?php endif ?><?php if($order['dryer_name']): ?><span><i class="bi bi-gear" aria-hidden="true"></i> Dryer: <?=client_e($order['dryer_name'])?></span><?php endif ?>
                            <?php if($order['queue_position']): ?><span class="customer-queue-position"><i class="bi bi-hourglass-split" aria-hidden="true"></i> Queue position #<?= (int)$order['queue_position'] ?>. <?=max(0,(int)$order['queue_position']-1)?> booking(s) ahead.</span><?php elseif($status==='Pending'): ?><span><i class="bi bi-info-circle" aria-hidden="true"></i> Pending onsite weighing and price confirmation</span><?php elseif($status==='Confirmed'): ?><span><i class="bi bi-check-circle" aria-hidden="true"></i> Weight and price confirmed; tracking started</span><?php endif ?>
                            <?php if($order['weight_load']!==null): ?><span><i class="bi bi-speedometer2" aria-hidden="true"></i> <?=number_format((float)$order['weight_load'],2)?> kg</span><?php endif ?><span><i class="bi bi-calendar3" aria-hidden="true"></i> Booked <?=client_e(date('M j, Y g:i A',strtotime($order['created_at'])))?></span>
                        </div>
                        <?php if($status!=='Cancelled'): ?><ol class="customer-order-progress" aria-label="Order progress"><?php foreach($steps as $index=>$step): ?><li class="<?=$currentIndex>=0&&$index<=$currentIndex?'is-done':''?> <?=$index===$currentIndex?'is-current':''?>"><span><?= $index+1 ?></span><small><?=client_e($step)?></small></li><?php endforeach ?></ol><?php else: ?><p class="customer-order-cancelled-note">This booking was cancelled.</p><?php endif ?>
                    </div>
                    </div>
                    <?php if($status==='Completed'): ?>
                    <div class="customer-order-feedback">
                        <div class="feedback-card">
                            <?php if((int)$order['feedback_rating']>0): ?>
                                <div class="feedback-existing">
                                    <span class="feedback-stars"><?=str_repeat('★',(int)$order['feedback_rating']).str_repeat('☆',5-(int)$order['feedback_rating'])?></span>
                                    <?php if(!empty($order['feedback_comment'])): ?><p class="feedback-comment"><?=client_e($order['feedback_comment'])?></p><?php endif ?>
                                    <span class="feedback-submitted-badge"><i class="bi bi-check-circle" aria-hidden="true"></i> Rating submitted</span>
                                </div>
                            <?php else: ?>
                                <form class="feedback-form" data-order-id="<?= (int)$order['order_id'] ?>" data-tracking="<?=client_e($order['tracking_no'],'attr')?>">
                                    <div class="feedback-heading"><i class="bi bi-chat-left-text" aria-hidden="true"></i> How was your experience with order <strong><?=client_e($order['tracking_no'])?></strong>?</div>
                                    <div class="feedback-stars-input" role="radiogroup" aria-label="Rating">
                                        <input type="radio" name="rating" value="5" id="rating5-<?=(int)$order['order_id']?>" required><label for="rating5-<?=(int)$order['order_id']?>" aria-label="5 stars">★</label>
                                        <input type="radio" name="rating" value="4" id="rating4-<?=(int)$order['order_id']?>" required><label for="rating4-<?=(int)$order['order_id']?>" aria-label="4 stars">★</label>
                                        <input type="radio" name="rating" value="3" id="rating3-<?=(int)$order['order_id']?>" required><label for="rating3-<?=(int)$order['order_id']?>" aria-label="3 stars">★</label>
                                        <input type="radio" name="rating" value="2" id="rating2-<?=(int)$order['order_id']?>" required><label for="rating2-<?=(int)$order['order_id']?>" aria-label="2 stars">★</label>
                                        <input type="radio" name="rating" value="1" id="rating1-<?=(int)$order['order_id']?>" required><label for="rating1-<?=(int)$order['order_id']?>" aria-label="1 star">★</label>
                                    </div>
                                    <label class="form-label">Comments (optional)</label>
                                    <textarea class="form-control" name="review_text" maxlength="300" rows="3" placeholder="Tell us about your experience..."></textarea>
                                    <input type="hidden" name="csrf_token" value="<?=client_e($_SESSION['csrf_token'])?>">
                                    <button type="submit" class="submit-feedback">Submit feedback</button>
                                    <p class="feedback-result mt-2"></p>
                                </form>
                            <?php endif ?>
                        </div>
                    </div>
                    <?php endif ?>
                </article>
            <?php endforeach ?>
        </div><?php endif ?>
    </main>
    <div id="customer-machine-grid" data-url="<?=site_url('api/machines')?>" data-services="<?=site_url('api/services')?>" data-addons="<?=site_url('api/addons')?>" data-preview="<?=site_url('api/booking-preview')?>" data-book="<?=site_url('api/book')?>" data-image-base="<?=base_url()?>" hidden></div>
    <?php include __DIR__.'/../includes/booking_modal.php'; ?>
    <div class="modal fade" id="cancelOrderModal" tabindex="-1" aria-labelledby="cancelOrderTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5" id="cancelOrderTitle">Cancel this booking?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body">Are you sure you want to cancel booking <strong id="cancel-order-tracking"></strong>? This cannot be undone.</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep booking</button><button type="button" class="btn btn-danger" id="confirm-cancel-order">Yes, cancel booking</button></div></div></div></div>
    <div class="modal fade" id="orderMessageModal" tabindex="-1" aria-labelledby="orderMessageTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5" id="orderMessageTitle">Booking update</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body" id="order-message-body"></div><div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button></div></div></div></div>
    <script src="<?=base_url('assets/js/bootstrap.bundle.js')?>" defer></script><script src="<?=base_url('assets/js/machines.js')?>" defer></script><script src="<?=base_url('assets/js/orders.js')?>" defer></script>
</body></html>
