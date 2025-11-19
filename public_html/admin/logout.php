<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
use App\Helpers\JwtAuthHelper;

JwtAuthHelper::removeToken();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
session_destroy();

$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
$login_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'admin/login.php';
header("Location: " . $login_path);
exit;
