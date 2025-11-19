<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

// Establecer headers de seguridad
Security::setSecurityHeaders();

// Obtener ID del profesional desde la URL
$professional_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($professional_id <= 0) {
    header("HTTP/1.0 404 Not Found");
    die("Perfil no encontrado");
}

$db = Database::getInstance();

// Obtener perfil del profesional
$stmt = $db->prepare("
    SELECT 
        pp.*,
        u.verification_status,
        u.email_verified_at,
        u.role
    FROM bbp_profiles_professionals pp
    JOIN bbp_users u ON pp.user_id = u.id
    WHERE pp.user_id = ? AND u.role = 'profesional'
");
$stmt->bind_param("i", $professional_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$profile) {
    $stmt_check = $db->prepare("SELECT id, role, email FROM bbp_users WHERE id = ?");
    $stmt_check->bind_param("i", $professional_id);
    $stmt_check->execute();
    $user_check = $stmt_check->get_result()->fetch_assoc();
    $stmt_check->close();
    
    if (!$user_check) {
        header("HTTP/1.0 404 Not Found");
        die("Usuario no encontrado");
    } elseif ($user_check['role'] !== 'profesional') {
        header("HTTP/1.0 404 Not Found");
        die("Este usuario no es un profesional");
    } else {
        header("HTTP/1.0 404 Not Found");
        die("El profesional aún no ha completado su perfil");
    }
}

// Obtener servicios del profesional
$stmt = $db->prepare("
    SELECT id, title, description, price, duration, modalities, service_type, image_gallery
    FROM bbp_services
    WHERE professional_user_id = ? AND is_active = 1
    ORDER BY created_at DESC
");
$stmt->bind_param("i", $professional_id);
$stmt->execute();
$services_raw = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Procesar servicios
$services = [];
foreach ($services_raw as $service) {
    $modalities = [];
    if (!empty($service['modalities'])) {
        $modalities_data = json_decode($service['modalities'], true);
        if (is_array($modalities_data)) {
            $modalities = $modalities_data;
        }
    }
    $service['modalities'] = $modalities;
    
    // Procesar galería de imágenes
    $gallery = [];
    if (!empty($service['image_gallery'])) {
        $gallery_data = json_decode($service['image_gallery'], true);
        if (is_array($gallery_data)) {
            $gallery = $gallery_data;
        }
    }
    $service['gallery'] = $gallery;
    
    $services[] = $service;
}

// Construir URLs de imágenes
$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
$assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'assets';

require_once __DIR__ . '/../cliente/includes/image_helper.php';

$profile_img_url = '';
if (!empty($profile['profile_image_url'])) {
    $profile_img_url = buildProfileImageUrl($profile['profile_image_url']);
} else {
    $fallback_img = 'pof-' . (($professional_id % 4) + 1) . '.jpg';
    $profile_img_url = $assets_path . '/img/' . $fallback_img;
}

$logo_img_url = '';
if (!empty($profile['logo_url'])) {
    $logo_img_url = buildProfileImageUrl($profile['logo_url']);
}

// Procesar información pública
$display_name = !empty($profile['display_name']) 
    ? $profile['display_name'] 
    : trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? ''));
$service_types = !empty($profile['service_types']) ? json_decode($profile['service_types'], true) : [];
$service_modalities = !empty($profile['service_modalities']) ? explode(', ', $profile['service_modalities']) : [];

// Construir ubicación
$location_parts = array_filter([
    $profile['zone'] ?? '',
    $profile['locality'] ?? '',
    $profile['province'] ?? ''
]);
$location = !empty($location_parts) ? implode(', ', $location_parts) : 'Buenos Aires, Argentina';

// Rutas base
$index_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'index.php';
$login_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'login.php';
$view_servicio_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'view-servicio.php';

// Obtener URL de retorno
$return_url = $index_path;
if (isset($_GET['return']) && !empty($_GET['return'])) {
    $decoded_return = urldecode($_GET['return']);
    if (strpos($decoded_return, 'http://') !== 0 && 
        strpos($decoded_return, 'https://') !== 0 && 
        strpos($decoded_return, '//') !== 0 &&
        strpos($decoded_return, 'javascript:') !== 0 &&
        strpos($decoded_return, 'data:') !== 0 &&
        strpos($decoded_return, '<') === false &&
        strpos($decoded_return, '>') === false) {
        if (strpos($decoded_return, '/') === 0) {
            $return_url = $decoded_return;
        } else {
            $return_url = '/' . ltrim($decoded_return, '/');
        }
    }
}

// Verificar si está verificado
$is_verified = ($profile['verification_status'] ?? '') === 'verified';

// Mapeo de modalidades
$modality_labels = [
    'local' => 'En mi Local',
    'domicilio' => 'A domicilio',
    'virtual' => 'Virtual / On-Line'
];

?>
<!DOCTYPE html>
<html lang="es" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Perfil profesional de <?= Helper::escape($display_name) ?> en Belleza Baires. <?= count($services) ?> servicios disponibles.">
    <title><?= Helper::escape($display_name) ?> - Perfil Profesional | Belleza Baires</title>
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
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Poppins', sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        .card-prof {
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            border: 1px solid #e5e7eb;
            padding: 1.5rem;
            transition: all 0.3s ease;
        }
        .dark .card-prof {
            background: #1f2937;
            border-color: #374151;
        }
        .card-prof:hover {
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
    </style>
</head>
<body class="bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200">

    <!-- Navbar -->
    <nav class="sticky top-0 z-50 bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <a href="<?= htmlspecialchars($return_url) ?>" class="flex items-center group">
                    <img 
                        src="<?= $assets_path ?>/img/logo.png" 
                        alt="Belleza Baires" 
                        class="h-10 object-contain transition-transform group-hover:scale-105"
                        onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/logo-blanco.png'"
                    >
                </a>
                <a 
                    href="<?= htmlspecialchars($return_url) ?>" 
                    class="flex items-center gap-2 px-4 py-2.5 text-sm font-semibold text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 hover:text-primary dark:hover:text-primary-light rounded-xl transition-all duration-200 shadow-sm hover:shadow-md transform hover:-translate-y-0.5"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    <span>Volver</span>
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        
        <!-- Header del Perfil -->
        <div class="card-prof mb-8">
            <div class="flex flex-col md:flex-row items-start gap-6">
                <!-- Foto de Perfil -->
                <div class="flex-shrink-0 relative">
                    <img 
                        src="<?= htmlspecialchars($profile_img_url) ?>" 
                        alt="<?= Helper::escape($display_name) ?>"
                        class="w-24 h-24 md:w-32 md:h-32 rounded-full object-cover border-4 border-gray-200 dark:border-gray-700"
                        onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                    >
                    <?php if ($is_verified): ?>
                        <div class="absolute -bottom-1 -right-1 bg-green-500 rounded-full p-1.5 shadow-lg">
                            <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                            </svg>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Información Principal -->
                <div class="flex-1 min-w-0">
                    <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4 mb-4">
                        <div class="flex-1">
                            <h1 class="text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mb-2">
                                <?= Helper::escape($display_name) ?>
                            </h1>
                            <?php if (!empty($profile['company_name'])): ?>
                                <p class="text-lg text-gray-600 dark:text-gray-400 mb-2">
                                    <?= Helper::escape($profile['company_name']) ?>
                                </p>
                            <?php endif; ?>
                            
                            <!-- Ubicación -->
                            <div class="flex items-center text-gray-600 dark:text-gray-400 mb-3">
                                <svg class="w-5 h-5 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                </svg>
                                <span><?= Helper::escape($location) ?></span>
                            </div>
                            
                            <!-- Bio -->
                            <?php if (!empty($profile['bio'])): ?>
                                <p class="text-gray-700 dark:text-gray-300 leading-relaxed mb-4">
                                    <?= nl2br(Helper::escape($profile['bio'])) ?>
                                </p>
                            <?php endif; ?>
                            
                            <!-- Tipos de Servicio -->
                            <?php if (!empty($service_types)): ?>
                                <div class="flex flex-wrap gap-2 mb-3">
                                    <?php foreach ($service_types as $service_type): ?>
                                        <span class="px-3 py-1 bg-primary/10 dark:bg-primary/20 text-primary dark:text-primary-light rounded-full text-sm font-medium">
                                            <?= Helper::escape($service_type) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            
                        </div>
                        
                        <!-- Logo de Empresa -->
                        <?php if (!empty($logo_img_url)): ?>
                            <div class="flex-shrink-0">
                                <div class="bg-gray-100 dark:bg-gray-700 rounded-lg p-3 border border-gray-200 dark:border-gray-600">
                                    <img 
                                        src="<?= htmlspecialchars($logo_img_url) ?>" 
                                        alt="Logo"
                                        class="w-20 h-20 object-contain"
                                    >
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Servicios Section -->
        <div class="mb-6">
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white mb-4">
                Servicios Ofrecidos
            </h2>
            
            <?php if (!empty($services)): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php foreach ($services as $service): 
                        $main_image = !empty($service['gallery']) ? $service['gallery'][0] : null;
                        $service_image_url = '';
                        if ($main_image) {
                            $service_image_url = buildProfileImageUrl($main_image);
                        }
                    ?>
                        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-xl transition-all duration-300 border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col h-full">
                            <!-- Header: Imagen -->
                            <div class="relative w-full h-48 bg-gray-100 dark:bg-gray-700 overflow-hidden">
                                <?php if ($service_image_url): ?>
                                    <img 
                                        src="<?= htmlspecialchars($service_image_url) ?>" 
                                        class="w-full h-full object-cover" 
                                        alt="<?= Helper::escape($service['title'] ?? 'Servicio') ?>" 
                                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                    >
                                <?php endif; ?>
                                <div class="w-full h-full <?= $service_image_url ? 'hidden' : 'flex' ?> items-center justify-center bg-gradient-to-br from-gray-100 to-gray-200 dark:from-gray-700 dark:to-gray-800">
                                    <svg class="w-16 h-16 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                    </svg>
                                </div>
                                <!-- Badge de categoría -->
                                <?php if (!empty($service['service_type'])): ?>
                                    <div class="absolute top-3 left-3">
                                        <span class="px-3 py-1 text-xs font-semibold rounded-full bg-white/90 dark:bg-gray-800/90 text-gray-700 dark:text-gray-300 backdrop-blur-sm shadow-sm">
                                            <?= Helper::escape($service['service_type']) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Body: Contenido -->
                            <div class="p-5 flex-1 flex flex-col">
                                <!-- Título -->
                                <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-3 line-clamp-2 min-h-[3.5rem]">
                                    <?= Helper::escape($service['title'] ?? 'Servicio') ?>
                                </h3>
                                
                                <!-- Modalidades -->
                                <?php if (!empty($service['modalities']) && is_array($service['modalities'])): ?>
                                    <div class="flex flex-wrap gap-2 mb-4">
                                        <?php foreach ($service['modalities'] as $mod): ?>
                                            <span class="px-3 py-1 text-xs font-medium rounded-full bg-primary/10 dark:bg-primary/20 text-primary dark:text-primary-light border border-primary/20">
                                                <?= Helper::escape($modality_labels[$mod] ?? $mod) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Descripción -->
                                <?php if (!empty($service['description'])): ?>
                                    <p class="text-sm text-gray-600 dark:text-gray-400 mb-4 line-clamp-3 flex-1 min-h-[3.75rem]">
                                        <?= Helper::escape($service['description']) ?>
                                    </p>
                                <?php else: ?>
                                    <p class="text-sm text-gray-400 dark:text-gray-500 mb-4 flex-1 min-h-[3.75rem]"></p>
                                <?php endif; ?>
                                
                                <!-- Precio y Duración -->
                                <div class="flex items-baseline justify-between mb-4 pt-4 border-t border-gray-200 dark:border-gray-700">
                                    <div>
                                        <?php if (!empty($service['price'])): ?>
                                            <span class="text-3xl font-bold text-primary dark:text-primary-light">
                                                $<?= number_format((float)$service['price'], 0, ',', '.') ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($service['duration'])): ?>
                                        <div class="flex items-center gap-1 text-sm text-gray-500 dark:text-gray-400">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                            <span class="font-medium"><?= (int)$service['duration'] ?> min</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Botón Ver Detalles -->
                                <a 
                                    href="<?= htmlspecialchars($view_servicio_path) ?>?id=<?= (int)$service['id'] ?>" 
                                    class="w-full bg-primary hover:bg-primary-dark text-white rounded-xl shadow-lg px-6 py-4 text-center font-bold transition-all duration-200 hover:shadow-xl flex items-center justify-between"
                                >
                                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                    </svg>
                                    <div class="flex-1 text-center whitespace-nowrap">
                                        <div class="text-sm leading-tight">Ver detalles del</div>
                                        <div class="text-sm leading-tight">servicio</div>
                                    </div>
                                    <svg class="w-4 h-4 flex-shrink-0 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-12 border border-gray-200 dark:border-gray-700 text-center">
                    <svg class="w-16 h-16 mx-auto text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                    <p class="text-gray-600 dark:text-gray-400 text-lg">
                        Este profesional aún no ha publicado servicios.
                    </p>
                </div>
            <?php endif; ?>
        </div>

    </main>

    <!-- Footer -->
    <?php
    // Las variables $assets_path y $index_path ya están definidas arriba
    include __DIR__ . '/../includes/footer.php';
    ?>

    <script src="<?= $assets_path ?>/js/theme.js"></script>
</body>
</html>
