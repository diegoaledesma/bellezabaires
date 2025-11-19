<?php
/**
 * Script para restaurar el usuario de Diego
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;

$db = Database::getInstance();
$email = 'diego.a.ledesma@gmail.com';

echo "=== RESTAURANDO USUARIO: $email ===\n\n";

// Preguntar al usuario qué rol tenía
echo "¿Qué rol tenía tu usuario?\n";
echo "1. Cliente\n";
echo "2. Profesional\n";
echo "3. Admin\n";
echo "\nPor favor, ejecuta este script con el rol como argumento:\n";
echo "php scripts/restore-diego-user.php <rol>\n";
echo "Ejemplo: php scripts/restore-diego-user.php cliente\n\n";

if ($argc >= 2) {
    $role = strtolower($argv[1]);
    
    if (!in_array($role, ['cliente', 'profesional', 'admin'])) {
        echo "✗ Rol inválido. Usa: cliente, profesional o admin\n";
        exit(1);
    }
    
    echo "Creando usuario con rol: $role\n\n";
    
    // Generar contraseña temporal (el usuario deberá cambiarla después)
    $temp_password = 'TempPass123!';
    $password_hash = password_hash($temp_password, PASSWORD_DEFAULT);
    
    try {
        // Insertar usuario (sin especificar ID para que MySQL asigne uno disponible)
        $stmt = $db->prepare("
            INSERT INTO bbp_users (email, password_hash, role, email_verified_at, verification_status, created_at, updated_at)
            VALUES (?, ?, ?, NOW(), 'verified', NOW(), NOW())
        ");
        $stmt->bind_param("sss", $email, $password_hash, $role);
        $stmt->execute();
        $user_id = $db->insert_id;
        $stmt->close();
        
        echo "✓ Usuario creado con ID: $user_id\n";
        echo "✓ Email: $email\n";
        echo "✓ Rol: $role\n";
        echo "✓ Contraseña temporal: $temp_password\n";
        echo "\n⚠ IMPORTANTE: Cambiá tu contraseña después de iniciar sesión.\n\n";
        
        // Crear perfil básico según el rol
        if ($role === 'cliente') {
            $stmt = $db->prepare("
                INSERT INTO bbp_profiles_clients 
                (user_id, first_name, last_name, created_at, updated_at)
                VALUES (?, 'Diego', 'Ledesma', NOW(), NOW())
            ");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $stmt->close();
            echo "✓ Perfil de cliente creado\n";
        } elseif ($role === 'profesional') {
            $stmt = $db->prepare("
                INSERT INTO bbp_profiles_professionals 
                (user_id, first_name, last_name, display_name, created_at, updated_at)
                VALUES (?, 'Diego', 'Ledesma', 'Diego Ledesma', NOW(), NOW())
            ");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $stmt->close();
            echo "✓ Perfil de profesional creado\n";
        }
        
        echo "\n✓ Usuario restaurado exitosamente!\n";
        echo "\nPuedes iniciar sesión con:\n";
        echo "  Email: $email\n";
        echo "  Contraseña: $temp_password\n";
        echo "\nNo olvides cambiar tu contraseña después de iniciar sesión.\n";
        
    } catch (Exception $e) {
        echo "✗ Error al crear usuario: " . $e->getMessage() . "\n";
        exit(1);
    }
} else {
    echo "Para restaurar tu usuario, ejecuta:\n";
    echo "  php scripts/restore-diego-user.php cliente\n";
    echo "  php scripts/restore-diego-user.php profesional\n";
    echo "  php scripts/restore-diego-user.php admin\n";
}

