<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\JwtService;
use App\Exceptions\UnauthorizedException;
use App\Traits\RespondsWithJson;
use App\Utils\Database;

/**
 * Controlador para manejo de autenticación
 * 
 * Proporciona endpoints para autenticación de usuarios y generación
 * de tokens JWT. Utiliza el trait RespondsWithJson para respuestas JSON.
 * 
 * @package App\Controllers
 */
class AuthController
{
    use RespondsWithJson;

    /**
     * Instancia del servicio JWT
     * 
     * @var JwtService
     */
    private JwtService $jwtService;

    /**
     * Constructor del controlador
     * 
     * @param JwtService $jwtService Instancia del servicio JWT
     */
    public function __construct(JwtService $jwtService)
    {
        $this->jwtService = $jwtService;
    }

    /**
     * Endpoint para autenticación de usuarios
     * 
     * Valida las credenciales del usuario y genera un token JWT
     * si las credenciales son válidas.
     * 
     * @param string $email Email del usuario
     * @param string $password Contraseña del usuario
     * @return void Envía respuesta JSON y termina la ejecución
     * 
     * @throws UnauthorizedException Si las credenciales son inválidas
     */
    public function login(string $email, string $password): void
    {
        // Validar que los parámetros no estén vacíos
        if (empty(trim($email)) || empty(trim($password))) {
            $this->jsonError('Email y contraseña son requeridos', 400);
            return;
        }

        // Validar credenciales del usuario
        $user = $this->validateCredentials($email, $password);

        if ($user === null) {
            throw new UnauthorizedException('Credenciales inválidas');
        }

        // Generar token JWT con los datos del usuario
        $payload = [
            'user_id' => (int)$user['id'],
            'email' => $user['email'],
            'role' => $user['role'] ?? 'cliente',
        ];

        $token = $this->jwtService->generateToken($payload);

        // Enviar respuesta exitosa
        $this->jsonSuccess([
            'token' => $token,
            'user' => [
                'id' => (int)$user['id'],
                'email' => $user['email'],
                'role' => $user['role'] ?? 'cliente',
            ]
        ]);
    }

    /**
     * Valida las credenciales del usuario contra la base de datos
     * 
     * @param string $email Email del usuario
     * @param string $password Contraseña del usuario
     * @return array<string, mixed>|null Datos del usuario si las credenciales son válidas, null en caso contrario
     */
    private function validateCredentials(string $email, string $password): ?array
    {
        try {
            $db = Database::getInstance();
            
            // Buscar usuario por email
            $stmt = $db->prepare("
                SELECT 
                    id,
                    email,
                    password,
                    role,
                    email_verified_at,
                    is_active
                FROM bbp_users 
                WHERE email = ? 
                LIMIT 1
            ");
            
            if ($stmt === false) {
                error_log("Error preparando consulta de autenticación: " . $db->error);
                return null;
            }
            
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();
            
            // Verificar que el usuario existe
            if ($user === null) {
                return null;
            }
            
            // Verificar que el usuario está activo
            if (isset($user['is_active']) && (int)$user['is_active'] !== 1) {
                return null;
            }
            
            // Verificar la contraseña
            if (!password_verify($password, $user['password'])) {
                return null;
            }
            
            // Retornar datos del usuario (sin la contraseña)
            unset($user['password']);
            return $user;
            
        } catch (\Exception $e) {
            error_log("Error al validar credenciales: " . $e->getMessage());
            return null;
        }
    }
}

