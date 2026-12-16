<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/order_workflow.php';

if (($_GET['action'] ?? '') === 'machine-statuses' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    admin_require_login();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    try {
        $sql = "SELECT machine_id, status, cycle_finished_at, cycle_started_at, estimated_cycle_minutes, sensor_vibration_active, sensor_last_seen_at,
                (SELECT COUNT(*) FROM laundry_orders o WHERE o.machine_id = washing_machines.machine_id AND o.order_status NOT IN ('Completed','Cancelled')) reservation_count,
                CASE
                    WHEN machine_id BETWEEN 1 AND 4 AND sensor_last_seen_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 20 SECOND) THEN 'Online'
                    WHEN machine_id BETWEEN 1 AND 4 THEN 'Offline'
                    ELSE NULL
                END sensor_connection
                FROM washing_machines
                ORDER BY machine_id";
        echo json_encode(admin_db()->query($sql)->fetch_all(MYSQLI_ASSOC));
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Machine status is unavailable.']);
    }

    exit;
}

admin_require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

admin_check_csrf();

$action = (string) ($_GET['action'] ?? '');
$db = admin_db();
$redirect = 'dashboard';

try {
    if ($action === 'order-workflow') {
        $id = (int) ($_POST['order_id'] ?? 0);
        $workflow = (string) ($_POST['workflow_action'] ?? '');

        if ($id < 1) {
            throw new DomainException('Order not found.');
        }

        $db->begin_transaction();

        try {
            // Assign any available washer or dryer before processing an admin stage update.
            // IoT cycle signals are not required for manual testing or queue assignment.
            lavadera_assign_queued_orders($db);

            $s = $db->prepare('SELECT o.*, s.price AS service_price, s.pricing_unit FROM laundry_orders o JOIN services s ON s.service_id = o.service_id WHERE o.order_id = ? FOR UPDATE');
            $s->bind_param('i', $id);
            $s->execute();
            $order = $s->get_result()->fetch_assoc();

            if (!$order) {
                throw new DomainException('Order not found.');
            }

            $uid = (int) $order['user_id'];
            $tracking = (string) $order['tracking_no'];
            $noticeTitle = 'Order update';
            $noticeMessage = 'Your order ' . $tracking . ' has been updated.';

            if ($workflow === 'confirm-weight') {
                $weight = (float) ($_POST['weight_load'] ?? 0);

                if ($weight <= 0 || $weight > 1000) {
                    throw new DomainException('Enter a valid laundry weight in kilograms.');
                }

                if (!in_array($order['order_status'], ['Pending', 'Confirmed'], true)) {
                    throw new DomainException('Laundry weight can only be confirmed before processing starts.');
                }

                $unitPrice = (float) $order['service_price'];
                $unit = (string) $order['pricing_unit'];
                $packageSize = match ($unit) {
                    'per_5kg' => 5.0,
                    'per_7kg' => 7.0,
                    default => 0.0,
                };
                $baseTotal = $packageSize > 0 ? ceil($weight / $packageSize) * $unitPrice : $weight * $unitPrice;

                $s = $db->prepare('SELECT COALESCE(SUM(price), 0) total FROM laundry_order_addons WHERE order_id = ?');
                $s->bind_param('i', $id);
                $s->execute();
                $addonTotal = (float) $s->get_result()->fetch_assoc()['total'];
                $total = round($baseTotal + $addonTotal, 2);

                $s = $db->prepare("UPDATE laundry_orders SET weight_load = ?, total_price = ?, order_status = 'Confirmed', confirmed_at = NOW() WHERE order_id = ?");
                $s->bind_param('ddi', $weight, $total, $id);
                $s->execute();

                $noticeTitle = 'Weight and price confirmed';
                $noticeMessage = 'Staff weighed your laundry at ' . number_format($weight, 2) . ' kg. The confirmed amount is ₱' . number_format($total, 2) . '. Tracking has started.';
            } else {
                $next = (string) ($_POST['order_status'] ?? '');
                $current = (string) $order['order_status'];
                $wasQueued = !empty($order['queue_position']);
                $ready = $order['delivery_method'] === 'Delivery' ? 'Ready for Delivery' : 'Ready for Pickup';

                if (in_array($next, ['Washing','Drying'], true) && !empty($order['machine_id'])) {
                    $machineId = (int)$order['machine_id'];
                    $machineState = $db->prepare('SELECT status FROM washing_machines WHERE machine_id=? FOR UPDATE');
                    $machineState->bind_param('i', $machineId);
                    $machineState->execute();
                    if (($machineState->get_result()->fetch_assoc()['status'] ?? '') !== 'Available' && $current !== $next) {
                        throw new DomainException('End the current machine cycle before starting the next laundry stage.');
                    }
                    $head = $db->prepare("SELECT order_id FROM laundry_orders WHERE machine_id=? AND order_status NOT IN ('Completed','Cancelled') ORDER BY created_at,order_id LIMIT 1 FOR UPDATE");
                    $head->bind_param('i', $machineId);
                    $head->execute();
                    $headOrderId = (int)($head->get_result()->fetch_assoc()['order_id'] ?? 0);
                    if ($headOrderId !== $id) {
                        throw new DomainException('This reservation is waiting behind an earlier booking on its assigned machine.');
                    }
                }

                $allowedNext = match ($current) {
                    'Confirmed' => (int) $order['needs_washer'] === 1 ? ['Washing'] : ['Drying'],
                    'Washing' => (int) $order['needs_dryer'] === 1 ? ['Drying'] : ((int) $order['needs_folding'] === 1 ? ['Folding'] : [$ready]),
                    'Drying' => (int) $order['needs_folding'] === 1 ? ['Folding'] : [$ready],
                    'Folding' => [$ready],
                    'Ready for Pickup', 'Ready for Delivery' => ['Completed'],
                    default => [],
                };

                if ($next === 'Cancelled') {
                    $allowedNext[] = 'Cancelled';
                }

                if (!in_array($next, $allowedNext, true)) {
                    throw new DomainException('Move the order to the next valid processing step.');
                }

                if ($next !== 'Cancelled' && $order['total_price'] === null) {
                    throw new DomainException('Confirm the laundry weight and price before starting processing.');
                }

                $waitForDryer = $current === 'Washing' && $next === 'Drying' && empty($order['dryer_machine_id']);
                $requiredAssignment = match ($next) {
                    'Washing' => 'washer_machine_id',
                    'Drying' => 'dryer_machine_id',
                    default => null,
                };

                if ($next !== 'Cancelled' && !$waitForDryer && $requiredAssignment !== null && empty($order[$requiredAssignment])) {
                    throw new DomainException('The required machine is not available yet. Set an available machine in Machine Management, then try again.');
                }

                $sameCombinedMachine = !empty($order['washer_machine_id']) && (int)$order['washer_machine_id'] === (int)($order['dryer_machine_id'] ?? 0);
                $releaseWasher = $waitForDryer || (in_array($next, ['Drying', 'Folding', 'Ready for Pickup', 'Ready for Delivery', 'Completed', 'Cancelled'], true) && !($sameCombinedMachine && $next === 'Drying'));
                $releaseDryer = in_array($next, ['Folding', 'Ready for Pickup', 'Ready for Delivery', 'Completed', 'Cancelled'], true);
                $freed = false;

                foreach ([['id' => 'washer_machine_id', 'release' => $releaseWasher], ['id' => 'dryer_machine_id', 'release' => $releaseDryer]] as $assignment) {
                    $machineId = (int) ($order[$assignment['id']] ?? 0);
                    if (!$assignment['release'] || $machineId < 1) {
                        continue;
                    }

                    if (in_array($current, ['Washing','Drying'], true)) {
                        $s = $db->prepare("UPDATE washing_machines SET status = 'Available', cycle_started_at = NULL, cycle_finished_at = NULL WHERE machine_id = ? AND status = 'In Use'");
                        $s->bind_param('i', $machineId);
                        $s->execute();
                        $freed = $freed || $s->affected_rows > 0;
                    }
                }

                $machineReleased = $releaseWasher || $releaseDryer;
                $queueLane = $machineReleased ? null : ($order['queue_lane'] ?? null);
                $queuePosition = $machineReleased ? null : ($order['queue_position'] === null ? null : (int)$order['queue_position']);

                if ($waitForDryer) {
                    $next = 'Waiting for Dryer';
                    $queueLane = 'Dryer';
                    $s = $db->prepare("SELECT COUNT(*) n FROM laundry_orders WHERE order_status IN ('Pending', 'Confirmed', 'Waiting for Dryer') AND queue_lane = ? AND queue_position IS NOT NULL");
                    $s->bind_param('s', $queueLane);
                    $s->execute();
                    $queuePosition = (int) $s->get_result()->fetch_assoc()['n'] + 1;
                }

                $washerId = $releaseWasher ? null : ($order['washer_machine_id'] === null ? null : (int) $order['washer_machine_id']);
                $dryerId = $releaseDryer ? null : ($order['dryer_machine_id'] === null ? null : (int) $order['dryer_machine_id']);

                $s = $db->prepare('UPDATE laundry_orders SET order_status = ?, washer_machine_id = ?, dryer_machine_id = ?, queue_lane = ?, queue_position = ? WHERE order_id = ?');
                $s->bind_param('siisii', $next, $washerId, $dryerId, $queueLane, $queuePosition, $id);
                $s->execute();

                $activeMachine = $next === 'Washing' ? (int) ($order['washer_machine_id'] ?? 0) : ($next === 'Drying' ? (int) ($order['dryer_machine_id'] ?? 0) : 0);

                if ($activeMachine > 0) {
                    $s = $db->prepare("UPDATE washing_machines SET status = 'In Use' WHERE machine_id = ? AND status = 'Available'");
                    $s->bind_param('i', $activeMachine);
                    $s->execute();
                }

                if ($freed || $waitForDryer || $wasQueued) {
                    lavadera_assign_queued_orders($db);
                }

                $noticeTitle = 'Order status updated';
                $noticeMessage = $waitForDryer ? 'Washing is complete. Your laundry is waiting for a dryer assignment.' : 'Your order ' . $tracking . ' is now ' . $next . '.';

                if ($waitForDryer) {
                    $s = $db->prepare('SELECT order_status, queue_position FROM laundry_orders WHERE order_id = ?');
                    $s->bind_param('i', $id);
                    $s->execute();
                    $latest = $s->get_result()->fetch_assoc();

                    if ($latest && $latest['order_status'] === 'Drying') {
                        $noticeMessage = 'A dryer is assigned and your laundry is now drying.';
                    } elseif ($latest && $latest['queue_position']) {
                        $noticeMessage = 'Washing is complete. There are ' . max(0, (int) $latest['queue_position'] - 1) . ' bookings ahead before a dryer is assigned.';
                    }
                }

                if (str_starts_with($next, 'Ready for')) {
                    $noticeMessage = $order['delivery_method'] === 'Delivery' ? 'Your laundry is ready to be delivered.' : 'Your laundry is ready for pickup.';
                }
            }

            $db->commit();
            lavadera_order_notice($db, $uid, $id, $noticeTitle, $noticeMessage);
            $_SESSION['message'] = 'Order updated successfully.';
        } catch (Throwable $e) {
            $db->rollback();
            if ($e instanceof DomainException) {
                $_SESSION['message'] = $e->getMessage();
            } else {
                throw $e;
            }
        }

        $redirect = 'orders';
    } elseif ($action === 'service-save') {
        $column = $db->query("SHOW COLUMNS FROM services LIKE 'estimated_time_minutes'");
        if ($column->num_rows === 0) {
            $db->query('ALTER TABLE services ADD COLUMN estimated_time_minutes SMALLINT UNSIGNED DEFAULT NULL');
        }

        $id = (int) ($_POST['service_id'] ?? 0);
        $n = trim((string) ($_POST['service_name'] ?? ''));
        $cat = trim((string) ($_POST['laundry_category'] ?? '')) ?: null;
        $price = (float) ($_POST['price'] ?? 0);
        $unit = (string) ($_POST['pricing_unit'] ?? '');
        $desc = trim((string) ($_POST['description'] ?? ''));
        $active = isset($_POST['is_active']) ? 1 : 0;
        $estimate = trim((string) ($_POST['estimated_time_minutes'] ?? ''));
        $estimate = $estimate !== '' && ctype_digit($estimate) && (int) $estimate >= 1 && (int) $estimate <= 600 ? (int) $estimate : null;

        if ($n !== '' && $price >= 0 && in_array($unit, ['per_7kg', 'per_5kg', 'per_kg'], true)) {
            if ($id) {
                $s = $db->prepare('UPDATE services SET service_name = ?, laundry_category = ?, price = ?, pricing_unit = ?, description = ?, is_active = ?, estimated_time_minutes = ? WHERE service_id = ?');
                $s->bind_param('ssdssiii', $n, $cat, $price, $unit, $desc, $active, $estimate, $id);
            } else {
                $s = $db->prepare('INSERT INTO services(service_name, laundry_category, price, pricing_unit, description, is_active, estimated_time_minutes) VALUES(?, ?, ?, ?, ?, ?, ?)');
                $s->bind_param('ssdssii', $n, $cat, $price, $unit, $desc, $active, $estimate);
            }
            $s->execute();
        }

        $redirect = 'services';
    } elseif ($action === 'service-status') {
        $id = (int) ($_POST['service_id'] ?? 0);
        $v = (int) ($_POST['is_active'] ?? 0);

        if ($id > 0 && in_array($v, [0, 1], true)) {
            $s = $db->prepare('UPDATE services SET is_active = ? WHERE service_id = ?');
            $s->bind_param('ii', $v, $id);
            $s->execute();
        }

        $redirect = 'services';
    } elseif ($action === 'service-delete') {
        $id = (int) ($_POST['service_id'] ?? 0);
        $s = $db->prepare('SELECT COUNT(*) n FROM laundry_orders WHERE service_id = ?');
        $s->bind_param('i', $id);
        $s->execute();

        if ((int) $s->get_result()->fetch_assoc()['n'] > 0) {
            $s = $db->prepare('UPDATE services SET is_active = 0 WHERE service_id = ?');
            $s->bind_param('i', $id);
            $s->execute();
            $_SESSION['message'] = 'This service has order history, so it was disabled instead of deleted.';
        } else {
            $s = $db->prepare('DELETE FROM services WHERE service_id = ?');
            $s->bind_param('i', $id);
            $s->execute();
        }

        $redirect = 'services';
    } elseif ($action === 'machine-update') {
        $id = (int) ($_POST['machine_id'] ?? 0);
        $v = ucwords(str_replace('_', ' ', (string) ($_POST['status'] ?? '')));

        if ($id > 0 && in_array($v, ['Available', 'In Use', 'Maintenance'], true)) {
            $db->begin_transaction();
            $startError = null;
            if ($v === 'In Use') {
                $s = $db->prepare("SELECT order_id,order_status,needs_washer,needs_dryer,total_price FROM laundry_orders WHERE machine_id=? AND order_status NOT IN ('Completed','Cancelled') ORDER BY created_at,order_id LIMIT 1 FOR UPDATE");
                $s->bind_param('i', $id);
                $s->execute();
                $headOrder = $s->get_result()->fetch_assoc();
                if ($headOrder && $headOrder['order_status'] === 'Pending') {
                    $startError = 'This machine is reserved for a booking that still needs its weight and price confirmed.';
                } elseif ($headOrder && $headOrder['total_price'] === null) {
                    $startError = 'Confirm the reservation weight and price before starting its machine cycle.';
                } elseif ($headOrder && $headOrder['order_status'] === 'Confirmed') {
                    $nextStage = (int)$headOrder['needs_washer'] === 1 ? 'Washing' : 'Drying';
                    $orderId = (int)$headOrder['order_id'];
                    $s = $db->prepare('UPDATE laundry_orders SET order_status=? WHERE order_id=?');
                    $s->bind_param('si', $nextStage, $orderId);
                    $s->execute();
                }
            }
            if ($startError !== null) {
                $db->rollback();
                $_SESSION['message'] = $startError;
            } else {
            $s = $db->prepare("UPDATE washing_machines SET status = ?, cycle_started_at = CASE WHEN ? = 'In Use' THEN CURRENT_TIMESTAMP WHEN ? = 'Available' THEN NULL ELSE cycle_started_at END, cycle_finished_at = CASE WHEN ? IN ('In Use', 'Available') THEN NULL ELSE cycle_finished_at END WHERE machine_id = ?");
            $s->bind_param('ssssi', $v, $v, $v, $v, $id);
            $s->execute();

            if ($v === 'Available') {
                lavadera_resequence_queues($db);
                lavadera_assign_queued_orders($db);
            }

            $db->commit();
            }
        }

        $redirect = 'machines';
    } elseif ($action === 'machine-estimate') {
        $id = (int) ($_POST['machine_id'] ?? 0);
        $raw = trim((string) ($_POST['estimated_cycle_minutes'] ?? ''));

        if ($id > 0 && ($raw === '' || (ctype_digit($raw) && (int) $raw >= 1 && (int) $raw <= 600))) {
            $v = $raw === '' ? null : (int) $raw;
            $s = $db->prepare('UPDATE washing_machines SET estimated_cycle_minutes = ? WHERE machine_id = ?');
            $s->bind_param('ii', $v, $id);
            $s->execute();
        }

        $redirect = 'machines';
    } elseif ($action === 'machine-ack') {
        $id = (int) ($_POST['machine_id'] ?? 0);
        $s = $db->prepare('UPDATE washing_machines SET cycle_finished_at = NULL WHERE machine_id = ?');
        $s->bind_param('i', $id);
        $s->execute();
        $redirect = 'machines';
    } elseif ($action === 'machine-save') {
        $id = (int) ($_POST['machine_id'] ?? 0);
        $n = trim((string) ($_POST['machine_name'] ?? ''));
        $t = 'Washer/Dryer';
        $v = in_array($_POST['status'] ?? '', ['Available', 'In Use', 'Maintenance'], true) ? $_POST['status'] : 'Available';

        if ($n !== '') {
            $db->begin_transaction();
            if ($id > 0) {
                $s = $db->prepare('UPDATE washing_machines SET machine_name = ?, machine_type = ? WHERE machine_id = ?');
                $s->bind_param('ssi', $n, $t, $id);
            } else {
                $v = in_array($_POST['status'] ?? '', ['Available', 'Maintenance'], true) ? $_POST['status'] : 'Available';
                $s = $db->prepare('INSERT INTO washing_machines(machine_name, machine_type, status) VALUES(?, ?, ?)');
                $s->bind_param('sss', $n, $t, $v);
            }
            $s->execute();

            if ($v === 'Available') {
                lavadera_assign_queued_orders($db);
            }

            $db->commit();
        }

        $redirect = 'machines';
    } elseif ($action === 'customer-save' || $action === 'customers/save') {
        $id = (int) ($_POST['user_id'] ?? 0);
        $n = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $active = isset($_POST['is_active']) ? 1 : 0;

        $validName = $n !== '' && preg_match('/^[\p{L}\s.\'-]+$/u', $n) === 1;
        $validPhone = $phone === '' || preg_match('/^09[0-9]{9}$/', $phone) === 1;

        if ($id > 0 && $validName && filter_var($email, FILTER_VALIDATE_EMAIL) && $validPhone) {
            $chk = $db->prepare('SELECT COUNT(*) n FROM users WHERE email = ? AND user_id <> ?');
            $chk->bind_param('si', $email, $id);
            $chk->execute();

            if ((int) $chk->get_result()->fetch_assoc()['n'] > 0) {
                $_SESSION['message'] = 'That email address is already used by another account.';
            } else {
                $phoneParam = $phone === '' ? null : $phone;
                $s = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, is_active = ? WHERE user_id = ? AND role = 'customer'");
                $s->bind_param('sssii', $n, $email, $phoneParam, $active, $id);
                $s->execute();
                $_SESSION['message'] = 'Customer record updated.';
            }
        } else {
            $_SESSION['message'] = 'Enter a valid full name (letters only), email, and 11-digit phone (09XXXXXXXXX).';
        }

        $redirect = 'customers';
    } elseif ($action === 'customer-status') {
        $id = (int) ($_POST['user_id'] ?? 0);
        $v = (int) ($_POST['is_active'] ?? 0);

        if ($id > 0 && in_array($v, [0, 1], true)) {
            $s = $db->prepare("UPDATE users SET is_active = ? WHERE user_id = ? AND role = 'customer'");
            $s->bind_param('ii', $v, $id);
            $s->execute();
        }

        $redirect = 'customers';
    } elseif ($action === 'customer-delete' || $action === 'customers/delete') {
        $id = (int) ($_POST['user_id'] ?? 0);

        if ($id > 0) {
            $chk = $db->prepare('SELECT COUNT(*) n FROM laundry_orders WHERE user_id = ?');
            $chk->bind_param('i', $id);
            $chk->execute();
            $orderCount = (int) $chk->get_result()->fetch_assoc()['n'];

            if ($orderCount > 0) {
                $s = $db->prepare("UPDATE users SET is_active = 0 WHERE user_id = ? AND role = 'customer'");
                $s->bind_param('i', $id);
                $s->execute();
                $_SESSION['message'] = 'This customer has order history, so the account was set to inactive instead of deleted.';
            } else {
                $s = $db->prepare("DELETE FROM users WHERE user_id = ? AND role = 'customer'");
                $s->bind_param('i', $id);
                $s->execute();
                $_SESSION['message'] = 'Customer account deleted.';
            }
        }

        $redirect = 'customers';
    } elseif ($action === 'addon-save') {
        $id = (int) ($_POST['addon_id'] ?? 0);
        $n = trim((string) ($_POST['addon_name'] ?? ''));
        $p = (float) ($_POST['price'] ?? 0);
        $a = isset($_POST['is_active']) ? 1 : 0;

        if ($n !== '' && $p >= 0) {
            if ($id) {
                $s = $db->prepare('UPDATE service_addons SET addon_name = ?, price = ?, is_active = ? WHERE addon_id = ?');
                $s->bind_param('sdii', $n, $p, $a, $id);
            } else {
                $s = $db->prepare('INSERT INTO service_addons(addon_name, price, is_active) VALUES(?, ?, ?)');
                $s->bind_param('sdi', $n, $p, $a);
            }
            $s->execute();
        }

        $redirect = 'services';
    } elseif ($action === 'addon-delete') {
        $id = (int) ($_POST['addon_id'] ?? 0);

        if ($id > 0) {
            $s = $db->prepare('DELETE FROM service_addons WHERE addon_id = ?');
            $s->bind_param('i', $id);
            $s->execute();
        }

        $redirect = 'services';
    } elseif ($action === 'profile-save') {
        $id = (int) $_SESSION['user_id'];
        $n = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $new = (string) ($_POST['new_password'] ?? '');
        $old = (string) ($_POST['current_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if ($n === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($phone) > 11) {
            $_SESSION['settings_error'] = 'Enter a valid name, email, and phone number.';
        } else {
            $s = $db->prepare('SELECT COUNT(*) n FROM users WHERE email = ? AND user_id <> ?');
            $s->bind_param('si', $email, $id);
            $s->execute();

            if ((int) $s->get_result()->fetch_assoc()['n'] > 0) {
                $_SESSION['settings_error'] = 'That email address is already in use.';
            } else {
                $hash = null;

                if ($new !== '') {
                    $s = $db->prepare("SELECT password_hash FROM users WHERE user_id = ? AND role = 'admin'");
                    $s->bind_param('i', $id);
                    $s->execute();
                    $u = $s->get_result()->fetch_assoc();

                    if (strlen($new) < 8 || $new !== $confirm || !$u || !password_verify($old, $u['password_hash'])) {
                        $_SESSION['settings_error'] = 'Password change failed. Check your current password, use at least 8 characters, and confirm the new password.';
                    } else {
                        $hash = password_hash($new, PASSWORD_DEFAULT);
                    }
                }

                if (!isset($_SESSION['settings_error'])) {
                    if ($hash) {
                        $s = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, password_hash = ? WHERE user_id = ? AND role = 'admin'");
                        $s->bind_param('ssssi', $n, $email, $phone, $hash, $id);
                    } else {
                        $s = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE user_id = ? AND role = 'admin'");
                        $s->bind_param('sssi', $n, $email, $phone, $id);
                    }
                    $s->execute();
                    $_SESSION['full_name'] = $n;
                    $_SESSION['settings_success'] = 'Admin profile saved.';
                }
            }
        }

        $redirect = 'settings';
    } elseif ($action === 'shop-save') {
        $settings = [
            'shop_name' => trim((string) ($_POST['shop_name'] ?? '')),
            'contact_email' => strtolower(trim((string) ($_POST['contact_email'] ?? ''))),
            'operating_hours' => trim((string) ($_POST['operating_hours'] ?? '')),
            'payment_methods' => trim((string) ($_POST['payment_methods'] ?? '')),
        ];

        if ($settings['shop_name'] === '' || !filter_var($settings['contact_email'], FILTER_VALIDATE_EMAIL) || $settings['operating_hours'] === '' || $settings['payment_methods'] === '') {
            $_SESSION['settings_error'] = 'Complete all shop settings with a valid contact email.';
        } else {
            $s = $db->prepare('INSERT INTO system_settings(setting_key, setting_value) VALUES(?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            foreach ($settings as $k => $v) {
                $s->bind_param('ss', $k, $v);
                $s->execute();
            }
            $_SESSION['settings_success'] = 'Shop settings saved.';
        }

        $redirect = 'settings';
    } else {
        http_response_code(404);
        exit('Unknown action.');
    }
} catch (Throwable $e) {
    error_log('Admin action failed: ' . $e->getMessage());
    $_SESSION['message'] = 'The requested change could not be saved.';
}

header('Location: app.php?page=' . rawurlencode($redirect));
exit;
