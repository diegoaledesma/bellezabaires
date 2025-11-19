<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Helpers\JwtAuthHelper;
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
$bookingTime = isset($_POST['booking_time']) ? trim($_POST['booking_time']) : '';

// Validaciones
if ($serviceId <= 0 || $professionalId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Datos inválidos']);
    exit;
}

if (empty($bookingTime)) {
    http_response_code(400);
    echo json_encode(['error' => 'Debes seleccionar una fecha y horario']);
    exit;
}

try {
    $db = Database::getInstance();
    
    // Verificar que el servicio existe y está activo
    $stmt = $db->prepare("
        SELECT id, professional_user_id, duration, price, title
        FROM bbp_services
        WHERE id = ? AND is_active = 1 AND professional_user_id = ?
    ");
    $stmt->bind_param("ii", $serviceId, $professionalId);
    $stmt->execute();
    $service = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$service) {
        http_response_code(404);
        echo json_encode(['error' => 'Servicio no encontrado o no disponible']);
        exit;
    }
    
    // Validar formato de fecha y hora
    $bookingDateTime = DateTime::createFromFormat('Y-m-d H:i:s', $bookingTime);
    if (!$bookingDateTime) {
        http_response_code(400);
        echo json_encode(['error' => 'Formato de fecha inválido']);
        exit;
    }
    
    // Verificar que la fecha no sea en el pasado
    if ($bookingDateTime < new DateTime()) {
        http_response_code(400);
        echo json_encode(['error' => 'No puedes reservar en el pasado']);
        exit;
    }
    
    // Verificar que no haya conflicto con reservas existentes
    $serviceDuration = (int)($service['duration'] ?? 60);
    $bookingEnd = clone $bookingDateTime;
    $bookingEnd->modify("+{$serviceDuration} minutes");
    
    $bookingTimeStr = $bookingDateTime->format('Y-m-d H:i:s');
    $bookingEndStr = $bookingEnd->format('Y-m-d H:i:s');
    
    // Verificar conflictos: cualquier reserva que se solape con el nuevo horario
    $checkSql = "
        SELECT b.id 
        FROM bbp_bookings b
        LEFT JOIN bbp_services s ON b.service_id = s.id
        WHERE b.professional_user_id = ? 
        AND b.status IN ('pending', 'confirmed')
        AND (
            (b.booking_time < ? AND DATE_ADD(b.booking_time, INTERVAL COALESCE(s.duration, ?) MINUTE) > ?)
            OR
            (b.booking_time >= ? AND b.booking_time < ?)
        )
    ";
    
    $checkStmt = $db->prepare($checkSql);
    if (!$checkStmt) {
        throw new \RuntimeException('Error al preparar consulta de verificación: ' . $db->error);
    }
    
    $checkStmt->bind_param("ississ", 
        $professionalId,
        $bookingEndStr, $serviceDuration, $bookingTimeStr,
        $bookingTimeStr, $bookingEndStr
    );
    $checkStmt->execute();
    $conflict = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();
    
    if ($conflict) {
        http_response_code(409);
        echo json_encode(['error' => 'Este horario ya está reservado']);
        exit;
    }
    
    // Crear la reserva directamente (modo testing)
    $insertSql = "
        INSERT INTO bbp_bookings 
        (client_user_id, professional_user_id, service_id, booking_time, status, notes)
        VALUES (?, ?, ?, ?, 'confirmed', ?)
    ";
    
    $notes = 'Reserva creada en modo testing - Sin pago';
    
    $insertStmt = $db->prepare($insertSql);
    if (!$insertStmt) {
        throw new \RuntimeException('Error al preparar consulta de inserción: ' . $db->error);
    }
    
    // Logging para debugging
    error_log("Intentando crear reserva - clientUserId: $clientUserId, professionalId: $professionalId, serviceId: $serviceId, bookingTime: $bookingTimeStr");
    
    $insertStmt->bind_param("iiiss", $clientUserId, $professionalId, $serviceId, $bookingTimeStr, $notes);
    
    if ($insertStmt->execute()) {
        $bookingId = $insertStmt->insert_id;
        $affectedRows = $insertStmt->affected_rows;
        $insertStmt->close();
        
        error_log("Reserva creada exitosamente - bookingId: $bookingId, affectedRows: $affectedRows");
        
        // Verificar que realmente se insertó
        if ($bookingId > 0) {
            // Redirigir a una página de confirmación
            echo json_encode([
                'success' => true,
                'message' => 'Reserva creada exitosamente (modo testing)',
                'booking_id' => $bookingId,
                'redirect_url' => '../cliente/mis-turnos.php?success=reserva_creada'
            ]);
        } else {
            error_log("ERROR: bookingId es 0 después de execute()");
            throw new \RuntimeException('La reserva no se creó correctamente (ID no generado)');
        }
    } else {
        $errorMsg = $insertStmt->error;
        $errno = $insertStmt->errno;
        $insertStmt->close();
        error_log("Error al ejecutar INSERT en create-booking-test.php - Error: $errorMsg, Errno: $errno");
        throw new \RuntimeException('Error al crear la reserva: ' . $errorMsg . ' (Código: ' . $errno . ')');
    }
    
} catch (\Exception $e) {
    error_log("Error en create-booking-test.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error al procesar la reserva: ' . $e->getMessage()]);
}

