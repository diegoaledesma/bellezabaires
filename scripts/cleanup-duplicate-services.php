<?php

/**
 * Script para limpiar servicios duplicados
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;

$db = Database::getInstance();

echo "Limpiando servicios duplicados...\n\n";

// Eliminar servicios duplicados, manteniendo solo el más reciente
$stmt = $db->query("
    DELETE s1 FROM bbp_services s1
    INNER JOIN bbp_services s2 
    WHERE s1.id > s2.id 
    AND s1.professional_user_id = s2.professional_user_id
    AND s1.title = s2.title
    AND s1.service_type = s2.service_type
");

$deleted = $db->affected_rows;
echo "✓ Servicios duplicados eliminados: $deleted\n\n";

// Verificar servicios por profesional
echo "Servicios por profesional:\n";
$stmt = $db->query("
    SELECT 
        u.id,
        pp.display_name,
        COUNT(s.id) as servicios_count
    FROM bbp_users u
    INNER JOIN bbp_profiles_professionals pp ON u.id = pp.user_id
    LEFT JOIN bbp_services s ON s.professional_user_id = u.id AND s.is_active = 1
    WHERE u.id IN (1, 2, 3, 4)
    GROUP BY u.id, pp.display_name
    ORDER BY u.id
");

while ($row = $stmt->fetch_assoc()) {
    echo "  - {$row['display_name']} (ID: {$row['id']}) - {$row['servicios_count']} servicios\n";
}

echo "\n✓ Limpieza completada!\n";

