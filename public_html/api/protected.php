<?php

/**
 * Endpoint protegido con JWT - Ejemplo
 * 
 * Este archivo muestra cómo proteger un endpoint usando JWT.
 * Solo los usuarios con un token válido pueden acceder.
 * 
 * @package App\Api
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;

// Configurar headers
header('Content-Type: application/json; charset=utf-8');

try {
    // Crear instancia del servicio JWT usando el Factory
    $jwtService = JwtServiceFactory::create();

    // Validar token usando el middleware
    $decoded = JwtMiddleware::validate($jwtService);

    // Si llegamos aquí, el token es válido
    // Acceder a los datos del usuario autenticado
    $userId = $decoded->user_id ?? null;
    $email = $decoded->email ?? null;
    $role = $decoded->role ?? null;

    // Respuesta exitosa con datos del usuario
    http_response_code(200);
    echo json_encode([
        'status' => 'success',
        'message' => 'Acceso autorizado',
        'user' => [
            'id' => $userId,
            'email' => $email,
            'role' => $role,
        ],
        'data' => [
            'timestamp' => time(),
            'message' => 'Este es un endpoint protegido. Solo usuarios autenticados pueden acceder.'
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (UnauthorizedException $e) {
    $e->sendHttpResponse();
} catch (\Exception $e) {
    error_log("Error en endpoint protegido: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Error interno del servidor'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

