<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Servicio para interactuar con la API de MercadoPago
 * 
 * Proporciona métodos para crear preferencias de pago y consultar
 * información de pagos siguiendo el estándar PSR-4.
 * 
 * @package App\Services
 */
class MercadoPagoService
{
    /**
     * Access Token de MercadoPago
     * 
     * @var string
     */
    private string $accessToken;

    /**
     * URL base de la API de MercadoPago
     * 
     * @var string
     */
    private const API_BASE_URL = 'https://api.mercadopago.com';

    /**
     * Constructor del servicio
     * 
     * @param string $accessToken Access Token de MercadoPago
     * 
     * @throws \InvalidArgumentException Si el access token está vacío
     */
    public function __construct(string $accessToken)
    {
        if (empty(trim($accessToken))) {
            throw new \InvalidArgumentException('El Access Token de MercadoPago no puede estar vacío');
        }

        $this->accessToken = $accessToken;
    }

    /**
     * Crea una preferencia de pago en MercadoPago
     * 
     * @param array<string, mixed> $preferenceData Datos de la preferencia
     * @return array<string, mixed> Datos de la preferencia creada
     * 
     * @throws \RuntimeException Si hay un error al comunicarse con MercadoPago
     */
    public function createPreference(array $preferenceData): array
    {
        $url = self::API_BASE_URL . '/checkout/preferences';
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($preferenceData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->accessToken
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log("Error en cURL MercadoPago: " . $curlError);
            throw new \RuntimeException('Error al comunicarse con MercadoPago: ' . $curlError);
        }

        if ($httpCode !== 200 && $httpCode !== 201) {
            error_log("Error MercadoPago HTTP $httpCode: " . $response);
            throw new \RuntimeException("Error al crear preferencia de pago. Código HTTP: $httpCode");
        }

        $preference = json_decode($response, true);

        if (!is_array($preference) || !isset($preference['id'])) {
            error_log("Respuesta inválida de MercadoPago: " . $response);
            throw new \RuntimeException('Error al procesar la respuesta de MercadoPago');
        }

        return $preference;
    }

    /**
     * Obtiene información de un pago desde MercadoPago
     * 
     * @param string $paymentId ID del pago en MercadoPago
     * @return array<string, mixed> Datos del pago
     * 
     * @throws \RuntimeException Si hay un error al comunicarse con MercadoPago
     */
    public function getPayment(string $paymentId): array
    {
        $url = self::API_BASE_URL . '/v1/payments/' . $paymentId;

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->accessToken
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log("Error en cURL MercadoPago webhook: " . $curlError);
            throw new \RuntimeException('Error al comunicarse con MercadoPago: ' . $curlError);
        }

        if ($httpCode !== 200) {
            error_log("Error MercadoPago webhook HTTP $httpCode: " . $response);
            throw new \RuntimeException("Error al obtener información del pago. Código HTTP: $httpCode");
        }

        $paymentData = json_decode($response, true);

        if (!is_array($paymentData) || !isset($paymentData['id'])) {
            error_log("Respuesta inválida de MercadoPago webhook: " . $response);
            throw new \RuntimeException('Error al procesar la respuesta de MercadoPago');
        }

        return $paymentData;
    }

    /**
     * Mapea el estado de MercadoPago a nuestro estado interno
     * 
     * @param string $mpStatus Estado de MercadoPago
     * @return string Estado interno
     */
    public static function mapStatus(string $mpStatus): string
    {
        $statusMap = [
            'approved' => 'approved',
            'rejected' => 'rejected',
            'cancelled' => 'cancelled',
            'refunded' => 'refunded',
            'charged_back' => 'charged_back',
            'pending' => 'pending',
            'in_process' => 'pending',
            'in_mediation' => 'pending'
        ];

        return $statusMap[$mpStatus] ?? 'pending';
    }

    /**
     * Crea una instancia del servicio usando la configuración del proyecto
     * 
     * @return self Instancia configurada del servicio
     * 
     * @throws \RuntimeException Si MP_ACCESS_TOKEN no está configurado
     */
    public static function createFromConfig(): self
    {
        $accessToken = getenv('MP_ACCESS_TOKEN') ?: (defined('MP_ACCESS_TOKEN') ? MP_ACCESS_TOKEN : '');

        if (empty($accessToken)) {
            throw new \RuntimeException(
                'MP_ACCESS_TOKEN no está configurado. ' .
                'Configura la variable de entorno o define MP_ACCESS_TOKEN en config.php'
            );
        }

        return new self($accessToken);
    }
}

