<?php
/**
 * Script para crear usuario administrador
 * 
 * Uso: php scripts/create-admin-user.php
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;

$db = Database::getInstance();

// Datos del administrador
$email = 'admin@bellezabaires.com.ar';
$password = 'Admin2024!'; // Cambiar en producción
$role = 'admin';

// Verificar si ya existe
$stmt = $db->prepare("SELECT id FROM bbp_users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo "❌ El usuario admin ya existe.\n";
    echo "Email: {$email}\n";
    exit(1);
}

// Crear usuario
$password_hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $db->prepare("
    INSERT INTO bbp_users (email, password_hash, role, email_verified_at, verification_status, created_at, updated_at)
    VALUES (?, ?, ?, NOW(), 'verificado', NOW(), NOW())
");

if ($stmt) {
    $stmt->bind_param("sss", $email, $password_hash, $role);
    if ($stmt->execute()) {
        $user_id = $db->insert_id;
        echo "✅ Usuario administrador creado exitosamente!\n\n";
        echo "Credenciales:\n";
        echo "Email: {$email}\n";
        echo "Password: {$password}\n";
        echo "Rol: {$role}\n";
        echo "ID: {$user_id}\n\n";
        echo "⚠️  IMPORTANTE: Cambia la contraseña después del primer acceso.\n";
    } else {
        echo "❌ Error al crear usuario: " . $db->error . "\n";
        exit(1);
    }
    $stmt->close();
} else {
    echo "❌ Error preparando consulta: " . $db->error . "\n";
    exit(1);
}

