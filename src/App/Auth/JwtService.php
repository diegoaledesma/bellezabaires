<?php

declare(strict_types=1);

namespace App\Auth;

use App\Exceptions\UnauthorizedException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use stdClass;

/**
 * Servicio para manejo de tokens JWT
 * 
 * Proporciona métodos para generar y validar tokens JWT siguiendo
 * el estándar RFC 7519. Utiliza el algoritmo HS256 para la firma.
 * 
 * @package App\Auth
 */
class JwtService
{
    /**
     * Clave secreta para firmar los tokens
     * 
     * @var string
     */
    private string $secretKey;

    /**
     * Tiempo de expiración del token en segundos
     * 
     * @var int
     */
    private int $expiration;

    /**
     * Issuer (emisor) del token
     * 
     * @var string
     */
    private string $issuer;

    /**
     * Constructor del servicio JWT
     * 
     * @param string $secretKey Clave secreta para firmar los tokens
     * @param int $expiration Tiempo de expiración en segundos (por defecto 3600 = 1 hora)
     * @param string $issuer Issuer del token (por defecto 'bellezabaires')
     * 
     * @throws \InvalidArgumentException Si la clave secreta está vacía
     */
    public function __construct(
        string $secretKey,
        int $expiration = 3600,
        string $issuer = 'bellezabaires'
    ) {
        if (empty(trim($secretKey))) {
            throw new \InvalidArgumentException('La clave secreta no puede estar vacía');
        }

        if ($expiration <= 0) {
            throw new \InvalidArgumentException('El tiempo de expiración debe ser mayor a 0');
        }

        $this->secretKey = $secretKey;
        $this->expiration = $expiration;
        $this->issuer = $issuer;
    }

    /**
     * Genera un token JWT con el payload proporcionado
     * 
     * El token incluye automáticamente los claims estándar:
     * - iat (issued at): Timestamp de emisión
     * - exp (expiration): Timestamp de expiración
     * - iss (issuer): Emisor del token
     * 
     * @param array<string, mixed> $payload Datos adicionales a incluir en el token
     * @return string Token JWT codificado
     */
    public function generateToken(array $payload): string
    {
        $now = time();
        
        $tokenPayload = array_merge($payload, [
            'iat' => $now,
            'exp' => $now + $this->expiration,
            'iss' => $this->issuer,
        ]);

        return JWT::encode($tokenPayload, $this->secretKey, 'HS256');
    }

    /**
     * Valida y decodifica un token JWT
     * 
     * Verifica:
     * - La firma del token
     * - La expiración del token
     * - El formato del token
     * 
     * @param string $jwt Token JWT a validar
     * @return stdClass Objeto con los datos del token decodificado
     * 
     * @throws UnauthorizedException Si el token es inválido, expirado o tiene formato incorrecto
     */
    public function validateToken(string $jwt): stdClass
    {
        try {
            $decoded = JWT::decode($jwt, new Key($this->secretKey, 'HS256'));
            
            // Verificar que el issuer coincida
            if (isset($decoded->iss) && $decoded->iss !== $this->issuer) {
                throw new UnauthorizedException('Token emitido por un emisor no válido');
            }

            return $decoded;
        } catch (\Firebase\JWT\ExpiredException $e) {
            throw new UnauthorizedException('Token expirado', 401);
        } catch (\Firebase\JWT\SignatureInvalidException $e) {
            throw new UnauthorizedException('Firma del token inválida', 401);
        } catch (\Firebase\JWT\BeforeValidException $e) {
            throw new UnauthorizedException('Token aún no válido', 401);
        } catch (\UnexpectedValueException $e) {
            throw new UnauthorizedException('Token con formato inválido: ' . $e->getMessage(), 401);
        } catch (\Exception $e) {
            throw new UnauthorizedException('Error al validar el token: ' . $e->getMessage(), 401);
        }
    }

    /**
     * Obtiene la clave secreta (solo para uso interno)
     * 
     * @return string Clave secreta
     */
    public function getSecretKey(): string
    {
        return $this->secretKey;
    }

    /**
     * Obtiene el tiempo de expiración configurado
     * 
     * @return int Tiempo de expiración en segundos
     */
    public function getExpiration(): int
    {
        return $this->expiration;
    }

    /**
     * Obtiene el issuer configurado
     * 
     * @return string Issuer del token
     */
    public function getIssuer(): string
    {
        return $this->issuer;
    }
}

