<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;
use App\Utils\ImageUploader;

// El $user_id ya viene de auth.php después de la verificación JWT
$message = '';
$error = '';

// Obtener datos del perfil
$profile = [];
$address = [];

try {
    $db = Database::getInstance();
    
    // Obtener perfil
    $stmt = $db->prepare("
        SELECT p.first_name, p.last_name, p.dni, u.email, p.phone, p.bio, p.profile_picture
        FROM bbp_profiles_clients p
        LEFT JOIN bbp_users u ON p.user_id = u.id
        WHERE p.user_id = ?
    ");
    
    if ($stmt === false) {
        throw new \Exception("Error preparando consulta de perfil: " . $db->error);
    }
    
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $profile = $result->fetch_assoc() ?: [];
    $stmt->close();
    
    // Si no existe el perfil, crear uno básico
    if (empty($profile)) {
        // Obtener datos básicos del usuario
        $stmt = $db->prepare("SELECT email FROM bbp_users WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();
            
            if ($user) {
                // Crear perfil básico
                $stmt = $db->prepare("INSERT INTO bbp_profiles_clients (user_id, first_name, last_name) VALUES (?, ?, ?)");
                if ($stmt) {
                    // Obtener nombre del token JWT o usar valores por defecto
                    $firstName = $user_name ?? 'Usuario';
                    $lastName = '';
                    // Intentar separar nombre completo si viene del token
                    if (strpos($firstName, ' ') !== false) {
                        $nameParts = explode(' ', $firstName, 2);
                        $firstName = $nameParts[0];
                        $lastName = $nameParts[1] ?? '';
                    }
                    $stmt->bind_param("iss", $user_id, $firstName, $lastName);
                    $stmt->execute();
                    $stmt->close();
                    
                    // Recargar perfil
                    $stmt = $db->prepare("
                        SELECT p.first_name, p.last_name, p.dni, u.email, p.phone, p.bio, p.profile_picture
                        FROM bbp_profiles_clients p
                        LEFT JOIN bbp_users u ON p.user_id = u.id
                        WHERE p.user_id = ?
                    ");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $profile = $result->fetch_assoc() ?: [];
                    $stmt->close();
                }
            }
        }
    }
    
    // Obtener dirección
    $address = [];
    try {
        $stmt = $db->prepare("
            SELECT street, number, postal_code, city, state, country
            FROM bbp_addresses
            WHERE user_id = ? AND is_primary = 1
            LIMIT 1
        ");
        
        if ($stmt === false) {
            error_log("Error preparando consulta de dirección: " . $db->error);
            $address = [];
        } else {
            $stmt->bind_param("i", $user_id);
            if (!$stmt->execute()) {
                error_log("Error ejecutando consulta de dirección: " . $stmt->error);
                $address = [];
            } else {
                $result = $stmt->get_result();
                $address = $result->fetch_assoc() ?: [];
                $stmt->close();
            }
        }
    } catch (\Exception $e) {
        // Si hay error al obtener dirección, continuar sin ella
        $address = [];
        error_log("Error obteniendo dirección (no crítico): " . $e->getMessage());
    }
} catch (\Exception $e) {
    $error = "Error al cargar los datos: " . $e->getMessage();
    error_log("Error en edit-profile.php: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
}

// Procesar formulario
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Validar CSRF
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!Security::validateCsrfToken($csrfToken)) {
        $error = "Token de seguridad inválido. Por favor, recargá la página.";
    } else {
        // Eliminar foto
        if (isset($_POST['delete_photo'])) {
            try {
                $oldPath = !empty($profile['profile_picture']) ? __DIR__ . '/../' . $profile['profile_picture'] : null;
                if ($oldPath && file_exists($oldPath)) {
                    @unlink($oldPath);
                }
                
                $stmt = $db->prepare("UPDATE bbp_profiles_clients SET profile_picture = NULL WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $stmt->close();
                
                $profile['profile_picture'] = null;
                $message = "Foto eliminada correctamente.";
            } catch (\Exception $e) {
                $error = "Error al eliminar la foto.";
                error_log("Error eliminando foto: " . $e->getMessage());
            }
        } else {
            // Guardar cambios
            $email = trim($_POST['email'] ?? $profile['email'] ?? '');
            $phone = trim($_POST['phone'] ?? $profile['phone'] ?? '');
            $bio = trim($_POST['bio'] ?? $profile['bio'] ?? '');
            $street = trim($_POST['street'] ?? $address['street'] ?? '');
            $number = trim($_POST['number'] ?? $address['number'] ?? '');
            $postal_code = trim($_POST['postal_code'] ?? $address['postal_code'] ?? '');
            $city = trim($_POST['city'] ?? $address['city'] ?? '');
            $state = trim($_POST['state'] ?? $address['state'] ?? '');
            $country = trim($_POST['country'] ?? $address['country'] ?? '');
            
            $profile_picture = $profile['profile_picture'] ?? '';
            
            // Subir nueva foto si existe
            if (!empty($_FILES['profile_picture']['name']) && $_FILES['profile_picture']['error'] === 0) {
                $result = ImageUploader::uploadProfileImage(
                    $_FILES['profile_picture'],
                    $user_id,
                    $profile['profile_picture'] ?? null
                );
                
                if ($result['success']) {
                    $profile_picture = $result['path'];
                } else {
                    $error = $result['error'] ?? 'Error al subir la imagen de perfil';
                }
            }
            
            if (empty($error)) {
                try {
                    // Actualizar email
                    $stmt = $db->prepare("UPDATE bbp_users SET email = ? WHERE id = ?");
                    $stmt->bind_param("si", $email, $user_id);
                    $stmt->execute();
                    $stmt->close();
                    
                    // Actualizar perfil
                    $stmt = $db->prepare("UPDATE bbp_profiles_clients SET phone = ?, bio = ?, profile_picture = ? WHERE user_id = ?");
                    $stmt->bind_param("sssi", $phone, $bio, $profile_picture, $user_id);
                    $stmt->execute();
                    $stmt->close();
                    
                    // Actualizar dirección (solo si hay datos)
                    if (!empty($street) || !empty($number) || !empty($city)) {
                        try {
                            // Primero verificar si ya existe una dirección primaria
                            $checkStmt = $db->prepare("SELECT id FROM bbp_addresses WHERE user_id = ? AND is_primary = 1 LIMIT 1");
                            if ($checkStmt) {
                                $checkStmt->bind_param("i", $user_id);
                                $checkStmt->execute();
                                $checkResult = $checkStmt->get_result();
                                $existingAddress = $checkResult->fetch_assoc();
                                $checkStmt->close();
                                
                                if ($existingAddress) {
                                    // Actualizar dirección existente
                                    $stmt = $db->prepare("
                                        UPDATE bbp_addresses 
                                        SET street = ?, number = ?, postal_code = ?, city = ?, state = ?, country = ?
                                        WHERE user_id = ? AND is_primary = 1
                                    ");
                                    if ($stmt) {
                                        $stmt->bind_param("ssssssi", $street, $number, $postal_code, $city, $state, $country, $user_id);
                                        $stmt->execute();
                                        $stmt->close();
                                    }
                                } else {
                                    // Insertar nueva dirección
                                    $stmt = $db->prepare("
                                        INSERT INTO bbp_addresses 
                                        (user_id, is_primary, street, number, postal_code, city, state, country)
                                        VALUES (?, 1, ?, ?, ?, ?, ?, ?)
                                    ");
                                    if ($stmt) {
                                        $stmt->bind_param("issssss", $user_id, $street, $number, $postal_code, $city, $state, $country);
                                        $stmt->execute();
                                        $stmt->close();
                                    }
                                }
                            }
                        } catch (\Exception $e) {
                            // Error al guardar dirección no es crítico, solo loguear
                            error_log("Error guardando dirección: " . $e->getMessage());
                        }
                    }
                    
                    $message = "¡Perfil actualizado con éxito!";
                    
                    // Recargar datos
                    $stmt = $db->prepare("
                        SELECT p.first_name, p.last_name, p.dni, u.email, p.phone, p.bio, p.profile_picture
                        FROM bbp_profiles_clients p
                        LEFT JOIN bbp_users u ON p.user_id = u.id
                        WHERE p.user_id = ?
                    ");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $profile = $result->fetch_assoc() ?: [];
                    $stmt->close();
                    
                    // Recargar dirección después de guardar
                    $stmt = $db->prepare("
                        SELECT street, number, postal_code, city, state, country
                        FROM bbp_addresses
                        WHERE user_id = ? AND is_primary = 1
                        LIMIT 1
                    ");
                    if ($stmt) {
                        $stmt->bind_param("i", $user_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $address = $result->fetch_assoc() ?: [];
                        $stmt->close();
                    }
                } catch (\Exception $e) {
                    $error = "Error al guardar los cambios. Por favor, intentá más tarde.";
                    error_log("Error guardando perfil: " . $e->getMessage());
                }
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - Belleza Baires</title>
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
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    
    <!-- Navbar -->
    <nav class="sticky top-0 z-50 bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <a href="dashboard.php" class="flex items-center">
                    <img 
                        src="<?= $assets_path ?>/img/logo.png" 
                        alt="Belleza Baires" 
                        class="h-10 object-contain"
                        onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/logo-blanco.png'"
                    >
                </a>
                <div class="flex items-center space-x-4">
                    <!-- Theme Toggle -->
                    <button 
                        id="themeToggle"
                        type="button"
                        class="p-2 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 transition-colors focus:outline-none focus:ring-2 focus:ring-primary"
                        aria-label="Cambiar tema"
                    >
                        <span class="theme-icon"></span>
                    </button>
                    <a 
                        href="dashboard.php" 
                        class="text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary-light transition-colors"
                    >
                        ← Volver al Dashboard
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="flex-1 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-white mb-2">Mi Perfil</h1>
            <p class="text-gray-600 dark:text-gray-400">Gestioná tu información personal y preferencias</p>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="mb-6 p-4 bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50 rounded-lg">
                <p class="text-green-800 dark:text-green-200 text-sm font-medium"><?= Helper::escape($message) ?></p>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="mb-6 p-4 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50 rounded-lg">
                <p class="text-red-800 dark:text-red-200 text-sm font-medium"><?= Helper::escape($error) ?></p>
            </div>
        <?php endif; ?>

        <!-- Profile Form -->
        <form method="POST" enctype="multipart/form-data" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
            
            <!-- Photo Section -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Foto de Perfil</h2>
                <div class="flex flex-col sm:flex-row items-center gap-6">
                    <div class="relative">
                        <div class="w-32 h-32 rounded-full overflow-hidden border-4 border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-700">
                            <?php 
                            require_once __DIR__ . '/includes/image_helper.php';
                            $profile_img_url = buildProfileImageUrl($profile['profile_picture'] ?? '');
                            if (!empty($profile_img_url)) {
                                $profile_img_url .= (strpos($profile_img_url, '?') === false ? '?' : '&') . 't=' . time();
                            }
                            ?>
                            <?php if (!empty($profile_img_url)): ?>
                                <img 
                                    src="<?= $profile_img_url ?>" 
                                    alt="Foto de perfil"
                                    class="w-full h-full object-cover"
                                    id="profileImagePreview"
                                >
                            <?php else: ?>
                                <img 
                                    id="profileImagePreview"
                                    alt="Foto de perfil"
                                    class="w-full h-full object-cover hidden"
                                >
                                <div id="profileImagePlaceholder" class="w-full h-full flex items-center justify-center text-gray-400">
                                    <svg class="w-16 h-16" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                    </svg>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($profile['profile_picture'])): ?>
                            <button
                                type="submit"
                                name="delete_photo"
                                onclick="return confirm('¿Eliminar foto de perfil?')"
                                class="absolute -top-2 -right-2 w-8 h-8 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center transition-colors"
                                aria-label="Eliminar foto"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                </svg>
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                            Cambiar foto
                        </label>
                        <input 
                            type="file" 
                            name="profile_picture" 
                            accept="image/jpeg,image/png,image/webp"
                            class="block w-full text-sm text-gray-500 dark:text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary file:text-white hover:file:bg-primary-dark file:cursor-pointer"
                            onchange="previewImage(this)"
                        >
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">JPG, PNG o WEBP. Máximo 2MB.</p>
                    </div>
                </div>
            </div>

            <!-- Personal Information -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-6">Información Personal</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Nombre</label>
                        <input 
                            type="text" 
                            value="<?= Helper::escape($profile['first_name'] ?? '') ?>" 
                            disabled
                            class="w-full px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 rounded-lg border border-gray-300 dark:border-gray-600 cursor-not-allowed"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Apellido</label>
                        <input 
                            type="text" 
                            value="<?= Helper::escape($profile['last_name'] ?? '') ?>" 
                            disabled
                            class="w-full px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 rounded-lg border border-gray-300 dark:border-gray-600 cursor-not-allowed"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">DNI</label>
                        <input 
                            type="text" 
                            value="<?= Helper::escape($profile['dni'] ?? '') ?>" 
                            disabled
                            class="w-full px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 rounded-lg border border-gray-300 dark:border-gray-600 cursor-not-allowed"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                            Email <span class="text-red-500">*</span>
                        </label>
                        <input 
                            type="email" 
                            name="email" 
                            value="<?= Helper::escape($profile['email'] ?? '') ?>" 
                            required
                            class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Teléfono</label>
                        <input 
                            type="text" 
                            name="phone" 
                            value="<?= Helper::escape($profile['phone'] ?? '') ?>" 
                            class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                </div>
                <div class="mt-6">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Biografía</label>
                    <textarea 
                        name="bio" 
                        rows="3"
                        class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent resize-none"
                        placeholder="Contanos sobre vos..."
                    ><?= Helper::escape($profile['bio'] ?? '') ?></textarea>
                </div>
            </div>

            <!-- Address -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-6">Dirección</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Calle</label>
                        <input 
                            type="text" 
                            name="street" 
                            value="<?= Helper::escape($address['street'] ?? '') ?>" 
                            class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Número</label>
                        <input 
                            type="text" 
                            name="number" 
                            value="<?= Helper::escape($address['number'] ?? '') ?>" 
                            class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Código Postal</label>
                        <input 
                            type="text" 
                            name="postal_code" 
                            value="<?= Helper::escape($address['postal_code'] ?? '') ?>" 
                            class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Ciudad</label>
                        <input 
                            type="text" 
                            name="city" 
                            value="<?= Helper::escape($address['city'] ?? '') ?>" 
                            class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Provincia/Estado</label>
                        <input 
                            type="text" 
                            name="state" 
                            value="<?= Helper::escape($address['state'] ?? '') ?>" 
                            class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">País</label>
                        <input 
                            type="text" 
                            name="country" 
                            value="<?= Helper::escape($address['country'] ?? '') ?>" 
                            class="w-full px-4 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg border border-gray-300 dark:border-gray-600 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                </div>
            </div>

            <!-- Submit Button -->
            <div class="flex justify-end gap-4">
                <a 
                    href="dashboard.php" 
                    class="px-6 py-2.5 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-900 dark:text-gray-100 font-medium rounded-lg transition-colors duration-200"
                >
                    Cancelar
                </a>
                <button 
                    type="submit" 
                    class="px-6 py-2.5 bg-primary hover:bg-primary-dark text-white font-medium rounded-lg transition-colors duration-200 shadow-md hover:shadow-lg"
                >
                    Guardar Cambios
                </button>
            </div>
        </form>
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
            // Theme toggle
            const themeToggle = document.getElementById('themeToggle');
            if (themeToggle) {
                if (window.themeManager) {
                    themeToggle.addEventListener('click', function() {
                        window.themeManager.toggleTheme();
                    });
                } else {
                    // Esperar a que se cargue
                    setTimeout(function() {
                        if (window.themeManager && themeToggle) {
                            themeToggle.addEventListener('click', function() {
                                window.themeManager.toggleTheme();
                            });
                        }
                    }, 100);
                }
            }
        });

        function previewImage(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    let preview = document.getElementById('profileImagePreview');
                    let placeholder = document.getElementById('profileImagePlaceholder');
                    
                    if (!preview) {
                        // Si no existe, crear el elemento img
                        const container = input.closest('.relative').querySelector('.rounded-full');
                        preview = document.createElement('img');
                        preview.id = 'profileImagePreview';
                        preview.className = 'w-full h-full object-cover';
                        preview.alt = 'Foto de perfil';
                        container.appendChild(preview);
                    }
                    
                    // Ocultar placeholder y mostrar preview
                    if (placeholder) {
                        placeholder.classList.add('hidden');
                    }
                    preview.src = e.target.result;
                    preview.classList.remove('hidden');
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
</body>
</html>
