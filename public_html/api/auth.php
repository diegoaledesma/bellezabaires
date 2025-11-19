<?php

/**
 * Endpoint de autenticación JWT
 * 
 * Este archivo proporciona un endpoint REST para autenticación
 * usando tokens JWT. Ejemplo de uso de las clases Auth.
 * 
 * Endpoints:
 * - POST /api/auth.php?action=login - Autenticar usuario y obtener token
 * 
 * @package App\Api
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Controllers\AuthController;
use App\Exceptions\UnauthorizedException;

// Configurar headers para CORS (si es necesario)
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Manejar preflight OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Solo permitir método POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Método no permitido. Use POST.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // Crear instancia del servicio JWT usando el Factory
    $jwtService = JwtServiceFactory::create();

    // Crear controlador de autenticación
    $authController = new AuthController($jwtService);

    // Obtener acción desde query string o body
    $action = $_GET['action'] ?? $_POST['action'] ?? 'login';

    // Procesar según la acción
    switch ($action) {
        case 'login':
            // Obtener datos del body (JSON) o POST
            $input = json_decode(file_get_contents('php://input'), true);
            
            $email = $input['email'] ?? $_POST['email'] ?? '';
            $password = $input['password'] ?? $_POST['password'] ?? '';

            // Validar que se proporcionaron los datos requeridos
            if (empty($email) || empty($password)) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Email y contraseña son requeridos'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Procesar login
            $authController->login($email, $password);
            // El método login() envía la respuesta JSON automáticamente
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Acción no válida'
            ], JSON_UNESCAPED_UNICODE);
            exit;
    }

} catch (UnauthorizedException $e) {
    $e->sendHttpResponse();
} catch (\Exception $e) {
    error_log("Error en endpoint de autenticación: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Error interno del servidor'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

