<?php
/**
 * Página para limpiar el rate limiting de login
 * Acceder desde el navegador: http://bellezabaires.local/clear-rate-limit.php
 */

require_once __DIR__ . '/bootstrap.php';

use App\Utils\Security;

// Iniciar sesión
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$cleared = [];
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

// Limpiar rate limiting para esta IP
$rateLimitKey = 'rate_limit_login_' . $ip;
if (isset($_SESSION[$rateLimitKey])) {
    unset($_SESSION[$rateLimitKey]);
    $cleared[] = "Rate limiting para IP: $ip";
}

// También limpiar cualquier otro rate limit de login
foreach ($_SESSION as $key => $value) {
    if (strpos($key, 'rate_limit_login_') === 0) {
        unset($_SESSION[$key]);
        $cleared[] = "Rate limiting: $key";
    }
}

// Guardar sesión
session_write_close();

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Limpiar Rate Limiting - Belleza Baires</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            max-width: 600px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #333;
            margin-bottom: 20px;
        }
        .success {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
        }
        .info {
            background: #d1ecf1;
            color: #0c5460;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            border: 1px solid #bee5eb;
        }
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #007bff;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            margin-top: 20px;
        }
        .btn:hover {
            background: #0056b3;
        }
        ul {
            margin: 10px 0;
            padding-left: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Limpiar Rate Limiting</h1>
        
        <?php if (count($cleared) > 0): ?>
            <div class="success">
                <strong>✓ Rate limiting limpiado exitosamente</strong>
                <ul>
                    <?php foreach ($cleared as $item): ?>
                        <li><?= htmlspecialchars($item) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <p>Ahora podés intentar iniciar sesión nuevamente.</p>
            <a href="login.php" class="btn">Ir al Login</a>
        <?php else: ?>
            <div class="info">
                <strong>ℹ No se encontró rate limiting activo</strong>
                <p>No hay bloqueos de rate limiting en tu sesión actual. Podés intentar iniciar sesión normalmente.</p>
            </div>
            <a href="login.php" class="btn">Ir al Login</a>
        <?php endif; ?>
        
        <p style="margin-top: 30px; font-size: 12px; color: #666;">
            Tu IP: <?= htmlspecialchars($ip) ?>
        </p>
    </div>
</body>
</html>

