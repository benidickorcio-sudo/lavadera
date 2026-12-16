<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('lavadera_client_session');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    session_start();
}
require_once __DIR__.'/../config/db_conn.php';
if(!isset($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
function client_e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function esc(mixed $v,string $context='html'):string{return client_e($v);}
function csrf_field():string{return '<input type="hidden" name="csrf_token" value="'.client_e($_SESSION['csrf_token']).'">';}
function client_csrf_check():void{$t=$_POST['csrf_token']??'';if(!is_string($t)||!hash_equals($_SESSION['csrf_token']??'',$t)){http_response_code(400);exit('Your session expired. Please go back and try again.');}}
function base_url(string $path=''):string{$base=rtrim(dirname($_SERVER['SCRIPT_NAME']??'/client/index.php'),'/\\');if(basename($base)==='pages')$base=rtrim(dirname($base),'/\\');if($base==='.')$base='';return $base.'/'.ltrim($path,'/');}
function site_url(string $path=''):string{$path=trim($path,'/');if($path==='')return base_url('index.php');if($path==='login')return base_url('login.php');if($path==='signup')return base_url('signup.php');if($path==='logout')return base_url('includes/logout.php');if($path==='account')return base_url('pages/machines.php');if($path==='account/orders')return base_url('pages/orders.php');if(str_starts_with($path,'api/'))return base_url('api.php?action='.rawurlencode(substr($path,4)));if($path==='account/profile')return base_url('pages/profile.php');if($path==='account/notifications')return base_url('pages/notifications.php');return base_url($path);}
function client_require_customer():void{if(empty($_SESSION['user_id'])||($_SESSION['role']??'')!=='customer'){header('Location: ../login.php');exit;}}
