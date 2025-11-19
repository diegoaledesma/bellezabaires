<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Auth\JwtServiceFactory;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;
use stdClass;

/**
 * Helper para manejo de autenticación JWT en aplicaciones web
 * 
 * Proporciona métodos para guardar, recuperar y validar tokens JWT
 * usando cookies httpOnly para mayor seguridad.
 * 
 * @package App\Helpers
 */
class JwtAuthHelper
{
    /**
     * Nombre de la cookie donde se almacena el token
     */
    private const COOKIE_NAME = 'jwt_token';

    /**
     * Duración de la cookie en segundos (por defecto 30 días)
     */
    private const COOKIE_LIFETIME = 2592000; // 30 días

    /**
     * Guarda el token JWT en una cookie httpOnly
     * 
     * @param string $token Token JWT a guardar
     * @param bool $remember Si es true, extiende la duración de la cookie
     * @return void
     */
    public static function setToken(string $token, bool $remember = false): void
    {
        $lifetime = $remember ? self::COOKIE_LIFETIME : JWT_EXPIRATION;
        
        setcookie(
            self::COOKIE_NAME,
            $token,
            [
                'expires' => time() + $lifetime,
                'path' => '/',
                'domain' => '',
                'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
                'httponly' => true,
                'samesite' => 'Lax'
            ]
        );
        
        // También establecer en $_COOKIE para acceso inmediato
        $_COOKIE[self::COOKIE_NAME] = $token;
    }

    /**
     * Obtiene el token JWT de la cookie o del header Authorization
     * 
     * @return string|null Token JWT o null si no existe
     */
    public static function getToken(): ?string
    {
        // Intentar obtener de cookie primero
        if (isset($_COOKIE[self::COOKIE_NAME])) {
            return $_COOKIE[self::COOKIE_NAME];
        }
        
        // Si no está en cookie, intentar del header Authorization (para APIs)
        return BearerTokenHelper::getTokenFromHeader();
    }

    /**
     * Elimina el token JWT de la cookie
     * 
     * @return void
     */
    public static function removeToken(): void
    {
        setcookie(
            self::COOKIE_NAME,
            '',
            [
                'expires' => time() - 3600,
                'path' => '/',
                'domain' => '',
                'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
                'httponly' => true,
                'samesite' => 'Lax'
            ]
        );
        
        unset($_COOKIE[self::COOKIE_NAME]);
    }

    /**
     * Valida el token JWT y retorna los datos del usuario
     * 
     * @return stdClass Datos del usuario decodificados del token
     * 
     * @throws UnauthorizedException Si el token no existe o es inválido
     */
    public static function validateAndGetUser(): stdClass
    {
        $token = self::getToken();
        
        if ($token === null) {
            throw new UnauthorizedException('No autenticado. Por favor, inicia sesión.');
        }
        
        try {
            // Validar el token directamente con JwtService
            // No usar JwtMiddleware porque solo lee del header, no de cookies
            $jwtService = JwtServiceFactory::create();
            $decoded = $jwtService->validateToken($token);
            
            return $decoded;
        } catch (UnauthorizedException $e) {
            // Si el token es inválido, eliminarlo
            self::removeToken();
            throw $e;
        } catch (\Exception $e) {
            // Cualquier otro error también eliminar el token
            self::removeToken();
            throw new UnauthorizedException('Error al validar token: ' . $e->getMessage());
        }
    }

    /**
     * Verifica si el usuario está autenticado
     * 
     * @return bool True si tiene un token válido, false en caso contrario
     */
    public static function isAuthenticated(): bool
    {
        try {
            self::validateAndGetUser();
            return true;
        } catch (UnauthorizedException $e) {
            return false;
        }
    }

    /**
     * Obtiene el ID del usuario autenticado
     * 
     * @return int|null ID del usuario o null si no está autenticado
     */
    public static function getUserId(): ?int
    {
        try {
            $user = self::validateAndGetUser();
            return $user->user_id ?? null;
        } catch (UnauthorizedException $e) {
            return null;
        }
    }

    /**
     * Obtiene el rol del usuario autenticado
     * 
     * @return string|null Rol del usuario o null si no está autenticado
     */
    public static function getUserRole(): ?string
    {
        try {
            $user = self::validateAndGetUser();
            return $user->role ?? null;
        } catch (UnauthorizedException $e) {
            return null;
        }
    }

    /**
     * Requiere que el usuario esté autenticado
     * 
     * Si no está autenticado, redirige al login o lanza excepción según el contexto.
     * 
     * @param bool $redirect Si es true, redirige al login en lugar de lanzar excepción
     * @return stdClass Datos del usuario autenticado
     * 
     * @throws UnauthorizedException Si no está autenticado y $redirect es false
     */
    public static function requireAuth(bool $redirect = true): stdClass
    {
        try {
            return self::validateAndGetUser();
        } catch (UnauthorizedException $e) {
            if ($redirect) {
                // Redirigir al login
                $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                $login_path = (defined('SITE_URL') ? SITE_URL : 'http://bellezabaires.local') 
                    . ($public_path ? rtrim($public_path, '/') . '/' : '/') 
                    . 'login.php';
                header("Location: " . $login_path);
                exit;
            }
            throw $e;
        }
    }

    /**
     * Requiere que el usuario tenga un rol específico
     * 
     * @param string|array $roles Rol o array de roles permitidos
     * @param bool $redirect Si es true, redirige al login en lugar de lanzar excepción
     * @return stdClass Datos del usuario autenticado
     * 
     * @throws UnauthorizedException Si no tiene el rol requerido
     */
    public static function requireRole(string|array $roles, bool $redirect = true): stdClass
    {
        $user = self::requireAuth($redirect);
        
        $allowedRoles = is_array($roles) ? $roles : [$roles];
        
        if (!in_array($user->role ?? '', $allowedRoles, true)) {
            if ($redirect) {
                // Redirigir al dashboard según el rol del usuario
                $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                $dashboard_path = '';
                
                if ($user->role === 'cliente') {
                    $dashboard_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'cliente/dashboard.php';
                } elseif ($user->role === 'profesional') {
                    $dashboard_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'profesional/dashboard.php';
                } else {
                    $dashboard_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'index.php';
                }
                
                header("Location: " . (defined('SITE_URL') ? SITE_URL : 'http://bellezabaires.local') . '/' . $dashboard_path);
                exit;
            }
            throw new UnauthorizedException('No tienes permisos para acceder a este recurso');
        }
        
        return $user;
    }
}

