<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('lavadera_admin_session');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    session_start();
}
require_once __DIR__ . '/../config/db_conn.php';
if (!isset($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
function admin_e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function admin_csrf(): string { return '<input type="hidden" name="csrf_token" value="'.admin_e($_SESSION['csrf_token']).'">'; }
function admin_check_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) { http_response_code(400); exit('Your session expired. Please go back and try again.'); }
}
function admin_url(string $path = ''): string {
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'), '/\\');
    if ($base === '.') $base = '';
    $path = trim($path, '/');
    if ($path === '') return $base . '/index.php';
    if ($path === 'login') return $base . '/login.php';
    if ($path === 'logout') return $base . '/includes/logout.php';
    $actions = ['orders/status'=>'order-workflow','orders/workflow'=>'order-workflow','services/save'=>'service-save','services/status'=>'service-status','services/delete'=>'service-delete','machine-update'=>'machine-update','machines/estimate'=>'machine-estimate','machines/cycle/acknowledge'=>'machine-ack','machines/save'=>'machine-save','customers/save'=>'customer-save','customers/status'=>'customer-status','customers/delete'=>'customer-delete','addons/save'=>'addon-save','addons/delete'=>'addon-delete','settings/profile/save'=>'profile-save','settings/shop/save'=>'shop-save'];
    if (isset($actions[$path])) return $base . '/actions.php?action=' . $actions[$path];
    return $base . '/app.php?page=' . rawurlencode($path);
}
function admin_base_url(string $path = ''): string {
    $scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/app.php'));
    if (basename($scriptDirectory) === 'includes') $scriptDirectory = dirname($scriptDirectory);
    $base = rtrim($scriptDirectory, '/');
    return $base . '/' . ltrim($path, '/');
}
function admin_client_home_url(): string {
    $clientUrl = trim((string)(getenv('LAVADERA_CLIENT_URL') ?: 'https://lavadera.page.gd/'));
    return rtrim($clientUrl, '/') . '/';
}
function admin_flash(string $key): ?string { if (!array_key_exists($key, $_SESSION)) return null; $value = $_SESSION[$key]; unset($_SESSION[$key]); return is_string($value) ? $value : null; }
function session(): object { return new class { public function getFlashdata(string $key): ?string { return admin_flash($key); } }; }
function csrf_field(): string { return admin_csrf(); }
function admin_require_login(): void { if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; } }