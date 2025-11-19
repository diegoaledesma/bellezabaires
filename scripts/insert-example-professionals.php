<?php

/**
 * Script para insertar profesionales de ejemplo en la base de datos
 * Basado en los perfiles mostrados en index.php
 * 
 * Ejecutar desde la línea de comandos: php scripts/insert-example-professionals.php
 * O acceder desde el navegador si está en public_html
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;
use App\Utils\Helper;

$db = Database::getInstance();

// Verificar y agregar columnas si no existen
function ensureColumnsExist($db) {
    $columns_to_add = [
        'display_name' => "VARCHAR(255) DEFAULT NULL",
        'company_name' => "VARCHAR(255) DEFAULT NULL",
        'phone_number' => "VARCHAR(20) DEFAULT NULL",
        'profile_image_url' => "VARCHAR(255) DEFAULT NULL",
        'logo_url' => "VARCHAR(255) DEFAULT NULL",
        'zone' => "VARCHAR(100) DEFAULT NULL",
        'locality' => "VARCHAR(100) DEFAULT NULL",
        'province' => "VARCHAR(100) DEFAULT NULL",
        'service_types' => "TEXT DEFAULT NULL",
        'service_modalities' => "VARCHAR(255) DEFAULT NULL"
    ];
    
    foreach ($columns_to_add as $column => $definition) {
        $check = $db->query("SHOW COLUMNS FROM bbp_profiles_professionals LIKE '$column'");
        if ($check->num_rows == 0) {
            $db->query("ALTER TABLE bbp_profiles_professionals ADD COLUMN $column $definition");
            echo "✓ Columna '$column' agregada\n";
        }
    }
}

echo "Verificando estructura de la tabla...\n";
ensureColumnsExist($db);

// Hash de contraseña por defecto (password: "password")
$password_hash = password_hash('password', PASSWORD_DEFAULT);

// Datos de los profesionales
// NOTA: No especificamos IDs para evitar sobrescribir usuarios existentes
// MySQL asignará automáticamente los IDs disponibles
$professionals = [
    [
        'email' => 'lucia.martinez@bellezabaires.com',
        'first_name' => 'Lucía',
        'last_name' => 'Martínez',
        'display_name' => 'Lucía Martínez',
        'company_name' => 'Salón de Belleza Lucía',
        'phone_number' => '1156789012',
        'dni' => '12345678',
        'birth_date' => '1985-05-15',
        'zone' => 'CABA',
        'locality' => 'Palermo',
        'province' => 'CABA',
        'profile_image_url' => 'assets/img/pof-1.jpg',
        'bio' => 'Profesional en peluquería con más de 10 años de experiencia. Especializada en cortes modernos, colorimetría y tratamientos capilares. Mi objetivo es realzar tu belleza natural con técnicas profesionales y productos de alta calidad.',
        'service_types' => json_encode(['Peluquería', 'Colorimetría', 'Tratamientos Capilares']),
        'service_modalities' => 'En mi Local, A Domicilio',
        'services' => [
            ['type' => 'Peluquería', 'title' => 'Corte de Cabello', 'description' => 'Corte moderno y personalizado según tu estilo y tipo de cabello. Incluye lavado, corte y peinado.', 'price' => 12000, 'duration' => 60, 'modalities' => json_encode(['En mi Local', 'A Domicilio'])],
            ['type' => 'Peluquería', 'title' => 'Colorimetría Completa', 'description' => 'Técnica profesional de coloración capilar con productos de alta calidad. Consulta previa incluida.', 'price' => 25000, 'duration' => 120, 'modalities' => json_encode(['En mi Local'])],
            ['type' => 'Peluquería', 'title' => 'Tratamiento Capilar', 'description' => 'Tratamiento reparador y nutritivo para cabellos dañados. Incluye masaje capilar.', 'price' => 15000, 'duration' => 90, 'modalities' => json_encode(['En mi Local', 'A Domicilio'])]
        ]
    ],
    [
        'email' => 'martina.gomez@bellezabaires.com',
        'first_name' => 'Martina',
        'last_name' => 'Gómez',
        'display_name' => 'Martina Gómez',
        'company_name' => 'Espacio de Masajes Martina',
        'phone_number' => '1156789013',
        'dni' => '23456789',
        'birth_date' => '1990-08-22',
        'zone' => 'Palermo',
        'locality' => 'Palermo',
        'province' => 'CABA',
        'profile_image_url' => 'assets/img/pof-2.jpg',
        'bio' => 'Masajista profesional certificada con especialización en masajes terapéuticos, relajantes y descontracturantes. Más de 8 años de experiencia ayudando a las personas a encontrar equilibrio y bienestar a través del tacto profesional.',
        'service_types' => json_encode(['Masajes', 'Masajes Terapéuticos', 'Masajes Relajantes']),
        'service_modalities' => 'En mi Local, A Domicilio',
        'services' => [
            ['type' => 'Masajes', 'title' => 'Masaje Relajante', 'description' => 'Masaje completo de cuerpo para aliviar tensiones y promover la relajación profunda. Incluye aromaterapia.', 'price' => 15000, 'duration' => 90, 'modalities' => json_encode(['En mi Local', 'A Domicilio'])],
            ['type' => 'Masajes', 'title' => 'Masaje Descontracturante', 'description' => 'Masaje terapéutico focalizado en zonas de tensión y contracturas musculares. Ideal para aliviar dolores.', 'price' => 18000, 'duration' => 75, 'modalities' => json_encode(['En mi Local', 'A Domicilio'])],
            ['type' => 'Masajes', 'title' => 'Masaje Deportivo', 'description' => 'Masaje especializado para deportistas. Ayuda a prevenir lesiones y mejorar el rendimiento.', 'price' => 20000, 'duration' => 90, 'modalities' => json_encode(['En mi Local', 'A Domicilio'])]
        ]
    ],
    [
        'email' => 'carla.ruiz@bellezabaires.com',
        'first_name' => 'Carla',
        'last_name' => 'Ruiz',
        'display_name' => 'Carla Ruiz',
        'company_name' => 'Centro de Reiki y Sanación',
        'phone_number' => '1156789014',
        'dni' => '34567890',
        'birth_date' => '1988-03-10',
        'zone' => 'Belgrano',
        'locality' => 'Belgrano',
        'province' => 'CABA',
        'profile_image_url' => 'assets/img/pof-3.jpg',
        'bio' => 'Maestra de Reiki certificada con más de 12 años de experiencia. Especializada en sanación energética, equilibrio de chakras y terapias holísticas. Ayudo a las personas a encontrar paz interior y equilibrio emocional.',
        'service_types' => json_encode(['Reiki', 'Sanación Energética', 'Terapias Holísticas']),
        'service_modalities' => 'En mi Local, Virtual / On-Line',
        'services' => [
            ['type' => 'Reiki', 'title' => 'Sesión de Reiki', 'description' => 'Sesión completa de Reiki para equilibrio energético y sanación. Incluye limpieza de chakras y armonización.', 'price' => 18000, 'duration' => 60, 'modalities' => json_encode(['En mi Local', 'Virtual / On-Line'])],
            ['type' => 'Reiki', 'title' => 'Reiki a Distancia', 'description' => 'Sesión de Reiki realizada de forma remota. Ideal para quienes no pueden desplazarse.', 'price' => 15000, 'duration' => 45, 'modalities' => json_encode(['Virtual / On-Line'])],
            ['type' => 'Reiki', 'title' => 'Iniciación Reiki Nivel 1', 'description' => 'Curso de iniciación en Reiki nivel 1. Incluye manual y certificado.', 'price' => 35000, 'duration' => 180, 'modalities' => json_encode(['En mi Local', 'Virtual / On-Line'])]
        ]
    ],
    [
        'email' => 'valeria.soto@bellezabaires.com',
        'first_name' => 'Valeria',
        'last_name' => 'Soto',
        'display_name' => 'Valeria Soto',
        'company_name' => 'Aromaterapia Valeria',
        'phone_number' => '1156789015',
        'dni' => '45678901',
        'birth_date' => '1992-11-30',
        'zone' => 'Recoleta',
        'locality' => 'Recoleta',
        'province' => 'CABA',
        'profile_image_url' => 'assets/img/pof-4.jpg',
        'bio' => 'Aromaterapeuta certificada especializada en el uso terapéutico de aceites esenciales. Más de 6 años de experiencia creando mezclas personalizadas para bienestar físico y emocional. Combino conocimientos científicos con técnicas tradicionales.',
        'service_types' => json_encode(['Aromaterapia', 'Terapias con Aceites Esenciales', 'Bienestar Holístico']),
        'service_modalities' => 'En mi Local, A Domicilio, Virtual / On-Line',
        'services' => [
            ['type' => 'Aromaterapia', 'title' => 'Consulta de Aromaterapia', 'description' => 'Consulta personalizada para identificar tus necesidades y crear mezclas de aceites esenciales específicas para ti.', 'price' => 14500, 'duration' => 60, 'modalities' => json_encode(['En mi Local', 'Virtual / On-Line'])],
            ['type' => 'Aromaterapia', 'title' => 'Masaje con Aceites Esenciales', 'description' => 'Masaje relajante combinado con aceites esenciales personalizados según tus necesidades.', 'price' => 20000, 'duration' => 90, 'modalities' => json_encode(['En mi Local', 'A Domicilio'])],
            ['type' => 'Aromaterapia', 'title' => 'Kit de Aceites Personalizado', 'description' => 'Kit de aceites esenciales personalizado creado especialmente para ti. Incluye consulta previa.', 'price' => 25000, 'duration' => 30, 'modalities' => json_encode(['En mi Local', 'A Domicilio'])]
        ]
    ]
];

echo "\nInsertando profesionales...\n\n";

foreach ($professionals as $prof) {
    try {
        // Verificar si el usuario ya existe por email
        $stmt_check = $db->prepare("SELECT id FROM bbp_users WHERE email = ?");
        $stmt_check->bind_param("s", $prof['email']);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        $existing_user = $result_check->fetch_assoc();
        $stmt_check->close();
        
        if ($existing_user) {
            // Usuario ya existe, usar su ID
            $user_id = $existing_user['id'];
            echo "⚠ Usuario {$prof['display_name']} ya existe (ID: {$user_id}), actualizando...\n";
            
            // Actualizar usuario existente (sin cambiar password_hash)
            $stmt = $db->prepare("
                UPDATE bbp_users 
                SET role = 'profesional', 
                    verification_status = 'verified',
                    email_verified_at = COALESCE(email_verified_at, NOW()),
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $stmt->close();
        } else {
            // Insertar nuevo usuario (sin especificar ID)
            $stmt = $db->prepare("
                INSERT INTO bbp_users (email, password_hash, role, email_verified_at, verification_status, created_at, updated_at)
                VALUES (?, ?, 'profesional', NOW(), 'verified', NOW(), NOW())
            ");
            $stmt->bind_param("ss", $prof['email'], $password_hash);
            $stmt->execute();
            $user_id = $db->insert_id;
            $stmt->close();
            echo "✓ Usuario {$prof['display_name']} creado (ID: {$user_id})\n";
        }
        
        // Insertar o actualizar perfil
        $stmt = $db->prepare("
            INSERT INTO bbp_profiles_professionals 
            (user_id, first_name, last_name, display_name, company_name, phone_number, dni, birth_date, phone, country, city, zone, locality, province, profile_image_url, bio, service_types, service_modalities, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Argentina', 'Buenos Aires', ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                first_name = VALUES(first_name),
                last_name = VALUES(last_name),
                display_name = VALUES(display_name),
                company_name = VALUES(company_name),
                phone_number = VALUES(phone_number),
                zone = VALUES(zone),
                locality = VALUES(locality),
                province = VALUES(province),
                bio = VALUES(bio),
                service_types = VALUES(service_types),
                service_modalities = VALUES(service_modalities),
                updated_at = NOW()
        ");
        $stmt->bind_param("isssssssssssssss", 
            $user_id,
            $prof['first_name'],
            $prof['last_name'],
            $prof['display_name'],
            $prof['company_name'],
            $prof['phone_number'],
            $prof['dni'],
            $prof['birth_date'],
            $prof['phone_number'],
            $prof['zone'],
            $prof['locality'],
            $prof['province'],
            $prof['profile_image_url'],
            $prof['bio'],
            $prof['service_types'],
            $prof['service_modalities']
        );
        $stmt->execute();
        $stmt->close();
        echo "  ✓ Perfil creado/actualizado\n";
        
        // Eliminar servicios existentes del profesional antes de insertar nuevos (para evitar duplicados)
        $stmt = $db->prepare("DELETE FROM bbp_services WHERE professional_user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
        
        // Insertar servicios
        foreach ($prof['services'] as $service) {
            $stmt = $db->prepare("
                INSERT INTO bbp_services 
                (professional_user_id, service_type, title, description, price, duration, modalities, is_active, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())
            ");
            $stmt->bind_param("isssdis", 
                $user_id,
                $service['type'],
                $service['title'],
                $service['description'],
                $service['price'],
                $service['duration'],
                $service['modalities']
            );
            $stmt->execute();
            $stmt->close();
        }
        echo "  ✓ Servicios insertados (" . count($prof['services']) . " servicios)\n\n";
        
    } catch (Exception $e) {
        echo "✗ Error al insertar {$prof['display_name']}: " . $e->getMessage() . "\n\n";
    }
}

echo "\n✓ Proceso completado!\n\n";
echo "Profesionales insertados:\n";
$stmt = $db->query("
    SELECT 
        u.id,
        u.email,
        u.verification_status,
        pp.display_name,
        pp.locality,
        COUNT(s.id) as servicios_count
    FROM bbp_users u
    INNER JOIN bbp_profiles_professionals pp ON u.id = pp.user_id
    LEFT JOIN bbp_services s ON s.professional_user_id = u.id AND s.is_active = 1
    WHERE u.email IN ('lucia.martinez@bellezabaires.com', 'martina.gomez@bellezabaires.com', 'carla.ruiz@bellezabaires.com', 'valeria.soto@bellezabaires.com')
    GROUP BY u.id, u.email, u.verification_status, pp.display_name, pp.locality
    ORDER BY u.id
");

while ($row = $stmt->fetch_assoc()) {
    echo "  - {$row['display_name']} (ID: {$row['id']}) - {$row['locality']} - {$row['servicios_count']} servicios\n";
}

