<?php

declare(strict_types=1);

namespace App\Utils;

/**
 * Funciones auxiliares
 * 
 * @package App\Utils
 */
class Helper
{
    /**
     * Redirige a una URL
     * 
     * @param string $url
     * @return void
     */
    public static function redirect(string $url): void
    {
        // Construir ruta al archivo de configuración
        // Desde src/App/Utils/ subir 3 niveles para llegar a la raíz
        $configPath = dirname(dirname(dirname(__DIR__))) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
        require_once $configPath;
        header("Location: " . SITE_URL . "/" . ltrim($url, '/'));
        exit;
    }

    /**
     * Redirige al dashboard según el rol del usuario
     * 
     * @return void
     */
    public static function redirectToDashboard(): void
    {
        // Construir ruta al archivo de configuración
        $configPath = dirname(dirname(dirname(__DIR__))) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
        require_once $configPath;
        
        $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
        $public_path_clean = $public_path ? rtrim($public_path, '/') . '/' : '/';
        
        // Intentar obtener rol desde JWT primero
        $role = null;
        try {
            $jwtHelperClass = 'App\Helpers\JwtAuthHelper';
            if (class_exists($jwtHelperClass)) {
                $role = $jwtHelperClass::getUserRole();
            }
        } catch (\Exception $e) {
            // Si falla JWT, intentar con sesión (compatibilidad)
            error_log("Error obteniendo rol desde JWT: " . $e->getMessage());
        }
        
        // Fallback a sesión si JWT no está disponible
        if ($role === null && isset($_SESSION['role'])) {
            $role = $_SESSION['role'];
        }
        
        // Si no hay rol, redirigir al login
        if ($role === null) {
            header("Location: " . SITE_URL . $public_path_clean . "login.php");
            exit;
        }
        
        // Redirigir según el rol
        switch ($role) {
            case 'admin':
                header("Location: " . SITE_URL . $public_path_clean . "admin/dashboard.php");
                break;
            case 'profesional':
                header("Location: " . SITE_URL . $public_path_clean . "profesional/dashboard.php");
                break;
            case 'cliente':
                header("Location: " . SITE_URL . $public_path_clean . "cliente/dashboard.php");
                break;
            default:
                header("Location: " . SITE_URL . $public_path_clean . "login.php");
                break;
        }
        exit;
    }

    /**
     * Escapa HTML para prevenir XSS
     * 
     * @param string $string
     * @return string
     */
    public static function escape(string $string): string
    {
        return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
    }
}

