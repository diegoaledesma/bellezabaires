<?php
// FILE: /profesionales/system/mailer.php
// VERSIÓN 100% FINAL → RUTA CORRECTA A TUS ARCHIVOS

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// RUTAS CORRECTAS (TUS ARCHIVOS ESTÁN DIRECTO EN PHPMailer/)
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';
require_once __DIR__ . '/PHPMailer/Exception.php';

function send_verification_email($to, $token) {
    $mail = new PHPMailer(true);

    try {
        // === TU SMTP (EDITÁ ESTO) ===
        $mail->isSMTP();
        $mail->Host       = 'smtp.hostinger.com';           // TU HOST
        $mail->SMTPAuth   = true;
        $mail->Username   = 'info@bellezabaires.com.ar'; // TU EMAIL
        $mail->Password   = 'N7ntRD&mP2';                // TU CONTRASEÑA
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->CharSet    = 'UTF-8';
        $mail->setFrom('info@bellezabaires.com.ar', 'Belleza Baires');
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = '¡Activa tu cuenta en Belleza Baires Profesionales!';

        $link = "https://bellezabaires.com.ar/profesionales/verify-email.php?token=" . urlencode($token);

        $mail->Body = '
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
            text-decoration: none !important;
            border-radius: 8px;
            display: inline-block;
            font-weight: 500;
            font-size: 1rem;
        }
        .btn:hover { background: #006d6a !important; }
        .footer { background: #f1f1f1; padding: 20px; text-align: center; font-size: 0.9rem; color: #777; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <img src="https://bellezabaires.com.ar/profesionales/assets/img/logo-blanco.png" alt="Belleza Baires">
        </div>
        <div class="content">
            <h2>¡Bienvenido a Belleza Baires Profesionales!</h2>
            <p>Para activar tu cuenta, hacé clic en el siguiente botón:</p>
            <a href="' . $link . '" class="btn">Activar Cuenta</a>
            <p style="margin-top:20px;font-size:0.9rem;color:#666">Si no solicitaste esto, por favor ignora este mensaje.</p>
        </div>
        <div class="footer">
            © 2025 Belleza Baires. Todos los derechos reservados.
        </div>
    </div>
</body>
</html>
';

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("SMTP Error: " . $mail->ErrorInfo);
        return false;
    }
}
?>