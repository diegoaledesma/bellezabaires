<?php

declare(strict_types=1);

namespace App\Traits;

/**
 * Trait para facilitar respuestas JSON en controladores
 * 
 * Proporciona métodos comunes para enviar respuestas JSON
 * estandarizadas con códigos HTTP apropiados.
 * 
 * @package App\Traits
 */
trait RespondsWithJson
{
    /**
     * Envía una respuesta JSON exitosa
     * 
     * @param array<string, mixed> $data Datos a incluir en la respuesta
     * @param int $httpCode Código HTTP (por defecto 200)
     * @return void Envía la respuesta y termina la ejecución
     */
    protected function jsonSuccess(array $data = [], int $httpCode = 200): void
    {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        
        $response = [
            'status' => 'success',
        ];
        
        if (!empty($data)) {
            $response = array_merge($response, $data);
        }
        
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * Envía una respuesta JSON de error
     * 
     * @param string $message Mensaje de error
     * @param int $httpCode Código HTTP (por defecto 400)
     * @param array<string, mixed> $errors Errores adicionales (opcional)
     * @return void Envía la respuesta y termina la ejecución
     */
    protected function jsonError(string $message, int $httpCode = 400, array $errors = []): void
    {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        
        $response = [
            'status' => 'error',
            'message' => $message,
        ];
        
        if (!empty($errors)) {
            $response['errors'] = $errors;
        }
        
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * Envía una respuesta JSON con datos personalizados
     * 
     * @param array<string, mixed> $data Datos a incluir en la respuesta
     * @param int $httpCode Código HTTP (por defecto 200)
     * @return void Envía la respuesta y termina la ejecución
     */
    protected function jsonResponse(array $data, int $httpCode = 200): void
    {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}

