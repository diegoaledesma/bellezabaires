<?php
/**
 * Script para limpiar el rate limiting de login
 * 
 * Uso: php scripts/clear-rate-limit.php [ip]
 * Si no se especifica IP, limpia para todas las IPs
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Security;

// Iniciar sesión
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$ip = $argv[1] ?? null;

if ($ip) {
    // Limpiar rate limiting para una IP específica
    $rateLimitKey = 'rate_limit_login_' . $ip;
    if (isset($_SESSION[$rateLimitKey])) {
        unset($_SESSION[$rateLimitKey]);
        echo "✓ Rate limiting limpiado para IP: $ip\n";
    } else {
        echo "⚠ No se encontró rate limiting para IP: $ip\n";
    }
} else {
    // Limpiar todos los rate limits de login
    $cleared = 0;
    foreach ($_SESSION as $key => $value) {
        if (strpos($key, 'rate_limit_login_') === 0) {
            unset($_SESSION[$key]);
            $cleared++;
            echo "✓ Limpiado: $key\n";
        }
    }
    
    if ($cleared > 0) {
        echo "\n✓ Total limpiados: $cleared\n";
    } else {
        echo "⚠ No se encontraron rate limits de login para limpiar\n";
    }
}

// Guardar sesión
session_write_close();

echo "\n✓ Proceso completado. Ahora podés intentar iniciar sesión nuevamente.\n";

