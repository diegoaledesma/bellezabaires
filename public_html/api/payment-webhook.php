<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Controllers\PaymentController;
use App\Services\MercadoPagoService;
use App\Utils\Database;

/**
 * Webhook endpoint para recibir notificaciones de MercadoPago
 * 
 * Este endpoint recibe notificaciones cuando cambia el estado de un pago.
 * Sigue el estándar PSR-4 usando PaymentController.
 */

header('Content-Type: application/json');

// Solo aceptar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido']);
    exit;
}

try {
    // Crear instancias siguiendo PSR-4
    $mercadoPagoService = MercadoPagoService::createFromConfig();
    $db = Database::getInstance();
    $paymentController = new PaymentController($mercadoPagoService, $db);
    
    // Obtener el tipo de notificación de MercadoPago
    $type = $_GET['type'] ?? '';
    $dataId = $_GET['data_id'] ?? '';
    
    // Procesar webhook usando el controlador
    $result = $paymentController->processWebhook($type, $dataId);
    echo json_encode($result);
    
} catch (\RuntimeException $e) {
    if (strpos($e->getMessage(), 'MP_ACCESS_TOKEN') !== false) {
        error_log("MP_ACCESS_TOKEN no configurado en webhook");
        http_response_code(500);
        echo json_encode(['error' => 'Configuración no disponible']);
    } else {
        error_log("Error en payment-webhook.php: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
} catch (\Exception $e) {
    error_log("Error en payment-webhook.php: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    http_response_code(500);
    echo json_encode(['error' => 'Error interno del servidor']);
}
