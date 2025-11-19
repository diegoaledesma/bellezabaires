<?php
require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;

$db = Database::getInstance();

echo "=== USUARIOS EXISTENTES EN LA BASE DE DATOS ===\n\n";

// Ver todos los usuarios
$stmt = $db->query("
    SELECT 
        u.id,
        u.email,
        u.role,
        u.email_verified_at,
        u.verification_status,
        u.created_at,
        CASE 
            WHEN u.role = 'cliente' THEN (SELECT CONCAT(first_name, ' ', last_name) FROM bbp_profiles_clients WHERE user_id = u.id LIMIT 1)
            WHEN u.role = 'profesional' THEN (SELECT display_name FROM bbp_profiles_professionals WHERE user_id = u.id LIMIT 1)
            ELSE NULL
        END as nombre
    FROM bbp_users u
    ORDER BY u.id
");

echo "Total de usuarios: " . $stmt->num_rows . "\n\n";

while ($row = $stmt->fetch_assoc()) {
    echo "ID: {$row['id']}\n";
    echo "Email: {$row['email']}\n";
    echo "Rol: {$row['role']}\n";
    echo "Nombre: " . ($row['nombre'] ?? 'N/A') . "\n";
    echo "Email verificado: " . ($row['email_verified_at'] ? 'SÍ' : 'NO') . "\n";
    echo "Estado verificación: {$row['verification_status']}\n";
    echo "Creado: {$row['created_at']}\n";
    echo "---\n";
}

$stmt->close();

// Verificar IDs específicos que usa el script
echo "\n=== VERIFICANDO IDs USADOS POR EL SCRIPT ===\n";
$ids_script = [1, 2, 3, 4];
foreach ($ids_script as $id) {
    $stmt = $db->prepare("SELECT id, email, role FROM bbp_users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($user = $result->fetch_assoc()) {
        echo "ID $id: EXISTE - Email: {$user['email']}, Rol: {$user['role']}\n";
    } else {
        echo "ID $id: NO EXISTE\n";
    }
    $stmt->close();
}

