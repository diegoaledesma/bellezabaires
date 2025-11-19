<?php

declare(strict_types=1);

require_once __DIR__ . '/profesional/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;

// $user_id ya está definido en includes/auth.php
$message = $error = '';

// === VERIFICAR SI YA TIENE DATOS ===
try {
    $db = Database::getInstance();
    $stmt = $db->prepare("SELECT first_name, dni FROM bbp_profiles_professionals WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $existing = $result->fetch_assoc();
    $stmt->close();

    if ($existing && !empty($existing['first_name']) && !empty($existing['dni'])) {
        Helper::redirect('profesional/dashboard.php');
    }
} catch (\Exception $e) {
    error_log("Error verificando perfil existente: " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db = Database::getInstance();
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $dni = trim($_POST['dni'] ?? '');
        $birth_date = $_POST['birth_date'] ?? '';
        $phone = trim($_POST['phone'] ?? '');

        if (!$first_name || !$last_name || !$dni || !$birth_date || !$phone) {
            $error = "Todos los campos son obligatorios.";
        } elseif (!preg_match('/^\d{7,8}$/', $dni)) {
            $error = "DNI inválido. Ingresá 7 u 8 números.";
        } elseif (!preg_match('/^\d{10,15}$/', $phone)) {
            $error = "Teléfono inválido. Solo números, 10-15 dígitos.";
        } else {
            $stmt = $db->prepare("
                INSERT INTO bbp_profiles_professionals 
                (user_id, first_name, last_name, dni, birth_date, phone) 
                VALUES (?, ?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE 
                first_name = VALUES(first_name),
                last_name = VALUES(last_name),
                dni = VALUES(dni),
                birth_date = VALUES(birth_date),
                phone = VALUES(phone)
            ");

            if ($stmt === false) {
                $error = "Error de base de datos: " . $db->error;
            } else {
                $stmt->bind_param("isssss", $user_id, $first_name, $last_name, $dni, $birth_date, $phone);
                if ($stmt->execute()) {
                    Helper::redirect('profesional/dashboard.php');
                } else {
                    $error = "Error al guardar: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    } catch (\Exception $e) {
        $error = "Error al guardar: " . $e->getMessage();
        error_log("Error guardando perfil profesional: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Completar Perfil - Belleza Baires</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Poppins', sans-serif !important; }
        body { background: #f8f9fa; }
        .card { max-width: 500px; margin: 60px auto; padding: 30px; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); }
        .btn-custom { background: #00817e; color: white; border: none; font-weight: 500; }
        .btn-custom:hover { background: #006d6a; }
        .form-control:focus { border-color: #00817e; box-shadow: 0 0 0 0.2rem rgba(0,129,126,0.25); }
    </style>
</head>
<body>
    <div class="container">
        <div class="card bg-white">
            <h3 class="text-center mb-4" style="color:#00817e;">Completá tus datos</h3>
            <p class="text-center text-muted mb-4">Estos datos son obligatorios para activar tu cuenta.</p>
            <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <form method="POST">
                <div class="mb-3">
                    <input type="text" name="first_name" class="form-control" placeholder="Nombre" value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <input type="text" name="last_name" class="form-control" placeholder="Apellido" value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <input type="text" name="dni" class="form-control" placeholder="DNI (ej: 30123456)" value="<?= htmlspecialchars($_POST['dni'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <input type="date" name="birth_date" class="form-control" value="<?= htmlspecialchars($_POST['birth_date'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <input type="text" name="phone" class="form-control" placeholder="Teléfono (ej: 1123456789)" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" required>
                </div>
                <button type="submit" class="btn btn-custom w-100">Guardar y Continuar</button>
            </form>
            <div class="text-center mt-3">
                <a href="../logout.php" style="color:#00817e; font-size:0.9rem;">Cerrar sesión</a>
            </div>
        </div>
    </div>
</body>
</html>