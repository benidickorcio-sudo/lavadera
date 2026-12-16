<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/order_workflow.php';
admin_require_login();

$validSections = ['dashboard', 'orders', 'customers', 'services', 'machines', 'reports', 'settings'];
$validPeriods  = ['weekly', 'monthly', 'yearly'];

$section = (string) ($_GET['page'] ?? 'dashboard');
if ($section === 'machine-statuses') {
    header('Location: actions.php?action=machine-statuses');
    exit;
}

if (!in_array($section, $validSections, true)) {
    http_response_code(404);
    $section = 'dashboard';
}

$name = (string) ($_SESSION['full_name'] ?? 'Administrator');
$data = [
    'section'     => $section,
    'name'        => $name,
    'rows'        => [],
    'orders'      => [],
    'salesPeriod' => 'monthly',
    'salesLabels' => [],
    'salesValues' => [],
];

function normalize_period(string $rawPeriod, array $validPeriods): string
{
    return in_array($rawPeriod, $validPeriods, true) ? $rawPeriod : 'monthly';
}

function build_period_buckets(
    mysqli $db,
    string $period,
    string $statusCondition,
    int $startYear = 2020
): array {
    $year = (int) date('Y');

    if ($period === 'yearly') {
        $endYear = max($startYear, $year);
        $start   = sprintf('%04d-01-01 00:00:00', $startYear);
        $end     = sprintf('%04d-01-01 00:00:00', $endYear + 1);
        $expr    = 'YEAR(created_at)';
        $buckets = [];

        for ($y = $startYear; $y <= $endYear; $y++) {
            $buckets[(string) $y] = ['label' => (string) $y, 'orders' => 0, 'revenue' => 0.0];
        }
    } elseif ($period === 'weekly') {
        $month       = (int) date('n');
        $start       = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $end         = date('Y-m-d 00:00:00', strtotime($start . ' +1 month'));
        $expr        = 'CEIL(DAYOFMONTH(created_at) / 7)';
        $daysInMonth = (int) cal_days_in_month(CAL_GREGORIAN, $month, $year);
        $weekCount   = (int) ceil($daysInMonth / 7);
        $buckets     = [];

        for ($w = 1; $w <= $weekCount; $w++) {
            $buckets[(string) $w] = ['label' => 'Week ' . $w, 'orders' => 0, 'revenue' => 0.0];
        }
    } else {
        // monthly: Jan through Dec for the current year
        $start   = sprintf('%04d-01-01 00:00:00', $year);
        $end     = sprintf('%04d-01-01 00:00:00', $year + 1);
        $expr    = 'MONTH(created_at)';
        $buckets = [];

        for ($m = 1; $m <= 12; $m++) {
            $buckets[(string) $m] = [
                'label'   => date('M', mktime(0, 0, 0, $m, 1, $year)),
                'orders'  => 0,
                'revenue' => 0.0,
            ];
        }
    }

    $stmt = $db->prepare("
        SELECT {$expr} bucket_key, COUNT(*) orders, SUM(total_price) revenue
        FROM laundry_orders
        WHERE {$statusCondition}
          AND created_at >= ?
          AND created_at < ?
        GROUP BY bucket_key
    ");
    $stmt->bind_param('ss', $start, $end);
    $stmt->execute();

    foreach ($stmt->get_result() as $row) {
        $key = (string) (int) $row['bucket_key'];
        if (isset($buckets[$key])) {
            $buckets[$key]['orders']  = (int) $row['orders'];
            $buckets[$key]['revenue'] = (float) $row['revenue'];
        }
    }
    $stmt->close();

    return [array_values($buckets), $start, $end];
}

try {
    $db = admin_db();

    if ($section === 'dashboard') {
        $recentOrdersSql = '
            SELECT
                o.order_id,
                o.tracking_no,
                o.total_price,
                o.order_status,
                o.created_at,
                u.full_name,
                s.service_name
            FROM laundry_orders o
            LEFT JOIN users u ON u.user_id = o.user_id
            LEFT JOIN services s ON s.service_id = o.service_id
            ORDER BY o.created_at DESC
            LIMIT 8
        ';
        $data['orders']    = $db->query($recentOrdersSql)->fetch_all(MYSQLI_ASSOC);
        $data['total']     = (int) $db->query('SELECT COUNT(*) n FROM laundry_orders')->fetch_assoc()['n'];
        $data['pending']   = (int) $db->query("SELECT COUNT(*) n FROM laundry_orders WHERE order_status = 'Pending'")->fetch_assoc()['n'];
        $data['customers'] = (int) $db->query("SELECT COUNT(*) n FROM users WHERE role = 'customer'")->fetch_assoc()['n'];
        $data['revenue']   = (float) $db->query("
            SELECT COALESCE(SUM(total_price), 0) n
            FROM laundry_orders
            WHERE order_status <> 'Cancelled'
              AND created_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')
              AND created_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE, '%Y-%m-01'), INTERVAL 1 MONTH)
        ")->fetch_assoc()['n'];

        $period              = normalize_period((string) ($_GET['period'] ?? 'monthly'), $validPeriods);
        $data['salesPeriod'] = $period;

        [$series]            = build_period_buckets($db, $period, "order_status <> 'Cancelled'");
        $data['salesLabels'] = array_column($series, 'label');
        $data['salesValues'] = array_column($series, 'revenue');
    }

    if ($section === 'orders') {
        $ordersSql = "
            SELECT
                o.order_id,
                o.tracking_no,
                o.weight_load,
                o.total_price,
                o.order_status,
                o.created_at,
                o.delivery_method,
                o.delivery_address,
                o.customer_request,
                o.washer_machine_id,
                o.dryer_machine_id,
                o.needs_washer,
                o.needs_dryer,
                o.needs_folding,
                o.queue_lane,
                o.queue_position,
                o.confirmed_at,
                o.feedback_rating,
                o.feedback_comment,
                o.feedback_at,
                u.full_name,
                s.service_name,
                s.price service_price,
                s.pricing_unit,
                COALESCE(oa.addon_names, '') addon_names,
                COALESCE(oa.addon_total, 0) addon_total,
                wm.machine_name washer_name,
                dm.machine_name dryer_name
            FROM laundry_orders o
            LEFT JOIN users u ON u.user_id = o.user_id
            LEFT JOIN services s ON s.service_id = o.service_id
            LEFT JOIN (
                SELECT
                    order_id,
                    GROUP_CONCAT(addon_name ORDER BY addon_name SEPARATOR ', ') addon_names,
                    SUM(price) addon_total
                FROM laundry_order_addons
                GROUP BY order_id
            ) oa ON oa.order_id = o.order_id
            LEFT JOIN washing_machines wm ON wm.machine_id = o.washer_machine_id
            LEFT JOIN washing_machines dm ON dm.machine_id = o.dryer_machine_id
            ORDER BY o.created_at DESC
        ";
        $data['orders'] = $db->query($ordersSql)->fetch_all(MYSQLI_ASSOC);
    }

    if ($section === 'machines') {
        lavadera_synchronize_machine_statuses($db);
        $data['rows'] = $db->query("SELECT m.machine_id,m.machine_name,m.machine_type,m.status,m.cycle_finished_at,m.estimated_cycle_minutes,
                (SELECT COUNT(*) FROM laundry_orders o WHERE o.machine_id=m.machine_id AND o.order_status NOT IN ('Completed','Cancelled')) reservation_count
            FROM washing_machines m ORDER BY m.machine_id")->fetch_all(MYSQLI_ASSOC);
    }

    if ($section === 'services') {
        $column = $db->query("SHOW COLUMNS FROM services LIKE 'estimated_time_minutes'");
        if ($column->num_rows === 0) {
            $db->query('ALTER TABLE services ADD COLUMN estimated_time_minutes SMALLINT UNSIGNED DEFAULT NULL');
        }

        $data['rows']   = $db->query('
            SELECT service_id, service_name, laundry_category, price, pricing_unit, description, is_active, estimated_time_minutes
            FROM services
            ORDER BY service_id DESC
        ')->fetch_all(MYSQLI_ASSOC);
        $data['addons'] = $db->query('
            SELECT addon_id, addon_name, price, is_active
            FROM service_addons
            ORDER BY addon_id
        ')->fetch_all(MYSQLI_ASSOC);
    }

    if ($section === 'customers') {
        $data['rows'] = $db->query("
            SELECT
                u.user_id,
                u.full_name,
                u.email,
                u.phone,
                u.created_at,
                u.is_active,
                (SELECT COUNT(*) FROM laundry_orders o WHERE o.user_id = u.user_id) total_orders,
                (SELECT COALESCE(SUM(o.total_price), 0) FROM laundry_orders o WHERE o.user_id = u.user_id AND o.order_status <> 'Cancelled') total_spent
            FROM users u
            WHERE u.role = 'customer'
            ORDER BY u.created_at DESC
        ")->fetch_all(MYSQLI_ASSOC);

        $data['totalCustomers']  = count($data['rows']);
        $data['activeCustomers'] = count(array_filter($data['rows'], static fn($r) => (int) $r['is_active'] === 1));
        $data['customerRevenue'] = (float) $db->query("
            SELECT COALESCE(SUM(total_price), 0) n
            FROM laundry_orders
            WHERE order_status <> 'Cancelled'
        ")->fetch_assoc()['n'];
    }

    if ($section === 'settings') {
        $userId = (int) $_SESSION['user_id'];
        $stmt   = $db->prepare("SELECT full_name, email, phone FROM users WHERE user_id = ? AND role = 'admin'");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $data['adminProfile'] = $stmt->get_result()->fetch_assoc() ?: ['full_name' => '', 'email' => '', 'phone' => ''];
        $stmt->close();

        $db->query("
            CREATE TABLE IF NOT EXISTS system_settings (
                setting_key varchar(100) NOT NULL PRIMARY KEY,
                setting_value text DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $data['shopSettings'] = [];
        foreach ($db->query('SELECT setting_key, setting_value FROM system_settings') as $row) {
            $data['shopSettings'][$row['setting_key']] = $row['setting_value'];
        }
    }

    if ($section === 'reports') {
        $period              = normalize_period((string) ($_GET['period'] ?? 'monthly'), $validPeriods);
        $data['salesPeriod'] = $period;

        [$series, $start, $end] = build_period_buckets($db, $period, "order_status = 'Completed'");
        $labels                  = array_column($series, 'label');

        $data['reportLabels'] = $labels;
        $data['salesLabels']  = $labels;
        $data['reportRows']   = array_map(
            static fn(array $item): array => [
                'orders' => $item['orders'],
                'sales'  => $item['revenue'],
            ],
            $series
        );
        $data['salesValues']     = array_column($series, 'revenue');
        $data['revenue']         = array_sum(array_column($data['reportRows'], 'sales'));
        $data['completedOrders'] = array_sum(array_column($data['reportRows'], 'orders'));

        $stmt = $db->prepare("
            SELECT COUNT(*) n
            FROM laundry_orders
            WHERE order_status = 'Cancelled'
              AND created_at >= ?
              AND created_at < ?
        ");
        $stmt->bind_param('ss', $start, $end);
        $stmt->execute();
        $data['cancelledOrders'] = (int) $stmt->get_result()->fetch_assoc()['n'];
        $stmt->close();

        $data['popularServices'] = $db->query("
            SELECT s.service_name, COUNT(*) orders
            FROM laundry_orders o
            LEFT JOIN services s ON s.service_id = o.service_id
            WHERE o.order_status = 'Completed'
            GROUP BY o.service_id
            ORDER BY orders DESC
            LIMIT 5
        ")->fetch_all(MYSQLI_ASSOC);
    }
} catch (Throwable $e) {
    error_log('Admin page query failed: ' . $e->getMessage());
    $data['error'] = 'This page could not load because of a database error. Check the database configuration.';
}

extract($data, EXTR_SKIP);

$pageFiles = [
    'dashboard' => 'dashboard.php',
    'orders'    => 'laundry_orders.php',
    'customers' => 'customers.php',
    'services'  => 'services_pricing.php',
    'machines'  => 'washing.machines.php',
    'reports'   => 'reports_sales.php',
    'settings'  => 'settings.php',
];

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
include __DIR__ . '/pages/' . $pageFiles[$section];
include __DIR__ . '/includes/footer.php';
