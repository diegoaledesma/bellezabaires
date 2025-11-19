<?php
/**
 * Script para configurar el sistema de pagos de MercadoPago
 * 
 * Este script:
 * 1. Crea la tabla bbp_payments si no existe
 * 2. Verifica la configuración de MercadoPago
 * 3. Muestra información sobre cómo configurar el webhook
 */

require_once __DIR__ . '/../public_html/bootstrap.php';

use App\Utils\Database;

echo "===========================================\n";
echo "Configuración de Pagos MercadoPago\n";
echo "===========================================\n\n";

// 1. Verificar conexión a base de datos
echo "1. Verificando conexión a base de datos...\n";
try {
    $db = Database::getInstance();
    echo "   ✓ Conexión exitosa\n\n";
} catch (\Exception $e) {
    echo "   ✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}

// 2. Crear tabla bbp_payments
echo "2. Creando tabla bbp_payments...\n";
$sql = "
CREATE TABLE IF NOT EXISTS `bbp_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_user_id` int(11) NOT NULL,
  `professional_user_id` int(11) NOT NULL,
  `service_id` int(11) DEFAULT NULL,
  `booking_id` int(11) DEFAULT NULL,
  `mp_preference_id` varchar(255) DEFAULT NULL,
  `mp_payment_id` varchar(255) DEFAULT NULL,
  `mp_external_reference` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `currency` varchar(3) DEFAULT 'ARS',
  `status` enum('pending','approved','rejected','cancelled','refunded','charged_back') NOT NULL DEFAULT 'pending',
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_type` varchar(50) DEFAULT NULL,
  `mp_status` varchar(50) DEFAULT NULL,
  `mp_status_detail` varchar(100) DEFAULT NULL,
  `mp_response_data` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mp_payment_id` (`mp_payment_id`),
  KEY `client_user_id` (`client_user_id`),
  KEY `professional_user_id` (`professional_user_id`),
  KEY `service_id` (`service_id`),
  KEY `booking_id` (`booking_id`),
  KEY `mp_preference_id` (`mp_preference_id`),
  KEY `status` (`status`),
  KEY `created_at` (`created_at`),
  CONSTRAINT `fk_payments_client` FOREIGN KEY (`client_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_professional` FOREIGN KEY (`professional_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_service` FOREIGN KEY (`service_id`) REFERENCES `bbp_services` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`) REFERENCES `bbp_bookings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
";

try {
    $db->query($sql);
    echo "   ✓ Tabla creada o ya existe\n\n";
} catch (\Exception $e) {
    echo "   ✗ Error al crear tabla: " . $e->getMessage() . "\n";
    exit(1);
}

// 3. Verificar configuración de MercadoPago
echo "3. Verificando configuración de MercadoPago...\n";
$mp_access_token = getenv('MP_ACCESS_TOKEN') ?: (defined('MP_ACCESS_TOKEN') ? MP_ACCESS_TOKEN : '');
$mp_public_key = getenv('MP_PUBLIC_KEY') ?: (defined('MP_PUBLIC_KEY') ? MP_PUBLIC_KEY : '');

if (empty($mp_access_token)) {
    echo "   ⚠ MP_ACCESS_TOKEN no configurado\n";
    echo "      Configura la variable de entorno o define MP_ACCESS_TOKEN en config.php\n\n";
} else {
    echo "   ✓ MP_ACCESS_TOKEN configurado\n";
    // Verificar que el token sea válido haciendo una consulta simple
    $ch = curl_init('https://api.mercadopago.com/users/me');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $mp_access_token
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200) {
        $user_data = json_decode($response, true);
        echo "   ✓ Token válido - Cuenta: " . ($user_data['nickname'] ?? 'N/A') . "\n";
    } else {
        echo "   ⚠ Token inválido o error al verificar (HTTP $http_code)\n";
    }
    echo "\n";
}

if (empty($mp_public_key)) {
    echo "   ⚠ MP_PUBLIC_KEY no configurado (opcional para backend)\n\n";
} else {
    echo "   ✓ MP_PUBLIC_KEY configurado\n\n";
}

// 4. Mostrar información del webhook
echo "4. Configuración del Webhook:\n";
$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
$site_url = defined('SITE_URL') ? SITE_URL : 'http://bellezabaires.local';
$webhook_url = rtrim($site_url, '/') . ($public_path ? '/' . trim($public_path, '/') : '') . '/api/payment-webhook.php';

echo "   URL del Webhook: $webhook_url\n";
echo "\n";
echo "   Para configurar el webhook en MercadoPago:\n";
echo "   1. Inicia sesión en https://www.mercadopago.com.ar/developers/panel\n";
echo "   2. Ve a 'Tus integraciones' > 'Webhooks'\n";
echo "   3. Agrega una nueva URL: $webhook_url\n";
echo "   4. Selecciona los eventos: 'payment'\n";
echo "   5. Guarda la configuración\n\n";

// 5. Verificar que el archivo webhook existe
echo "5. Verificando archivos necesarios...\n";
$webhook_file = __DIR__ . '/../public_html/api/payment-webhook.php';
if (file_exists($webhook_file)) {
    echo "   ✓ payment-webhook.php existe\n";
} else {
    echo "   ✗ payment-webhook.php NO existe\n";
}

$create_payment_file = __DIR__ . '/../public_html/api/create-payment.php';
if (file_exists($create_payment_file)) {
    echo "   ✓ create-payment.php existe\n";
} else {
    echo "   ✗ create-payment.php NO existe\n";
}

echo "\n";
echo "===========================================\n";
echo "Configuración completada\n";
echo "===========================================\n";

