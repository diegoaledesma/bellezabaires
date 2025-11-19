<?php

declare(strict_types=1);

namespace App\Utils;

/**
 * Utilidades de seguridad
 * 
 * @package App\Utils
 */
class Security
{
    /**
     * Genera un token CSRF
     * 
     * @return string
     */
    public static function generateCsrfToken(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        
        return $_SESSION['csrf_token'];
    }

    /**
     * Valida un token CSRF
     * 
     * @param string $token
     * @return bool
     */
    public static function validateCsrfToken(string $token): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        
        if (!isset($_SESSION['csrf_token'])) {
            return false;
        }
        
        return hash_equals($_SESSION['csrf_token'], $token);
    }

    /**
     * Sanitiza entrada de texto
     * 
     * @param string $input
     * @return string
     */
    public static function sanitizeInput(string $input): string
    {
        $input = trim($input);
        $input = stripslashes($input);
        $input = htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
        return $input;
    }

    /**
     * Valida y sanitiza email
     * 
     * @param string $email
     * @return string|false
     */
    public static function validateEmail(string $email)
    {
        $email = filter_var(trim($email), FILTER_SANITIZE_EMAIL);
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : false;
    }

    /**
     * Valida fortaleza de contraseña
     * 
     * @param string $password
     * @return array ['valid' => bool, 'errors' => array]
     */
    public static function validatePasswordStrength(string $password): array
    {
        $errors = [];
        
        if (strlen($password) < 8) {
            $errors[] = "La contraseña debe tener al menos 8 caracteres";
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = "La contraseña debe contener al menos una letra mayúscula";
        }
        
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "La contraseña debe contener al menos una letra minúscula";
        }
        
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "La contraseña debe contener al menos un número";
        }
        
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = "La contraseña debe contener al menos un carácter especial";
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    /**
     * Regenera el ID de sesión (protección contra session fixation)
     * 
     * @return void
     */
    public static function regenerateSessionId(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * Valida nombre de tabla (whitelist) para prevenir SQL injection
     * 
     * @param string $tableName
     * @return bool
     */
    public static function validateTableName(string $tableName): bool
    {
        $allowedTables = [
            'bbp_profiles_professionals',
            'bbp_profiles_clients'
        ];
        
        return in_array($tableName, $allowedTables, true);
    }

    /**
     * Establece headers de seguridad HTTP
     * 
     * @return void
     */
    public static function setSecurityHeaders(): void
    {
        // Content Security Policy
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://www.onwebchat.com; style-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://fonts.googleapis.com; font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self' https://www.onwebchat.com;");
        
        // X-Frame-Options (previene clickjacking)
        header("X-Frame-Options: SAMEORIGIN");
        
        // X-Content-Type-Options (previene MIME sniffing)
        header("X-Content-Type-Options: nosniff");
        
        // X-XSS-Protection
        header("X-XSS-Protection: 1; mode=block");
        
        // Referrer Policy
        header("Referrer-Policy: strict-origin-when-cross-origin");
        
        // Permissions Policy
        header("Permissions-Policy: geolocation=(), microphone=(), camera=()");
        
        // HSTS (solo si está en HTTPS)
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
            header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
        }
    }

    /**
     * Implementa rate limiting básico
     * 
     * @param string $key
     * @param int $maxAttempts
     * @param int $timeWindow Segundos
     * @return bool
     */
    public static function checkRateLimit(string $key, int $maxAttempts = 5, int $timeWindow = 300): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        
        $rateLimitKey = 'rate_limit_' . $key;
        $now = time();
        
        if (!isset($_SESSION[$rateLimitKey])) {
            $_SESSION[$rateLimitKey] = [
                'attempts' => 1,
                'first_attempt' => $now
            ];
            return true;
        }
        
        $rateLimit = $_SESSION[$rateLimitKey];
        
        // Resetear si pasó el tiempo
        if ($now - $rateLimit['first_attempt'] > $timeWindow) {
            $_SESSION[$rateLimitKey] = [
                'attempts' => 1,
                'first_attempt' => $now
            ];
            return true;
        }
        
        // Verificar límite
        if ($rateLimit['attempts'] >= $maxAttempts) {
            return false;
        }
        
        // Incrementar intentos
        $_SESSION[$rateLimitKey]['attempts']++;
        return true;
    }
}

