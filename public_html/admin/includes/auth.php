<?php
declare(strict_types=1);
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../cliente/includes/image_helper.php';
use App\Helpers\JwtAuthHelper;
use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

// Verificar autenticación JWT y requerir rol de admin
try {
    $user = JwtAuthHelper::requireRole('admin', true);
} catch (\App\Exceptions\UnauthorizedException $e) {
    // La redirección ya se maneja en requireRole, pero por seguridad:
    $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
    $login_path = (defined('SITE_URL') ? SITE_URL : 'http://bellezabaires.local') . ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'admin/login.php';
    header("Location: " . $login_path);
    exit;
}

Security::setSecurityHeaders();

$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
$assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'assets';
$index_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'index.php';

$user_id = $user->user_id;
$user_email = $user->email ?? '';
$user_name = 'Administrador';
$profile_picture = '';
$notif_count = 0;

try {
    $db = Database::getInstance();
    $stmt = $db->prepare("SELECT email FROM bbp_users WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $user_email = $row['email'] ?? '';
            if (!empty($user_email)) {
                $user_name = explode('@', $user_email)[0];
            }
        }
        $stmt->close();
    }
} catch (\Exception $e) {
    error_log("Error al obtener datos del administrador: " . $e->getMessage());
    $user_name = 'Administrador';
}

$saludo = (date('H') < 12) ? 'Buenos días' : (date('H') < 18 ? 'Buenas tardes' : 'Buenas noches');

