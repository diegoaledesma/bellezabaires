<?php
// FILE: /profesionales/system/functions.php
if (!defined('SYSTEM_LOADED')) {
    define('SYSTEM_LOADED', true);

    function redirect($url) {
        $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
        $base_url = defined('SITE_URL') ? SITE_URL : '';
        // Si la URL ya es absoluta, usarla directamente
        if (strpos($url, 'http') === 0) {
            header("Location: " . $url);
        } else {
            // Construir ruta completa - document root es public_html/
            $clean_url = ltrim($url, '/');
            $public_path_clean = $public_path ? rtrim($public_path, '/') . '/' : '/';
            header("Location: " . $base_url . $public_path_clean . $clean_url);
        }
        exit;
    }

    function redirect_to_dashboard() {
        $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
        $base_url = defined('SITE_URL') ? SITE_URL : '';
        $role = $_SESSION['role'] ?? null;
        $public_path_clean = $public_path ? rtrim($public_path, '/') . '/' : '/';
        
        switch ($role) {
            case 'admin':
                header("Location: " . $base_url . $public_path_clean . "admin/dashboard.php");
                break;
            case 'profesional':
                header("Location: " . $base_url . $public_path_clean . "profesional/dashboard.php");
                break;
            case 'cliente':
                header("Location: " . $base_url . $public_path_clean . "cliente/dashboard.php");
                break;
            default:
                header("Location: " . $base_url . $public_path_clean . "login.php");
                break;
        }
        exit;
    }
}
?>