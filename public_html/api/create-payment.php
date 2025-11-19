<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Controllers\PaymentController;
use App\Helpers\JwtAuthHelper;
use App\Services\MercadoPagoService;
use App\Utils\Database;
use App\Utils\Security;

// Establecer headers de seguridad
Security::setSecurityHeaders();
header('Content-Type: application/json');

// Verificar que sea POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

// Verificar autenticación y rol de cliente
try {
    $user = JwtAuthHelper::requireRole('cliente', false);
    $clientUserId = $user->user_id ?? null;
    
    if (!$clientUserId) {
        http_response_code(401);
        echo json_encode(['error' => 'No autenticado']);
        exit;
    }
} catch (\Exception $e) {
    http_response_code(401);
    echo json_encode(['error' => 'No autenticado o sin permisos']);
    exit;
}

// Obtener datos del formulario
$serviceId = isset($_POST['service_id']) ? (int)$_POST['service_id'] : 0;
$professionalId = isset($_POST['professional_id']) ? (int)$_POST['professional_id'] : 0;
$amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;

try {
    // Crear instancias siguiendo PSR-4
    $mercadoPagoService = MercadoPagoService::createFromConfig();
    $db = Database::getInstance();
    $paymentController = new PaymentController($mercadoPagoService, $db);
    
    // Crear pago usando el controlador
    $result = $paymentController->createPayment(
        $clientUserId,
        $serviceId,
        $professionalId,
        $amount
    );
    
    echo json_encode($result);
    
} catch (\InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'MP_ACCESS_TOKEN') !== false) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Configuración de Mercado Pago no disponible',
            'message' => 'Por favor, contacta al administrador del sitio'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    error_log("Error en create-payment.php: " . $e->getMessage());
} catch (\Exception $e) {
    error_log("Error en create-payment.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error interno del servidor']);
}

