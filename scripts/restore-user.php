<?php
/**
 * Script para restaurar un usuario eliminado
 * 
 * Uso: php scripts/restore-user.php <email>
 * Ejemplo: php scripts/restore-user.php usuario@ejemplo.com
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;

if ($argc < 2) {
    echo "Uso: php scripts/restore-user.php <email>\n";
    echo "Ejemplo: php scripts/restore-user.php usuario@ejemplo.com\n";
    exit(1);
}

$email = $argv[1];
$db = Database::getInstance();

echo "=== BUSCANDO USUARIO: $email ===\n\n";

// Buscar en la tabla de usuarios
$stmt = $db->prepare("SELECT * FROM bbp_users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if ($user) {
    echo "✓ Usuario encontrado en bbp_users:\n";
    echo "  ID: {$user['id']}\n";
    echo "  Email: {$user['email']}\n";
    echo "  Rol: {$user['role']}\n";
    echo "  Estado verificación: {$user['verification_status']}\n";
    echo "  Email verificado: " . ($user['email_verified_at'] ? $user['email_verified_at'] : 'NO') . "\n";
    echo "  Creado: {$user['created_at']}\n";
    echo "  Actualizado: {$user['updated_at']}\n\n";
    
    // Buscar perfil según el rol
    if ($user['role'] === 'cliente') {
        $stmt = $db->prepare("SELECT * FROM bbp_profiles_clients WHERE user_id = ?");
    } elseif ($user['role'] === 'profesional') {
        $stmt = $db->prepare("SELECT * FROM bbp_profiles_professionals WHERE user_id = ?");
    } else {
        $stmt = null;
    }
    
    if ($stmt) {
        $stmt->bind_param("i", $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $profile = $result->fetch_assoc();
        $stmt->close();
        
        if ($profile) {
            echo "✓ Perfil encontrado:\n";
            foreach ($profile as $key => $value) {
                if ($value !== null && $value !== '') {
                    echo "  $key: $value\n";
                }
            }
        } else {
            echo "⚠ Perfil no encontrado para este usuario\n";
        }
    }
} else {
    echo "✗ Usuario NO encontrado en bbp_users\n\n";
    echo "El usuario podría haber sido eliminado o nunca existió.\n";
    echo "Opciones:\n";
    echo "1. Verificar si hay un backup de la base de datos\n";
    echo "2. Crear un nuevo usuario con este email\n";
    echo "3. Verificar logs de la aplicación para más información\n\n";
    
    // Buscar usuarios similares
    echo "Buscando emails similares...\n";
    $search_email = "%" . explode("@", $email)[0] . "%";
    $stmt = $db->prepare("SELECT id, email, role FROM bbp_users WHERE email LIKE ? LIMIT 5");
    $stmt->bind_param("s", $search_email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        echo "Emails similares encontrados:\n";
        while ($row = $result->fetch_assoc()) {
            echo "  - {$row['email']} (ID: {$row['id']}, Rol: {$row['role']})\n";
        }
    } else {
        echo "No se encontraron emails similares.\n";
    }
    $stmt->close();
}

echo "\n=== VERIFICANDO USUARIOS CON IDs 1-4 ===\n";
$ids_to_check = [1, 2, 3, 4];
foreach ($ids_to_check as $id) {
    $stmt = $db->prepare("SELECT id, email, role, created_at FROM bbp_users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($user_check = $result->fetch_assoc()) {
        echo "ID $id: {$user_check['email']} (Rol: {$user_check['role']}, Creado: {$user_check['created_at']})\n";
    }
    $stmt->close();
}

