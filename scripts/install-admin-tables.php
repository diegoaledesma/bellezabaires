<?php

declare(strict_types=1);

/**
 * Script para instalar las tablas de administración
 * Ejecuta el script SQL create-admin-tables.sql
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;

echo "===========================================\n";
echo "Instalación de Tablas de Administración\n";
echo "===========================================\n\n";

try {
    $db = Database::getInstance();
    
    // Leer el archivo SQL
    $sqlFile = __DIR__ . '/create-admin-tables.sql';
    
    if (!file_exists($sqlFile)) {
        throw new \Exception("El archivo SQL no existe: " . $sqlFile);
    }
    
    $sql = file_get_contents($sqlFile);
    
    if ($sql === false) {
        throw new \Exception("No se pudo leer el archivo SQL");
    }
    
    // Dividir el SQL en sentencias individuales
    // Eliminar comentarios y líneas vacías
    $sql = preg_replace('/--.*$/m', '', $sql);
    $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
    
    // Dividir por punto y coma, pero respetar los que están dentro de strings
    $statements = [];
    $currentStatement = '';
    $inString = false;
    $stringChar = '';
    
    for ($i = 0; $i < strlen($sql); $i++) {
        $char = $sql[$i];
        
        if (!$inString && ($char === '"' || $char === "'" || $char === '`')) {
            $inString = true;
            $stringChar = $char;
            $currentStatement .= $char;
        } elseif ($inString && $char === $stringChar && ($i === 0 || $sql[$i-1] !== '\\')) {
            $inString = false;
            $stringChar = '';
            $currentStatement .= $char;
        } elseif (!$inString && $char === ';') {
            $currentStatement = trim($currentStatement);
            if (!empty($currentStatement)) {
                $statements[] = $currentStatement;
            }
            $currentStatement = '';
        } else {
            $currentStatement .= $char;
        }
    }
    
    // Agregar la última sentencia si no termina con punto y coma
    $currentStatement = trim($currentStatement);
    if (!empty($currentStatement)) {
        $statements[] = $currentStatement;
    }
    
    echo "Ejecutando " . count($statements) . " sentencias SQL...\n\n";
    
    $successCount = 0;
    $errorCount = 0;
    
    foreach ($statements as $index => $statement) {
        $statement = trim($statement);
        if (empty($statement)) {
            continue;
        }
        
        try {
            // Ejecutar la sentencia
            if ($db->multi_query($statement)) {
                do {
                    // Consumir resultados
                    if ($result = $db->store_result()) {
                        $result->free();
                    }
                } while ($db->next_result());
                
                $successCount++;
                echo "✓ Sentencia " . ($index + 1) . " ejecutada correctamente\n";
            } else {
                // Si multi_query falla, intentar con query normal
                if ($db->query($statement)) {
                    $successCount++;
                    echo "✓ Sentencia " . ($index + 1) . " ejecutada correctamente\n";
                } else {
                    throw new \Exception($db->error);
                }
            }
        } catch (\Exception $e) {
            $errorCount++;
            echo "✗ Error en sentencia " . ($index + 1) . ": " . $e->getMessage() . "\n";
            // Continuar con las siguientes sentencias
        }
    }
    
    echo "\n===========================================\n";
    echo "Resumen:\n";
    echo "===========================================\n";
    echo "Sentencias exitosas: $successCount\n";
    echo "Sentencias con error: $errorCount\n";
    echo "===========================================\n\n";
    
    if ($errorCount === 0) {
        echo "✓ Instalación completada exitosamente!\n";
        echo "\nAhora puedes acceder a admin/configuracion.php para gestionar:\n";
        echo "- Categorías\n";
        echo "- Subcategorías\n";
        echo "- Países\n";
        echo "- Provincias/Estados\n\n";
    } else {
        echo "⚠ Hubo algunos errores durante la instalación.\n";
        echo "Revisa los mensajes de error arriba.\n\n";
    }
    
} catch (\Exception $e) {
    echo "✗ Error fatal: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}

