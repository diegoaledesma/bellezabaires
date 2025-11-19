<?php

declare(strict_types=1);

/**
 * Script para verificar que las tablas de administración se crearon correctamente
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;

echo "===========================================\n";
echo "Verificación de Tablas de Administración\n";
echo "===========================================\n\n";

try {
    $db = Database::getInstance();
    
    $tables = [
        'bbp_categories' => 'Categorías',
        'bbp_subcategories' => 'Subcategorías',
        'bbp_countries' => 'Países',
        'bbp_provinces' => 'Provincias/Estados'
    ];
    
    $allOk = true;
    
    foreach ($tables as $tableName => $displayName) {
        $result = $db->query("SHOW TABLES LIKE '$tableName'");
        
        if ($result && $result->num_rows > 0) {
            // Contar registros
            $countResult = $db->query("SELECT COUNT(*) as total FROM $tableName");
            $count = $countResult ? $countResult->fetch_assoc()['total'] : 0;
            
            echo "✓ Tabla '$displayName' ($tableName) existe - $count registros\n";
        } else {
            echo "✗ Tabla '$displayName' ($tableName) NO existe\n";
            $allOk = false;
        }
    }
    
    echo "\n===========================================\n";
    
    if ($allOk) {
        echo "✓ Todas las tablas están creadas correctamente!\n";
        echo "\nPuedes acceder a admin/configuracion.php para gestionar los datos.\n\n";
    } else {
        echo "✗ Algunas tablas no existen. Ejecuta scripts/install-admin-tables.php\n\n";
    }
    
} catch (\Exception $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}

