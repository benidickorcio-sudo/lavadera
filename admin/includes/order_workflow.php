<?php
declare(strict_types=1);

function lavadera_order_notice(mysqli $db,int $userId,int $orderId,string $title,string $message):void{
    try{$type='order';$s=$db->prepare('INSERT INTO notifications(user_id,order_id,type,title,message,is_read,created_at) VALUES(?,?,?,?,?,0,NOW())');$s->bind_param('iisss',$userId,$orderId,$type,$title,$message);$s->execute();}
    catch(Throwable $e){error_log('Order notification failed: '.$e->getMessage());}
}

function lavadera_is_all_in_one_machine(string $type):bool{
    $normalized=strtolower(trim($type));
    return in_array($normalized,['washer-dryer','washer & dryer','washer and dryer','all-in-one','all in one','wash & dry','wash and dry','washer + dryer','washer/dryer','washer&dryer'],true);
}

function lavadera_next_available_machine(mysqli $db,string $type):?array{
    if(lavadera_is_all_in_one_machine($type)){
        $s=$db->prepare("SELECT machine_id,machine_name,machine_type FROM washing_machines WHERE LOWER(machine_type) IN ('washer-dryer','washer & dryer','washer and dryer','all-in-one','all in one','wash & dry','wash and dry','washer + dryer','washer/dryer','washer&dryer') AND status='Available' ORDER BY machine_id LIMIT 1 FOR UPDATE");
        $s->execute();
        $row=$s->get_result()->fetch_assoc();
        return $row?:null;
    }
    $s=$db->prepare("SELECT machine_id,machine_name,machine_type FROM washing_machines WHERE LOWER(machine_type) LIKE CONCAT('%',LOWER(?),'%') AND status='Available' ORDER BY machine_id LIMIT 1 FOR UPDATE");$s->bind_param('s',$type);$s->execute();$row=$s->get_result()->fetch_assoc();return $row?:null;
}

function lavadera_resequence_queues(mysqli $db):void{
    $rows=$db->query("SELECT order_id,queue_lane FROM laundry_orders WHERE order_status IN ('Pending','Confirmed','Waiting for Dryer') AND queue_position IS NOT NULL ORDER BY created_at,order_id")->fetch_all(MYSQLI_ASSOC);$positions=[];$update=$db->prepare('UPDATE laundry_orders SET queue_position=? WHERE order_id=?');
    foreach($rows as $row){$lane=(string)$row['queue_lane'];$positions[$lane]=($positions[$lane]??0)+1;$position=$positions[$lane];$orderId=(int)$row['order_id'];$update->bind_param('ii',$position,$orderId);$update->execute();}
}

function lavadera_assign_queued_orders(mysqli $db):void{
    $orders=$db->query("SELECT order_id,user_id,tracking_no,order_status,queue_lane FROM laundry_orders WHERE order_status IN ('Pending','Confirmed','Waiting for Dryer') AND queue_position IS NOT NULL ORDER BY created_at,order_id FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
    foreach($orders as $order){
        $lane=(string)$order['queue_lane'];
        $isAllInOneLane=lavadera_is_all_in_one_machine($lane);
        $washer=null;$dryer=null;

        if($isAllInOneLane){
            $unit=lavadera_next_available_machine($db,'Washer-Dryer');
            if(!$unit)continue;
            $washer=$unit;
            $dryer=$unit;
        }else{
            $needsWasher=in_array($lane,['Washer','Washer + Dryer'],true);
            $needsDryer=in_array($lane,['Dryer','Washer + Dryer'],true);
            if($needsWasher){$washer=lavadera_next_available_machine($db,'Washer');if(!$washer)continue;}
            if($needsDryer){$dryer=lavadera_next_available_machine($db,'Dryer');if(!$dryer)continue;}
        }

        $machinesToReserve=[];
        foreach([$washer,$dryer] as $machine){
            if(!$machine)continue;
            $machinesToReserve[(int)$machine['machine_id']]=$machine;
        }

        foreach($machinesToReserve as $machineId=>$machine){
            $s=$db->prepare("UPDATE washing_machines SET status='In Use',cycle_started_at=NULL,cycle_finished_at=NULL WHERE machine_id=? AND status='Available'");
            $s->bind_param('i',$machineId);
            $s->execute();
        }

        $washerId=$washer?(int)$washer['machine_id']:null;
        $dryerId=$dryer?(int)$dryer['machine_id']:null;
        $legacyMachineId=$washerId??$dryerId;
        $orderId=(int)$order['order_id'];
        $nextStatus=$order['order_status']==='Waiting for Dryer'?'Drying':$order['order_status'];
        $s=$db->prepare('UPDATE laundry_orders SET machine_id=?,washer_machine_id=?,dryer_machine_id=?,order_status=?,queue_lane=NULL,queue_position=NULL WHERE order_id=?');
        $s->bind_param('iiisi',$legacyMachineId,$washerId,$dryerId,$nextStatus,$orderId);
        $s->execute();

        $notice=$order['order_status']==='Waiting for Dryer'
            ?'Your all-in-one machine is now running the drying stage for booking '.$order['tracking_no'].'.'
            :'Your booking '.$order['tracking_no'].' has moved forward in the queue. A machine is reserved for your laundry.';
        lavadera_order_notice($db,(int)$order['user_id'],$orderId,'Machine assigned',$notice);
    }
    lavadera_resequence_queues($db);
}