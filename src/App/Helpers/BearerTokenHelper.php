<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Helper para extraer tokens Bearer de headers HTTP
 * 
 * Proporciona métodos estáticos para leer y validar tokens
 * del header Authorization siguiendo el formato Bearer.
 * 
 * @package App\Helpers
 */
class BearerTokenHelper
{
    /**
     * Extrae el token Bearer del header Authorization
     * 
     * Busca el token en el header Authorization con el formato:
     * Authorization: Bearer <token>
     * 
     * @return string|null Token extraído o null si no se encuentra
     */
    public static function getTokenFromHeader(): ?string
    {
        // Obtener todos los headers
        $headers = self::getAllHeaders();
        
        // Buscar el header Authorization
        $authHeader = null;
        
        // Intentar obtener desde $_SERVER directamente
        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
        } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            // Algunos servidores usan REDIRECT_HTTP_AUTHORIZATION
            $authHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        } elseif (function_exists('apache_request_headers')) {
            // Usar apache_request_headers() si está disponible
            $apacheHeaders = apache_request_headers();
            if (isset($apacheHeaders['Authorization'])) {
                $authHeader = $apacheHeaders['Authorization'];
            } elseif (isset($apacheHeaders['authorization'])) {
                // Algunos servidores devuelven las claves en minúsculas
                $authHeader = $apacheHeaders['authorization'];
            }
        }
        
        // Si no se encontró el header, retornar null
        if ($authHeader === null) {
            return null;
        }
        
        // Verificar que el header tenga el formato Bearer
        if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            $token = trim($matches[1]);
            return !empty($token) ? $token : null;
        }
        
        return null;
    }

    /**
     * Obtiene todos los headers HTTP disponibles
     * 
     * Intenta obtener los headers usando diferentes métodos
     * según la configuración del servidor.
     * 
     * @return array<string, string> Array asociativo con los headers
     */
    private static function getAllHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            return $headers !== false ? $headers : [];
        }
        
        $headers = [];
        
        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $header = str_replace(' ', '-', ucwords(str_replace('_', ' ', strtolower(substr($key, 5)))));
                $headers[$header] = $value;
            }
        }
        
        return $headers;
    }
}

