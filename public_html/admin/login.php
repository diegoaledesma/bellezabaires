<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;
use App\Helpers\JwtAuthHelper;

Security::setSecurityHeaders();

$message = $error = '';

// Si ya está logueado como admin
try {
    $user = JwtAuthHelper::requireRole('admin', false);
    if ($user) {
        $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
        header("Location: " . ($public_path ? rtrim($public_path, '/') . '/' : '/') . "admin/dashboard.php");
        exit;
    }
} catch (\Exception $e) {
    // No está autenticado, continuar con el login
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = "Por favor completa todos los campos.";
    } else {
        try {
            $db = Database::getInstance();
            $stmt = $db->prepare("SELECT id, email, password_hash, role FROM bbp_users WHERE email = ? AND role = 'admin'");
            
            if ($stmt) {
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();
                $user = $result->fetch_assoc();
                $stmt->close();

                if ($user && password_verify($password, $user['password_hash'])) {
                    // Crear token JWT
                    JwtAuthHelper::setToken($user['id'], $user['email'], $user['role']);

                    $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                    header("Location: " . ($public_path ? rtrim($public_path, '/') . '/' : '/') . "admin/dashboard.php");
                    exit;
                } else {
                    $error = "Credenciales incorrectas.";
                }
            } else {
                $error = "Error en la base de datos.";
            }
        } catch (\Exception $e) {
            error_log("Error en login admin: " . $e->getMessage());
            $error = "Error al procesar la solicitud.";
        }
    }
}

$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
$assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'assets';
?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Administrativo - Belleza Baires</title>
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
<body class="min-h-screen bg-gradient-to-br from-primary via-primary-dark to-primary bg-gray-50 dark:bg-gray-900 flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl p-8 border border-gray-200 dark:border-gray-700">
            <!-- Logo -->
            <div class="text-center mb-8">
                <img 
                    src="<?= $assets_path ?>/img/logo.png" 
                    alt="Belleza Baires" 
                    class="h-16 mx-auto mb-4 object-contain"
                    onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/logo-blanco.png'"
                >
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Panel Administrativo</h1>
                <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">Acceso restringido</p>
            </div>

            <!-- Mensajes -->
            <?php if ($error): ?>
                <div class="mb-6 p-4 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50 rounded-lg">
                    <p class="text-red-800 dark:text-red-200 text-sm font-medium"><?= Helper::escape($error) ?></p>
                </div>
            <?php endif; ?>
            
            <?php if ($message): ?>
                <div class="mb-6 p-4 bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50 rounded-lg">
                    <p class="text-green-800 dark:text-green-200 text-sm font-medium"><?= Helper::escape($message) ?></p>
                </div>
            <?php endif; ?>

            <!-- Formulario -->
            <form method="POST" class="space-y-6">
                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                        Email
                    </label>
                    <input 
                        type="email" 
                        name="email" 
                        id="email" 
                        required
                        class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-900 dark:text-white placeholder-gray-500 dark:placeholder-gray-400 focus:ring-2 focus:ring-primary focus:border-transparent transition-colors"
                        placeholder="admin@bellezabaires.com.ar"
                        autocomplete="email"
                    >
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                        Contraseña
                    </label>
                    <input 
                        type="password" 
                        name="password" 
                        id="password" 
                        required
                        class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-900 dark:text-white placeholder-gray-500 dark:placeholder-gray-400 focus:ring-2 focus:ring-primary focus:border-transparent transition-colors"
                        placeholder="••••••••"
                        autocomplete="current-password"
                    >
                </div>

                <button 
                    type="submit" 
                    class="w-full px-4 py-3 bg-primary hover:bg-primary-dark text-white font-semibold rounded-lg transition-colors duration-200 shadow-lg hover:shadow-xl"
                >
                    Ingresar al Panel
                </button>
            </form>

            <div class="mt-6 text-center">
                <?php
                $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                $login_url = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'login.php';
                ?>
                <a href="<?= $login_url ?>" class="text-sm text-gray-600 dark:text-gray-400 hover:text-primary dark:hover:text-primary-light transition-colors">
                    ← Volver al login principal
                </a>
            </div>
        </div>
    </div>

    <script src="<?= $assets_path ?>/js/theme.js"></script>
</body>
</html>
