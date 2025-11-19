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
    // No está autenticado, continuar con el reenvío
}

// Establecer headers de seguridad
Security::setSecurityHeaders();

$message = '';
$error = '';
$isSuccess = false;
$verificationLink = ''; // Para mostrar el enlace en desarrollo

// Procesar formulario
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Debug en desarrollo
    if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
        error_log("CSRF Token recibido: " . substr($csrfToken, 0, 20) . "...");
        error_log("CSRF Token en sesión: " . (isset($_SESSION['csrf_token']) ? substr($_SESSION['csrf_token'], 0, 20) . "..." : "NO EXISTE"));
    }
    
    if (empty($csrfToken)) {
        $error = "Token de seguridad faltante. Por favor, recargá la página.";
    } elseif (!Security::validateCsrfToken($csrfToken)) {
        $error = "Token de seguridad inválido. Por favor, recargá la página.";
    } else {
        $email = trim($_POST['email'] ?? '');
        
        if (empty($email)) {
            $error = "Por favor, ingresá tu email.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "El email ingresado no es válido.";
        } else {
            try {
                $db = Database::getInstance();
                
                // Buscar usuario por email
                $stmt = $db->prepare("SELECT id, email, email_verified_at, verification_status, email_verification_token FROM bbp_users WHERE email = ?");
                
                if ($stmt === false) {
                    $error = "Error en la base de datos. Por favor, intentá más tarde.";
                } else {
                    $stmt->bind_param("s", $email);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $user = $result->fetch_assoc();
                    $stmt->close();
                    
                    if (!$user) {
                        $error = "No se encontró ninguna cuenta con ese email.";
                    } elseif ($user['email_verified_at'] !== null && $user['verification_status'] === 'verified') {
                        $message = "Tu email ya está verificado. Podés iniciar sesión.";
                        $isSuccess = true;
                    } else {
                        // Generar nuevo token
                        $newToken = bin2hex(random_bytes(32));
                        
                        // Actualizar token en la base de datos
                        $update = $db->prepare("UPDATE bbp_users SET email_verification_token = ?, updated_at = NOW() WHERE id = ?");
                        
                        if ($update === false) {
                            $error = "Error al actualizar el token: " . $db->error;
                        } else {
                            $update->bind_param("si", $newToken, $user['id']);
                            
                            if ($update->execute()) {
                                // Construir enlace de verificación
                                $baseUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
                                $basePath = defined('BASE_PATH') ? BASE_PATH : '';
                                if (!empty($basePath)) {
                                    $basePath = rtrim($basePath, '/');
                                    $baseUrl = $baseUrl . $basePath;
                                }
                                $verificationLink = $baseUrl . "/verify-email.php?token=" . urlencode($newToken);
                                
                                // Enviar email de verificación
                                try {
                                    $mailer = new MailerService();
                                    if ($mailer->sendVerificationEmail($email, $newToken)) {
                                        if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
                                            $message = "¡Token de verificación generado! En desarrollo, copiá este enlace:";
                                        } else {
                                            $message = "¡Email de verificación reenviado! Revisá tu bandeja de entrada.";
                                        }
                                        $isSuccess = true;
                                    } else {
                                        $lastError = $mailer->getLastError();
                                        // En desarrollo, mostrar el enlace aunque falle el envío
                                        if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
                                            $message = "Token generado. En desarrollo, el email puede no enviarse. Usá este enlace:";
                                            $isSuccess = true; // Considerar éxito para mostrar el enlace
                                        } else {
                                            if ($lastError) {
                                                $error = "No se pudo enviar el email. Error: " . htmlspecialchars($lastError) . ". Revisá los logs para más detalles.";
                                            } else {
                                                $error = "No se pudo enviar el email. Por favor, intentá más tarde o contactá soporte.";
                                            }
                                            error_log("Error al enviar email de verificación a $email: " . $lastError);
                                        }
                                    }
                                } catch (\Exception $e) {
                                    // En desarrollo, mostrar el enlace aunque falle
                                    if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
                                        $message = "Token generado. Error al enviar email (normal en desarrollo). Usá este enlace:";
                                        $isSuccess = true;
                                        error_log("Exception en MailerService (desarrollo): " . $e->getMessage());
                                    } else {
                                        $error = "Error al inicializar el servicio de email: " . $e->getMessage();
                                        error_log("Exception en MailerService: " . $e->getMessage());
                                        error_log("Stack trace: " . $e->getTraceAsString());
                                    }
                                }
                            } else {
                                $error = "Error al actualizar el token: " . $update->error;
                            }
                            $update->close();
                        }
                    }
                }
            } catch (\Exception $e) {
                $error = "Error al procesar la solicitud. Por favor, intentá más tarde.";
                error_log("Error in resend-verification.php: " . $e->getMessage());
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
    <meta name="description" content="Reenviar verificación de email - Belleza Baires">
    <title>Reenviar Verificación - Belleza Baires</title>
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
                    <img
                        src="assets/img/logo.png"
                        alt="Belleza Baires"
                        class="h-12 sm:h-14 md:h-16 mx-auto object-contain"
                        onerror="this.style.display='none'"
                    >
                </div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">Reenviar Verificación</h1>
                <p class="text-gray-600 dark:text-gray-400 text-sm sm:text-base">Ingresá tu email para recibir un nuevo enlace</p>
            </div>

            <!-- Contenido -->
            <div class="px-6 py-8 sm:px-8 sm:py-10 md:px-10 md:py-12 space-y-6">
                <!-- Mensajes de error/éxito -->
                <?php if (!empty($message)): ?>
                    <div
                        class="p-4 rounded-lg bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50"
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
                        class="p-4 rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50"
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

                <?php if ($isSuccess && !empty($verificationLink) && defined('ENVIRONMENT') && ENVIRONMENT === 'development'): ?>
                    <!-- Mostrar enlace de verificación en desarrollo -->
                    <div class="mb-6 p-4 rounded-lg bg-blue-50 dark:bg-blue-900/30 border border-blue-200 dark:border-blue-800/50">
                        <p class="text-blue-800 dark:text-blue-200 text-sm font-medium mb-3">
                            <?= Helper::escape($message) ?>
                        </p>
                        <div class="bg-white dark:bg-gray-700 p-3 rounded-lg border border-blue-300 dark:border-blue-600">
                            <input 
                                type="text" 
                                value="<?= Helper::escape($verificationLink) ?>" 
                                readonly 
                                id="verificationLink"
                                class="w-full px-3 py-2 text-sm bg-gray-50 dark:bg-gray-800 text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600 rounded focus:outline-none focus:ring-2 focus:ring-primary"
                                onclick="this.select()"
                            >
                        </div>
                        <button
                            type="button"
                            onclick="copyToClipboard('verificationLink')"
                            class="mt-2 w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg transition-colors text-sm"
                        >
                            Copiar enlace
                        </button>
                    </div>
                <?php endif; ?>

                <!-- Formulario -->
                <?php if (!$isSuccess): ?>
                    <form method="POST" id="resendForm" novalidate role="form" aria-label="Formulario para reenviar verificación" class="space-y-5 sm:space-y-6">
                        <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                        
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2.5">
                                <span class="flex items-center gap-2">
                                    <span>Email</span>
                                    <span class="text-red-500" aria-label="requerido">*</span>
                                </span>
                            </label>
                            <div class="relative">
                                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-5 h-5 text-gray-400 dark:text-gray-500 pointer-events-none transition-colors duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"></path>
                                </svg>
                                <input 
                                    type="email" 
                                    name="email" 
                                    id="email" 
                                    class="w-full pl-11 pr-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary transition-colors duration-200" 
                                    placeholder="tu@email.com"
                                    value="<?= Helper::escape($_POST['email'] ?? '') ?>" 
                                    required 
                                    aria-required="true" 
                                    autocomplete="email"
                                >
                            </div>
                        </div>

                        <button
                            type="submit"
                            class="w-full bg-primary hover:bg-primary-dark text-white font-medium px-6 py-2.5 rounded-lg transition-colors duration-200 shadow-md hover:shadow-lg flex items-center justify-center gap-2"
                            aria-label="Reenviar email de verificación"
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
                                    d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"
                                ></path>
                            </svg>
                            <span>Reenviar Email</span>
                        </button>
                    </form>
                <?php else: ?>
                    <div class="space-y-3">
                        <a
                            href="login.php"
                            class="w-full bg-primary hover:bg-primary-dark text-white font-medium px-6 py-2.5 rounded-lg transition-colors duration-200 shadow-md hover:shadow-lg flex items-center justify-center gap-2"
                            aria-label="Ir al inicio de sesión"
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
                            <span>Ir al Login</span>
                        </a>
                        <a
                            href="index.php"
                            class="w-full bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-900 dark:text-gray-100 font-medium px-6 py-2.5 rounded-lg transition-colors duration-200 flex items-center justify-center gap-2"
                            aria-label="Volver al inicio"
                        >
                            <span>Volver al inicio</span>
                        </a>
                    </div>
                <?php endif; ?>

                <!-- Enlaces adicionales -->
                <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
                    <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                        ¿No tenés cuenta?
                        <a
                            href="register.php"
                            class="text-primary hover:text-primary-dark dark:hover:text-primary-light font-medium underline focus:outline-none focus:ring-2 focus:ring-primary rounded px-1 transition-colors"
                        >
                            Registrate
                        </a>
                    </p>
                    <p class="text-center text-sm text-gray-600 dark:text-gray-400 mt-2">
                        ¿Ya verificaste tu email?
                        <a
                            href="login.php"
                            class="text-primary hover:text-primary-dark dark:hover:text-primary-light font-medium underline focus:outline-none focus:ring-2 focus:ring-primary rounded px-1 transition-colors"
                        >
                            Iniciar sesión
                        </a>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/js/theme.js"></script>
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
        });

        // Función para copiar al portapapeles
        function copyToClipboard(elementId) {
            const element = document.getElementById(elementId);
            if (element) {
                element.select();
                element.setSelectionRange(0, 99999); // Para dispositivos móviles
                try {
                    document.execCommand('copy');
                    // Mostrar mensaje de confirmación
                    const button = event.target;
                    const originalText = button.textContent;
                    button.textContent = '¡Copiado!';
                    button.classList.add('bg-green-600', 'hover:bg-green-700');
                    setTimeout(function() {
                        button.textContent = originalText;
                        button.classList.remove('bg-green-600', 'hover:bg-green-700');
                    }, 2000);
                } catch (err) {
                    console.error('Error al copiar:', err);
                }
            }
        }
    </script>
</body>
</html>

