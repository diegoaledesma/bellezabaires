<?php

declare(strict_types=1);

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Security;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validar CSRF token
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!Security::validateCsrfToken($csrfToken)) {
        header("Location: calendario.php?error=token_invalido");
        exit;
    }

    $title = trim($_POST['title'] ?? '');
    $client = trim($_POST['client'] ?? '');
    $date = $_POST['date'] ?? '';
    $start = $_POST['time_start'] ?? '';
    $end = $_POST['time_end'] ?? '';
    $details = trim($_POST['details'] ?? '');
    $reminder = (int)($_POST['reminder_hours'] ?? 0);

    if (empty($title) || empty($date) || empty($start) || empty($end)) {
        header("Location: calendario.php?error=campos_requeridos");
        exit;
    }

    $start_datetime = "$date $start:00";
    $end_datetime = "$date $end:00";

    $db = Database::getInstance();
    $stmt = $db->prepare("INSERT INTO bbp_personal_appointments (professional_user_id, title, client_name, start_datetime, end_datetime, details, reminder_hours) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssssi", $user_id, $title, $client, $start_datetime, $end_datetime, $details, $reminder);
    
    if ($stmt->execute()) {
        header("Location: calendario.php?success=cita_agregada");
    } else {
        header("Location: calendario.php?error=error_guardar");
    }
    $stmt->close();
    exit;
}

header("Location: calendario.php");
exit;
?>