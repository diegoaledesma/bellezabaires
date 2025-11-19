<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

// Establecer headers de seguridad
Security::setSecurityHeaders();

// Obtener ID del profesional desde GET
$professional_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($professional_id <= 0) {
    $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
    header("Location: " . ($public_path ? rtrim($public_path, '/') . '/' : '/') . "index.php");
    exit;
}

// Obtener datos del profesional
$professional = null;
$services = [];
$error = '';

try {
    $db = Database::getInstance();
    
    // Obtener perfil del profesional
    $stmt = $db->prepare("
        SELECT 
            pp.*,
            u.email,
            u.role
        FROM bbp_profiles_professionals pp
        INNER JOIN bbp_users u ON pp.user_id = u.id
        WHERE pp.user_id = ? AND u.role = 'profesional'
    ");
    
    if ($stmt) {
        $stmt->bind_param("i", $professional_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $professional = $result->fetch_assoc();
        $stmt->close();
        
        if (!$professional) {
            $error = 'Profesional no encontrado';
        } else {
            // Obtener servicios activos del profesional
            $stmt_services = $db->prepare("
                SELECT 
                    id,
                    service_name,
                    description,
                    price,
                    duration_minutes,
                    modality,
                    image_gallery
                FROM bbp_services
                WHERE professional_user_id = ? AND is_active = 1
                ORDER BY price ASC
            ");
            
            if ($stmt_services) {
                $stmt_services->bind_param("i", $professional_id);
                $stmt_services->execute();
                $result_services = $stmt_services->get_result();
                while ($row = $result_services->fetch_assoc()) {
                    // Procesar galería de imágenes
                    $gallery = [];
                    if (!empty($row['image_gallery'])) {
                        $gallery_data = json_decode($row['image_gallery'], true);
                        if (is_array($gallery_data)) {
                            $gallery = $gallery_data;
                        }
                    }
                    $row['gallery'] = $gallery;
                    $services[] = $row;
                }
                $stmt_services->close();
            }
        }
    }
} catch (\Exception $e) {
    error_log("Error al obtener datos del profesional: " . $e->getMessage());
    $error = 'Error al cargar el perfil del profesional';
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

// Rutas
$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
$assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'assets';
$index_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'index.php';

// Helper de imágenes
require_once __DIR__ . '/cliente/includes/image_helper.php';
$profile_img = buildProfileImageUrl($professional['profile_image_url'] ?? '');
if (strpos($profile_img, '?') === false) {
    $profile_img .= '?t=' . time();
} else {
    $profile_img .= '&t=' . time();
}

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $professional ? Helper::escape($prof_name) . ' - ' : '' ?>Perfil Profesional - Belleza Baires</title>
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
        body { font-family: 'Poppins', sans-serif; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200">

    <!-- Navbar -->
    <nav class="sticky top-0 z-50 bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <a href="<?= $index_path ?>" class="flex items-center" aria-label="Ir al inicio">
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

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <?php if ($error || !$professional): ?>
            <div class="bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50 rounded-lg p-6 text-center">
                <p class="text-red-800 dark:text-red-200 text-lg font-medium"><?= Helper::escape($error ?: 'Profesional no encontrado') ?></p>
                <a href="<?= $index_path ?>" class="mt-4 inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-primary to-primary-dark hover:from-primary-dark hover:to-primary text-white rounded-xl transition-all duration-200 font-semibold shadow-lg hover:shadow-xl transform hover:-translate-y-0.5">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    <span>Volver al inicio</span>
                </a>
            </div>
        <?php else: ?>
            <!-- Header del Profesional -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 md:p-8 mb-6 border border-gray-200 dark:border-gray-700">
                <div class="flex flex-col md:flex-row items-center md:items-start gap-6">
                    <div class="relative">
                        <img 
                            src="<?= htmlspecialchars($profile_img) ?>" 
                            alt="<?= Helper::escape($prof_name) ?>" 
                            class="w-32 h-32 md:w-40 md:h-40 rounded-full object-cover border-4 border-gray-200 dark:border-gray-700"
                            onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                        >
                    </div>
                    <div class="flex-1 text-center md:text-left">
                        <h1 class="text-3xl md:text-4xl font-bold text-gray-900 dark:text-white mb-2"><?= Helper::escape($prof_name) ?></h1>
                        <p class="text-lg text-gray-600 dark:text-gray-400 mb-4">
                            <svg class="w-5 h-5 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                            </svg>
                            <?= Helper::escape($location) ?>
                        </p>
                        <?php if (!empty($professional['bio'])): ?>
                            <p class="text-gray-700 dark:text-gray-300 mb-4"><?= nl2br(Helper::escape($professional['bio'])) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Servicios -->
            <?php if (!empty($services)): ?>
                <div class="mb-6">
                    <h2 class="text-2xl font-bold text-gray-900 dark:text-white mb-4">Servicios</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($services as $service): 
                            $main_img = $service['gallery'][0] ?? null;
                            $service_img_url = '';
                            if ($main_img) {
                                $service_img_url = buildProfileImageUrl($main_img);
                            }
                        ?>
                            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md overflow-hidden border border-gray-200 dark:border-gray-700 hover:shadow-lg transition-shadow">
                                <?php if ($service_img_url): ?>
                                    <img 
                                        src="<?= htmlspecialchars($service_img_url) ?>" 
                                        alt="<?= Helper::escape($service['service_name']) ?>" 
                                        class="w-full h-48 object-cover"
                                        onerror="this.style.display='none'"
                                    >
                                <?php else: ?>
                                    <div class="w-full h-48 bg-gray-100 dark:bg-gray-700 flex items-center justify-center">
                                        <svg class="w-16 h-16 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                        </svg>
                                    </div>
                                <?php endif; ?>
                                <div class="p-6">
                                    <h3 class="text-xl font-semibold text-gray-900 dark:text-white mb-2"><?= Helper::escape($service['service_name']) ?></h3>
                                    <?php if (!empty($service['description'])): ?>
                                        <p class="text-gray-600 dark:text-gray-400 text-sm mb-4"><?= Helper::escape($service['description']) ?></p>
                                    <?php endif; ?>
                                    <div class="flex items-center justify-between">
                                        <div>
                                            <p class="text-2xl font-bold text-primary">$<?= number_format($service['price'], 0, ',', '.') ?></p>
                                            <p class="text-sm text-gray-500 dark:text-gray-400"><?= $service['duration_minutes'] ?> min</p>
                                        </div>
                                        <span class="px-3 py-1 bg-primary/10 dark:bg-primary/20 text-primary text-xs font-medium rounded-full">
                                            <?= Helper::escape($service['modality'] ?? 'Presencial') ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700 text-center">
                    <p class="text-gray-600 dark:text-gray-400">Este profesional aún no tiene servicios disponibles.</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <!-- Footer -->
    <footer class="mt-12 border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                &copy; <?= date('Y') ?> Belleza Baires - Todos los derechos reservados
            </p>
        </div>
    </footer>

    <script src="<?= $assets_path ?>/js/theme.js"></script>
</body>
</html>

