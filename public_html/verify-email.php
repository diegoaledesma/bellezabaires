<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use App\Helpers\JwtAuthHelper;
use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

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
    // No está autenticado, continuar con la verificación
}

// Establecer headers de seguridad
Security::setSecurityHeaders();

$token = $_GET['token'] ?? '';
$message = '';
$isSuccess = false;

if ($token) {
    // Limpiar el token (eliminar espacios y caracteres especiales)
    $token = trim($token);
    
    try {
        $db = Database::getInstance();
        
        // Buscar el usuario por token
        $stmt = $db->prepare("SELECT id, email, email_verified_at, verification_status, email_verification_token FROM bbp_users WHERE email_verification_token = ?");
        
        if ($stmt === false) {
            $message = "Error en la base de datos. Por favor, intentá más tarde.";
        } else {
            $stmt->bind_param("s", $token);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();

            if ($user) {
                // Verificar que el token coincida exactamente (por si hay problemas de codificación)
                if ($user['email_verification_token'] !== $token) {
                    $message = "Token inválido. El token no coincide exactamente.";
                    error_log("Token mismatch - DB: " . substr($user['email_verification_token'], 0, 20) . " | Received: " . substr($token, 0, 20));
                } elseif ($user['email_verified_at'] !== null) {
                    // Ya estaba verificado, pero asegurémonos de que el status también esté correcto
                    if ($user['verification_status'] !== 'verified') {
                        // Actualizar el status si no está en 'verified'
                        $updateStatus = $db->prepare("UPDATE bbp_users SET verification_status = 'verified' WHERE id = ?");
                        if ($updateStatus) {
                            $updateStatus->bind_param("i", $user['id']);
                            $updateStatus->execute();
                            $updateStatus->close();
                        }
                    }
                    $message = "¡Tu email ya estaba verificado! Podés iniciar sesión.";
                    $isSuccess = true;
                } else {
                    // Actualizar tanto email_verified_at como verification_status
                    $update = $db->prepare("UPDATE bbp_users SET email_verified_at = NOW(), email_verification_token = NULL, verification_status = 'verified' WHERE id = ?");
                    
                    if ($update === false) {
                        $message = "Error al actualizar la verificación: " . $db->error;
                    } else {
                        $update->bind_param("i", $user['id']);
                        if ($update->execute()) {
                            // Verificar que se actualizó correctamente
                            $verify = $db->prepare("SELECT email_verified_at, verification_status FROM bbp_users WHERE id = ?");
                            $verify->bind_param("i", $user['id']);
                            $verify->execute();
                            $verifyResult = $verify->get_result();
                            $verified = $verifyResult->fetch_assoc();
                            $verify->close();
                            
                            if ($verified && $verified['email_verified_at'] !== null && $verified['verification_status'] === 'verified') {
                                $message = "¡Email verificado con éxito! Ya podés iniciar sesión.";
                                $isSuccess = true;
                            } else {
                                $message = "Error: La verificación no se completó correctamente. Contactá soporte.";
                                error_log("Verification failed for user ID: " . $user['id']);
                            }
                        } else {
                            $message = "Error al verificar el email: " . $update->error;
                        }
                        $update->close();
                    }
                }
            } else {
                // Token no encontrado - buscar tokens similares para debugging
                $debugStmt = $db->prepare("SELECT id, email, LEFT(email_verification_token, 20) as token_preview, LENGTH(email_verification_token) as token_length FROM bbp_users WHERE email_verification_token IS NOT NULL ORDER BY id DESC LIMIT 5");
                if ($debugStmt) {
                    $debugStmt->execute();
                    $debugResult = $debugStmt->get_result();
                    $tokens = [];
                    while ($row = $debugResult->fetch_assoc()) {
                        $tokens[] = $row;
                    }
                    $debugStmt->close();
                    
                    // Log para debugging
                    if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
                        error_log("Token buscado: " . substr($token, 0, 20) . "... (longitud: " . strlen($token) . ")");
                        error_log("Tokens en BD: " . json_encode($tokens));
                    }
                }
                
                $message = "Token inválido o expirado. Podés solicitar un nuevo enlace de verificación.";
            }
        }
    } catch (\Exception $e) {
        $message = "Error al procesar la verificación. Por favor, intentá más tarde.";
        error_log("Error in verify-email.php: " . $e->getMessage());
        error_log("Stack trace: " . $e->getTraceAsString());
    }
} else {
    $message = "Falta el token de verificación. Verificá que el enlace sea correcto.";
}
?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Verificación de email - Belleza Baires">
    <title>Verificación de Email - Belleza Baires</title>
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
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">Verificación de Email</h1>
                <p class="text-gray-600 dark:text-gray-400 text-sm sm:text-base">Confirmación de tu cuenta</p>
            </div>

            <!-- Contenido -->
            <div class="px-6 py-8 sm:px-8 sm:py-10 md:px-10 md:py-12">
                <!-- Mensaje -->
                <div
                    class="mb-6 p-4 rounded-lg <?= $isSuccess ? 'bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50' : 'bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50' ?>"
                    role="alert"
                    aria-live="polite"
                >
                    <div class="flex items-start gap-2 sm:gap-3">
                        <?php if ($isSuccess): ?>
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
                        <?php else: ?>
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
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Botón de acción -->
                <?php if ($isSuccess): ?>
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
                <?php else: ?>
                    <div class="space-y-3">
                        <a
                            href="resend-verification.php"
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
                            <span>Reenviar Email de Verificación</span>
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
            </div>
        </div>

        <!-- Footer con información adicional -->
        <div class="mt-6 sm:mt-8 text-center">
            <p class="text-gray-600 dark:text-gray-400 text-xs sm:text-sm">
                ¿Necesitás ayuda?
                <a
                    href="#"
                    class="underline hover:text-primary dark:hover:text-primary-light focus:outline-none focus:ring-2 focus:ring-primary rounded px-1 transition-colors"
                >
                    Contactá soporte
                </a>
            </p>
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
    </script>
</body>
</html>
