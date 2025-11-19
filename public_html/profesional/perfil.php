<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;
use App\Utils\ImageUploader;

$message = '';
$error = '';

// Obtener perfil
$db = Database::getInstance();
$stmt = $db->prepare("SELECT * FROM bbp_profiles_professionals WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

// Cargar servicios
$service_types_list = [];
$stmt = $db->query("SELECT service_type FROM bbp_service_types WHERE is_active = 1 ORDER BY service_type");
while ($row = $stmt->fetch_assoc()) {
    $service_types_list[] = $row['service_type'];
}
$stmt->close();

// Modalidades
$modalidades_fijas = ['En mi Local', 'A Domicilio', 'Virtual / On-Line'];

// Procesar formulario
if ($_POST) {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $company_name = trim($_POST['company_name'] ?? '');
    $display_name = trim($_POST['display_name'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $bio = trim($_POST['bio'] ?? '');
    $zone = trim($_POST['zone'] ?? '');
    $locality = trim($_POST['locality'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $service_types = isset($_POST['service_types']) ? json_encode($_POST['service_types']) : '[]';
    $service_modalities = isset($_POST['modalities']) ? implode(', ', $_POST['modalities']) : '';

    if (empty($_POST['modalities'])) {
        $error = "Debes seleccionar al menos una modalidad.";
    } else {
        // Subir foto de perfil
        $profile_image_url = $profile['profile_image_url'] ?? '';
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
            $result = ImageUploader::uploadProfileImage(
                $_FILES['profile_image'],
                $user_id,
                $profile['profile_image_url'] ?? null
            );
            
            if ($result['success']) {
                $profile_image_url = $result['path'];
            } else {
                $error_msg = $result['error'] ?? 'Error al subir la imagen de perfil';
                error_log("Error al subir imagen de perfil: " . $error_msg);
                $error = $error_msg;
            }
        }

        // Subir logo
        $logo_url = $profile['logo_url'] ?? '';
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] == 0) {
            $result = ImageUploader::uploadLogo(
                $_FILES['logo'],
                $user_id,
                $profile['logo_url'] ?? null
            );
            
            if ($result['success']) {
                $logo_url = $result['path'];
            } else {
                $error_msg = $result['error'] ?? 'Error al subir el logo';
                error_log("Error al subir logo: " . $error_msg);
                if (empty($error)) {
                    $error = $error_msg;
                }
            }
        }

        // Guardar
        $stmt = $db->prepare("
            UPDATE bbp_profiles_professionals SET
            first_name = ?, last_name = ?, company_name = ?, display_name = ?,
            phone_number = ?, profile_image_url = ?, logo_url = ?, bio = ?,
            zone = ?, locality = ?, province = ?, service_types = ?, service_modalities = ?
            WHERE user_id = ?
        ");
        $stmt->bind_param("sssssssssssssi",
            $first_name, $last_name, $company_name, $display_name,
            $phone_number, $profile_image_url, $logo_url, $bio,
            $zone, $locality, $province, $service_types, $service_modalities,
            $user_id
        );

        if ($stmt->execute()) {
            $message = "¡Perfil actualizado con éxito!";
            $stmt->close();
            $stmt = $db->prepare("SELECT * FROM bbp_profiles_professionals WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $profile = $stmt->get_result()->fetch_assoc() ?: [];
            $stmt->close();
        } else {
            $error = "Error al guardar.";
            $stmt->close();
        }
    }
}

$selected_services = $profile['service_types'] ? json_decode($profile['service_types'], true) : [];
$selected_modalities = $profile['service_modalities'] ? explode(', ', $profile['service_modalities']) : [];

// Construir URLs de imágenes
$profile_img_url = '';
if (!empty($profile['profile_image_url'])) {
    require_once __DIR__ . '/../cliente/includes/image_helper.php';
    $profile_img_url = buildProfileImageUrl($profile['profile_image_url']);
}

$logo_img_url = '';
if (!empty($profile['logo_url'])) {
    $logo_img_url = buildProfileImageUrl($profile['logo_url']);
}

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Perfil - Belleza Baires</title>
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
        .upload-box {
            position: relative;
            border: 2px dashed #00817e;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            background: #f8f9fa;
            cursor: pointer;
            height: 220px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            transition: 0.3s;
        }
        .upload-box:hover {
            background: #e6f2f2;
        }
        .dark .upload-box {
            background: #1f2937;
            border-color: #00a5a2;
        }
        .dark .upload-box:hover {
            background: #374151;
        }
        .preview-img {
            max-width: 100%;
            max-height: 140px;
            border-radius: 8px;
            object-fit: contain;
        }
        .remove-image {
            position: absolute;
            top: 8px;
            right: 8px;
            background: #dc3545;
            color: white;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.1rem;
            cursor: pointer;
            opacity: 0.9;
            transition: 0.2s;
        }
        .remove-image:hover {
            opacity: 1;
            transform: scale(1.1);
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    
    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <!-- Main Content -->
    <main class="flex-1 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-white mb-2">Editar Perfil</h1>
            <p class="text-gray-600 dark:text-gray-400">Actualizá tu información profesional</p>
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
            
            <!-- Images Section -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Imágenes</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Foto de Perfil -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Foto de Perfil</label>
                        <div class="upload-box" id="profileUpload">
                            <div class="remove-image" id="removeProfile" style="display:none;" onclick="removeImage('profile')">×</div>
                            <img id="profilePreview" class="preview-img" 
                                 src="<?= $profile_img_url ?>" 
                                 style="display:<?= $profile_img_url ? 'block' : 'none' ?>;">
                            <p class="text-gray-500 dark:text-gray-400 mb-0" id="profileText" style="display:<?= $profile_img_url ? 'none' : 'block' ?>;">
                                <svg class="w-12 h-12 mx-auto mb-2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                </svg>
                                <small>Arrastrá o hacé clic</small>
                            </p>
                            <input type="file" name="profile_image" id="profileInput" accept="image/*" style="display:none;">
                        </div>
                    </div>

                    <!-- Logo de Empresa -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Logo de Empresa</label>
                        <div class="upload-box" id="logoUpload">
                            <div class="remove-image" id="removeLogo" style="display:none;" onclick="removeImage('logo')">×</div>
                            <img id="logoPreview" class="preview-img" 
                                 src="<?= $logo_img_url ?>" 
                                 style="display:<?= $logo_img_url ? 'block' : 'none' ?>;">
                            <p class="text-gray-500 dark:text-gray-400 mb-0" id="logoText" style="display:<?= $logo_img_url ? 'none' : 'block' ?>;">
                                <svg class="w-12 h-12 mx-auto mb-2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                                </svg>
                                <small>Arrastrá o hacé clic</small>
                            </p>
                            <input type="file" name="logo" id="logoInput" accept="image/*" style="display:none;">
                        </div>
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
                            name="first_name" 
                            value="<?= Helper::escape($profile['first_name'] ?? '') ?>" 
                            required
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Apellido</label>
                        <input 
                            type="text" 
                            name="last_name" 
                            value="<?= Helper::escape($profile['last_name'] ?? '') ?>" 
                            required
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Nombre de Empresa</label>
                        <input 
                            type="text" 
                            name="company_name" 
                            value="<?= Helper::escape($profile['company_name'] ?? '') ?>"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Nombre Público</label>
                        <input 
                            type="text" 
                            name="display_name" 
                            value="<?= Helper::escape($profile['display_name'] ?? '') ?>" 
                            required
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Teléfono</label>
                        <input 
                            type="text" 
                            name="phone_number" 
                            value="<?= Helper::escape($profile['phone_number'] ?? '') ?>"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Bio / Descripción</label>
                        <textarea 
                            name="bio" 
                            rows="3"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        ><?= Helper::escape($profile['bio'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>

            <!-- Location -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-6">Ubicación</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Zona</label>
                        <input 
                            type="text" 
                            name="zone" 
                            value="<?= Helper::escape($profile['zone'] ?? '') ?>"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Localidad</label>
                        <input 
                            type="text" 
                            name="locality" 
                            value="<?= Helper::escape($profile['locality'] ?? '') ?>"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Provincia</label>
                        <input 
                            type="text" 
                            name="province" 
                            value="<?= Helper::escape($profile['province'] ?? '') ?>"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                    </div>
                </div>
            </div>

            <!-- Services -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Tipos de Servicio</h2>
                <div class="max-h-48 overflow-y-auto border border-gray-300 dark:border-gray-600 rounded-lg p-4 bg-gray-50 dark:bg-gray-700/50">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php foreach ($service_types_list as $service): ?>
                            <label class="flex items-center space-x-2 cursor-pointer">
                                <input 
                                    type="checkbox" 
                                    name="service_types[]" 
                                    value="<?= Helper::escape($service) ?>" 
                                    id="service_<?= md5($service) ?>"
                                    <?= in_array($service, $selected_services) ? 'checked' : '' ?>
                                    class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary"
                                >
                                <span class="text-sm text-gray-700 dark:text-gray-300"><?= Helper::escape($service) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Modalities -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Modalidades <span class="text-red-500">*</span></h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <?php foreach ($modalidades_fijas as $mod): ?>
                        <label class="flex items-center space-x-2 cursor-pointer p-3 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                            <input 
                                type="checkbox" 
                                name="modalities[]" 
                                value="<?= Helper::escape($mod) ?>" 
                                id="mod_<?= strtolower(str_replace([' ', '/'], '', $mod)) ?>"
                                <?= in_array($mod, $selected_modalities) ? 'checked' : '' ?>
                                class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300"><?= Helper::escape($mod) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Actions -->
            <div class="flex justify-end space-x-4">
                <a 
                    href="dashboard.php" 
                    class="px-6 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                >
                    Cancelar
                </a>
                <button 
                    type="submit" 
                    class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors font-medium"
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
        function setupUpload(uploadId, inputId, previewId, textId, removeId) {
            const area = document.getElementById(uploadId);
            const input = document.getElementById(inputId);
            const preview = document.getElementById(previewId);
            const text = document.getElementById(textId);
            const remove = document.getElementById(removeId);

            area.addEventListener('click', () => input.click());
            area.addEventListener('dragover', e => { 
                e.preventDefault(); 
                area.style.background = '#d1e7dd'; 
            });
            area.addEventListener('dragleave', () => {
                area.style.background = document.documentElement.classList.contains('dark') ? '#1f2937' : '#f8f9fa';
            });
            area.addEventListener('drop', e => {
                e.preventDefault();
                area.style.background = document.documentElement.classList.contains('dark') ? '#1f2937' : '#f8f9fa';
                const file = e.dataTransfer.files[0];
                if (file && file.type.startsWith('image/')) {
                    input.files = e.dataTransfer.files;
                    showPreview(file);
                }
            });
            input.addEventListener('change', () => {
                if (input.files[0]) showPreview(input.files[0]);
            });

            function showPreview(file) {
                const reader = new FileReader();
                reader.onload = e => {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    text.style.display = 'none';
                    remove.style.display = 'flex';
                };
                reader.readAsDataURL(file);
            }
        }

        window.removeImage = function(type) {
            if (type === 'profile') {
                document.getElementById('profileInput').value = '';
                document.getElementById('profilePreview').style.display = 'none';
                document.getElementById('profileText').style.display = 'block';
                document.getElementById('removeProfile').style.display = 'none';
            } else {
                document.getElementById('logoInput').value = '';
                document.getElementById('logoPreview').style.display = 'none';
                document.getElementById('logoText').style.display = 'block';
                document.getElementById('removeLogo').style.display = 'none';
            }
        };

        setupUpload('profileUpload', 'profileInput', 'profilePreview', 'profileText', 'removeProfile');
        setupUpload('logoUpload', 'logoInput', 'logoPreview', 'logoText', 'removeLogo');

        // Mostrar cruz si ya hay imagen
        <?php if ($profile_img_url): ?>
            document.getElementById('removeProfile').style.display = 'flex';
        <?php endif; ?>
        <?php if ($logo_img_url): ?>
            document.getElementById('removeLogo').style.display = 'flex';
        <?php endif; ?>
    </script>
</body>
</html>
