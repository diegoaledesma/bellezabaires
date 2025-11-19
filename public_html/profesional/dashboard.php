<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;

// Verificar si tiene datos básicos
$db = Database::getInstance();
$stmt = $db->prepare("
    SELECT pp.*, u.email 
    FROM bbp_profiles_professionals pp 
    JOIN bbp_users u ON pp.user_id = u.id 
    WHERE pp.user_id = ?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$profile = $result->fetch_assoc() ?: [];
$stmt->close();

// Si no tiene datos básicos, redirigir a completar
if (empty($profile['first_name']) || empty($profile['dni'])) {
    $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
    header("Location: " . ($public_path ? rtrim($public_path, '/') . '/' : '/') . "complete-profile.php");
    exit;
}

// Contadores
$stmt = $db->prepare("SELECT COUNT(*) as total FROM bbp_services WHERE professional_user_id = ? AND is_active = 1");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$services_count = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
$stmt->close();

$current_month = date('Y-m-') . '01 00:00:00';
$stmt = $db->prepare("SELECT COUNT(*) as total FROM bbp_bookings WHERE professional_user_id = ? AND booking_time >= ?");
$stmt->bind_param("is", $user_id, $current_month);
$stmt->execute();
$bookings_month = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
$stmt->close();

// Obtener próximas citas
$stmt = $db->prepare("
    SELECT b.*, s.title as service_name, pc.first_name as client_name, pc.last_name as client_last_name
    FROM bbp_bookings b
    LEFT JOIN bbp_services s ON b.service_id = s.id
    LEFT JOIN bbp_profiles_clients pc ON b.client_user_id = pc.user_id
    WHERE b.professional_user_id = ? AND b.booking_time >= NOW()
    ORDER BY b.booking_time ASC
    LIMIT 5
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$upcoming_bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Profesional - Belleza Baires</title>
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
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Poppins', sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    
    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <!-- Main Content -->
    <main class="flex-1 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Welcome Header -->
        <div class="mb-8">
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">
                <?= Helper::escape($saludo) ?>, <?= Helper::escape($user_name) ?>
            </h1>
            <p class="text-gray-600 dark:text-gray-400">
                Gestioná tus servicios y citas desde aquí
            </p>
        </div>

        <!-- Dashboard Cards Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Card: Servicios -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700">
                <div class="flex items-center mb-4">
                    <div class="flex-shrink-0 w-12 h-12 bg-primary/10 dark:bg-primary/20 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Servicios</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Activos</p>
                    </div>
                </div>
                <p class="text-3xl font-bold text-gray-900 dark:text-white mb-4">
                    <?= $services_count ?>
                </p>
                <a 
                    href="servicios.php" 
                    class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Gestionar
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
            </div>

            <!-- Card: Turnos del Mes -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700">
                <div class="flex items-center mb-4">
                    <div class="flex-shrink-0 w-12 h-12 bg-primary/10 dark:bg-primary/20 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Turnos</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Este mes</p>
                    </div>
                </div>
                <p class="text-3xl font-bold text-gray-900 dark:text-white mb-4">
                    <?= $bookings_month ?>
                </p>
                <a 
                    href="calendario.php" 
                    class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Ver Calendario
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
            </div>

            <!-- Card: Calendario -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700">
                <div class="flex items-center mb-4">
                    <div class="flex-shrink-0 w-12 h-12 bg-primary/10 dark:bg-primary/20 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Calendario</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Gestionar agenda</p>
                    </div>
                </div>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-4">
                    Administrá tu disponibilidad y citas.
                </p>
                <a 
                    href="calendario.php" 
                    class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Abrir Calendario
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
            </div>

            <!-- Card: Perfil -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700">
                <div class="flex items-center mb-4">
                    <div class="flex-shrink-0 w-12 h-12 bg-primary/10 dark:bg-primary/20 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Mi Perfil</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Editar información</p>
                    </div>
                </div>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-4">
                    Actualizá tu información profesional.
                </p>
                <a 
                    href="perfil.php" 
                    class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Editar Perfil
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
            </div>
        </div>

        <!-- Próximas Citas -->
        <?php if (!empty($upcoming_bookings)): ?>
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700 mb-8">
            <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-4">Próximas Citas</h2>
            <div class="space-y-4">
                <?php foreach ($upcoming_bookings as $booking): ?>
                <div class="flex items-center justify-between p-4 bg-gray-50 dark:bg-gray-700/50 rounded-lg">
                    <div>
                        <p class="font-semibold text-gray-900 dark:text-white">
                            <?= Helper::escape($booking['service_name'] ?? 'Servicio') ?>
                        </p>
                        <p class="text-sm text-gray-600 dark:text-gray-400">
                            <?php if (!empty($booking['client_name'])): ?>
                                Cliente: <?= Helper::escape($booking['client_name'] . ' ' . ($booking['client_last_name'] ?? '')) ?>
                            <?php else: ?>
                                Cliente no especificado
                            <?php endif; ?>
                        </p>
                        <p class="text-sm text-gray-500 dark:text-gray-500">
                            <?= date('d/m/Y H:i', strtotime($booking['booking_time'])) ?>
                        </p>
                    </div>
                    <span class="px-3 py-1 text-xs font-medium rounded-full bg-primary/10 text-primary">
                        <?= ucfirst($booking['status'] ?? 'pendiente') ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

    </main>

    <!-- Footer -->
    <footer class="mt-auto border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                &copy; <?= date('Y') ?> Belleza Baires - Todos los derechos reservados
            </p>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="<?= $assets_path ?>/js/theme.js"></script>
</body>
</html>
