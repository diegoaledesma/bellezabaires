<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Helpers\JwtAuthHelper;
use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

// Verificar que las constantes de base de datos estén definidas
if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
    die("Error: Las constantes de base de datos no están definidas. Verifica que bootstrap.php cargó config.php correctamente.");
}

// Verificar si ya está logueado (usando JWT)
try {
    if (JwtAuthHelper::isAuthenticated()) {
        Helper::redirectToDashboard();
        exit;
    }
} catch (\Exception $e) {
    // Si hay error al verificar autenticación, continuar con el login
    // Esto puede pasar si el token está corrupto o expirado
    error_log("Error verificando autenticación en login.php: " . $e->getMessage());
}

// Establecer headers de seguridad
Security::setSecurityHeaders();

$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Validar CSRF token
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!Security::validateCsrfToken($csrfToken)) {
        $message = "Token de seguridad inválido. Por favor, recargá la página.";
    } else {
        // Rate limiting
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (!Security::checkRateLimit('login_' . $ip, 5, 900)) {
            $message = "Demasiados intentos de inicio de sesión. Por favor, intentá en 15 minutos.";
        } else {
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            if (empty($email) || empty($password)) {
                $message = "Completá ambos campos.";
            } else {
                try {
                    $db = Database::getInstance();
                    $stmt = $db->prepare("
                        SELECT id, password_hash AS password, role, verification_status 
                        FROM bbp_users 
                        WHERE email = ? AND email_verified_at IS NOT NULL
                    ");
                    
                    if ($stmt === false) {
                        $message = "Error en la base de datos. Por favor, intentá más tarde.";
                    } else {
                        $stmt->bind_param("s", $email);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $user = $result->fetch_assoc();

                        if ($user && password_verify($password, $user['password'])) {
                            // Obtener información adicional del perfil para incluir en el token
                            $user_id = $user['id'];
                            $stmt->close();
                            
                            $first_name = '';
                            $last_name = '';
                            
                            // Intentar obtener first_name y last_name del perfil según el rol
                            if ($user['role'] === 'cliente') {
                                $stmt_profile = $db->prepare("SELECT first_name, last_name FROM bbp_profiles_clients WHERE user_id = ?");
                            } elseif ($user['role'] === 'profesional') {
                                $stmt_profile = $db->prepare("SELECT first_name, last_name FROM bbp_profiles_professionals WHERE user_id = ?");
                            } else {
                                $stmt_profile = null;
                            }
                            
                            if ($stmt_profile) {
                                $stmt_profile->bind_param("i", $user_id);
                                $stmt_profile->execute();
                                $result_profile = $stmt_profile->get_result();
                                if ($profile = $result_profile->fetch_assoc()) {
                                    $first_name = trim($profile['first_name'] ?? '');
                                    $last_name = trim($profile['last_name'] ?? '');
                                }
                                $stmt_profile->close();
                            }
                            
                            // Generar token JWT
                            $jwtService = JwtServiceFactory::create();
                            $payload = [
                                'user_id' => (int)$user['id'],
                                'email' => $email,
                                'role' => $user['role'],
                                'verification_status' => $user['verification_status'] ?? null,
                            ];
                            
                            // Agregar nombre si está disponible
                            if (!empty($first_name) && !empty($last_name)) {
                                $payload['first_name'] = $first_name;
                                $payload['last_name'] = $last_name;
                                $payload['name'] = trim($first_name . ' ' . $last_name);
                            } elseif (!empty($first_name)) {
                                $payload['first_name'] = $first_name;
                                $payload['name'] = $first_name;
                            } else {
                                $payload['name'] = explode('@', $email)[0];
                            }
                            
                            $token = $jwtService->generateToken($payload);
                            
                            // Guardar token en cookie httpOnly
                            $remember = isset($_POST['remember']) && $_POST['remember'] === 'on';
                            JwtAuthHelper::setToken($token, $remember);
                            
                            // Debug: Verificar que el token se guardó correctamente
                            if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
                                error_log("Login exitoso - User ID: " . $user_id . ", Email: " . $email . ", Role: " . $user['role']);
                                error_log("Token generado: " . substr($token, 0, 50) . "...");
                            }
                            
                            // Redirigir directamente usando el rol que ya tenemos
                            // No usar redirectToDashboard() porque intenta leer el token que acabamos de guardar
                            $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                            $public_path_clean = $public_path ? rtrim($public_path, '/') . '/' : '/';
                            $site_url = defined('SITE_URL') ? SITE_URL : 'http://bellezabaires.local';
                            
                            switch ($user['role']) {
                                case 'admin':
                                    header("Location: " . $site_url . $public_path_clean . "admin/dashboard.php");
                                    break;
                                case 'profesional':
                                    header("Location: " . $site_url . $public_path_clean . "profesional/dashboard.php");
                                    break;
                                case 'cliente':
                                    header("Location: " . $site_url . $public_path_clean . "cliente/dashboard.php");
                                    break;
                                default:
                                    header("Location: " . $site_url . $public_path_clean . "login.php");
                                    break;
                            }
                            exit;
                        } else {
                            $message = "Email o contraseña incorrecta, o cuenta no verificada.";
                        }
                        $stmt->close();
                    }
                } catch (\Exception $e) {
                    $message = "Error al conectar con la base de datos. Por favor, intentá más tarde.";
                    error_log("Database error in login.php: " . $e->getMessage());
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
    <meta name="description" content="Iniciar sesión en Belleza Baires - Marketplace de profesionales de belleza">
    <title>Iniciar Sesión - Belleza Baires</title>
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
    <div class="w-full max-w-md">
        <!-- Card principal -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 overflow-hidden border border-gray-200 dark:border-gray-700">
            <!-- Header con fondo sólido que contrasta -->
            <div class="bg-white dark:bg-gray-800 px-6 py-8 sm:px-8 sm:py-10 text-center border-b border-gray-200 dark:border-gray-700">
                <div class="mb-4 sm:mb-6">
                    <?php
                    $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                    $assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'assets';
                    ?>
                    <img
                        src="<?= $assets_path ?>/img/logo.png"
                        alt="Belleza Baires"
                        class="h-12 sm:h-14 md:h-16 mx-auto object-contain"
                        onerror="this.style.display='none'"
                    >
                </div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">Bienvenido de nuevo</h1>
                <p class="text-gray-600 dark:text-gray-400 text-sm sm:text-base">Ingresá a tu cuenta para continuar</p>
            </div>

            <!-- Contenido del formulario -->
            <div class="px-6 py-8 sm:px-8 sm:py-10 md:px-10 md:py-12 space-y-6">
                <!-- Mensajes de error/éxito -->
                <?php if (!empty($message)): ?>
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
                                <?= Helper::escape($message) ?>
                            </p>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Formulario -->
                <form
                    method="POST"
                    id="loginForm"
                    role="form"
                    aria-label="Formulario de inicio de sesión"
                    class="space-y-5 sm:space-y-6"
                    novalidate
                >
                    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">

                    <!-- Campo Email -->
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
                                aria-invalid="false"
                                aria-describedby="email-error"
                                value="<?= isset($_POST['email']) ? Helper::escape($_POST['email']) : '' ?>"
                            >
                        </div>
                        <span id="email-error" class="sr-only" role="alert"></span>
                    </div>

                    <!-- Campo Contraseña -->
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
                                placeholder="Tu contraseña"
                                required
                                aria-required="true"
                                autocomplete="current-password"
                                aria-invalid="false"
                                aria-describedby="password-error"
                            >
                        </div>
                        <span id="password-error" class="sr-only" role="alert"></span>
                    </div>

                    <!-- Recordarme y Olvidé contraseña -->
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 sm:gap-0 text-sm pt-1">
                        <label class="flex items-center group cursor-pointer">
                            <input
                                type="checkbox"
                                name="remember"
                                id="remember"
                                class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-primary focus:ring-primary focus:ring-2 cursor-pointer transition-all"
                                aria-label="Recordarme en este dispositivo"
                                <?= isset($_POST['remember']) ? 'checked' : '' ?>
                            >
                            <span class="ml-2.5 text-gray-700 dark:text-gray-300 group-hover:text-gray-900 dark:group-hover:text-gray-100 transition-colors">
                                Recordarme
                            </span>
                        </label>
                        <a
                            href="forgot-password.php"
                            class="text-primary hover:text-primary-dark dark:text-primary-light font-semibold transition-colors hover:underline focus:outline-none focus:ring-2 focus:ring-primary rounded px-1"
                        >
                            ¿Olvidaste tu contraseña?
                        </a>
                    </div>

                    <!-- Botón de envío -->
                    <button
                        type="submit"
                        class="w-full bg-primary hover:bg-primary-dark text-white font-medium px-6 py-2.5 rounded-lg transition-colors duration-200 shadow-md hover:shadow-lg flex items-center justify-center gap-2 mt-6 sm:mt-8"
                        aria-label="Iniciar sesión"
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
                                d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"
                            ></path>
                        </svg>
                        <span>Ingresar</span>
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
                        ¿No tenés cuenta?
                        <a
                            href="register.php"
                            class="text-primary hover:text-primary-dark dark:text-primary-light font-bold transition-colors hover:underline focus:outline-none focus:ring-2 focus:ring-primary rounded px-1"
                        >
                            Registrate ahora
                        </a>
                    </p>
                </div>
            </div>
        </div>

        <!-- Footer con información adicional -->
        <div class="mt-6 sm:mt-8 text-center">
            <p class="text-gray-600 dark:text-gray-400 text-xs sm:text-sm">
                Al ingresar, aceptás nuestros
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

            // Validación en tiempo real
            const form = document.getElementById('loginForm');
            const emailInput = document.getElementById('email');
            const passwordInput = document.getElementById('password');
            const emailError = document.getElementById('email-error');
            const passwordError = document.getElementById('password-error');

            // Validación de email
            if (emailInput && emailError) {
                emailInput.addEventListener('blur', function() {
                    if (this.value && !this.validity.valid) {
                        this.setAttribute('aria-invalid', 'true');
                        this.classList.add('border-red-500', 'focus:ring-red-500');
                        this.style.boxShadow = '0 0 0 3px rgba(239, 68, 68, 0.1)';
                        emailError.textContent = 'Por favor, ingresá un email válido';
                        emailError.classList.remove('sr-only');
                    } else {
                        this.setAttribute('aria-invalid', 'false');
                        this.classList.remove('border-red-500', 'focus:ring-red-500');
                        this.style.boxShadow = '';
                        emailError.textContent = '';
                        emailError.classList.add('sr-only');
                    }
                });

                emailInput.addEventListener('input', function() {
                    if (this.validity.valid) {
                        this.setAttribute('aria-invalid', 'false');
                        this.classList.remove('border-red-500', 'focus:ring-red-500');
                        this.style.boxShadow = '';
                        emailError.textContent = '';
                        emailError.classList.add('sr-only');
                    }
                });
            }

            // Validación de contraseña
            if (passwordInput && passwordError) {
                passwordInput.addEventListener('input', function() {
                    if (this.value.length > 0) {
                        this.setAttribute('aria-invalid', 'false');
                        this.classList.remove('border-red-500', 'focus:ring-red-500');
                        this.style.boxShadow = '';
                        passwordError.textContent = '';
                        passwordError.classList.add('sr-only');
                    }
                });
            }

            // Validación del formulario antes de enviar
            if (form) {
                form.addEventListener('submit', function(e) {
                    let isValid = true;

                    if (emailInput && !emailInput.validity.valid) {
                        emailInput.focus();
                        isValid = false;
                    }

                    if (passwordInput && passwordInput.value.length === 0) {
                        passwordInput.focus();
                        isValid = false;
                    }

                    if (!isValid) {
                        e.preventDefault();
                    }
                });
            }
        });
    </script>
</body>
</html>
