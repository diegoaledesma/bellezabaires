<?php

declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

/**
 * Servicio para envío de emails
 * 
 * @package App\Services
 */
class MailerService
{
    private ?PHPMailer $mailer = null;
    private ?string $lastError = null;

    public function __construct()
    {
        // Construir ruta al archivo de configuración primero
        $configPath = dirname(dirname(dirname(__DIR__))) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
        require_once $configPath;
        
        // Verificar si debemos usar mail() nativo en desarrollo
        if (defined('SMTP_USE_NATIVE_MAIL') && SMTP_USE_NATIVE_MAIL === true) {
            // En desarrollo, usar mail() nativo de PHP
            // No inicializar PHPMailer
            return;
        }
        
        // Intentar usar PHPMailer desde Composer (vendor/)
        // Si no está disponible, intentar desde system/PHPMailer/ como fallback
        try {
            // El autoloader de Composer debería haber cargado PHPMailer
            // Si no está disponible, intentar cargar manualmente desde system/
            if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                // Fallback: cargar desde system/PHPMailer/ si existe
                $fallbackPath = dirname(dirname(dirname(__DIR__))) . DIRECTORY_SEPARATOR . 'system' . DIRECTORY_SEPARATOR . 'PHPMailer' . DIRECTORY_SEPARATOR . 'PHPMailer.php';
                if (file_exists($fallbackPath)) {
                    require_once $fallbackPath;
                    require_once dirname($fallbackPath) . DIRECTORY_SEPARATOR . 'SMTP.php';
                    require_once dirname($fallbackPath) . DIRECTORY_SEPARATOR . 'Exception.php';
                } else {
                    throw new \Exception("PHPMailer no está disponible. Ejecuta 'composer install' para instalar las dependencias.");
                }
            }
            
            $this->mailer = new PHPMailer(true);
            $this->configure();
        } catch (\Exception $e) {
            // Si no se puede cargar PHPMailer y no estamos usando mail() nativo, lanzar error
            if (!defined('SMTP_USE_NATIVE_MAIL') || SMTP_USE_NATIVE_MAIL !== true) {
                error_log("Error al inicializar PHPMailer: " . $e->getMessage());
                throw new \Exception("No se pudo inicializar PHPMailer. Verifica que esté instalado ejecutando 'composer install'.");
            }
        }
    }

    /**
     * Configura PHPMailer
     */
    private function configure(): void
    {
        if ($this->mailer === null) {
            throw new \Exception("PHPMailer no está inicializado");
        }
        
        try {
            $this->mailer->isSMTP();
            
            // Usar configuración desde config.php
            $this->mailer->Host = defined('SMTP_HOST') ? SMTP_HOST : 'mail.bellezabaires.com.ar';
            $this->mailer->SMTPAuth = true;
            $this->mailer->Username = defined('SMTP_USER') ? SMTP_USER : EMAIL_FROM;
            $this->mailer->Password = defined('SMTP_PASS') ? SMTP_PASS : 'Belleza2024!';
            
            // Configurar seguridad según configuración
            if (defined('SMTP_SECURE')) {
                if (SMTP_SECURE === 'tls') {
                    $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                } elseif (SMTP_SECURE === 'ssl') {
                    $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                }
            } else {
                $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }
            
            $this->mailer->Port = defined('SMTP_PORT') ? SMTP_PORT : 587;
            $this->mailer->CharSet = 'UTF-8';
            $this->mailer->setFrom(EMAIL_FROM, EMAIL_NAME);
            
            // Habilitar debugging en desarrollo
            if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
                $this->mailer->SMTPDebug = SMTP::DEBUG_SERVER; // Muestra información detallada
                $this->mailer->Debugoutput = function($str, $level) {
                    error_log("PHPMailer Debug (Level $level): $str");
                };
            } else {
                $this->mailer->SMTPDebug = SMTP::DEBUG_OFF;
            }
            
            // Timeout más largo para conexiones lentas
            $this->mailer->Timeout = 30;
        } catch (\Exception $e) {
            error_log("Error configurando PHPMailer: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Obtiene la URL base según el entorno
     * 
     * @return string
     */
    private function getBaseUrl(): string
    {
        $baseUrl = rtrim(SITE_URL, '/');
        $basePath = defined('BASE_PATH') ? BASE_PATH : '';
        
        // Si BASE_PATH está definido y no está vacío, agregarlo
        if (!empty($basePath)) {
            $basePath = rtrim($basePath, '/');
            return $baseUrl . $basePath;
        }
        
        return $baseUrl;
    }

    /**
     * Obtiene el último error
     * 
     * @return string|null
     */
    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Envía email usando mail() nativo de PHP (para desarrollo)
     * 
     * @param string $to
     * @param string $subject
     * @param string $htmlBody
     * @param string $textBody
     * @return bool
     */
    private function sendNativeMail(string $to, string $subject, string $htmlBody, string $textBody): bool
    {
        // En desarrollo, intentar enviar pero no fallar si no funciona
        // El enlace se mostrará en la página de todas formas
        $headers = [];
        $headers[] = "MIME-Version: 1.0";
        $headers[] = "Content-Type: text/html; charset=UTF-8";
        $headers[] = "From: " . EMAIL_NAME . " <" . EMAIL_FROM . ">";
        $headers[] = "Reply-To: " . EMAIL_FROM;
        $headers[] = "X-Mailer: PHP/" . phpversion();
        
        $headersString = implode("\r\n", $headers);
        
        // Intentar enviar
        $result = @mail($to, $subject, $htmlBody, $headersString);
        
        // En desarrollo, siempre loguear el enlace (incluso si mail() falla)
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
            $link = $this->extractVerificationLink($htmlBody);
            error_log("=== EMAIL DE VERIFICACIÓN (Desarrollo) ===");
            error_log("Para: $to");
            error_log("Asunto: $subject");
            error_log("Enlace de verificación: $link");
            error_log("Resultado mail(): " . ($result ? "Éxito" : "Falló (normal en desarrollo)"));
            error_log("====================");
        }
        
        // En desarrollo, considerar éxito incluso si mail() falla
        // porque el enlace se mostrará en la página
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
            return true; // Siempre retornar true en desarrollo
        }
        
        return $result;
    }

    /**
     * Extrae el enlace de verificación del HTML para logging
     * 
     * @param string $html
     * @return string
     */
    private function extractVerificationLink(string $html): string
    {
        if (preg_match('/href=["\']([^"\']*verify-email\.php[^"\']*)["\']/', $html, $matches)) {
            return $matches[1];
        }
        return 'No encontrado';
    }

    /**
     * Envía email de verificación
     * 
     * @param string $to
     * @param string $token
     * @return bool
     */
    public function sendVerificationEmail(string $to, string $token): bool
    {
        $this->lastError = null;
        
        // Construir URL de verificación según el entorno
        $baseUrl = $this->getBaseUrl();
        $link = $baseUrl . "/verify-email.php?token=" . urlencode($token);
        
        $subject = '¡Activa tu cuenta en Belleza Baires Profesionales!';
        $htmlBody = $this->getVerificationEmailTemplate($link);
        $textBody = "¡Bienvenido/a a Belleza Baires Profesionales!\n\nPara activar tu cuenta, visitá el siguiente enlace:\n" . $link;
        
        // Si estamos usando mail() nativo (desarrollo)
        if (defined('SMTP_USE_NATIVE_MAIL') && SMTP_USE_NATIVE_MAIL === true) {
            $result = $this->sendNativeMail($to, $subject, $htmlBody, $textBody);
            if (!$result) {
                $this->lastError = "Error al enviar email con mail() nativo. Verifica la configuración de PHP mail().";
                error_log("Error al enviar email con mail() nativo a $to");
            }
            return $result;
        }
        
        // Usar PHPMailer (producción)
        if ($this->mailer === null) {
            $this->lastError = "PHPMailer no está inicializado";
            error_log("Error: PHPMailer no está inicializado pero se intentó usar");
            return false;
        }
        
        try {
            // Limpiar direcciones anteriores
            $this->mailer->clearAddresses();
            $this->mailer->clearAttachments();
            $this->mailer->clearCustomHeaders();
            $this->mailer->clearReplyTos();
            
            // Configurar destinatario
            $this->mailer->addAddress($to);
            $this->mailer->isHTML(true);
            $this->mailer->Subject = $subject;
            $this->mailer->Body = $htmlBody;
            $this->mailer->AltBody = $textBody;

            // Intentar enviar
            $result = $this->mailer->send();
            
            if (!$result) {
                $this->lastError = $this->mailer->ErrorInfo;
                error_log("SMTP Error al enviar email a $to: " . $this->lastError);
                return false;
            }
            
            return true;
        } catch (Exception $e) {
            $this->lastError = ($this->mailer !== null ? $this->mailer->ErrorInfo : '') ?: $e->getMessage();
            error_log("Exception al enviar email a $to: " . $this->lastError);
            error_log("Stack trace: " . $e->getTraceAsString());
            return false;
        } catch (\Exception $e) {
            $this->lastError = $e->getMessage();
            error_log("Error general al enviar email a $to: " . $this->lastError);
            error_log("Stack trace: " . $e->getTraceAsString());
            return false;
        }
    }

    /**
     * Obtiene el template del email de verificación
     * 
     * @param string $link
     * @return string
     */
    private function getVerificationEmailTemplate(string $link): string
    {
        return '
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Poppins, sans-serif; background: #f8f9fa; color: #333; margin: 0; }
        .container { max-width: 600px; margin: 40px auto; background: white; border-radius: 16px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
        .header { background: #00817e; padding: 30px; text-align: center; }
        .header img { height: 60px; }
        .content { padding: 40px; text-align: center; }
        .btn {
            background: #00817e !important;
            color: white !important;
            padding: 14px 30px;
            border-radius: 8px;
            text-decoration: none;
            display: inline-block;
            margin: 20px 0;
            font-weight: 600;
        }
        .footer { background: #f8f9fa; padding: 20px; text-align: center; font-size: 12px; color: #666; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1 style="color: white; margin: 0;">Belleza Baires</h1>
        </div>
        <div class="content">
            <h2 style="color: #00817e;">¡Bienvenido/a!</h2>
            <p>Gracias por registrarte en Belleza Baires Profesionales.</p>
            <p>Para activar tu cuenta, hacé clic en el siguiente botón:</p>
            <a href="' . htmlspecialchars($link) . '" class="btn">Activar mi cuenta</a>
            <p style="font-size: 12px; color: #666; margin-top: 30px;">
                Si el botón no funciona, copiá y pegá este enlace en tu navegador:<br>
                <a href="' . htmlspecialchars($link) . '" style="color: #00817e; word-break: break-all;">' . htmlspecialchars($link) . '</a>
            </p>
            <p style="font-size: 11px; color: #999; margin-top: 20px;">
                Si no solicitaste este registro, podés ignorar este email.
            </p>
        </div>
        <div class="footer">
            <p>Este email fue enviado automáticamente. Por favor, no respondas a este mensaje.</p>
        </div>
    </div>
</body>
</html>';
    }
}
