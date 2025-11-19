<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Factory para crear instancias de JwtService con configuración predefinida
 * 
 * Facilita la creación de instancias de JwtService usando las constantes
 * de configuración definidas en config.php.
 * 
 * @package App\Auth
 */
class JwtServiceFactory
{
    /**
     * Crea una instancia de JwtService con la configuración del proyecto
     * 
     * Utiliza las constantes JWT_SECRET_KEY, JWT_EXPIRATION y JWT_ISSUER
     * definidas en config/config.php.
     * 
     * @return JwtService Instancia configurada del servicio JWT
     * 
     * @throws \RuntimeException Si las constantes JWT no están definidas
     */
    public static function create(): JwtService
    {
        if (!defined('JWT_SECRET_KEY')) {
            throw new \RuntimeException(
                'JWT_SECRET_KEY no está definida en config/config.php'
            );
        }

        if (!defined('JWT_EXPIRATION')) {
            throw new \RuntimeException(
                'JWT_EXPIRATION no está definida en config/config.php'
            );
        }

        if (!defined('JWT_ISSUER')) {
            throw new \RuntimeException(
                'JWT_ISSUER no está definida en config/config.php'
            );
        }

        return new JwtService(
            JWT_SECRET_KEY,
            JWT_EXPIRATION,
            JWT_ISSUER
        );
    }

    /**
     * Crea una instancia de JwtService con configuración personalizada
     * 
     * @param string $secretKey Clave secreta para firmar tokens
     * @param int $expiration Tiempo de expiración en segundos
     * @param string $issuer Issuer del token
     * @return JwtService Instancia configurada del servicio JWT
     */
    public static function createCustom(
        string $secretKey,
        int $expiration = 3600,
        string $issuer = 'bellezabaires'
    ): JwtService {
        return new JwtService($secretKey, $expiration, $issuer);
    }
}

