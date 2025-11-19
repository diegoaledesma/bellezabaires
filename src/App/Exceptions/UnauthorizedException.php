<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Throwable;

/**
 * Excepción personalizada para errores de autenticación no autorizada
 * 
 * Esta excepción se lanza cuando un usuario intenta acceder a un recurso
 * sin tener las credenciales válidas o cuando el token JWT es inválido.
 * 
 * @package App\Exceptions
 */
class UnauthorizedException extends Exception
{
    /**
     * Código HTTP estándar para no autorizado
     */
    private const HTTP_CODE = 401;

    /**
     * Constructor de la excepción
     * 
     * @param string $message Mensaje de error descriptivo
     * @param int $code Código de error (por defecto 0)
     * @param Throwable|null $previous Excepción previa si existe
     */
    public function __construct(
        string $message = "No autorizado",
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Obtiene el código HTTP correspondiente a esta excepción
     * 
     * @return int Código HTTP 401
     */
    public function getHttpCode(): int
    {
        return self::HTTP_CODE;
    }

    /**
     * Envía la respuesta HTTP con el código 401 y el mensaje de error
     * 
     * @return void
     */
    public function sendHttpResponse(): void
    {
        http_response_code(self::HTTP_CODE);
        header('Content-Type: application/json; charset=utf-8');
        
        echo json_encode([
            'status' => 'error',
            'message' => $this->getMessage(),
            'code' => $this->getCode()
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        
        exit;
    }
}

