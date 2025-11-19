<?php

declare(strict_types=1);

/**
 * Archivo de logout - Elimina el token JWT y redirige al login
 */

require_once __DIR__ . '/../bootstrap.php';

use App\Helpers\JwtAuthHelper;

// Eliminar token JWT
JwtAuthHelper::removeToken();

// También destruir sesión si existe (por compatibilidad durante transición)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
session_destroy();

// Redirección usando rutas correctas
$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
$login_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'login.php';
header("Location: " . $login_path);
exit;