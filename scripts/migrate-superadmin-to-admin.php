<?php
declare(strict_types=1);

require_once __DIR__ . '/../public_html/bootstrap.php';
require_once __DIR__ . '/../system/database.php';

use App\Utils\Database;
use App\Utils\Helper;

// Ensure this script is run from the command line
if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.");
}

echo "Migrando usuarios de 'superadmin' a 'admin'...\n\n";

try {
    $db = Database::getInstance();

    // Primero, verificar si hay usuarios con rol superadmin
    $stmt = $db->prepare("SELECT id, email, role FROM bbp_users WHERE role = 'superadmin'");
    $stmt->execute();
    $result = $stmt->get_result();
    $superadmin_users = [];
    while ($row = $result->fetch_assoc()) {
        $superadmin_users[] = $row;
    }
    $stmt->close();

    if (empty($superadmin_users)) {
        echo "✓ No hay usuarios con rol 'superadmin' para migrar.\n";
    } else {
        echo "Encontrados " . count($superadmin_users) . " usuario(s) con rol 'superadmin':\n";
        foreach ($superadmin_users as $user) {
            echo "  - ID: {$user['id']}, Email: {$user['email']}\n";
        }
        echo "\n";

        // Actualizar todos los usuarios superadmin a admin
        $update_stmt = $db->prepare("UPDATE bbp_users SET role = 'admin' WHERE role = 'superadmin'");
        if ($update_stmt->execute()) {
            $affected = $db->affected_rows;
            echo "✓ Migración completada: {$affected} usuario(s) actualizado(s) de 'superadmin' a 'admin'.\n";
        } else {
            echo "✗ Error al actualizar usuarios: " . $db->error . "\n";
        }
        $update_stmt->close();
    }

    // Verificar que el enum de la base de datos no tenga 'superadmin'
    // Nota: Esto requiere modificar manualmente el schema si es necesario
    echo "\n⚠️  IMPORTANTE: Si tu base de datos tiene 'superadmin' en el enum, ejecuta este SQL:\n";
    echo "ALTER TABLE bbp_users MODIFY COLUMN role ENUM('cliente', 'profesional', 'admin') NOT NULL DEFAULT 'cliente';\n\n";

    echo "Migración completada.\n";

} catch (\Exception $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    error_log("Error migrating superadmin users: " . $e->getMessage());
    exit(1);
}
?>

