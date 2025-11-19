<?php

declare(strict_types=1);

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['start']) || !isset($data['end'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
    exit;
}

$db = Database::getInstance();
$reason = $data['reason'] ?? '';

$stmt = $db->prepare("INSERT INTO bbp_blocks (professional_user_id, start_datetime, end_datetime, reason) VALUES (?, ?, ?, ?)");
$stmt->bind_param("isss", $user_id, $data['start'], $data['end'], $reason);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $stmt->error]);
}

$stmt->close();
?>