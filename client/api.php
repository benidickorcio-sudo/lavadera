<?php
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/order_workflow.php';
$action=(string)($_GET['action']??'');
$method=$_SERVER['REQUEST_METHOD']??'GET';
header('Cache-Control: no-store, no-cache, must-revalidate');
if($method==='OPTIONS'){header('Access-Control-Allow-Methods: GET, POST, OPTIONS');header('Access-Control-Allow-Headers: Content-Type, X-Device-Key');http_response_code(204);exit;}
function api_json(array $body,int $status=200):never{http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
try{
    $db=client_db();
    if($method==='GET'&&$action==='services'){$rows=$db->query('SELECT service_id,service_name,laundry_category,price,pricing_unit,description,estimated_time_minutes FROM services WHERE is_active=1 ORDER BY service_id')->fetch_all(MYSQLI_ASSOC);api_json($rows);}
    if($method==='GET'&&$action==='addons'){$rows=$db->query('SELECT addon_id,addon_name,price FROM service_addons WHERE is_active=1 ORDER BY addon_id')->fetch_all(MYSQLI_ASSOC);api_json($rows);}
    if($method==='GET'&&$action==='machines'){lavadera_synchronize_machine_statuses($db);$rows=$db->query("SELECT m.machine_id,m.machine_name,m.machine_type,m.status,m.picture,(SELECT COUNT(*) FROM laundry_orders o WHERE o.machine_id=m.machine_id AND o.order_status NOT IN ('Completed','Cancelled')) reservation_count FROM washing_machines m ORDER BY m.machine_id")->fetch_all(MYSQLI_ASSOC);api_json($rows);}
    if($method==='GET'&&$action==='order-updates'){
        client_require_customer();$uid=(int)$_SESSION['user_id'];$s=$db->prepare("SELECT o.order_id,o.tracking_no,o.order_status,o.weight_load,o.total_price,o.queue_position,o.feedback_rating,o.feedback_prompt_dismissed_at,o.delivery_method,s.service_name FROM laundry_orders o JOIN services s ON s.service_id=o.service_id WHERE o.user_id=? ORDER BY o.created_at DESC,o.order_id DESC");$s->bind_param('i',$uid);$s->execute();api_json($s->get_result()->fetch_all(MYSQLI_ASSOC));
    }
    if($method==='POST'&&$action==='feedback'){
        client_require_customer();client_csrf_check();$rating=(int)($_POST['rating']??0);$comment=trim((string)($_POST['comment']??''));$orderId=(int)($_POST['order_id']??0);
        if(strlen($comment)>300)api_json(['success'=>false,'message'=>'Review must be 300 characters or fewer.'],400);
        if(!lavadera_save_order_feedback($db,$orderId,(int)$_SESSION['user_id'],$rating,$comment))api_json(['success'=>false,'message'=>'This completed order has already been reviewed or is not eligible.'],409);
        api_json(['success'=>true,'message'=>'Thank you for your review.']);
    }
    if($method==='POST'&&$action==='feedback-dismiss'){
        client_require_customer();client_csrf_check();$orderId=(int)($_POST['order_id']??0);$uid=(int)$_SESSION['user_id'];
        if($orderId<1)api_json(['success'=>false,'message'=>'Choose a valid completed order.'],400);
        $s=$db->prepare("UPDATE laundry_orders SET feedback_prompt_dismissed_at=COALESCE(feedback_prompt_dismissed_at,NOW()) WHERE order_id=? AND user_id=? AND order_status='Completed' AND feedback_rating IS NULL");$s->bind_param('ii',$orderId,$uid);$s->execute();
        api_json(['success'=>true]);
    }
    if($method==='GET'&&$action==='booking-preview'){lavadera_synchronize_machine_statuses($db);
        $serviceId=(int)($_GET['service_id']??0);$s=$db->prepare('SELECT service_name FROM services WHERE service_id=? AND is_active=1');$s->bind_param('i',$serviceId);$s->execute();$service=$s->get_result()->fetch_assoc();if(!$service)api_json(['success'=>false,'message'=>'Choose an active service.'],404);
        $name=strtolower((string)$service['service_name']);$needsWasher=str_contains($name,'wash');$needsDryer=str_contains($name,'dry');if(!$needsWasher&&!$needsDryer)api_json(['success'=>false,'message'=>'This service is not configured for washing or drying.'],422);$machine=lavadera_next_available_machine($db);$available=$machine!==null;$position=$available?(int)$machine['reservation_count']+1:null;$ahead=$position===null?0:max(0,$position-1);api_json(['success'=>true,'available'=>$available,'queue_ahead'=>$ahead,'queue_position'=>$position,'machine_name'=>$machine['machine_name']??null,'requirements_label'=>'One washer/dryer machine']);
    }
    if($method==='POST'&&$action==='telemetry'){
        $expected=(string)(getenv('SENSOR_API_KEY')?:'');$provided=(string)($_SERVER['HTTP_X_DEVICE_KEY']??'');if($expected===''||$provided===''||!hash_equals($expected,$provided))api_json(['success'=>false,'message'=>'Unauthorized device.'],401);
        $body=json_decode(file_get_contents('php://input'),true);$machineId=(int)($body['machine_id']??0);if(!is_array($body)||$machineId<1||$machineId>4||!isset($body['vibration_active'])||!is_bool($body['vibration_active']))api_json(['success'=>false,'message'=>'machine_id (1–4) and boolean vibration_active are required.'],400);
        $db->begin_transaction();
        try{
            $s=$db->prepare('SELECT status,sensor_vibration_active FROM washing_machines WHERE machine_id=? FOR UPDATE');$s->bind_param('i',$machineId);$s->execute();$machine=$s->get_result()->fetch_assoc();if(!$machine)throw new DomainException('Machine is not registered.');
            $v=$body['vibration_active']?1:0;$was=(int)$machine['sensor_vibration_active'];$falling=$v===0&&$was===1;
            $s=$db->prepare('UPDATE washing_machines SET sensor_last_seen_at=CURRENT_TIMESTAMP,sensor_vibration_active=? WHERE machine_id=?');$s->bind_param('ii',$v,$machineId);$s->execute();
            $headQuery=$db->prepare("SELECT order_id,user_id,tracking_no,order_status,needs_washer,needs_dryer,needs_folding,delivery_method,total_price FROM laundry_orders WHERE machine_id=? AND order_status NOT IN ('Completed','Cancelled') ORDER BY created_at,order_id LIMIT 1 FOR UPDATE");$headQuery->bind_param('i',$machineId);$headQuery->execute();$order=$headQuery->get_result()->fetch_assoc();$changedOrder=false;$finished=false;
            if($order&&$order['total_price']!==null&&in_array($order['order_status'],['Confirmed','Washing','Drying'],true)&&$machine['status']!=='Maintenance'){
                $current=(string)$order['order_status'];$next=null;
                if($v===1&&in_array($current,['Confirmed','Drying'],true)&&$machine['status']==='Available'){
                    $next=$current==='Confirmed'?((int)$order['needs_washer']===1?'Washing':'Drying'):'Drying';
                    $orderId=(int)$order['order_id'];$u=$db->prepare('UPDATE laundry_orders SET order_status=? WHERE order_id=?');$u->bind_param('si',$next,$orderId);$u->execute();$changedOrder=$u->affected_rows>0;
                    $u=$db->prepare("UPDATE washing_machines SET status='In Use',cycle_started_at=CURRENT_TIMESTAMP,cycle_finished_at=NULL WHERE machine_id=? AND status='Available'");$u->bind_param('i',$machineId);$u->execute();
                    if($changedOrder)lavadera_order_notice($db,(int)$order['user_id'],$orderId,'Laundry cycle started','Your order '.$order['tracking_no'].' is now '.$next.'.');
                }elseif($falling&&$machine['status']==='In Use'&&in_array($current,['Washing','Drying'],true)){
                    $ready=$order['delivery_method']==='Delivery'?'Ready for Delivery':'Ready for Pickup';
                    if($current==='Washing')$next=(int)$order['needs_dryer']===1?'Drying':((int)$order['needs_folding']===1?'Folding':$ready);
                    else $next=(int)$order['needs_folding']===1?'Folding':$ready;
                    $orderId=(int)$order['order_id'];$u=$db->prepare('UPDATE laundry_orders SET order_status=? WHERE order_id=?');$u->bind_param('si',$next,$orderId);$u->execute();$changedOrder=$u->affected_rows>0;
                    $u=$db->prepare("UPDATE washing_machines SET status='Available',cycle_finished_at=CURRENT_TIMESTAMP,cycle_started_at=NULL WHERE machine_id=? AND status='In Use'");$u->bind_param('i',$machineId);$u->execute();$finished=true;
                    if($changedOrder)lavadera_order_notice($db,(int)$order['user_id'],$orderId,'Laundry cycle finished','Your order '.$order['tracking_no'].' has finished '.strtolower($current).'. Next step: '.$next.'.');
                }
            }
            $db->commit();api_json(['success'=>true,'machine_id'=>$machineId,'status'=>$machine['status'],'vibration_active'=>(bool)$v,'cycle_finished'=>$finished,'order_updated'=>$changedOrder]);
        }catch(Throwable $e){$db->rollback();if($e instanceof DomainException)api_json(['success'=>false,'message'=>$e->getMessage()],404);throw $e;}
    }
    if($method==='POST'&&$action==='book'){
        client_require_customer();client_csrf_check();$serviceId=(int)($_POST['service_id']??0);$deliveryMethod=(string)($_POST['delivery_method']??'Pickup');$address=trim((string)($_POST['delivery_address']??''));$request=lavadera_sanitize_request((string)($_POST['customer_request']??''));$userId=(int)$_SESSION['user_id'];
        if($serviceId<1||!in_array($deliveryMethod,['Pickup','Delivery'],true)||($deliveryMethod==='Delivery'&&$address===''))api_json(['success'=>false,'message'=>'Choose a service and a valid pickup or delivery option.'],400);
        $rawAddons=$_POST['addon_ids']??[];$addonIds=is_array($rawAddons)?array_values(array_unique(array_filter(array_map('intval',$rawAddons),static fn($id)=>$id>0))):[];
        $db->begin_transaction();
        try{
            $s=$db->prepare('SELECT service_name FROM services WHERE service_id=? AND is_active=1 FOR UPDATE');$s->bind_param('i',$serviceId);$s->execute();$service=$s->get_result()->fetch_assoc();if(!$service)throw new DomainException('That service is no longer available. Refresh the page and choose another service.');
            $serviceName=strtolower((string)$service['service_name']);$needsWasher=str_contains($serviceName,'wash')?1:0;$needsDryer=str_contains($serviceName,'dry')?1:0;$needsFolding=str_contains($serviceName,'fold')?1:0;if(!$needsWasher&&!$needsDryer)throw new DomainException('This service is not configured for washing or drying.');$lane='Machine';
            lavadera_assign_queued_orders($db);$machine=lavadera_next_available_machine($db);$tracking='LAV-'.strtoupper(bin2hex(random_bytes(3)));$machineId=$machine?(int)$machine['machine_id']:null;if($machine){$queuePosition=(int)$machine['reservation_count']+1;$queueLane='Machine:'.$machineId;}else{$waiting=(int)$db->query("SELECT COUNT(*) n FROM laundry_orders WHERE machine_id IS NULL AND queue_lane='Machine' AND order_status NOT IN ('Completed','Cancelled')")->fetch_assoc()['n'];$queuePosition=$waiting+1;$queueLane='Machine';}$washerId=$needsWasher?$machineId:null;$dryerId=$needsDryer?$machineId:null;
            $schedDate=$_POST['sched_date']??'';$schedTime=$_POST['sched_time']??'';$schedDateTime=$schedDate&&$schedTime?$schedDate.' '.$schedTime:null;$s=$db->prepare("INSERT INTO laundry_orders(tracking_no,user_id,service_id,machine_id,weight_load,total_price,order_status,delivery_method,delivery_address,washer_machine_id,dryer_machine_id,needs_washer,needs_dryer,needs_folding,queue_lane,queue_position,customer_request,scheduled_at) VALUES(?,?,?, ?,NULL,NULL,'Pending',?,?,?,?,?,?,?,?,?,?,?)");$s->bind_param('siiissiiiiisi',$tracking,$userId,$serviceId,$machineId,$deliveryMethod,$address,$washerId,$dryerId,$needsWasher,$needsDryer,$needsFolding,$queueLane,$queuePosition,$request,$schedDateTime);$s->execute();$orderId=(int)$db->insert_id;
            foreach($addonIds as $addonId){$a=$db->prepare('SELECT addon_name,price FROM service_addons WHERE addon_id=? AND is_active=1');$a->bind_param('i',$addonId);$a->execute();$addon=$a->get_result()->fetch_assoc();if(!$addon)throw new DomainException('One of the selected add-ons is no longer available.');$addonName=(string)$addon['addon_name'];$addonPrice=(float)$addon['price'];$add=$db->prepare('INSERT INTO laundry_order_addons(order_id,addon_id,addon_name,price) VALUES(?,?,?,?)');$add->bind_param('iisd',$orderId,$addonId,$addonName,$addonPrice);$add->execute();}
            lavadera_resequence_queues($db);$db->commit();$aheadCount=max(0,(int)$queuePosition-1);$aheadLabel=$aheadCount.' booking'.($aheadCount===1?'':'s');$machineLabel=$machine?(string)$machine['machine_name']:'the next available machine';$message='Your reservation is #'.$queuePosition.' for '.$machineLabel.' with '.$aheadLabel.' ahead. The machine stays available until staff starts the cycle.';lavadera_order_notice($db,$userId,$orderId,'Machine reserved','Your booking '.$tracking.' has a place in '.$machineLabel.' queue. It will begin processing when staff starts the cycle.');api_json(['success'=>true,'tracking_no'=>$tracking,'queue_position'=>$queuePosition,'machine_name'=>$machineLabel,'message'=>$message]);
        }catch(Throwable $e){$db->rollback();if($e instanceof DomainException)api_json(['success'=>false,'message'=>$e->getMessage()],409);throw $e;}
    }
    if($method==='POST'&&$action==='delete-order'){
        client_require_customer();client_csrf_check();$orderId=(int)($_POST['order_id']??0);$userId=(int)$_SESSION['user_id'];if($orderId<1)api_json(['success'=>false,'message'=>'Choose a valid order.'],400);
        $db->begin_transaction();try{$s=$db->prepare("SELECT tracking_no FROM laundry_orders WHERE order_id=? AND user_id=? AND order_status IN ('Completed','Cancelled') FOR UPDATE");$s->bind_param('ii',$orderId,$userId);$s->execute();$order=$s->get_result()->fetch_assoc();if(!$order)throw new DomainException('Only completed or cancelled orders can be deleted.');$d=$db->prepare("DELETE FROM laundry_orders WHERE order_id=? AND user_id=? AND order_status IN ('Completed','Cancelled')");$d->bind_param('ii',$orderId,$userId);$d->execute();if($d->affected_rows!==1)throw new DomainException('This order could not be deleted.');$db->commit();api_json(['success'=>true,'message'=>'Order '.$order['tracking_no'].' was deleted.']);}catch(Throwable $e){$db->rollback();if($e instanceof DomainException)api_json(['success'=>false,'message'=>$e->getMessage()],409);throw $e;}
    }
    if($method==='POST'&&$action==='cancel-order'){
        client_require_customer();client_csrf_check();$orderId=(int)($_POST['order_id']??0);$userId=(int)$_SESSION['user_id'];if($orderId<1)api_json(['success'=>false,'message'=>'Choose a valid booking to cancel.'],400);
        $db->begin_transaction();try{$s=$db->prepare("SELECT tracking_no FROM laundry_orders WHERE order_id=? AND user_id=? AND order_status='Pending' FOR UPDATE");$s->bind_param('ii',$orderId,$userId);$s->execute();$order=$s->get_result()->fetch_assoc();if(!$order)throw new DomainException('This booking can no longer be cancelled.');$s=$db->prepare("UPDATE laundry_orders SET order_status='Cancelled',queue_position=NULL,queue_lane=NULL,washer_machine_id=NULL,dryer_machine_id=NULL,machine_id=NULL WHERE order_id=? AND user_id=? AND order_status='Pending'");$s->bind_param('ii',$orderId,$userId);$s->execute();if($s->affected_rows!==1)throw new DomainException('This booking can no longer be cancelled.');lavadera_assign_queued_orders($db);lavadera_resequence_queues($db);$db->commit();api_json(['success'=>true,'message'=>'Booking '.$order['tracking_no'].' has been cancelled.']);}catch(Throwable $e){$db->rollback();if($e instanceof DomainException)api_json(['success'=>false,'message'=>$e->getMessage()],409);throw $e;}
    }
    api_json(['success'=>false,'message'=>'Endpoint not found.'],404);
}catch(Throwable $e){error_log('Client API failed: '.$e->getMessage());api_json(['success'=>false,'message'=>'The service is temporarily unavailable. Please try again.'],500);}
