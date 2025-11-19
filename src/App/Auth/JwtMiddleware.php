<?php

declare(strict_types=1);

namespace App\Auth;

use App\Exceptions\UnauthorizedException;
use App\Helpers\BearerTokenHelper;
use stdClass;

/**
 * Middleware para validar tokens JWT en peticiones HTTP
 * 
 * Este middleware intercepta las peticiones HTTP y valida la presencia
 * y validez del token JWT en el header Authorization.
 * 
 * @package App\Auth
 */
class JwtMiddleware
{
    /**
     * Instancia del servicio JWT
     * 
     * @var JwtService
     */
    private JwtService $jwtService;

    /**
     * Constructor del middleware
     * 
     * @param JwtService $jwtService Instancia del servicio JWT
     */
    public function __construct(JwtService $jwtService)
    {
        $this->jwtService = $jwtService;
    }

    /**
     * Procesa la petición y valida el token JWT
     * 
     * Extrae el token del header Authorization y lo valida.
     * Si el token es válido, retorna los datos decodificados.
     * Si el token es inválido o no existe, lanza una UnauthorizedException.
     * 
     * @return stdClass Datos del token decodificado
     * 
     * @throws UnauthorizedException Si el token no existe, es inválido o está expirado
     */
    public function handle(): stdClass
    {
        $token = BearerTokenHelper::getTokenFromHeader();

        if ($token === null) {
            throw new UnauthorizedException('Token de autenticación no proporcionado');
        }

        return $this->jwtService->validateToken($token);
    }

    /**
     * Método estático para facilitar el uso del middleware
     * 
     * Crea una instancia del middleware y ejecuta el método handle().
     * Útil para usar directamente en controladores o rutas.
     * 
     * @param JwtService $jwtService Instancia del servicio JWT
     * @return stdClass Datos del token decodificado
     * 
     * @throws UnauthorizedException Si el token no existe, es inválido o está expirado
     */
    public static function validate(JwtService $jwtService): stdClass
    {
        $middleware = new self($jwtService);
        return $middleware->handle();
    }
}

