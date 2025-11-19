<?php

declare(strict_types=1);

/**
 * Archivo de autenticación y configuración común para páginas del profesional
 * 
 * Este archivo debe ser incluido al inicio de todas las páginas que requieren sesión de profesional
 */

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../cliente/includes/image_helper.php';

use App\Helpers\JwtAuthHelper;
use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

// Verificar autenticación JWT y requerir rol de profesional
try {
    $user = JwtAuthHelper::requireRole('profesional', true);
} catch (\App\Exceptions\UnauthorizedException $e) {
    // La redirección ya se maneja en requireRole, pero por seguridad:
    $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
    $login_path = (defined('SITE_URL') ? SITE_URL : 'http://bellezabaires.local') . ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'login.php';
    header("Location: " . $login_path);
    exit;
}

// Establecer headers de seguridad
Security::setSecurityHeaders();

// Definir rutas base para assets
$base = defined('BASE_PATH') ? BASE_PATH : '';
$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
// Asegurar que las rutas sean absolutas (empiecen con /)
$assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'assets';
$index_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'index.php';

// Obtener datos del usuario desde el token JWT
$user_id = $user->user_id;
$user_email = $user->email ?? '';
$user_name = $user->name ?? 'Profesional'; // Valor por defecto
$profile_picture = '';
$notif_count = 0;

try {
    $db = Database::getInstance();
    
    // Obtener información del perfil del profesional para foto de perfil
    $stmt = $db->prepare("
        SELECT 
            pp.profile_image_url,
            pp.first_name,
            pp.last_name,
            pp.display_name
        FROM bbp_profiles_professionals pp
        WHERE pp.user_id = ?
    ");
    
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $profile_picture = $row['profile_image_url'] ?? '';
            $display_name = trim($row['display_name'] ?? '');
            $first_name = trim($row['first_name'] ?? '');
            $last_name = trim($row['last_name'] ?? '');
            
            // Usar nombre del token JWT si está disponible
            // Si no, priorizar display_name, luego nombre completo
            if (empty($user_name) || $user_name === 'Profesional') {
                if (!empty($display_name)) {
                    $user_name = $display_name;
                } elseif (!empty($first_name) && !empty($last_name)) {
                    $user_name = trim($first_name . ' ' . $last_name);
                } elseif (!empty($first_name)) {
                    $user_name = $first_name;
                } elseif (!empty($last_name)) {
                    $user_name = $last_name;
                } else {
                    $user_name = explode('@', $user_email)[0] ?? 'Profesional';
                }
            }
        }
        $stmt->close();
    }
    
    // Asegurar que el nombre no esté vacío
    if (empty(trim($user_name))) {
        $user_name = 'Profesional';
    } else {
        $user_name = trim($user_name);
    }
    
    // Contar notificaciones (puedes personalizar esta lógica)
    // Por ahora dejamos en 0, pero puedes agregar la lógica aquí
    
} catch (\Exception $e) {
    error_log("Error al obtener datos del profesional: " . $e->getMessage());
    // Fallback a valores del token
    $user_name = $user->name ?? explode('@', $user_email)[0] ?? 'Profesional';
}

// Saludo según la hora
$saludo = (date('H') < 12) ? 'Buenos días' : (date('H') < 18 ? 'Buenas tardes' : 'Buenas noches');

