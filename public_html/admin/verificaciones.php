<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

$db = Database::getInstance();
$message = $error = '';

// === APROBAR / RECHAZAR ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'])) {
    $target_user_id = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $comment = trim($_POST['comment'] ?? '');

    if (!in_array($action, ['approve', 'reject'])) {
        $error = "Acción inválida.";
    } else {
        try {
            if ($action === 'approve') {
                // Aprobar: actualizar verification_status a 'verified' en bbp_users
                $stmt = $db->prepare("UPDATE bbp_users SET verification_status = 'verified' WHERE id = ?");
                $stmt->bind_param("i", $target_user_id);
                if ($stmt->execute()) {
                    // Intentar actualizar verification_status en bbp_profiles_clients si existe la columna
                    try {
                        $stmt2 = $db->prepare("UPDATE bbp_profiles_clients SET verification_status = 'verified' WHERE user_id = ?");
                        if ($stmt2) {
                            $stmt2->bind_param("i", $target_user_id);
                            $stmt2->execute();
                            $stmt2->close();
                        }
                    } catch (\Exception $e) {
                        // La columna puede no existir, ignorar el error
                        error_log("No se pudo actualizar verification_status en bbp_profiles_clients: " . $e->getMessage());
                    }
                    $message = "Documento aprobado correctamente.";
                } else {
                    $error = "Error al aprobar documento: " . $db->error;
                }
                $stmt->close();
            } else {
                // Rechazar: actualizar verification_status a 'rejected' en bbp_users
                $stmt = $db->prepare("UPDATE bbp_users SET verification_status = 'rejected' WHERE id = ?");
                $stmt->bind_param("i", $target_user_id);
                if ($stmt->execute()) {
                    // Intentar actualizar verification_status en bbp_profiles_clients si existe la columna
                    try {
                        $stmt2 = $db->prepare("UPDATE bbp_profiles_clients SET verification_status = 'rejected' WHERE user_id = ?");
                        if ($stmt2) {
                            $stmt2->bind_param("i", $target_user_id);
                            $stmt2->execute();
                            $stmt2->close();
                        }
                    } catch (\Exception $e) {
                        // La columna puede no existir, ignorar el error
                        error_log("No se pudo actualizar verification_status en bbp_profiles_clients: " . $e->getMessage());
                    }
                    $message = "Documento rechazado correctamente.";
                } else {
                    $error = "Error al rechazar documento: " . $db->error;
                }
                $stmt->close();
            }
        } catch (\Exception $e) {
            error_log("Error al procesar verificación: " . $e->getMessage());
            $error = "Error al procesar la solicitud.";
        }
    }
}

// === OBTENER PENDIENTES + DATOS COMPLETOS ===
$pending_docs = [];
try {
    // Primero intentar con las columnas que pueden existir en bbp_profiles_clients
    // Si falla, el error será capturado y se mostrará información útil
    $result = $db->query("
        SELECT 
            u.id as user_id,
            u.email,
            p.first_name, p.last_name, p.dni, p.birth_date,
            COALESCE(p.dni_front, '') as dni_front,
            COALESCE(p.dni_back, '') as dni_back,
            COALESCE(p.street, '') as street,
            COALESCE(p.number, '') as number,
            COALESCE(p.floor_dept, '') as floor_dept,
            COALESCE(p.postal_code, '') as postal_code,
            COALESCE(p.city, '') as city,
            COALESCE(p.country, '') as country
        FROM bbp_users u
        INNER JOIN bbp_profiles_clients p ON u.id = p.user_id
        WHERE u.verification_status = 'pending'
        ORDER BY u.id DESC
    ");

    if ($result !== false) {
        while ($row = $result->fetch_assoc()) {
            // Solo incluir si tiene al menos un documento DNI
            if (!empty($row['dni_front']) || !empty($row['dni_back'])) {
                $pending_docs[] = $row;
            }
        }
    } else {
        throw new \Exception("Error en la consulta SQL: " . $db->error);
    }
} catch (\Exception $e) {
    error_log("Error al obtener documentos pendientes: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    $error = "Error al cargar documentos pendientes. Verifique que las columnas dni_front, dni_back, street, number, floor_dept, postal_code, city, country existan en bbp_profiles_clients.";
}
?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificaciones - Panel Administrativo</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: {
                            DEFAULT: '#00817e',
                            dark: '#006d6a',
                            light: '#00a5a2',
                        },
                        accent: '#ff6b6b',
                    },
                    fontFamily: {
                        sans: ['Poppins', 'sans-serif'],
                    },
                },
            },
        }
    </script>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Poppins', sans-serif; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <main class="flex-1 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Header -->
        <div class="mb-6">
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">Documentos Pendientes de Verificación</h1>
            <p class="text-gray-600 dark:text-gray-400">Revisar y aprobar verificaciones de clientes</p>
        </div>

        <!-- Mensajes -->
        <?php if ($message): ?>
            <div class="mb-6 p-4 bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50 rounded-lg">
                <p class="text-green-800 dark:text-green-200 text-sm font-medium"><?= Helper::escape($message) ?></p>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="mb-6 p-4 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50 rounded-lg">
                <p class="text-red-800 dark:text-red-200 text-sm font-medium"><?= Helper::escape($error) ?></p>
            </div>
        <?php endif; ?>

        <?php if (empty($pending_docs)): ?>
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-12 border border-gray-200 dark:border-gray-700 text-center">
                <svg class="w-16 h-16 mx-auto text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">No hay documentos pendientes</h3>
                <p class="text-gray-600 dark:text-gray-400">Todos los documentos han sido revisados.</p>
            </div>
        <?php else: ?>
            <div class="space-y-6">
                <?php foreach ($pending_docs as $doc): ?>
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                            <!-- Datos Personales -->
                            <div>
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">
                                    <?= Helper::escape(trim(($doc['first_name'] ?? '') . ' ' . ($doc['last_name'] ?? ''))) ?>
                                </h3>
                                
                                <div class="space-y-3 mb-4">
                                    <div>
                                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Email</span>
                                        <p class="text-sm text-gray-900 dark:text-white"><?= Helper::escape($doc['email']) ?></p>
                                    </div>
                                    <div>
                                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">DNI</span>
                                        <p class="text-sm text-gray-900 dark:text-white"><?= Helper::escape($doc['dni'] ?? 'No ingresado') ?></p>
                                    </div>
                                    <div>
                                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Fecha de Nacimiento</span>
                                        <p class="text-sm text-gray-900 dark:text-white">
                                            <?= $doc['birth_date'] ? date('d/m/Y', strtotime($doc['birth_date'])) : 'No ingresado' ?>
                                        </p>
                                    </div>
                                </div>

                                <div class="mt-4">
                                    <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Domicilio</span>
                                    <div class="mt-1 p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                                        <?php
                                        $address_parts = array_filter([
                                            $doc['street'],
                                            $doc['number'],
                                            $doc['floor_dept'] ? 'Piso/Dpto: ' . $doc['floor_dept'] : null,
                                            $doc['postal_code'] ? 'CP: ' . $doc['postal_code'] : null,
                                            $doc['city'],
                                            $doc['country']
                                        ]);
                                        $address = implode(', ', $address_parts);
                                        ?>
                                        <p class="text-sm text-gray-900 dark:text-white">
                                            <?= $address ?: '<em class="text-gray-400">Sin domicilio registrado</em>' ?>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- Imágenes -->
                            <div>
                                <h4 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">Documentos</h4>
                                <div class="grid grid-cols-2 gap-3 mb-3">
                                    <div>
                                        <span class="text-xs text-gray-500 dark:text-gray-400">DNI Frente</span>
                                        <?php 
                                        $front_path = buildProfileImageUrl($doc['dni_front'] ?? '');
                                        if (!empty($doc['dni_front']) && $front_path !== '/assets/img/default-avatar.png'): 
                                        ?>
                                            <a href="<?= htmlspecialchars($front_path) ?>" target="_blank" class="block mt-1">
                                                <img src="<?= htmlspecialchars($front_path) ?>" alt="DNI Frente" class="w-full h-32 object-contain bg-gray-100 dark:bg-gray-700 rounded-lg border border-gray-300 dark:border-gray-600">
                                            </a>
                                        <?php else: ?>
                                            <div class="mt-1 p-3 bg-gray-100 dark:bg-gray-700 rounded-lg text-center text-xs text-gray-500 dark:text-gray-400">
                                                Falta archivo
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <span class="text-xs text-gray-500 dark:text-gray-400">DNI Dorso</span>
                                        <?php 
                                        $back_path = buildProfileImageUrl($doc['dni_back'] ?? '');
                                        if (!empty($doc['dni_back']) && $back_path !== '/assets/img/default-avatar.png'): 
                                        ?>
                                            <a href="<?= htmlspecialchars($back_path) ?>" target="_blank" class="block mt-1">
                                                <img src="<?= htmlspecialchars($back_path) ?>" alt="DNI Dorso" class="w-full h-32 object-contain bg-gray-100 dark:bg-gray-700 rounded-lg border border-gray-300 dark:border-gray-600">
                                            </a>
                                        <?php else: ?>
                                            <div class="mt-1 p-3 bg-gray-100 dark:bg-gray-700 rounded-lg text-center text-xs text-gray-500 dark:text-gray-400">
                                                Falta archivo
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Acciones -->
                            <div>
                                <form method="POST" class="h-full flex flex-col">
                                    <input type="hidden" name="user_id" value="<?= $doc['user_id'] ?>">
                                    
                                    <div class="mb-4">
                                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Comentario (opcional)
                                        </label>
                                        <textarea 
                                            name="comment" 
                                            rows="3"
                                            placeholder="Ej: DNI borroso, falta claridad..."
                                            class="w-full px-3 py-2 bg-gray-50 dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-900 dark:text-white placeholder-gray-500 dark:placeholder-gray-400 focus:ring-2 focus:ring-primary focus:border-transparent"
                                        ></textarea>
                                    </div>

                                    <div class="mt-auto space-y-2">
                                        <button 
                                            type="submit" 
                                            name="action" 
                                            value="approve"
                                            class="w-full px-4 py-2 bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg transition-colors"
                                        >
                                            ✓ Aprobar
                                        </button>
                                        <button 
                                            type="submit" 
                                            name="action" 
                                            value="reject"
                                            class="w-full px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-lg transition-colors"
                                        >
                                            ✗ Rechazar
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <footer class="mt-auto border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                &copy; <?= date('Y') ?> Belleza Baires - Todos los derechos reservados
            </p>
        </div>
    </footer>

    <script src="<?= $assets_path ?>/js/theme.js"></script>
</body>
</html>
