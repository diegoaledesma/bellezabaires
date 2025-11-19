<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;
use App\Utils\ImageUploader;

// Establecer headers de seguridad
Security::setSecurityHeaders();

// $user_id, $user_name, $saludo ya están definidos en includes/auth.php
$message = '';
$error = '';

// Ya no necesitamos la función upload_file, usamos ImageUploader

// Obtener datos actuales
$profile = [];
try {
    $db = Database::getInstance();
    $stmt = $db->prepare("
        SELECT first_name, last_name, dni, street, number, postal_code, floor_dept, city, country, dni_front, dni_back 
        FROM bbp_profiles_clients 
        WHERE user_id = ?
    ");
    
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $profile = $result->fetch_assoc() ?: [];
        $stmt->close();
    }
} catch (\Exception $e) {
    error_log("Error al obtener perfil: " . $e->getMessage());
}

// Procesar envío
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $street = trim($_POST['street'] ?? '');
    $number = trim($_POST['number'] ?? '');
    $postal_code = trim($_POST['postal_code'] ?? '');
    $floor_dept = trim($_POST['floor_dept'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $country = trim($_POST['country'] ?? '');

    if (!$street || !$number || !$postal_code || !$city || !$country) {
        $error = "Todos los campos de dirección son obligatorios.";
    } else {
        // Usar ImageUploader para subir DNI con nueva estructura por usuario
        $dni_front = $profile['dni_front'] ?? null;
        $dni_back = $profile['dni_back'] ?? null;

        // Subir DNI frente
        if (!empty($_FILES['dni_front']['name']) && $_FILES['dni_front']['error'] === 0) {
            $result = ImageUploader::uploadDniDocument(
                $_FILES['dni_front'],
                $user_id,
                'front',
                $dni_front
            );
            if ($result['success']) {
                $dni_front = $result['path'];
            } else {
                $error = "Error al subir DNI frente: " . ($result['error'] ?? 'Error desconocido');
            }
        }

        // Subir DNI dorso
        if (!empty($_FILES['dni_back']['name']) && $_FILES['dni_back']['error'] === 0) {
            $result = ImageUploader::uploadDniDocument(
                $_FILES['dni_back'],
                $user_id,
                'back',
                $dni_back
            );
            if ($result['success']) {
                $dni_back = $result['path'];
            } else {
                if (empty($error)) {
                    $error = "Error al subir DNI dorso: " . ($result['error'] ?? 'Error desconocido');
                }
            }
        }

        if (!$error) {
            try {
                $stmt = $db->prepare("
                    UPDATE bbp_profiles_clients 
                    SET street = ?, number = ?, postal_code = ?, floor_dept = ?, city = ?, country = ?, 
                        dni_front = ?, dni_back = ?, verification_status = 'pending_review'
                    WHERE user_id = ?
                ");
                
                if ($stmt) {
                    $dni_front_value = $dni_front ?? '';
                    $dni_back_value = $dni_back ?? '';
                    $stmt->bind_param("ssssssssi", $street, $number, $postal_code, $floor_dept, $city, $country, $dni_front_value, $dni_back_value, $user_id);
                    if ($stmt->execute()) {
                        $message = "¡Perfil completado con éxito! Un administrador revisará tu documentación en breve.";
                        // Recargar perfil
                        $stmt = $db->prepare("
                            SELECT first_name, last_name, dni, street, number, postal_code, floor_dept, city, country, dni_front, dni_back 
                            FROM bbp_profiles_clients 
                            WHERE user_id = ?
                        ");
                        $stmt->bind_param("i", $user_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $profile = $result->fetch_assoc() ?: [];
                        $stmt->close();
                    } else {
                        $error = "Error al guardar datos: " . $db->error;
                    }
                }
            } catch (\Exception $e) {
                $error = "Error al guardar datos: " . $e->getMessage();
                error_log("Error guardando documentos: " . $e->getMessage());
            }
        }
    }
}

// Obtener foto de perfil para navbar
$profile_picture = '';
try {
    $stmt = $db->prepare("SELECT profile_picture FROM bbp_profiles_clients WHERE user_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $profile_picture = $row['profile_picture'] ?? '';
        }
        $stmt->close();
    }
} catch (\Exception $e) {
    error_log("Error al obtener foto de perfil: " . $e->getMessage());
}

$notif_count = 0;

?>
<!DOCTYPE html>
<html lang="es" class="h-full scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Completar Perfil - Belleza Baires</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        if (typeof tailwind !== 'undefined') {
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
            };
        }
    </script>
    <style>
        @layer base {
            * {
                box-sizing: border-box;
            }
            body {
                font-family: 'Poppins', sans-serif;
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
            }
        }
        .image-upload-box {
            position: relative;
            height: 220px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px dashed #d1d5db;
            border-radius: 12px;
            background: #f9fafb;
            transition: all 0.3s;
            cursor: pointer;
        }
        .image-upload-box:hover {
            border-color: #00817e;
            background: #f0f8f8;
        }
        .image-upload-box input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
            top: 0;
            left: 0;
        }
        .image-upload-box img {
            max-width: 100%;
            max-height: 180px;
            border-radius: 8px;
        }
        .dark .image-upload-box {
            border-color: #4b5563;
            background: #1f2937;
        }
        .dark .image-upload-box:hover {
            border-color: #00a5a2;
            background: #0f172a;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    
    <!-- Navbar -->
    <nav class="sticky top-0 z-50 bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <!-- Logo -->
                <a href="dashboard.php" class="flex items-center" aria-label="Ir al inicio">
                    <img 
                        src="<?= $assets_path ?>/img/logo.png" 
                        alt="Belleza Baires" 
                        class="h-10 sm:h-11 md:h-12 object-contain"
                        onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/logo-blanco.png'"
                    >
                </a>

                <!-- Desktop Menu -->
                <div class="hidden md:flex items-center space-x-6">
                    <a href="mis-turnos.php" class="text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary-light font-medium transition-colors">
                        Mis Turnos
                    </a>
                    <a href="favoritos.php" class="text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary-light font-medium transition-colors">
                        Favoritos
                    </a>
                    <a href="historial.php" class="text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary-light font-medium transition-colors">
                        Historial
                    </a>
                </div>

                <!-- Actions -->
                <div class="flex items-center space-x-3 sm:space-x-4">
                    <!-- Theme Toggle -->
                    <button 
                        id="themeToggle"
                        type="button"
                        class="p-2 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-primary"
                        aria-label="Cambiar tema"
                    >
                        <span class="theme-icon"></span>
                    </button>

                    <!-- Notificaciones -->
                    <a 
                        href="mensajes.php" 
                        class="relative p-2 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                        aria-label="Notificaciones"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
                        </svg>
                        <?php if ($notif_count > 0): ?>
                            <span class="absolute top-0 right-0 inline-flex items-center justify-center px-2 py-1 text-xs font-bold leading-none text-white transform translate-x-1/2 -translate-y-1/2 bg-red-500 rounded-full">
                                <?= $notif_count ?>
                            </span>
                        <?php endif; ?>
                    </a>

                    <!-- User Dropdown -->
                    <div class="relative" x-data="{ open: false }">
                        <button
                            id="userMenuButton"
                            @click="open = !open"
                            class="flex items-center space-x-2 p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors focus:outline-none focus:ring-2 focus:ring-primary"
                            aria-label="Menú de usuario"
                            aria-expanded="false"
                        >
                            <?php
                            require_once __DIR__ . '/includes/image_helper.php';
                            $profile_img = buildProfileImageUrl($profile_picture ?? '');
                            if (!empty($profile_img)) {
                                $profile_img .= (strpos($profile_img, '?') === false ? '?' : '&') . 't=' . time();
                            }
                            ?>
                            <img 
                                src="<?= $profile_img ?>" 
                                class="rounded-full w-9 h-9 object-cover border-2 border-gray-200 dark:border-gray-700"
                                alt="<?= Helper::escape($nombre) ?>"
                                onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                            >
                            <span class="hidden sm:inline text-sm font-medium text-gray-700 dark:text-gray-300">
                                <?= Helper::escape($saludo) ?>, <?= Helper::escape($nombre) ?>
                            </span>
                            <svg class="hidden sm:block w-4 h-4 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>

                        <!-- Dropdown Menu -->
                        <div
                            id="userMenu"
                            x-show="open"
                            @click.away="open = false"
                            x-transition:enter="transition ease-out duration-100"
                            x-transition:enter-start="opacity-0 scale-95"
                            x-transition:enter-end="opacity-100 scale-100"
                            x-transition:leave="transition ease-in duration-75"
                            x-transition:leave-start="opacity-100 scale-100"
                            x-transition:leave-end="opacity-0 scale-95"
                            class="absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 py-1 z-50 hidden"
                        >
                            <a 
                                href="edit-profile.php" 
                                class="flex items-center px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                            >
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                </svg>
                                Mi Perfil
                            </a>
                            <hr class="my-2 border-gray-200 dark:border-gray-700">
                            <a 
                                href="logout.php" 
                                class="flex items-center px-4 py-2 text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors"
                                aria-label="Cerrar sesión"
                            >
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                                </svg>
                                Salir
                            </a>
                        </div>
                    </div>

                    <!-- Mobile Menu Button -->
                    <button 
                        id="mobileMenuButton"
                        type="button"
                        class="md:hidden p-2 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                        aria-label="Menú"
                        aria-expanded="false"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Mobile Menu -->
        <div id="mobileMenu" class="hidden md:hidden border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
            <div class="max-w-7xl mx-auto px-4 py-4 space-y-2">
                <a href="mis-turnos.php" class="block px-4 py-2 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    Mis Turnos
                </a>
                <a href="favoritos.php" class="block px-4 py-2 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    Favoritos
                </a>
                <a href="historial.php" class="block px-4 py-2 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    Historial
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="flex-1 max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 sm:p-8 md:p-10 border border-gray-200 dark:border-gray-700">
            <!-- Header -->
            <div class="text-center mb-8">
                <img 
                    src="<?= $assets_path ?>/img/logo.png" 
                    alt="Belleza Baires" 
                    class="h-12 sm:h-14 md:h-16 mx-auto mb-4 object-contain"
                    onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/logo-blanco.png'"
                >
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">
                    Completá tu Perfil
                </h1>
                <p class="text-gray-600 dark:text-gray-400">
                    Para usar la plataforma, subí tu DNI y dirección completa.
                </p>
            </div>

            <!-- Mensajes -->
            <?php if ($message): ?>
                <div class="mb-6 p-4 rounded-lg bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50" role="alert">
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-green-600 dark:text-green-400 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <p class="text-green-800 dark:text-green-200 text-sm font-medium">
                            <?= Helper::escape($message) ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="mb-6 p-4 rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50" role="alert">
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-red-600 dark:text-red-400 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <p class="text-red-800 dark:text-red-200 text-sm font-medium">
                            <?= Helper::escape($error) ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" id="uploadForm" class="space-y-6">
                <!-- DNI -->
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Documentación</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- DNI Frente -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                DNI Frente
                            </label>
                            <div class="image-upload-box" id="frontBox">
                                <input 
                                    type="file" 
                                    name="dni_front" 
                                    accept="image/*,.pdf" 
                                    capture="environment" 
                                    <?= empty($profile['dni_front']) ? 'required' : '' ?>
                                >
                                <?php if (!empty($profile['dni_front'])): ?>
                                    <img src="../<?= htmlspecialchars($profile['dni_front']) ?>?t=<?= time() ?>" alt="DNI Frente" class="dni-preview">
                                <?php else: ?>
                                    <div class="text-center">
                                        <svg class="w-12 h-12 text-gray-400 dark:text-gray-500 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                                        </svg>
                                        <p class="text-sm text-gray-600 dark:text-gray-400 mb-1">Sube tu foto aquí</p>
                                        <small class="text-xs text-gray-500 dark:text-gray-500">o toca para usar la cámara</small>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- DNI Dorso -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                DNI Dorso
                            </label>
                            <div class="image-upload-box" id="backBox">
                                <input 
                                    type="file" 
                                    name="dni_back" 
                                    accept="image/*,.pdf" 
                                    capture="environment" 
                                    <?= empty($profile['dni_back']) ? 'required' : '' ?>
                                >
                                <?php if (!empty($profile['dni_back'])): ?>
                                    <img src="../<?= htmlspecialchars($profile['dni_back']) ?>?t=<?= time() ?>" alt="DNI Dorso" class="dni-preview">
                                <?php else: ?>
                                    <div class="text-center">
                                        <svg class="w-12 h-12 text-gray-400 dark:text-gray-500 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                                        </svg>
                                        <p class="text-sm text-gray-600 dark:text-gray-400 mb-1">Sube tu foto aquí</p>
                                        <small class="text-xs text-gray-500 dark:text-gray-500">o toca para usar la cámara</small>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <hr class="border-gray-200 dark:border-gray-700">

                <!-- Dirección -->
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Dirección</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label for="street" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                Calle
                            </label>
                            <input 
                                type="text" 
                                id="street"
                                name="street" 
                                value="<?= htmlspecialchars($profile['street'] ?? '') ?>" 
                                required
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-colors"
                            >
                        </div>
                        <div>
                            <label for="number" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                Número
                            </label>
                            <input 
                                type="text" 
                                id="number"
                                name="number" 
                                value="<?= htmlspecialchars($profile['number'] ?? '') ?>" 
                                required
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-colors"
                            >
                        </div>
                        <div>
                            <label for="floor_dept" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                Piso / Depto (opcional)
                            </label>
                            <input 
                                type="text" 
                                id="floor_dept"
                                name="floor_dept" 
                                value="<?= htmlspecialchars($profile['floor_dept'] ?? '') ?>"
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-colors"
                            >
                        </div>
                        <div>
                            <label for="postal_code" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                Código Postal
                            </label>
                            <input 
                                type="text" 
                                id="postal_code"
                                name="postal_code" 
                                value="<?= htmlspecialchars($profile['postal_code'] ?? '') ?>" 
                                required
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-colors"
                            >
                        </div>
                        <div>
                            <label for="city" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                Ciudad
                            </label>
                            <input 
                                type="text" 
                                id="city"
                                name="city" 
                                value="<?= htmlspecialchars($profile['city'] ?? '') ?>" 
                                required
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-colors"
                            >
                        </div>
                        <div>
                            <label for="country" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                País
                            </label>
                            <input 
                                type="text" 
                                id="country"
                                name="country" 
                                value="<?= htmlspecialchars($profile['country'] ?? '') ?>" 
                                required
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-colors"
                            >
                        </div>
                    </div>
                </div>

                <!-- Botones -->
                <div class="flex flex-col sm:flex-row gap-4 pt-4">
                    <button 
                        type="submit" 
                        class="flex-1 bg-primary hover:bg-primary-dark text-white font-medium px-6 py-2.5 rounded-lg transition-colors duration-200 shadow-md hover:shadow-lg"
                    >
                        Enviar y Completar Perfil
                    </button>
                    <a 
                        href="dashboard.php" 
                        class="flex-1 sm:flex-none sm:w-auto bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-900 dark:text-gray-100 font-medium px-6 py-2.5 rounded-lg transition-colors duration-200 text-center"
                    >
                        Volver al Panel
                    </a>
                </div>
            </form>
        </div>
    </main>

    <!-- Footer -->
    <footer class="mt-auto border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                &copy; <?= date('Y') ?> Belleza Baires - Todos los derechos reservados
            </p>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="<?= $assets_path ?>/js/theme.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Vista previa de imágenes
            document.querySelectorAll('input[type="file"]').forEach(input => {
                input.addEventListener('change', function(e) {
                    const box = this.closest('.image-upload-box');
                    const placeholder = box.querySelector('div.text-center');
                    
                    if (this.files && this.files[0]) {
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            let img = box.querySelector('img.dni-preview');
                            if (!img) {
                                img = document.createElement('img');
                                img.className = 'dni-preview';
                                box.appendChild(img);
                            }
                            img.src = e.target.result;
                            img.style.display = 'block';
                            if (placeholder) {
                                placeholder.style.display = 'none';
                            }
                        };
                        reader.readAsDataURL(this.files[0]);
                    }
                });
            });

            // Mobile menu toggle
            const mobileMenuButton = document.getElementById('mobileMenuButton');
            const mobileMenu = document.getElementById('mobileMenu');
            
            if (mobileMenuButton && mobileMenu) {
                mobileMenuButton.addEventListener('click', function() {
                    mobileMenu.classList.toggle('hidden');
                    const isExpanded = mobileMenu.classList.contains('hidden') ? 'false' : 'true';
                    mobileMenuButton.setAttribute('aria-expanded', isExpanded);
                });
            }

            // User menu toggle
            const userMenuButton = document.getElementById('userMenuButton');
            const userMenu = document.getElementById('userMenu');
            
            if (userMenuButton && userMenu) {
                userMenuButton.addEventListener('click', function(e) {
                    e.stopPropagation();
                    userMenu.classList.toggle('hidden');
                });

                // Close menu when clicking outside
                document.addEventListener('click', function(e) {
                    if (!userMenuButton.contains(e.target) && !userMenu.contains(e.target)) {
                        userMenu.classList.add('hidden');
                    }
                });
            }

            // Theme toggle
            if (window.themeManager) {
                const themeToggle = document.getElementById('themeToggle');
                if (themeToggle) {
                    themeToggle.addEventListener('click', function() {
                        window.themeManager.toggleTheme();
                    });
                }
            } else {
                setTimeout(function() {
                    if (window.themeManager) {
                        const themeToggle = document.getElementById('themeToggle');
                        if (themeToggle) {
                            themeToggle.addEventListener('click', function() {
                                window.themeManager.toggleTheme();
                            });
                        }
                    }
                }, 100);
            }
        });
    </script>

    <!-- Chat OnWebChat -->
    <script type='text/javascript'>
    var onWebChat={ar:[], set: function(a,b){if (typeof onWebChat_==='undefined'){this.ar.push([a,b]);}else{onWebChat_.set(a,b);}},get:function(a){return(onWebChat_.get(a));},
    w:(function(){ var ga=document.createElement('script'); ga.type = 'text/javascript';
    ga.async=1;ga.src=('https:'==document.location.protocol?'https:':'http:') + 
    '//www.onwebchat.com/clientchat/3e6aedb22ab432c02055188ba42317c4';var s=
    document.getElementsByTagName('script')[0];s.parentNode.insertBefore(ga,s);})()}
    </script>
</body>
</html>
