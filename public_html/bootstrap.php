<?php

declare(strict_types=1);

/**
 * Bootstrap file - Carga el autoloader y configuración inicial
 * 
 * Este archivo debe ser incluido al inicio de todos los scripts PHP públicos
 */

// Cargar autoloader de Composer (prioridad)
$autoloadPath = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
} else {
    // Si no existe composer, crear autoloader simple PSR-4 para App\
    // prepend=true para que tenga prioridad sobre otros autoloaders
    spl_autoload_register(function ($class) {
        // Convertir namespace a ruta de archivo
        $prefix = 'App\\';
        
        // Verificar si la clase usa el namespace prefix
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return false;
        }
        
        // Obtener el nombre de clase relativo
        $relative_class = substr($class, $len);
        
        // Base directory: desde public/ hacia src/App/
        // __DIR__ = C:\xampp\htdocs\public
        // dirname(__DIR__) = C:\xampp\htdocs
        $base_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'App' . DIRECTORY_SEPARATOR;
        
        // Reemplazar namespace separators con directory separators
        $file = $base_dir . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class) . '.php';
        
        // Normalizar separadores (funciona en Windows y Linux)
        $file = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file);
        
        // Si el archivo existe, cargarlo
        if (file_exists($file)) {
            require $file;
            return true;
        }
        
        return false;
    }, true, false); // prepend=true, throw=false (no lanzar excepción)
    
    // Si no hay autoloader de Composer, también registrar autoloader para PHPMailer
    spl_autoload_register(function ($class) {
        $prefix = 'PHPMailer\\PHPMailer\\';
        
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return false;
        }
        
        $relative_class = substr($class, $len);
        // Intentar desde vendor/ primero
        $file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'phpmailer' . DIRECTORY_SEPARATOR . 'phpmailer' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class) . '.php';
        
        if (file_exists($file)) {
            require $file;
            return true;
        }
        
        // Fallback a system/PHPMailer/
        $file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class) . '.php';
        
        if (file_exists($file)) {
            require $file;
            return true;
        }
        
        return false;
    }, true, false);
}

// Cargar configuración (si existe) - IMPORTANTE: debe cargarse antes de usar Database
$configPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
$configPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $configPath);

if (file_exists($configPath)) {
    require_once $configPath;
} else {
    // Si no se encuentra, intentar ruta alternativa
    $altPath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
    $altPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $altPath);
    if (file_exists($altPath)) {
        require_once $altPath;
    } else {
        // Error fatal si no se encuentra config.php
        die("Error crítico: No se pudo encontrar config.php. Buscado en: " . $configPath . " y " . $altPath);
    }
}

// Iniciar sesión si no está iniciada
if (session_status() === PHP_SESSION_NONE) {
    // Configuración segura de sesiones
    ini_set('session.cookie_httponly', '1');
    
    // Solo usar cookie_secure en HTTPS (producción)
    $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || 
               (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) ||
               (defined('ENVIRONMENT') && ENVIRONMENT === 'production');
    ini_set('session.cookie_secure', $isHttps ? '1' : '0');
    
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Strict');
    
    session_start();
    
    // Verificar timeout de sesión (30 minutos)
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > 1800)) {
        session_unset();
        session_destroy();
        session_start();
    }
    
    $_SESSION['last_activity'] = time();
}
