<?php
declare(strict_types=1);

require_once __DIR__ . '/../public_html/bootstrap.php';
require_once __DIR__ . '/../system/database.php';

use App\Utils\Database;

// Ensure this script is run from the command line
if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.");
}

echo "Agregando columnas de verificación a bbp_profiles_clients...\n\n";

try {
    $db = Database::getInstance();
    
    $columns_to_add = [
        'dni_front' => "ALTER TABLE `bbp_profiles_clients` ADD COLUMN `dni_front` VARCHAR(255) DEFAULT NULL AFTER `dni`",
        'dni_back' => "ALTER TABLE `bbp_profiles_clients` ADD COLUMN `dni_back` VARCHAR(255) DEFAULT NULL AFTER `dni_front`",
        'street' => "ALTER TABLE `bbp_profiles_clients` ADD COLUMN `street` VARCHAR(255) DEFAULT NULL AFTER `city`",
        'number' => "ALTER TABLE `bbp_profiles_clients` ADD COLUMN `number` VARCHAR(20) DEFAULT NULL AFTER `street`",
        'floor_dept' => "ALTER TABLE `bbp_profiles_clients` ADD COLUMN `floor_dept` VARCHAR(50) DEFAULT NULL AFTER `number`",
        'postal_code' => "ALTER TABLE `bbp_profiles_clients` ADD COLUMN `postal_code` VARCHAR(20) DEFAULT NULL AFTER `floor_dept`",
        'verification_status' => "ALTER TABLE `bbp_profiles_clients` ADD COLUMN `verification_status` ENUM('pending', 'pending_review', 'verified', 'rejected') DEFAULT 'pending' AFTER `bio`"
    ];
    
    foreach ($columns_to_add as $column_name => $sql) {
        // Verificar si la columna ya existe
        $check_sql = "SELECT COUNT(*) as count 
                      FROM INFORMATION_SCHEMA.COLUMNS 
                      WHERE TABLE_SCHEMA = DATABASE() 
                      AND TABLE_NAME = 'bbp_profiles_clients' 
                      AND COLUMN_NAME = ?";
        
        $stmt = $db->prepare($check_sql);
        if ($stmt) {
            $stmt->bind_param("s", $column_name);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $exists = ($row['count'] > 0);
            $stmt->close();
            
            if ($exists) {
                echo "✓ La columna '{$column_name}' ya existe, omitiendo...\n";
            } else {
                echo "Agregando columna '{$column_name}'...\n";
                if ($db->query($sql)) {
                    echo "✓ Columna '{$column_name}' agregada correctamente.\n";
                } else {
                    echo "✗ Error al agregar columna '{$column_name}': " . $db->error . "\n";
                }
            }
        } else {
            echo "✗ Error al verificar columna '{$column_name}': " . $db->error . "\n";
        }
    }
    
    echo "\n✓ Migración completada.\n";
    
} catch (\Exception $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    error_log("Error adding verification columns: " . $e->getMessage());
    exit(1);
}
?>

