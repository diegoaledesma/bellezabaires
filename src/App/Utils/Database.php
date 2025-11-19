<?php

declare(strict_types=1);

namespace App\Utils;

use mysqli;

/**
 * Clase para manejo de conexión a base de datos
 * 
 * @package App\Utils
 */
class Database
{
    private static ?mysqli $instance = null;

    /**
     * Obtiene la instancia única de la conexión
     * 
     * @return mysqli
     */
    public static function getInstance(): mysqli
    {
        if (self::$instance === null) {
            // bootstrap.php debería haber cargado config.php, pero verificamos por si acaso
            if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
                // Si las constantes no están definidas, intentar cargar config.php
                // __DIR__ = C:\xampp\htdocs\src\App\Utils
                // Necesitamos: C:\xampp\htdocs\config\config.php
                
                $rootDir = dirname(dirname(dirname(__DIR__)));
                $configPath = $rootDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
                $configPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $configPath);
                
                if (file_exists($configPath)) {
                    require_once $configPath;
                } else {
                    die("Error: No se pudo encontrar config.php. Buscado en: " . $configPath);
                }
                
                // Verificar nuevamente
                if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_PASS') || !defined('DB_NAME')) {
                    die("Error: Las constantes de base de datos no están definidas en config.php");
                }
            }
            
            self::$instance = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            
            if (self::$instance->connect_error) {
                die("Error de conexión: " . self::$instance->connect_error);
            }
            
            self::$instance->set_charset("utf8mb4");
        }
        
        return self::$instance;
    }

    /**
     * Previene la clonación de la instancia
     */
    private function __clone()
    {
    }

    /**
     * Previene la deserialización de la instancia
     */
    public function __wakeup()
    {
        throw new \Exception("Cannot unserialize singleton");
    }
}
