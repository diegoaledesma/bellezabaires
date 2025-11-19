<?php

/**
 * Configuración de la aplicación
 * 
 * @package App\Config
 */

// ============================================
// CONFIGURACIÓN DE ENTORNO
// ============================================
// Cambiar a 'production' para producción
// Cambiar a 'development' para desarrollo
define('ENVIRONMENT', 'development'); // 'development' o 'production'

// ============================================
// URLs SEGÚN ENTORNO
// ============================================
if (ENVIRONMENT === 'development') {
    // Desarrollo - Document root apunta directamente a public_html/
    define('SITE_URL', 'http://bellezabaires.local');
    define('BASE_PATH', ''); // No necesario si document root es public_html/
    define('PUBLIC_PATH', ''); // Vacío porque document root ES public_html/
} else {
    // Producción - Document root apunta directamente a public_html/
    define('SITE_URL', 'https://bellezabaires.com.ar');
    define('BASE_PATH', ''); // No necesario si document root es public_html/
    define('PUBLIC_PATH', ''); // Vacío porque document root ES public_html/
}

// ============================================
// CONFIGURACIÓN DE ERRORES
// ============================================
if (ENVIRONMENT === 'development') {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(E_ALL);
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/../logs/php-errors.log');
}

// Constante para compatibilidad con código existente
define('PRODUCTION', ENVIRONMENT === 'production');

// ============================================
// CONFIGURACIÓN DE BASE DE DATOS
// ============================================
define('DB_HOST', 'localhost');
define('DB_USER', 'u118629991_profesionales');
define('DB_PASS', 'piZNai$Je3');
define('DB_NAME', 'u118629991_profesionales');

// ============================================
// CONFIGURACIÓN DE ARCHIVOS
// ============================================
define('UPLOADS_PATH', __DIR__ . '/../public_html/assets/uploads/');
define('UPLOADS_URL', '/assets/uploads/'); // Ruta absoluta desde document root (public_html/)

// ============================================
// CONFIGURACIÓN DE EMAIL
// ============================================
define('EMAIL_FROM', 'info@bellezabaires.com.ar');
define('EMAIL_NAME', 'Belleza Baires');

// Configuración SMTP según entorno
if (ENVIRONMENT === 'development') {
    // Desarrollo - Usar mail() nativo de PHP o configurar SMTP local
    // Opción 1: Usar mail() nativo (más simple para desarrollo)
    define('SMTP_USE_NATIVE_MAIL', true);
    
    // Opción 2: Si prefieres usar SMTP, configura estos valores:
    // define('SMTP_USE_NATIVE_MAIL', false);
    // define('SMTP_HOST', 'smtp.gmail.com'); // Ejemplo con Gmail
    // define('SMTP_USER', 'tu-email@gmail.com');
    // define('SMTP_PASS', 'tu-contraseña');
    // define('SMTP_PORT', 587);
    // define('SMTP_SECURE', 'tls');
} else {
    // Producción - Usar SMTP del servidor
    define('SMTP_USE_NATIVE_MAIL', false);
    define('SMTP_HOST', 'mail.bellezabaires.com.ar');
    define('SMTP_USER', EMAIL_FROM);
    define('SMTP_PASS', 'Belleza2024!');
    define('SMTP_PORT', 587);
    define('SMTP_SECURE', 'tls');
}

// ============================================
// CONFIGURACIÓN DE ZONA HORARIA
// ============================================
date_default_timezone_set('America/Argentina/Buenos_Aires');

// ============================================
// CONFIGURACIÓN JWT
// ============================================
// Clave secreta para firmar tokens JWT
// IMPORTANTE: Cambiar esta clave en producción por una clave segura y única
// Se recomienda generar una clave aleatoria de al menos 32 caracteres
define('JWT_SECRET_KEY', '5830bb0ea5bfcdefeee0b3bc5fbcb517e1aca73dfaebdbb6104187951bab7da3');

// Tiempo de expiración del token en segundos (por defecto: 3600 = 1 hora)
define('JWT_EXPIRATION', 3600);

// Issuer (emisor) del token
define('JWT_ISSUER', 'bellezabaires');

// ============================================
// CONFIGURACIÓN MERCADOPAGO
// ============================================
// Credenciales de MercadoPago
// IMPORTANTE: En producción, usar variables de entorno o un archivo seguro
// Para desarrollo, puedes usar las credenciales de prueba
// Para producción, usar las credenciales de producción

// Opción 1: Usar variables de entorno (RECOMENDADO para producción)
// Configurar en el servidor: export MP_ACCESS_TOKEN="tu-token"
// O en .htaccess: SetEnv MP_ACCESS_TOKEN "tu-token"

// Opción 2: Definir directamente aquí (solo para desarrollo)
if (ENVIRONMENT === 'development') {
    // Credenciales de prueba - Reemplazar con tus credenciales de prueba
    define('MP_ACCESS_TOKEN', getenv('MP_ACCESS_TOKEN') ?: '');
    define('MP_PUBLIC_KEY', getenv('MP_PUBLIC_KEY') ?: '');
} else {
    // Producción - Usar variables de entorno
    define('MP_ACCESS_TOKEN', getenv('MP_ACCESS_TOKEN') ?: '');
    define('MP_PUBLIC_KEY', getenv('MP_PUBLIC_KEY') ?: '');
}

// URL del webhook (se construye automáticamente según el entorno)
define('MP_WEBHOOK_URL', SITE_URL . (PUBLIC_PATH ? '/' . trim(PUBLIC_PATH, '/') : '') . '/api/payment-webhook.php');