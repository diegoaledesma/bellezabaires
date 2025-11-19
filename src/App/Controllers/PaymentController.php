<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\MercadoPagoService;
use App\Traits\RespondsWithJson;
use App\Utils\Database;

/**
 * Controlador para manejo de pagos con MercadoPago
 * 
 * Proporciona métodos para crear pagos y procesar webhooks
 * siguiendo el estándar PSR-4.
 * 
 * @package App\Controllers
 */
class PaymentController
{
    use RespondsWithJson;

    /**
     * Instancia del servicio de MercadoPago
     * 
     * @var MercadoPagoService
     */
    private MercadoPagoService $mercadoPagoService;

    /**
     * Instancia de la base de datos
     * 
     * @var Database
     */
    private Database $db;

    /**
     * Constructor del controlador
     * 
     * @param MercadoPagoService $mercadoPagoService Instancia del servicio de MercadoPago
     * @param Database $db Instancia de la base de datos
     */
    public function __construct(MercadoPagoService $mercadoPagoService, Database $db)
    {
        $this->mercadoPagoService = $mercadoPagoService;
        $this->db = $db;
    }

    /**
     * Crea una preferencia de pago para un servicio
     * 
     * @param int $clientUserId ID del cliente
     * @param int $serviceId ID del servicio
     * @param int $professionalId ID del profesional
     * @param float $amount Monto del pago
     * @return array<string, mixed> Datos de la preferencia creada
     * 
     * @throws \RuntimeException Si hay un error al crear la preferencia
     */
    public function createPayment(
        int $clientUserId,
        int $serviceId,
        int $professionalId,
        float $amount
    ): array {
        // Validar datos
        if ($serviceId <= 0 || $professionalId <= 0 || $amount <= 0) {
            throw new \InvalidArgumentException('Datos inválidos para crear el pago');
        }

        // Verificar que el servicio existe y está activo
        $service = $this->getService($serviceId, $professionalId);
        if (!$service) {
            throw new \RuntimeException('Servicio no encontrado o no disponible');
        }

        // Obtener información del cliente
        $client = $this->getClient($clientUserId);
        if (!$client) {
            throw new \RuntimeException('Cliente no encontrado');
        }

        // Obtener información del profesional
        $professional = $this->getProfessional($professionalId);

        // Construir URLs de retorno
        $baseUrl = $this->getBaseUrl();
        $successUrl = $baseUrl . '/cliente/mis-turnos.php?payment=success';
        $failureUrl = $baseUrl . '/view-servicio.php?id=' . $serviceId . '&payment=failed';
        $pendingUrl = $baseUrl . '/cliente/mis-turnos.php?payment=pending';
        $webhookUrl = $baseUrl . '/api/payment-webhook.php';

        // Crear preferencia de pago
        $preferenceData = [
            'items' => [
                [
                    'title' => $service['title'],
                    'quantity' => 1,
                    'unit_price' => $amount,
                    'currency_id' => 'ARS'
                ]
            ],
            'payer' => [
                'name' => trim(($client['first_name'] ?? '') . ' ' . ($client['last_name'] ?? '')),
                'email' => $client['email']
            ],
            'back_urls' => [
                'success' => $successUrl,
                'failure' => $failureUrl,
                'pending' => $pendingUrl
            ],
            'auto_return' => 'approved',
            'external_reference' => 'service_' . $serviceId . '_client_' . $clientUserId,
            'notification_url' => $webhookUrl,
            'statement_descriptor' => 'BELLEZA BAIRES'
        ];

        $preference = $this->mercadoPagoService->createPreference($preferenceData);

        // Guardar información del pago en la base de datos
        $this->savePayment(
            $clientUserId,
            $professionalId,
            $serviceId,
            $preference['id'] ?? null,
            'service_' . $serviceId . '_client_' . $clientUserId,
            $amount
        );

        return [
            'success' => true,
            'payment_url' => $preference['init_point'] ?? null,
            'preference_id' => $preference['id'] ?? null
        ];
    }

    /**
     * Procesa una notificación de webhook de MercadoPago
     * 
     * @param string $type Tipo de notificación
     * @param string $dataId ID del dato (payment_id o preference_id)
     * @return array<string, mixed> Resultado del procesamiento
     */
    public function processWebhook(string $type, string $dataId): array
    {
        if ($type !== 'payment' || empty($dataId)) {
            return [
                'success' => true,
                'message' => 'Notificación recibida pero no procesada'
            ];
        }

        try {
            // Obtener información del pago desde MercadoPago
            $paymentData = $this->mercadoPagoService->getPayment($dataId);

            // Extraer información del pago
            $mpPaymentId = $paymentData['id'] ?? null;
            $mpStatus = $paymentData['status'] ?? null;
            $mpStatusDetail = $paymentData['status_detail'] ?? null;
            $mpExternalReference = $paymentData['external_reference'] ?? null;
            $amount = isset($paymentData['transaction_amount']) ? (float)$paymentData['transaction_amount'] : 0;
            $currency = $paymentData['currency_id'] ?? 'ARS';
            $paymentMethod = $paymentData['payment_method_id'] ?? null;
            $paymentType = $paymentData['payment_type_id'] ?? null;

            // Mapear estado
            $status = MercadoPagoService::mapStatus($mpStatus ?? '');

            // Buscar o crear registro de pago
            $paymentRecord = $this->findOrCreatePayment(
                $mpPaymentId,
                $mpExternalReference,
                $paymentData
            );

            if ($paymentRecord) {
                // Actualizar registro existente
                $this->updatePayment(
                    $paymentRecord['id'],
                    $mpPaymentId,
                    $status,
                    $mpStatus,
                    $mpStatusDetail,
                    $amount,
                    $currency,
                    $paymentMethod,
                    $paymentType,
                    $paymentData
                );

                // Si el pago fue aprobado, actualizar booking si existe
                if ($status === 'approved' && !empty($paymentRecord['booking_id'])) {
                    $this->updateBookingStatus($paymentRecord['booking_id'], 'confirmed');
                }

                return [
                    'success' => true,
                    'message' => 'Pago actualizado',
                    'payment_id' => $paymentRecord['id']
                ];
            }

            return [
                'success' => false,
                'message' => 'No se pudo procesar el pago: información insuficiente'
            ];

        } catch (\Exception $e) {
            error_log("Error procesando webhook: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Obtiene información de un servicio
     * 
     * @param int $serviceId ID del servicio
     * @param int $professionalId ID del profesional
     * @return array<string, mixed>|null Datos del servicio o null si no existe
     */
    private function getService(int $serviceId, int $professionalId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT id, title, price, professional_user_id 
            FROM bbp_services 
            WHERE id = ? AND is_active = 1 AND professional_user_id = ?
        ");
        $stmt->bind_param("ii", $serviceId, $professionalId);
        $stmt->execute();
        $result = $stmt->get_result();
        $service = $result->fetch_assoc();
        $stmt->close();

        return $service ?: null;
    }

    /**
     * Obtiene información de un cliente
     * 
     * @param int $clientUserId ID del cliente
     * @return array<string, mixed>|null Datos del cliente o null si no existe
     */
    private function getClient(int $clientUserId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT u.id, u.email, pc.first_name, pc.last_name 
            FROM bbp_users u
            LEFT JOIN bbp_profiles_clients pc ON u.id = pc.user_id
            WHERE u.id = ?
        ");
        $stmt->bind_param("i", $clientUserId);
        $stmt->execute();
        $result = $stmt->get_result();
        $client = $result->fetch_assoc();
        $stmt->close();

        return $client ?: null;
    }

    /**
     * Obtiene información de un profesional
     * 
     * @param int $professionalId ID del profesional
     * @return array<string, mixed>|null Datos del profesional o null si no existe
     */
    private function getProfessional(int $professionalId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT pp.display_name, pp.first_name, pp.last_name 
            FROM bbp_profiles_professionals pp
            WHERE pp.user_id = ?
        ");
        $stmt->bind_param("i", $professionalId);
        $stmt->execute();
        $result = $stmt->get_result();
        $professional = $result->fetch_assoc();
        $stmt->close();

        return $professional ?: null;
    }

    /**
     * Guarda un nuevo registro de pago en la base de datos
     * 
     * @param int $clientUserId ID del cliente
     * @param int $professionalId ID del profesional
     * @param int $serviceId ID del servicio
     * @param string|null $preferenceId ID de la preferencia de MercadoPago
     * @param string $externalReference Referencia externa
     * @param float $amount Monto del pago
     * @return void
     */
    private function savePayment(
        int $clientUserId,
        int $professionalId,
        int $serviceId,
        ?string $preferenceId,
        string $externalReference,
        float $amount
    ): void {
        if (!$preferenceId) {
            return;
        }

        try {
            $stmt = $this->db->prepare("
                INSERT INTO bbp_payments 
                (client_user_id, professional_user_id, service_id, mp_preference_id, mp_external_reference, amount, currency, status)
                VALUES (?, ?, ?, ?, ?, ?, 'ARS', 'pending')
            ");
            $stmt->bind_param("iiisss",
                $clientUserId,
                $professionalId,
                $serviceId,
                $preferenceId,
                $externalReference,
                $amount
            );

            if (!$stmt->execute()) {
                error_log("Error al guardar pago en BD: " . $stmt->error);
            }
            $stmt->close();
        } catch (\Exception $e) {
            error_log("Excepción al guardar pago: " . $e->getMessage());
        }
    }

    /**
     * Busca o crea un registro de pago
     * 
     * @param string|null $mpPaymentId ID del pago en MercadoPago
     * @param string|null $externalReference Referencia externa
     * @param array<string, mixed> $paymentData Datos completos del pago
     * @return array<string, mixed>|null Registro de pago o null
     */
    private function findOrCreatePayment(
        ?string $mpPaymentId,
        ?string $externalReference,
        array $paymentData
    ): ?array {
        // Buscar por mp_payment_id
        if ($mpPaymentId) {
            $stmt = $this->db->prepare("
                SELECT id, client_user_id, professional_user_id, service_id, booking_id 
                FROM bbp_payments 
                WHERE mp_payment_id = ?
            ");
            $stmt->bind_param("s", $mpPaymentId);
            $stmt->execute();
            $result = $stmt->get_result();
            $payment = $result->fetch_assoc();
            $stmt->close();

            if ($payment) {
                return $payment;
            }
        }

        // Buscar por external_reference
        if ($externalReference && preg_match('/service_(\d+)_client_(\d+)/', $externalReference, $matches)) {
            $serviceId = (int)$matches[1];
            $clientUserId = (int)$matches[2];

            $stmt = $this->db->prepare("
                SELECT id, client_user_id, professional_user_id, service_id, booking_id
                FROM bbp_payments
                WHERE client_user_id = ? 
                AND service_id = ?
                AND status = 'pending'
                ORDER BY created_at DESC
                LIMIT 1
            ");
            $stmt->bind_param("ii", $clientUserId, $serviceId);
            $stmt->execute();
            $result = $stmt->get_result();
            $payment = $result->fetch_assoc();
            $stmt->close();

            if ($payment) {
                return $payment;
            }

            // Crear nuevo registro si no existe
            $stmt = $this->db->prepare("SELECT professional_user_id FROM bbp_services WHERE id = ?");
            $stmt->bind_param("i", $serviceId);
            $stmt->execute();
            $result = $stmt->get_result();
            $service = $result->fetch_assoc();
            $stmt->close();

            if ($service) {
                $professionalId = $service['professional_user_id'];
                $amount = isset($paymentData['transaction_amount']) ? (float)$paymentData['transaction_amount'] : 0;
                $preferenceId = $paymentData['preference_id'] ?? null;

                $stmt = $this->db->prepare("
                    INSERT INTO bbp_payments 
                    (client_user_id, professional_user_id, service_id, mp_preference_id, mp_payment_id, mp_external_reference, 
                     amount, currency, status, mp_status, mp_status_detail, payment_method, payment_type, mp_response_data)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $currency = $paymentData['currency_id'] ?? 'ARS';
                $status = MercadoPagoService::mapStatus($paymentData['status'] ?? '');
                $mpStatus = $paymentData['status'] ?? null;
                $mpStatusDetail = $paymentData['status_detail'] ?? null;
                $paymentMethod = $paymentData['payment_method_id'] ?? null;
                $paymentType = $paymentData['payment_type_id'] ?? null;
                $responseJson = json_encode($paymentData);

                $stmt->bind_param("iiissssdssssss",
                    $clientUserId,
                    $professionalId,
                    $serviceId,
                    $preferenceId,
                    $mpPaymentId,
                    $externalReference,
                    $amount,
                    $currency,
                    $status,
                    $mpStatus,
                    $mpStatusDetail,
                    $paymentMethod,
                    $paymentType,
                    $responseJson
                );

                if ($stmt->execute()) {
                    $paymentId = $this->db->insert_id;
                    $stmt->close();
                    return [
                        'id' => $paymentId,
                        'client_user_id' => $clientUserId,
                        'professional_user_id' => $professionalId,
                        'service_id' => $serviceId,
                        'booking_id' => null
                    ];
                }
                $stmt->close();
            }
        }

        return null;
    }

    /**
     * Actualiza un registro de pago
     * 
     * @param int $paymentId ID del registro de pago
     * @param string|null $mpPaymentId ID del pago en MercadoPago
     * @param string $status Estado interno
     * @param string|null $mpStatus Estado de MercadoPago
     * @param string|null $mpStatusDetail Detalle del estado
     * @param float $amount Monto
     * @param string $currency Moneda
     * @param string|null $paymentMethod Método de pago
     * @param string|null $paymentType Tipo de pago
     * @param array<string, mixed> $paymentData Datos completos
     * @return void
     */
    private function updatePayment(
        int $paymentId,
        ?string $mpPaymentId,
        string $status,
        ?string $mpStatus,
        ?string $mpStatusDetail,
        float $amount,
        string $currency,
        ?string $paymentMethod,
        ?string $paymentType,
        array $paymentData
    ): void {
        $stmt = $this->db->prepare("
            UPDATE bbp_payments 
            SET mp_payment_id = ?, 
                status = ?, 
                mp_status = ?, 
                mp_status_detail = ?,
                amount = ?,
                currency = ?,
                payment_method = ?,
                payment_type = ?,
                mp_response_data = ?,
                updated_at = NOW()
            WHERE id = ?
        ");

        $responseJson = json_encode($paymentData);
        $stmt->bind_param("ssssdssssi",
            $mpPaymentId,
            $status,
            $mpStatus,
            $mpStatusDetail,
            $amount,
            $currency,
            $paymentMethod,
            $paymentType,
            $responseJson,
            $paymentId
        );

        if (!$stmt->execute()) {
            error_log("Error al actualizar pago: " . $stmt->error);
        }
        $stmt->close();
    }

    /**
     * Actualiza el estado de un booking
     * 
     * @param int $bookingId ID del booking
     * @param string $status Nuevo estado
     * @return void
     */
    private function updateBookingStatus(int $bookingId, string $status): void
    {
        $stmt = $this->db->prepare("UPDATE bbp_bookings SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $bookingId);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Obtiene la URL base del sitio
     * 
     * @return string URL base
     */
    private function getBaseUrl(): string
    {
        $publicPath = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
        $siteUrl = defined('SITE_URL') ? SITE_URL : 'http://bellezabaires.local';
        return rtrim($siteUrl, '/') . ($publicPath ? '/' . trim($publicPath, '/') : '');
    }
}

