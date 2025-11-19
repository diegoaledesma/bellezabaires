<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use App\Helpers\JwtAuthHelper;
use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;
use App\Services\MailerService;

// Verificar que las constantes de base de datos estén definidas
if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
    die("Error: Las constantes de base de datos no están definidas. Verifica que bootstrap.php cargó config.php correctamente.");
}

// Verificar si ya está logueado usando JWT

try {
    if (JwtAuthHelper::isAuthenticated()) {
        Helper::redirectToDashboard();
        exit;
    }
} catch (\Exception $e) {
    // No está autenticado, continuar con el registro
}

// Establecer headers de seguridad
Security::setSecurityHeaders();

$message = $error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Validar CSRF token
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!Security::validateCsrfToken($csrfToken)) {
        $error = "Token de seguridad inválido. Por favor, recargá la página.";
    } else {
        // Rate limiting
        if (!Security::checkRateLimit('register_' . ($_SERVER['REMOTE_ADDR'] ?? ''), 3, 600)) {
            $error = "Demasiados intentos de registro. Por favor, intentá más tarde.";
        } else {
            $first_name = trim($_POST['first_name'] ?? '');
            $last_name = trim($_POST['last_name'] ?? '');
            $birth_date = $_POST['birth_date'] ?? '';
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $document = trim($_POST['document'] ?? '');
            $country = trim($_POST['country'] ?? '');
            $city = trim($_POST['city'] ?? '');
            $password = $_POST['password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            $role = $_POST['role'] ?? 'cliente';

            // Validaciones
            if (!$first_name || !$last_name || !$birth_date || !$email || !$phone || !$document || !$country || !$city || !$password || !$confirm) {
                $error = "Todos los campos son obligatorios.";
            } elseif ($password !== $confirm) {
                $error = "Las contraseñas no coinciden.";
            } else {
                // Validar fortaleza de contraseña
                $passwordValidation = Security::validatePasswordStrength($password);
                if (!$passwordValidation['valid']) {
                    $error = implode('. ', $passwordValidation['errors']);
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = "Email inválido.";
                } elseif (!preg_match('/^\d{10,15}$/', preg_replace('/\D/', '', $phone))) {
                    $error = "Teléfono inválido (solo números, 10-15 dígitos).";
                } elseif (!preg_match('/^\d{7,12}$/', preg_replace('/\D/', '', $document))) {
                    $error = "DNI/Documentos inválido (7-12 números).";
                } else {
                    // Validar email con Security
                    $validatedEmail = Security::validateEmail($email);
                    if ($validatedEmail === false) {
                        $error = "Email inválido.";
                    } else {
                        $email = $validatedEmail;
                        
                        try {
                            $db = Database::getInstance();
                            
                            // Verificar email
                            $check = $db->prepare("SELECT id FROM bbp_users WHERE email = ?");
                            if ($check === false) {
                                $error = "Error en base de datos (check email): " . $db->error;
                            } else {
                                $check->bind_param("s", $email);
                                $check->execute();
                                $result = $check->get_result();
                                if ($result->num_rows > 0) {
                                    $error = "Este email ya está registrado.";
                                    $check->close();
                                } else {
                                    $check->close();

                                    $hash = password_hash($password, PASSWORD_BCRYPT);
                                    $token = bin2hex(random_bytes(32));

                                    // Insertar usuario
                                    $stmt = $db->prepare("
                                        INSERT INTO bbp_users 
                                        (email, password_hash, role, email_verification_token, verification_status, created_at, updated_at) 
                                        VALUES (?, ?, ?, ?, 'pending', NOW(), NOW())
                                    ");
                                    if ($stmt === false) {
                                        $error = "Error al preparar inserción de usuario: " . $db->error;
                                    } else {
                                        $stmt->bind_param("ssss", $email, $hash, $role, $token);
                                        if (!$stmt->execute()) {
                                            $error = "Error al crear usuario: " . $stmt->error;
                                            $stmt->close();
                                        } else {
                                            $user_id = $db->insert_id;
                                            $stmt->close();

                                            // Guardar en perfil (cliente o profesional) - Validar nombre de tabla
                                            $profile_table = ($role === 'profesional') ? 'bbp_profiles_professionals' : 'bbp_profiles_clients';
                                            
                                            // Validar nombre de tabla para prevenir SQL injection
                                            if (!Security::validateTableName($profile_table)) {
                                                $error = "Error de seguridad: tabla inválida.";
                                            } else {
                                                $stmt2 = $db->prepare("
                                                    INSERT INTO $profile_table 
                                                    (user_id, first_name, last_name, birth_date, phone, dni, country, city) 
                                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                                    ON DUPLICATE KEY UPDATE 
                                                    first_name=VALUES(first_name), last_name=VALUES(last_name),
                                                    birth_date=VALUES(birth_date), phone=VALUES(phone),
                                                    dni=VALUES(dni), country=VALUES(country), city=VALUES(city)
                                                ");
                                                if ($stmt2 === false) {
                                                    $error = "Error al preparar perfil: " . $db->error;
                                                } else {
                                                    $stmt2->bind_param("isssssss", $user_id, $first_name, $last_name, $birth_date, $phone, $document, $country, $city);
                                                    if (!$stmt2->execute()) {
                                                        $error = "Error al guardar perfil: " . $stmt2->error;
                                                    }
                                                    $stmt2->close();
                                                }

                                                if (!$error) {
                                                    $mailer = new MailerService();
                                                    if ($mailer->sendVerificationEmail($email, $token)) {
                                                        $message = "¡Registro exitoso! Revisá tu email para activar tu cuenta.";
                                                    } else {
                                                        $message = "Registro exitoso, pero no se pudo enviar el email. Contactá soporte.";
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        } catch (\Exception $e) {
                            $error = "Error al conectar con la base de datos. Por favor, intentá más tarde.";
                            error_log("Database error in register.php: " . $e->getMessage());
                        }
                    }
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
    <meta name="description" content="Registrarse en Belleza Baires - Marketplace de profesionales de belleza">
    <title>Registrarse - Belleza Baires</title>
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
        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border-width: 0;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 flex items-center justify-center p-4 sm:p-6 lg:p-8 font-sans transition-colors duration-200">

    <!-- Toggle de tema flotante -->
    <button
        id="themeToggle"
        type="button"
        class="fixed top-4 right-4 sm:top-6 sm:right-6 z-50 p-2 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-primary"
        aria-label="Cambiar tema"
    >
        <span class="theme-icon"></span>
    </button>

    <!-- Link de volver al inicio -->
    <a
        href="index.php"
        class="fixed top-4 left-4 sm:top-6 sm:left-6 z-50 flex items-center gap-2 px-3 py-2 rounded-lg bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary-light transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-primary text-sm font-medium shadow-sm hover:shadow-md border border-gray-200 dark:border-gray-700"
        aria-label="Volver al inicio"
    >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
        </svg>
        <span class="hidden sm:inline">Volver</span>
    </a>

    <!-- Contenedor principal -->
    <div class="w-full max-w-2xl">
        <!-- Card principal -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 overflow-hidden border border-gray-200 dark:border-gray-700">
            <!-- Header con fondo sólido que contrasta -->
            <div class="bg-white dark:bg-gray-800 px-6 py-8 sm:px-8 sm:py-10 text-center border-b border-gray-200 dark:border-gray-700">
                <div class="mb-4 sm:mb-6">
                    <img
                        <?php
                        $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                        $assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'assets';
                        ?>
                        src="<?= $assets_path ?>/img/logo.png"
                        alt="Belleza Baires"
                        class="h-12 sm:h-14 md:h-16 mx-auto object-contain"
                        onerror="this.style.display='none'"
                    >
                </div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">Crear cuenta</h1>
                <p class="text-gray-600 dark:text-gray-400 text-sm sm:text-base">Completá tus datos para registrarte</p>
            </div>

            <!-- Contenido del formulario -->
            <div class="px-6 py-8 sm:px-8 sm:py-10 md:px-10 md:py-12 space-y-6">
                <!-- Mensajes de error/éxito -->
                <?php if (!empty($message)): ?>
                    <div
                        class="mb-6 p-4 rounded-lg bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50"
                        role="alert"
                        aria-live="polite"
                    >
                        <div class="flex items-start gap-2 sm:gap-3">
                            <svg
                                class="w-5 h-5 text-green-600 dark:text-green-400 mt-0.5 flex-shrink-0"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
                                ></path>
                            </svg>
                            <p class="text-green-800 dark:text-green-200 text-sm font-medium flex-1">
                                <?= Helper::escape($message) ?>
                            </p>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if (!empty($error)): ?>
                    <div
                        class="mb-6 p-4 rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50"
                        role="alert"
                        aria-live="polite"
                    >
                        <div class="flex items-start gap-2 sm:gap-3">
                            <svg
                                class="w-5 h-5 text-red-600 dark:text-red-400 mt-0.5 flex-shrink-0"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                ></path>
                            </svg>
                            <p class="text-red-800 dark:text-red-200 text-sm font-medium flex-1">
                                <?= Helper::escape($error) ?>
                            </p>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Formulario -->
                <form
                    method="POST"
                    id="registerForm"
                    role="form"
                    aria-label="Formulario de registro"
                    class="space-y-5 sm:space-y-6"
                    novalidate
                >
                    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">

                    <!-- Nombre y Apellido -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 sm:gap-6">
                        <div>
                            <label for="first_name" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                                <span class="flex items-center gap-2">
                                    <span>Nombre</span>
                                    <span class="text-red-500" aria-label="requerido">*</span>
                                </span>
                            </label>
                            <input
                                type="text"
                                name="first_name"
                                id="first_name"
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="Tu nombre"
                                required
                                aria-required="true"
                                autocomplete="given-name"
                                value="<?= isset($_POST['first_name']) ? Helper::escape($_POST['first_name']) : '' ?>"
                            >
                        </div>
                        <div>
                            <label for="last_name" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                                <span class="flex items-center gap-2">
                                    <span>Apellido</span>
                                    <span class="text-red-500" aria-label="requerido">*</span>
                                </span>
                            </label>
                            <input
                                type="text"
                                name="last_name"
                                id="last_name"
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="Tu apellido"
                                required
                                aria-required="true"
                                autocomplete="family-name"
                                value="<?= isset($_POST['last_name']) ? Helper::escape($_POST['last_name']) : '' ?>"
                            >
                        </div>
                    </div>

                    <!-- Fecha de Nacimiento -->
                    <div>
                        <label for="birth_date" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                            <span class="flex items-center gap-2">
                                <span>Fecha de Nacimiento</span>
                                <span class="text-red-500" aria-label="requerido">*</span>
                            </span>
                        </label>
                        <input
                            type="date"
                            name="birth_date"
                            id="birth_date"
                            class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                            required
                            aria-required="true"
                            autocomplete="bday"
                            value="<?= isset($_POST['birth_date']) ? Helper::escape($_POST['birth_date']) : '' ?>"
                        >
                    </div>

                    <!-- Email -->
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                            <span class="flex items-center gap-2">
                                <span>Email</span>
                                <span class="text-red-500" aria-label="requerido">*</span>
                            </span>
                        </label>
                        <div class="relative">
                            <svg
                                class="absolute left-3.5 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400 dark:text-gray-500 pointer-events-none transition-colors duration-200"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"
                                ></path>
                            </svg>
                            <input
                                type="email"
                                name="email"
                                id="email"
                                class="w-full pl-11 pr-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="tu@email.com"
                                required
                                aria-required="true"
                                autocomplete="email"
                                value="<?= isset($_POST['email']) ? Helper::escape($_POST['email']) : '' ?>"
                            >
                        </div>
                    </div>

                    <!-- Teléfono y DNI -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 sm:gap-6">
                        <div>
                            <label for="phone" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                                <span class="flex items-center gap-2">
                                    <span>Teléfono</span>
                                    <span class="text-red-500" aria-label="requerido">*</span>
                                </span>
                            </label>
                            <input
                                type="tel"
                                name="phone"
                                id="phone"
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="1123456789"
                                required
                                aria-required="true"
                                autocomplete="tel"
                                value="<?= isset($_POST['phone']) ? Helper::escape($_POST['phone']) : '' ?>"
                            >
                        </div>
                        <div>
                            <label for="document" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                                <span class="flex items-center gap-2">
                                    <span>DNI / Documento</span>
                                    <span class="text-red-500" aria-label="requerido">*</span>
                                </span>
                            </label>
                            <input
                                type="text"
                                name="document"
                                id="document"
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="30123456"
                                required
                                aria-required="true"
                                pattern="[0-9]{7,12}"
                                value="<?= isset($_POST['document']) ? Helper::escape($_POST['document']) : '' ?>"
                            >
                        </div>
                    </div>

                    <!-- País y Ciudad -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 sm:gap-6">
                        <div>
                            <label for="country" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                                <span class="flex items-center gap-2">
                                    <span>País</span>
                                    <span class="text-red-500" aria-label="requerido">*</span>
                                </span>
                            </label>
                            <input
                                type="text"
                                name="country"
                                id="country"
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="Argentina"
                                required
                                aria-required="true"
                                autocomplete="country-name"
                                value="<?= isset($_POST['country']) ? Helper::escape($_POST['country']) : '' ?>"
                            >
                        </div>
                        <div>
                            <label for="city" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                                <span class="flex items-center gap-2">
                                    <span>Ciudad</span>
                                    <span class="text-red-500" aria-label="requerido">*</span>
                                </span>
                            </label>
                            <input
                                type="text"
                                name="city"
                                id="city"
                                class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="Buenos Aires"
                                required
                                aria-required="true"
                                autocomplete="address-level2"
                                value="<?= isset($_POST['city']) ? Helper::escape($_POST['city']) : '' ?>"
                            >
                        </div>
                    </div>

                    <!-- Tipo de cuenta -->
                    <div>
                        <label for="role" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                            <span class="flex items-center gap-2">
                                <span>Tipo de cuenta</span>
                                <span class="text-red-500" aria-label="requerido">*</span>
                            </span>
                        </label>
                        <select
                            name="role"
                            id="role"
                            class="w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                            required
                            aria-required="true"
                        >
                            <option value="cliente" <?= (isset($_POST['role']) && $_POST['role'] === 'cliente') ? 'selected' : '' ?>>Cliente</option>
                            <option value="profesional" <?= (isset($_POST['role']) && $_POST['role'] === 'profesional') ? 'selected' : '' ?>>Profesional</option>
                        </select>
                    </div>

                    <!-- Contraseña -->
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                            <span class="flex items-center gap-2">
                                <span>Contraseña</span>
                                <span class="text-red-500" aria-label="requerido">*</span>
                            </span>
                        </label>
                        <div class="relative">
                            <svg
                                class="absolute left-3.5 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400 dark:text-gray-500 pointer-events-none transition-colors duration-200"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                                ></path>
                            </svg>
                            <input
                                type="password"
                                name="password"
                                id="password"
                                class="w-full pl-11 pr-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="Mínimo 8 caracteres"
                                required
                                minlength="8"
                                aria-required="true"
                                aria-describedby="passwordHelp passwordStrength"
                            >
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-2" id="passwordHelp">
                            Debe tener al menos 8 caracteres, incluyendo mayúsculas, minúsculas, números y caracteres especiales
                        </p>
                        <div class="password-strength mt-2 text-sm rounded-lg p-2 border hidden" id="passwordStrength"></div>
                    </div>

                    <!-- Confirmar Contraseña -->
                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                            <span class="flex items-center gap-2">
                                <span>Confirmar Contraseña</span>
                                <span class="text-red-500" aria-label="requerido">*</span>
                            </span>
                        </label>
                        <div class="relative">
                            <svg
                                class="absolute left-3.5 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400 dark:text-gray-500 pointer-events-none transition-colors duration-200"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                                ></path>
                            </svg>
                            <input
                                type="password"
                                name="confirm_password"
                                id="confirm_password"
                                class="w-full pl-11 pr-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200"
                                placeholder="Repetí tu contraseña"
                                required
                                aria-required="true"
                                autocomplete="new-password"
                            >
                        </div>
                    </div>

                    <!-- Botón de envío -->
                    <button
                        type="submit"
                        class="w-full bg-primary hover:bg-primary-dark text-white font-medium px-6 py-2.5 rounded-lg transition-colors duration-200 shadow-md hover:shadow-lg flex items-center justify-center gap-2 mt-6 sm:mt-8"
                        aria-label="Registrarse en Belleza Baires"
                    >
                        <svg
                            class="w-5 h-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                            aria-hidden="true"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-12-3a9 9 0 1118 0 9 9 0 01-18 0z"
                            ></path>
                        </svg>
                        <span>Registrarme</span>
                    </button>
                </form>

                <!-- Divider -->
                <div class="relative my-6 sm:my-8" aria-hidden="true">
                    <div class="absolute inset-0 flex items-center">
                        <div class="w-full border-t border-gray-200 dark:border-gray-700"></div>
                    </div>
                    <div class="relative flex justify-center text-sm">
                        <span class="px-3 sm:px-4 bg-white dark:bg-gray-800 text-gray-500 dark:text-gray-400">o</span>
                    </div>
                </div>

                <!-- Enlaces adicionales -->
                <div class="text-center">
                    <p class="text-gray-600 dark:text-gray-400 text-sm sm:text-base">
                        ¿Ya tenés cuenta?
                        <a
                            href="login.php"
                            class="text-primary hover:text-primary-dark dark:text-primary-light font-bold transition-colors hover:underline focus:outline-none focus:ring-2 focus:ring-primary rounded px-1"
                        >
                            Iniciar sesión
                        </a>
                    </p>
                </div>
            </div>
        </div>

        <!-- Footer con información adicional -->
        <div class="mt-6 sm:mt-8 text-center">
            <p class="text-gray-600 dark:text-gray-400 text-xs sm:text-sm">
                Al registrarte, aceptás nuestros
                <a
                    href="#"
                    class="underline hover:text-primary dark:hover:text-primary-light focus:outline-none focus:ring-2 focus:ring-primary rounded px-1 transition-colors"
                >
                    Términos y Condiciones
                </a>
                y nuestra
                <a
                    href="#"
                    class="underline hover:text-primary dark:hover:text-primary-light focus:outline-none focus:ring-2 focus:ring-primary rounded px-1 transition-colors"
                >
                    Política de Privacidad
                </a>
            </p>
        </div>
    </div>

    <script src="<?= ($assets_path ?? 'assets') ?>/js/theme.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Inicializar toggle de tema
            function initTheme() {
                if (window.themeManager) {
                    const themeToggle = document.getElementById('themeToggle');
                    if (themeToggle) {
                        themeToggle.addEventListener('click', function() {
                            window.themeManager.toggleTheme();
                        });
                    }
                } else {
                    setTimeout(initTheme, 100);
                }
            }
            initTheme();

            // Validación de contraseña en tiempo real
            const passwordInput = document.getElementById('password');
            const confirmPasswordInput = document.getElementById('confirm_password');
            const strengthDiv = document.getElementById('passwordStrength');
            
            if (passwordInput && strengthDiv) {
                passwordInput.addEventListener('input', function(e) {
                    const password = e.target.value;
                    
                    if (password.length === 0) {
                        strengthDiv.classList.add('hidden');
                        return;
                    }
                    
                    strengthDiv.classList.remove('hidden');
                    let strength = 0;
                    let feedback = [];
                    
                    if (password.length >= 8) strength++;
                    else feedback.push('Al menos 8 caracteres');
                    
                    if (/[A-Z]/.test(password)) strength++;
                    else feedback.push('Una mayúscula');
                    
                    if (/[a-z]/.test(password)) strength++;
                    else feedback.push('Una minúscula');
                    
                    if (/[0-9]/.test(password)) strength++;
                    else feedback.push('Un número');
                    
                    if (/[^A-Za-z0-9]/.test(password)) strength++;
                    else feedback.push('Un carácter especial');
                    
                    const colors = {
                        0: 'bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-200 border-red-200 dark:border-red-800/50',
                        1: 'bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-200 border-red-200 dark:border-red-800/50',
                        2: 'bg-yellow-50 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-200 border-yellow-200 dark:border-yellow-800/50',
                        3: 'bg-blue-50 dark:bg-blue-900/30 text-blue-800 dark:text-blue-200 border-blue-200 dark:border-blue-800/50',
                        4: 'bg-green-50 dark:bg-green-900/30 text-green-800 dark:text-green-200 border-green-200 dark:border-green-800/50',
                        5: 'bg-green-50 dark:bg-green-900/30 text-green-800 dark:text-green-200 border-green-200 dark:border-green-800/50'
                    };
                    
                    const labels = ['Muy débil', 'Débil', 'Débil', 'Media', 'Fuerte', 'Muy fuerte'];
                    
                    strengthDiv.className = 'password-strength mt-2 text-sm rounded-lg p-2 border ' + colors[strength];
                    strengthDiv.textContent = labels[strength] + (feedback.length > 0 ? ' - Falta: ' + feedback.join(', ') : '');
                });
            }

            // Validación de coincidencia de contraseñas
            if (confirmPasswordInput && passwordInput) {
                confirmPasswordInput.addEventListener('input', function() {
                    if (this.value && this.value !== passwordInput.value) {
                        this.setCustomValidity('Las contraseñas no coinciden');
                        this.classList.add('border-red-500', 'focus:ring-red-500');
                    } else {
                        this.setCustomValidity('');
                        this.classList.remove('border-red-500', 'focus:ring-red-500');
                    }
                });

                passwordInput.addEventListener('input', function() {
                    if (confirmPasswordInput.value && this.value !== confirmPasswordInput.value) {
                        confirmPasswordInput.setCustomValidity('Las contraseñas no coinciden');
                        confirmPasswordInput.classList.add('border-red-500', 'focus:ring-red-500');
                    } else {
                        confirmPasswordInput.setCustomValidity('');
                        confirmPasswordInput.classList.remove('border-red-500', 'focus:ring-red-500');
                    }
                });
            }
            
            // Validación del formulario antes de enviar
            const form = document.getElementById('registerForm');
            if (form) {
                form.addEventListener('submit', function(e) {
                    const password = passwordInput?.value || '';
                    const confirm = confirmPasswordInput?.value || '';
                    
                    if (password !== confirm) {
                        e.preventDefault();
                        if (confirmPasswordInput) {
                            confirmPasswordInput.focus();
                            confirmPasswordInput.setCustomValidity('Las contraseñas no coinciden');
                        }
                        return false;
                    }
                });
            }
        });
    </script>
</body>
</html>
