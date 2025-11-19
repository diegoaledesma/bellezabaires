<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use App\Helpers\JwtAuthHelper;
use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

// Helper de imágenes (necesario para procesar la galería)
require_once __DIR__ . '/cliente/includes/image_helper.php';

// Establecer headers de seguridad
Security::setSecurityHeaders();

// Verificar si el usuario está autenticado y es cliente
$is_client_logged_in = false;
$client_user_id = null;
try {
    if (JwtAuthHelper::isAuthenticated()) {
        $user = JwtAuthHelper::validateAndGetUser();
        if ($user->role === 'cliente') {
            $is_client_logged_in = true;
            $client_user_id = $user->user_id ?? null;
        }
    }
} catch (\Exception $e) {
    // Usuario no autenticado o no es cliente
    $is_client_logged_in = false;
}

// Obtener ID del servicio desde GET
$service_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($service_id <= 0) {
    $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
    header("Location: " . ($public_path ? rtrim($public_path, '/') . '/' : '/') . "index.php");
    exit;
}

// Obtener datos del servicio y del profesional
$service = null;
$professional = null;
$error = '';

try {
    $db = Database::getInstance();
    
    // Obtener servicio con información del profesional
    $stmt = $db->prepare("
        SELECT 
            s.*,
            pp.user_id as professional_user_id,
            pp.first_name,
            pp.last_name,
            pp.display_name,
            pp.profile_image_url,
            pp.bio,
            pp.locality,
            pp.zone,
            pp.province,
            u.email,
            u.role
        FROM bbp_services s
        INNER JOIN bbp_profiles_professionals pp ON s.professional_user_id = pp.user_id
        INNER JOIN bbp_users u ON pp.user_id = u.id
        WHERE s.id = ? AND s.is_active = 1 AND u.role = 'profesional'
    ");
    
    if ($stmt) {
        $stmt->bind_param("i", $service_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $service = $result->fetch_assoc();
        $stmt->close();
        
        if (!$service) {
            $error = 'Servicio no encontrado o no disponible';
        } else {
            // Procesar galería de imágenes
            $gallery = [];
            $gallery_urls = [];
            if (!empty($service['image_gallery'])) {
                $gallery_data = json_decode($service['image_gallery'], true);
                if (is_array($gallery_data)) {
                    $gallery = $gallery_data;
                    // Construir URLs completas para JavaScript
                    foreach ($gallery as $img) {
                        $gallery_urls[] = buildProfileImageUrl($img);
                    }
                }
            }
            $service['gallery'] = $gallery;
            $service['gallery_urls'] = $gallery_urls;
            
            // Procesar modalidades
            $modalities_raw = $service['modalities'] ?? '[]';
            if (is_numeric($modalities_raw)) {
                $service['modalities'] = [];
            } else {
                $modalities_decoded = json_decode($modalities_raw, true);
                $service['modalities'] = is_array($modalities_decoded) ? $modalities_decoded : [];
            }
            
            // Construir datos del profesional
            $professional = [
                'user_id' => $service['professional_user_id'],
                'first_name' => $service['first_name'],
                'last_name' => $service['last_name'],
                'display_name' => $service['display_name'],
                'profile_image_url' => $service['profile_image_url'],
                'bio' => $service['bio'],
                'locality' => $service['locality'],
                'zone' => $service['zone'],
                'province' => $service['province'],
            ];
        }
    }
} catch (\Exception $e) {
    error_log("Error al obtener datos del servicio: " . $e->getMessage());
    $error = 'Error al cargar el servicio';
}

// Construir nombre del profesional
$prof_name = '';
if ($professional) {
    $prof_name = !empty($professional['display_name']) 
        ? $professional['display_name'] 
        : trim(($professional['first_name'] ?? '') . ' ' . ($professional['last_name'] ?? ''));
}

// Construir ubicación
$location = trim(
    ($professional['locality'] ?? '') . 
    ($professional['zone'] ? ' - ' . $professional['zone'] : '') .
    ($professional['province'] ? ($professional['locality'] || $professional['zone'] ? ', ' : '') . $professional['province'] : '')
);
if (empty($location)) {
    $location = 'Buenos Aires';
}

// Modalidades disponibles
$modality_options = [
    'local' => 'En mi Local',
    'domicilio' => 'A Domicilio',
    'virtual' => 'Virtual / On-Line'
];

// Rutas
$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
$assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'assets';
$index_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'index.php';
$view_profesional_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'profesional/public-profile.php';

// Construir URL de imagen de perfil del profesional
$profile_img = buildProfileImageUrl($professional['profile_image_url'] ?? '');

// Obtener reservas y bloques existentes (solo si el usuario está logueado)
$existing_bookings = [];
$time_blocks = [];
$available_hours = [];

if ($is_client_logged_in && $service) {
    $professional_id = (int)$service['professional_user_id'];
    $service_duration = (int)($service['duration'] ?? 60); // Duración en minutos
    
    // Obtener reservas confirmadas y pendientes del profesional para este servicio
    $stmt = $db->query("SHOW TABLES LIKE 'bbp_bookings'");
    if ($stmt && $stmt->num_rows > 0) {
        $sql = "
            SELECT booking_time, 
                   DATE_ADD(booking_time, INTERVAL COALESCE(s.duration, ?) MINUTE) AS end_time,
                   status
            FROM bbp_bookings b
            LEFT JOIN bbp_services s ON b.service_id = s.id
            WHERE b.professional_user_id = ? 
            AND b.service_id = ?
            AND b.status IN ('pending', 'confirmed')
            AND booking_time >= NOW()
            ORDER BY booking_time ASC
        ";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("iii", $service_duration, $professional_id, $service_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $existing_bookings[] = [
                'start' => $row['booking_time'],
                'end' => $row['end_time'],
                'status' => $row['status']
            ];
        }
        $stmt->close();
    }
    
    // Obtener bloques de tiempo no disponibles
    $stmt = $db->query("SHOW TABLES LIKE 'bbp_blocks'");
    if ($stmt && $stmt->num_rows > 0) {
        $sql = "
            SELECT start_datetime, end_datetime
            FROM bbp_blocks
            WHERE professional_user_id = ?
            AND end_datetime >= NOW()
            ORDER BY start_datetime ASC
        ";
        $stmt = $db->prepare($sql);
        $stmt->bind_param("i", $professional_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $time_blocks[] = [
                'start' => $row['start_datetime'],
                'end' => $row['end_datetime']
            ];
        }
        $stmt->close();
    }
    
    // Generar horarios disponibles para los próximos 30 días
    // Horario por defecto: 9:00 AM a 8:00 PM
    $work_start = 9; // 9 AM
    $work_end = 20; // 8 PM
    
    // Intentar obtener horario del profesional desde availability_json
    $stmt = $db->prepare("
        SELECT availability_json 
        FROM bbp_professionals 
        WHERE user_id = ?
    ");
    if ($stmt) {
        $stmt->bind_param("i", $professional_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $prof_config = $result->fetch_assoc();
        $stmt->close();
        
        if ($prof_config && !empty($prof_config['availability_json'])) {
            $availability = json_decode($prof_config['availability_json'], true);
            if (is_array($availability) && isset($availability['hours'])) {
                $work_start = (int)($availability['hours']['start'] ?? $work_start);
                $work_end = (int)($availability['hours']['end'] ?? $work_end);
            }
        }
    }
    
    // Generar slots disponibles
    $today = new DateTime();
    $today->setTime(0, 0, 0);
    
    for ($day = 0; $day < 30; $day++) {
        $current_date = clone $today;
        $current_date->modify("+{$day} days");
        $date_str = $current_date->format('Y-m-d');
        $day_name = $current_date->format('N'); // 1 (Monday) to 7 (Sunday)
        
        // Saltar domingos por defecto (puede ajustarse según disponibilidad)
        if ($day_name == 7) {
            continue;
        }
        
        $slots = [];
        for ($hour = $work_start; $hour < $work_end; $hour++) {
            for ($minute = 0; $minute < 60; $minute += 30) { // Slots cada 30 minutos
                $slot_start = clone $current_date;
                $slot_start->setTime($hour, $minute, 0);
                $slot_end = clone $slot_start;
                $slot_end->modify("+{$service_duration} minutes");
                
                // Verificar si el slot está disponible
                $is_available = true;
                
                // Verificar contra reservas existentes
                foreach ($existing_bookings as $booking) {
                    $booking_start = new DateTime($booking['start']);
                    $booking_end = new DateTime($booking['end']);
                    
                    if (($slot_start >= $booking_start && $slot_start < $booking_end) ||
                        ($slot_end > $booking_start && $slot_end <= $booking_end) ||
                        ($slot_start <= $booking_start && $slot_end >= $booking_end)) {
                        $is_available = false;
                        break;
                    }
                }
                
                // Verificar contra bloques de tiempo
                if ($is_available) {
                    foreach ($time_blocks as $block) {
                        $block_start = new DateTime($block['start']);
                        $block_end = new DateTime($block['end']);
                        
                        if (($slot_start >= $block_start && $slot_start < $block_end) ||
                            ($slot_end > $block_start && $slot_end <= $block_end) ||
                            ($slot_start <= $block_start && $slot_end >= $block_end)) {
                            $is_available = false;
                            break;
                        }
                    }
                }
                
                // No permitir slots en el pasado
                if ($slot_start < new DateTime()) {
                    $is_available = false;
                }
                
                if ($is_available) {
                    $slots[] = [
                        'time' => $slot_start->format('H:i'),
                        'datetime' => $slot_start->format('Y-m-d H:i:s')
                    ];
                }
            }
        }
        
        if (!empty($slots)) {
            // Nombres de días en español
            $day_names_es = [
                'Monday' => 'Lunes',
                'Tuesday' => 'Martes',
                'Wednesday' => 'Miércoles',
                'Thursday' => 'Jueves',
                'Friday' => 'Viernes',
                'Saturday' => 'Sábado',
                'Sunday' => 'Domingo'
            ];
            
            $day_name_en = $current_date->format('l');
            $day_name_es = $day_names_es[$day_name_en] ?? $day_name_en;
            
            $available_hours[$date_str] = [
                'date' => $current_date->format('d/m/Y'),
                'day_name' => $day_name_es,
                'slots' => $slots
            ];
        }
    }
}

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $service ? Helper::escape($service['title'] ?? 'Servicio') . ' - ' : '' ?>Detalle del Servicio - Belleza Baires</title>
    <meta name="description" content="<?= $service ? Helper::escape(substr($service['description'] ?? '', 0, 160)) : '' ?>">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: {
                            DEFAULT: '#00817e',
                            dark: '#006d6a',
                            light: '#00a5a2',
                        },
                        accent: '#ff6b6b',
                    },
                    fontFamily: {
                        sans: ['Poppins', 'sans-serif'],
                    },
                },
            },
        }
    </script>
    <style>
        * { box-sizing: border-box; }
        body { 
            font-family: 'Poppins', sans-serif; 
            -webkit-font-smoothing: antialiased; 
            -moz-osx-font-smoothing: grayscale;
        }
        .scrollbar-hide {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        .scrollbar-hide::-webkit-scrollbar {
            display: none;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200">

    <!-- Navbar -->
    <nav class="sticky top-0 z-50 bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <a href="<?= $index_path ?>" class="flex items-center">
                    <img 
                        src="<?= $assets_path ?>/img/logo.png" 
                        alt="Belleza Baires" 
                        class="h-10 object-contain"
                        onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/logo-blanco.png'"
                    >
                </a>
                <a href="<?= $index_path ?>" class="flex items-center gap-2 px-4 py-2.5 text-sm font-semibold text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 hover:text-primary dark:hover:text-primary-light rounded-xl transition-all duration-200 shadow-sm hover:shadow-md transform hover:-translate-y-0.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    <span>Volver al inicio</span>
                </a>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 lg:py-8">
        <?php if ($error || !$service): ?>
            <div class="bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50 rounded-lg p-6 text-center">
                <p class="text-red-800 dark:text-red-200 text-lg font-medium mb-4"><?= Helper::escape($error ?: 'Servicio no encontrado') ?></p>
                <a href="<?= $index_path ?>" class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 hover:text-primary dark:hover:text-primary-light rounded-xl transition-all duration-200 shadow-sm hover:shadow-md transform hover:-translate-y-0.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    <span>Volver al inicio</span>
                </a>
            </div>
        <?php else: ?>

            <!-- Layout principal -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:gap-8">
                <!-- Columna principal: Contenido del servicio -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- Galería de imágenes -->
                    <?php if (!empty($service['gallery'])): ?>
                        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md overflow-hidden border border-gray-200 dark:border-gray-700">
                            <!-- Imagen principal -->
                            <div id="main-image-container" class="relative w-full h-96 bg-gray-100 dark:bg-gray-700 overflow-hidden">
                                <?php 
                                $main_img = $service['gallery'][0];
                                $main_img_url = buildProfileImageUrl($main_img);
                                ?>
                                <img 
                                    id="main-image"
                                    src="<?= htmlspecialchars($main_img_url) ?>" 
                                    alt="<?= Helper::escape($service['title']) ?>" 
                                    class="w-full h-full object-cover"
                                    onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                                >
                            </div>
                            
                            <!-- Miniaturas -->
                            <?php if (count($service['gallery']) > 1): ?>
                                <div class="p-4 bg-gray-50 dark:bg-gray-900/50 border-t border-gray-200 dark:border-gray-700">
                                    <div class="flex gap-2 overflow-x-auto pb-2 justify-center">
                                        <?php foreach ($service['gallery'] as $idx => $img): 
                                            $thumb_url = buildProfileImageUrl($img);
                                        ?>
                                            <button 
                                                type="button"
                                                onclick="changeMainImage(<?= $idx ?>)"
                                                data-image-index="<?= $idx ?>"
                                                class="thumbnail-btn flex-shrink-0 w-24 h-24 rounded-lg overflow-hidden border-2 transition-all duration-200 cursor-pointer <?= $idx === 0 ? 'border-primary ring-2 ring-primary/50 shadow-lg' : 'border-gray-200 dark:border-gray-700 hover:border-primary/50' ?>"
                                                aria-label="Ver imagen <?= $idx + 1 ?>"
                                            >
                                                <img 
                                                    src="<?= htmlspecialchars($thumb_url) ?>" 
                                                    alt="Miniatura <?= $idx + 1 ?>" 
                                                    class="w-full h-full object-cover"
                                                    onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                                                >
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-12 border border-gray-200 dark:border-gray-700">
                            <div class="w-full h-96 bg-gray-100 dark:bg-gray-700 rounded-lg flex items-center justify-center">
                                <div class="text-center">
                                    <svg class="w-16 h-16 mx-auto text-gray-400 dark:text-gray-500 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                    </svg>
                                    <p class="text-gray-500 dark:text-gray-400 text-sm">Sin imágenes disponibles</p>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Información del servicio -->
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 md:p-8 border border-gray-200 dark:border-gray-700">
                        <h1 class="text-3xl font-bold text-gray-900 dark:text-white mb-4">
                            <?= Helper::escape($service['title']) ?>
                        </h1>

                        <!-- Modalidades -->
                        <?php if (!empty($service['modalities']) && is_array($service['modalities'])): ?>
                            <div class="mb-6">
                                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Modalidades disponibles:</h3>
                                <div class="flex flex-wrap gap-2">
                                    <?php foreach ($service['modalities'] as $mod): ?>
                                        <span class="inline-flex items-center gap-2 px-3 py-1.5 text-sm font-medium rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300">
                                            <?php if ($mod === 'local'): ?>
                                                <svg class="w-4 h-4 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                                                </svg>
                                            <?php elseif ($mod === 'domicilio'): ?>
                                                <svg class="w-4 h-4 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                                                </svg>
                                            <?php elseif ($mod === 'virtual'): ?>
                                                <svg class="w-4 h-4 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                                </svg>
                                            <?php endif; ?>
                                            <span><?= Helper::escape($modality_options[$mod] ?? $mod) ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Descripción -->
                        <?php if (!empty($service['description'])): ?>
                            <div class="mb-6">
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-3">Descripción</h3>
                                <div class="prose prose-sm max-w-none text-gray-700 dark:text-gray-300">
                                    <?php 
                                    // Limpiar tabulaciones y espacios múltiples, pero preservar saltos de línea
                                    $clean_description = preg_replace('/\t+/', ' ', $service['description']);
                                    $clean_description = preg_replace('/[ \t]+/', ' ', $clean_description);
                                    $clean_description = trim($clean_description);
                                    echo nl2br(Helper::escape($clean_description));
                                    ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Sidebar: Información del profesional y pago -->
                <div class="lg:col-span-1 space-y-6">
                    <!-- Información del profesional -->
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-4">Profesional</h2>
                        <div class="flex items-start gap-3 mb-4">
                            <img 
                                src="<?= htmlspecialchars($profile_img) ?>" 
                                alt="<?= Helper::escape($prof_name) ?>" 
                                class="w-16 h-16 rounded-full object-cover border-2 border-gray-200 dark:border-gray-700 flex-shrink-0"
                                onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                            >
                            <div class="flex-1 min-w-0">
                                <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-1 truncate">
                                    <?= Helper::escape($prof_name) ?>
                                </h3>
                                <p class="text-sm text-gray-600 dark:text-gray-400 flex items-center gap-1.5 truncate">
                                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                    <span><?= Helper::escape($location) ?></span>
                                </p>
                            </div>
                        </div>
                        <?php if (!empty($professional['bio'])): ?>
                            <p class="text-sm text-gray-700 dark:text-gray-300 line-clamp-4 leading-relaxed mb-4">
                                <?= Helper::escape($professional['bio']) ?>
                            </p>
                        <?php endif; ?>
                        <a 
                            href="<?= htmlspecialchars($view_profesional_path . '?id=' . urlencode((string)$professional['user_id'])) ?>" 
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors font-medium text-sm"
                        >
                            Ver perfil completo
                        </a>
                    </div>

                    <!-- Bloque de pago -->
                    <?php if ($is_client_logged_in): ?>
                        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700 mt-6">
                            <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-4">Reservar Servicio</h2>
                            <div class="mb-4">
                                <p class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Precio del servicio</p>
                                <p class="text-3xl font-bold text-primary dark:text-primary-light">
                                    $<?= number_format((float)($service['price'] ?? 0), 0, ',', '.') ?>
                                </p>
                            </div>
                            <div class="mb-6">
                                <p class="text-sm text-gray-600 dark:text-gray-400 flex items-center gap-2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    <span>Duración: <?= number_format((int)($service['duration'] ?? 0), 0, ',', '.') ?> minutos</span>
                                </p>
                            </div>
                            
                            <!-- Selector de Fecha y Hora -->
                            <?php if (!empty($available_hours)): ?>
                                <div class="mb-6">
                                    <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">
                                        Seleccionar fecha y horario
                                    </label>
                                    
                                    <!-- Selector de Fecha -->
                                    <div class="mb-4">
                                        <select id="booking-date" class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">
                                            <option value="">Selecciona una fecha</option>
                                            <?php foreach ($available_hours as $date_str => $date_info): ?>
                                                <option value="<?= htmlspecialchars($date_str) ?>">
                                                    <?= htmlspecialchars($date_info['day_name']) ?> - <?= htmlspecialchars($date_info['date']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <!-- Selector de Hora -->
                                    <div id="time-slots-container" class="hidden">
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Horarios disponibles:
                                        </label>
                                        <div id="time-slots" class="grid grid-cols-3 gap-2 max-h-48 overflow-y-auto">
                                            <!-- Los slots se cargarán dinámicamente -->
                                        </div>
                                    </div>
                                    
                                    <!-- Mensaje cuando no hay horarios -->
                                    <div id="no-slots-message" class="hidden text-sm text-gray-500 dark:text-gray-400 italic">
                                        No hay horarios disponibles para esta fecha.
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="mb-6 p-4 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-lg">
                                    <p class="text-sm text-yellow-800 dark:text-yellow-200">
                                        <svg class="w-4 h-4 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        No hay horarios disponibles en este momento. Por favor, contacta directamente al profesional.
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <form id="payment-form" method="POST">
                                <input type="hidden" name="service_id" value="<?= (int)$service['id'] ?>">
                                <input type="hidden" name="professional_id" value="<?= (int)$professional['user_id'] ?>">
                                <input type="hidden" name="amount" value="<?= (float)($service['price'] ?? 0) ?>">
                                <input type="hidden" name="booking_time" id="booking-time-input" value="">
                                <button 
                                    type="submit"
                                    id="payment-button"
                                    class="w-full px-4 py-3 bg-green-600 hover:bg-green-700 text-white rounded-lg transition-colors font-semibold shadow-md hover:shadow-lg flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed"
                                    <?php if (!empty($available_hours)): ?>disabled<?php endif; ?>
                                >
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path>
                                    </svg>
                                    <span id="payment-button-text">Pagar con Mercado Pago</span>
                                    <span id="payment-button-loading" class="hidden">
                                        <svg class="animate-spin h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                    </span>
                                </button>
                            </form>
                            
                            <!-- Botón de Testing -->
                            <form id="test-booking-form" method="POST" class="mt-3">
                                <input type="hidden" name="service_id" value="<?= (int)$service['id'] ?>">
                                <input type="hidden" name="professional_id" value="<?= (int)$professional['user_id'] ?>">
                                <input type="hidden" name="booking_time" id="booking-time-input-test" value="">
                                <button 
                                    type="submit"
                                    id="test-booking-button"
                                    class="w-full px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors font-medium text-sm shadow-sm hover:shadow-md flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed"
                                    <?php if (!empty($available_hours)): ?>disabled<?php endif; ?>
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    <span id="test-booking-button-text">Reservar sin pago (Testing)</span>
                                    <span id="test-booking-button-loading" class="hidden">
                                        <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                    </span>
                                </button>
                            </form>
                            <p class="text-xs text-center text-gray-500 dark:text-gray-400 mt-3">
                                Pago seguro procesado por Mercado Pago
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Barra de compra móvil -->
            <?php if ($is_client_logged_in): ?>
                <div class="lg:hidden fixed bottom-0 left-0 right-0 z-50 bg-white dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700 shadow-lg">
                    <div class="max-w-7xl mx-auto px-4 py-3">
                        <?php if (!empty($available_hours)): ?>
                            <!-- Selector de fecha y hora móvil -->
                            <div class="mb-3 pb-3 border-b border-gray-200 dark:border-gray-700">
                                <select id="booking-date-mobile" class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-primary">
                                    <option value="">Selecciona fecha</option>
                                    <?php foreach ($available_hours as $date_str => $date_info): ?>
                                        <option value="<?= htmlspecialchars($date_str) ?>">
                                            <?= htmlspecialchars($date_info['day_name']) ?> - <?= htmlspecialchars($date_info['date']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div id="time-slots-mobile-container" class="hidden mt-2">
                                    <div id="time-slots-mobile" class="flex flex-wrap gap-2 max-h-32 overflow-y-auto">
                                        <!-- Los slots se cargarán dinámicamente -->
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Precio</p>
                                <p class="text-xl font-bold text-primary dark:text-primary-light">
                                    $<?= number_format((float)($service['price'] ?? 0), 0, ',', '.') ?>
                                </p>
                            </div>
                            <div class="flex flex-col gap-2">
                                <form id="payment-form-mobile" method="POST">
                                    <input type="hidden" name="service_id" value="<?= (int)$service['id'] ?>">
                                    <input type="hidden" name="professional_id" value="<?= (int)$professional['user_id'] ?>">
                                    <input type="hidden" name="amount" value="<?= (float)($service['price'] ?? 0) ?>">
                                    <input type="hidden" name="booking_time" id="booking-time-input-mobile" value="">
                                    <button 
                                        type="submit"
                                        id="payment-button-mobile"
                                        class="w-full px-6 py-2.5 bg-green-600 hover:bg-green-700 text-white rounded-lg transition-colors font-semibold flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed"
                                        <?php if (!empty($available_hours)): ?>disabled<?php endif; ?>
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path>
                                        </svg>
                                        <span id="payment-button-text-mobile">Reservar</span>
                                        <span id="payment-button-loading-mobile" class="hidden">
                                            <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </span>
                                    </button>
                                </form>
                                
                                <!-- Botón de Testing Móvil -->
                                <form id="test-booking-form-mobile" method="POST">
                                    <input type="hidden" name="service_id" value="<?= (int)$service['id'] ?>">
                                    <input type="hidden" name="professional_id" value="<?= (int)$professional['user_id'] ?>">
                                    <input type="hidden" name="booking_time" id="booking-time-input-mobile-test" value="">
                                    <button 
                                        type="submit"
                                        id="test-booking-button-mobile"
                                        class="w-full px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors font-medium text-xs flex items-center justify-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed"
                                        <?php if (!empty($available_hours)): ?>disabled<?php endif; ?>
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <span id="test-booking-button-text-mobile">Testing</span>
                                        <span id="test-booking-button-loading-mobile" class="hidden">
                                            <svg class="animate-spin h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                        </span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <!-- Footer -->
    <?php
    // Las variables $assets_path y $index_path ya están definidas arriba
    include __DIR__ . '/includes/footer.php';
    ?>

    <script>
        // Array de URLs de imágenes desde PHP
        const serviceImages = <?= json_encode($service['gallery_urls'] ?? []) ?>;
        
        function changeMainImage(imageIndex) {
            const mainImage = document.getElementById('main-image');
            if (mainImage && serviceImages[imageIndex]) {
                // Efecto de fade out/in
                mainImage.style.opacity = '0.5';
                setTimeout(() => {
                    mainImage.src = serviceImages[imageIndex];
                    mainImage.style.opacity = '1';
                }, 200);
            }
            
            // Actualizar bordes de las miniaturas
            const thumbnails = document.querySelectorAll('.thumbnail-btn');
            thumbnails.forEach((thumb, index) => {
                if (index === imageIndex) {
                    thumb.classList.add('border-primary', 'ring-2', 'ring-primary/50', 'shadow-lg');
                    thumb.classList.remove('border-gray-200', 'dark:border-gray-700', 'hover:border-primary/50');
                } else {
                    thumb.classList.remove('border-primary', 'ring-2', 'ring-primary/50', 'shadow-lg');
                    thumb.classList.add('border-gray-200', 'dark:border-gray-700', 'hover:border-primary/50');
                }
            });
        }
        
        // Manejo del selector de fecha y hora
        <?php if ($is_client_logged_in && !empty($available_hours)): ?>
        const availableHours = <?= json_encode($available_hours, JSON_UNESCAPED_UNICODE) ?>;
        
        document.addEventListener('DOMContentLoaded', function() {
            const dateSelect = document.getElementById('booking-date');
            const timeSlotsContainer = document.getElementById('time-slots-container');
            const timeSlots = document.getElementById('time-slots');
            const noSlotsMessage = document.getElementById('no-slots-message');
            const bookingTimeInput = document.getElementById('booking-time-input');
            const paymentButton = document.getElementById('payment-button');
            
            if (dateSelect) {
                dateSelect.addEventListener('change', function() {
                    const selectedDate = this.value;
                    
                    // Limpiar selección anterior
                    bookingTimeInput.value = '';
                    const bookingTimeInputTest = document.getElementById('booking-time-input-test');
                    if (bookingTimeInputTest) {
                        bookingTimeInputTest.value = '';
                    }
                    paymentButton.disabled = true;
                    const testBookingButton = document.getElementById('test-booking-button');
                    if (testBookingButton) {
                        testBookingButton.disabled = true;
                    }
                    
                    if (selectedDate && availableHours[selectedDate]) {
                        const dateInfo = availableHours[selectedDate];
                        
                        if (dateInfo.slots && dateInfo.slots.length > 0) {
                            // Mostrar contenedor de horarios
                            timeSlotsContainer.classList.remove('hidden');
                            noSlotsMessage.classList.add('hidden');
                            
                            // Limpiar slots anteriores
                            timeSlots.innerHTML = '';
                            
                            // Crear botones para cada slot
                            dateInfo.slots.forEach(function(slot) {
                                const button = document.createElement('button');
                                button.type = 'button';
                                button.className = 'px-3 py-2 text-sm font-medium rounded-lg border-2 border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:border-primary hover:bg-primary/10 dark:hover:bg-primary/20 hover:text-primary dark:hover:text-primary-light transition-all duration-200';
                                button.textContent = slot.time;
                                button.dataset.datetime = slot.datetime;
                                
                                button.addEventListener('click', function() {
                                    // Remover selección anterior
                                    timeSlots.querySelectorAll('button').forEach(btn => {
                                        btn.classList.remove('border-primary', 'bg-primary', 'text-white', 'dark:bg-primary', 'dark:text-white');
                                        btn.classList.add('border-gray-300', 'dark:border-gray-600', 'bg-white', 'dark:bg-gray-700', 'text-gray-700', 'dark:text-gray-300');
                                    });
                                    
                                    // Marcar como seleccionado
                                    this.classList.remove('border-gray-300', 'dark:border-gray-600', 'bg-white', 'dark:bg-gray-700', 'text-gray-700', 'dark:text-gray-300');
                                    this.classList.add('border-primary', 'bg-primary', 'text-white', 'dark:bg-primary', 'dark:text-white');
                                    
                                    // Guardar valor en ambos formularios
                                    bookingTimeInput.value = slot.datetime;
                                    const bookingTimeInputTest = document.getElementById('booking-time-input-test');
                                    if (bookingTimeInputTest) {
                                        bookingTimeInputTest.value = slot.datetime;
                                    }
                                    paymentButton.disabled = false;
                                    const testBookingButton = document.getElementById('test-booking-button');
                                    if (testBookingButton) {
                                        testBookingButton.disabled = false;
                                    }
                                });
                                
                                timeSlots.appendChild(button);
                            });
                        } else {
                            // No hay slots disponibles
                            timeSlotsContainer.classList.add('hidden');
                            noSlotsMessage.classList.remove('hidden');
                        }
                    } else {
                        // Ocultar contenedor si no hay fecha seleccionada
                        timeSlotsContainer.classList.add('hidden');
                        noSlotsMessage.classList.add('hidden');
                    }
                });
            }
        });
        <?php endif; ?>
        
        // Manejo del formulario de pago (desktop)
        <?php if ($is_client_logged_in): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const paymentForm = document.getElementById('payment-form');
            const paymentButton = document.getElementById('payment-button');
            const paymentButtonText = document.getElementById('payment-button-text');
            const paymentButtonLoading = document.getElementById('payment-button-loading');
            
            // Formulario mobile
            const paymentFormMobile = document.getElementById('payment-form-mobile');
            const paymentButtonMobile = document.getElementById('payment-button-mobile');
            const paymentButtonTextMobile = document.getElementById('payment-button-text-mobile');
            const paymentButtonLoadingMobile = document.getElementById('payment-button-loading-mobile');
            
            // Manejo del selector móvil
            <?php if ($is_client_logged_in && !empty($available_hours)): ?>
            const dateSelectMobile = document.getElementById('booking-date-mobile');
            const timeSlotsMobileContainer = document.getElementById('time-slots-mobile-container');
            const timeSlotsMobile = document.getElementById('time-slots-mobile');
            const bookingTimeInputMobile = document.getElementById('booking-time-input-mobile');
            
            if (dateSelectMobile) {
                dateSelectMobile.addEventListener('change', function() {
                    const selectedDate = this.value;
                    
                    bookingTimeInputMobile.value = '';
                    const bookingTimeInputMobileTest = document.getElementById('booking-time-input-mobile-test');
                    if (bookingTimeInputMobileTest) {
                        bookingTimeInputMobileTest.value = '';
                    }
                    if (paymentButtonMobile) paymentButtonMobile.disabled = true;
                    const testBookingButtonMobile = document.getElementById('test-booking-button-mobile');
                    if (testBookingButtonMobile) {
                        testBookingButtonMobile.disabled = true;
                    }
                    
                    if (selectedDate && availableHours[selectedDate]) {
                        const dateInfo = availableHours[selectedDate];
                        
                        if (dateInfo.slots && dateInfo.slots.length > 0) {
                            timeSlotsMobileContainer.classList.remove('hidden');
                            timeSlotsMobile.innerHTML = '';
                            
                            dateInfo.slots.forEach(function(slot) {
                                const button = document.createElement('button');
                                button.type = 'button';
                                button.className = 'px-2 py-1.5 text-xs font-medium rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:border-primary hover:bg-primary/10 hover:text-primary transition-all';
                                button.textContent = slot.time;
                                button.dataset.datetime = slot.datetime;
                                
                                button.addEventListener('click', function() {
                                    timeSlotsMobile.querySelectorAll('button').forEach(btn => {
                                        btn.classList.remove('border-primary', 'bg-primary', 'text-white');
                                        btn.classList.add('border-gray-300', 'dark:border-gray-600', 'bg-white', 'dark:bg-gray-700');
                                    });
                                    
                                    this.classList.remove('border-gray-300', 'dark:border-gray-600', 'bg-white', 'dark:bg-gray-700');
                                    this.classList.add('border-primary', 'bg-primary', 'text-white');
                                    
                                    bookingTimeInputMobile.value = slot.datetime;
                                    const bookingTimeInputMobileTest = document.getElementById('booking-time-input-mobile-test');
                                    if (bookingTimeInputMobileTest) {
                                        bookingTimeInputMobileTest.value = slot.datetime;
                                    }
                                    if (paymentButtonMobile) paymentButtonMobile.disabled = false;
                                    const testBookingButtonMobile = document.getElementById('test-booking-button-mobile');
                                    if (testBookingButtonMobile) {
                                        testBookingButtonMobile.disabled = false;
                                    }
                                });
                                
                                timeSlotsMobile.appendChild(button);
                            });
                        } else {
                            timeSlotsMobileContainer.classList.add('hidden');
                        }
                    } else {
                        timeSlotsMobileContainer.classList.add('hidden');
                    }
                });
            }
            <?php endif; ?>
            
            // Validar que se haya seleccionado fecha y hora antes de enviar
            function validateBookingTime(form) {
                <?php if (!empty($available_hours)): ?>
                const bookingTimeInput = form.id === 'payment-form-mobile' 
                    ? document.getElementById('booking-time-input-mobile')
                    : document.getElementById('booking-time-input');
                if (!bookingTimeInput || !bookingTimeInput.value) {
                    alert('Por favor, selecciona una fecha y horario para la reserva.');
                    return false;
                }
                <?php endif; ?>
                return true;
            }
            
            function handlePayment(form, button, buttonText, buttonLoading) {
                if (!form) return;
                
                form.addEventListener('submit', async function(e) {
                    e.preventDefault();
                    
                    // Validar selección de fecha y hora
                    if (!validateBookingTime(form)) {
                        return;
                    }
                    
                    // Deshabilitar botón y mostrar loading
                    button.disabled = true;
                    buttonText.classList.add('hidden');
                    buttonLoading.classList.remove('hidden');
                    
                    const formData = new FormData(form);
                    
                    try {
                        const response = await fetch('<?= htmlspecialchars(($public_path ? rtrim($public_path, '/') . '/' : '') . 'api/create-payment.php') ?>', {
                            method: 'POST',
                            body: formData
                        });
                        
                        const data = await response.json();
                        
                        if (data.success && data.payment_url) {
                            // Redirigir a Mercado Pago
                            window.location.href = data.payment_url;
                        } else {
                            // Mostrar error con mejor UX
                            const errorMsg = data.error || 'Error desconocido';
                            alert('Error al procesar el pago: ' + errorMsg);
                            button.disabled = false;
                            buttonText.classList.remove('hidden');
                            buttonLoading.classList.add('hidden');
                        }
                    } catch (error) {
                        console.error('Error:', error);
                        alert('Error al procesar el pago. Por favor, intenta nuevamente.');
                        button.disabled = false;
                        buttonText.classList.remove('hidden');
                        buttonLoading.classList.add('hidden');
                    }
                });
            }
            
            handlePayment(paymentForm, paymentButton, paymentButtonText, paymentButtonLoading);
            handlePayment(paymentFormMobile, paymentButtonMobile, paymentButtonTextMobile, paymentButtonLoadingMobile);
            
            // Función para manejar el formulario de testing
            function handleTestBooking(form, button, buttonText, buttonLoading) {
                if (!form || !button) return;
                
                form.addEventListener('submit', async function(e) {
                    e.preventDefault();
                    
                    // Validar selección de fecha y hora
                    if (!validateBookingTime(form)) {
                        return;
                    }
                    
                    // Deshabilitar botón y mostrar loading
                    button.disabled = true;
                    if (buttonText) buttonText.classList.add('hidden');
                    if (buttonLoading) buttonLoading.classList.remove('hidden');
                    
                    const formData = new FormData(form);
                    
                    try {
                        const response = await fetch('<?= htmlspecialchars(($public_path ? rtrim($public_path, '/') . '/' : '') . 'api/create-booking-test.php') ?>', {
                            method: 'POST',
                            body: formData
                        });
                        
                        console.log('Status HTTP:', response.status);
                        console.log('Headers:', response.headers);
                        
                        let data;
                        try {
                            data = await response.json();
                        } catch (jsonError) {
                            const text = await response.text();
                            console.error('Error al parsear JSON:', text);
                            throw new Error('Respuesta inválida del servidor: ' + text.substring(0, 200));
                        }
                        
                        console.log('Respuesta del servidor:', data);
                        
                        if (!response.ok) {
                            // Error HTTP
                            const errorMsg = data.error || `Error HTTP ${response.status}`;
                            console.error('Error del servidor:', errorMsg);
                            alert('Error al crear la reserva: ' + errorMsg);
                            button.disabled = false;
                            if (buttonText) buttonText.classList.remove('hidden');
                            if (buttonLoading) buttonLoading.classList.add('hidden');
                            return;
                        }
                        
                        if (data.success && data.booking_id && data.redirect_url) {
                            // Mostrar mensaje de éxito antes de redirigir
                            alert('Reserva creada exitosamente (ID: ' + data.booking_id + ')');
                            // Redirigir a la página de confirmación
                            window.location.href = data.redirect_url;
                        } else {
                            // Mostrar error
                            const errorMsg = data.error || 'Error desconocido - La reserva no se creó';
                            console.error('Error del servidor:', errorMsg, data);
                            alert('Error al crear la reserva: ' + errorMsg + '\n\nRespuesta completa: ' + JSON.stringify(data));
                            button.disabled = false;
                            if (buttonText) buttonText.classList.remove('hidden');
                            if (buttonLoading) buttonLoading.classList.add('hidden');
                        }
                    } catch (error) {
                        console.error('Error de red:', error);
                        alert('Error al procesar la reserva. Por favor, intenta nuevamente.\n\nDetalles: ' + error.message);
                        button.disabled = false;
                        if (buttonText) buttonText.classList.remove('hidden');
                        if (buttonLoading) buttonLoading.classList.add('hidden');
                    }
                });
            }
            
            // Manejo del formulario de testing desktop
            const testBookingForm = document.getElementById('test-booking-form');
            const testBookingButton = document.getElementById('test-booking-button');
            const testBookingButtonText = document.getElementById('test-booking-button-text');
            const testBookingButtonLoading = document.getElementById('test-booking-button-loading');
            handleTestBooking(testBookingForm, testBookingButton, testBookingButtonText, testBookingButtonLoading);
            
            // Manejo del formulario de testing móvil
            const testBookingFormMobile = document.getElementById('test-booking-form-mobile');
            const testBookingButtonMobile = document.getElementById('test-booking-button-mobile');
            const testBookingButtonTextMobile = document.getElementById('test-booking-button-text-mobile');
            const testBookingButtonLoadingMobile = document.getElementById('test-booking-button-loading-mobile');
            handleTestBooking(testBookingFormMobile, testBookingButtonMobile, testBookingButtonTextMobile, testBookingButtonLoadingMobile);
        });
        <?php endif; ?>
    </script>
    <script src="<?= $assets_path ?>/js/theme.js"></script>
</body>
</html>
