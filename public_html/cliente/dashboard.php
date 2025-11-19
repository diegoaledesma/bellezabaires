<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;

// Obtener estadísticas del cliente
$db = Database::getInstance();

// Contador de turnos próximos (pendientes y confirmados)
$stmt = $db->prepare("
    SELECT COUNT(*) as total 
    FROM bbp_bookings 
    WHERE client_user_id = ? 
    AND booking_time >= NOW() 
    AND status IN ('pending', 'confirmed')
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$upcoming_count = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
$stmt->close();

// Contador de turnos del mes actual
$current_month = date('Y-m-') . '01 00:00:00';
$stmt = $db->prepare("
    SELECT COUNT(*) as total 
    FROM bbp_bookings 
    WHERE client_user_id = ? 
    AND booking_time >= ? 
    AND status != 'cancelled'
");
$stmt->bind_param("is", $user_id, $current_month);
$stmt->execute();
$bookings_month = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
$stmt->close();

// Contador de favoritos
$stmt = $db->prepare("SELECT COUNT(*) as total FROM bbp_favoritos WHERE client_user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$favorites_count = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
$stmt->close();

// Obtener próximas citas (máximo 5)
$stmt = $db->prepare("
    SELECT 
        b.id,
        b.booking_time,
        b.status,
        b.notes,
        s.title as service_name,
        s.price,
        pp.display_name as professional_name,
        pp.first_name as prof_first_name,
        pp.last_name as prof_last_name,
        pp.profile_image_url as prof_image,
        pp.zone as prof_zone,
        pp.locality as prof_locality
    FROM bbp_bookings b
    LEFT JOIN bbp_services s ON b.service_id = s.id
    LEFT JOIN bbp_profiles_professionals pp ON b.professional_user_id = pp.user_id
    WHERE b.client_user_id = ? 
    AND b.booking_time >= NOW() 
    AND b.status IN ('pending', 'confirmed')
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
    <title>Panel de Cliente - Belleza Baires</title>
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
                Gestioná tus citas y servicios desde aquí
            </p>
        </div>

        <!-- Dashboard Cards Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Card: Mis Turnos -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700">
                <div class="flex items-center mb-4">
                    <div class="flex-shrink-0 w-12 h-12 bg-primary/10 dark:bg-primary/20 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Mis Turnos</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Próximas citas</p>
                    </div>
                </div>
                <p class="text-3xl font-bold text-gray-900 dark:text-white mb-4">
                    <?= $upcoming_count ?>
                </p>
                <a 
                    href="mis-turnos.php" 
                    class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Ver Turnos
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
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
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
                    href="mis-turnos.php" 
                    class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Ver Todos
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
            </div>

            <!-- Card: Historial -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700">
                <div class="flex items-center mb-4">
                    <div class="flex-shrink-0 w-12 h-12 bg-primary/10 dark:bg-primary/20 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Historial</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Citas pasadas</p>
                    </div>
                </div>
                <p class="text-gray-600 dark:text-gray-400 text-sm mb-4">
                    Revisá tus citas pasadas y calificaciones.
                </p>
                <a 
                    href="historial.php" 
                    class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Ver Historial
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
            </div>

            <!-- Card: Favoritos -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700">
                <div class="flex items-center mb-4">
                    <div class="flex-shrink-0 w-12 h-12 bg-primary/10 dark:bg-primary/20 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Favoritos</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Profesionales guardados</p>
                    </div>
                </div>
                <p class="text-3xl font-bold text-gray-900 dark:text-white mb-4">
                    <?= $favorites_count ?>
                </p>
                <a 
                    href="favoritos.php" 
                    class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Ver Favoritos
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
            </div>
        </div>

        <!-- Próximas Citas -->
        <?php if (!empty($upcoming_bookings)): ?>
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700 mb-8">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">Próximas Citas</h2>
                <a 
                    href="mis-turnos.php" 
                    class="text-sm text-primary hover:text-primary-dark font-medium"
                >
                    Ver todas
                </a>
            </div>
            <div class="space-y-4">
                <?php foreach ($upcoming_bookings as $booking): 
                    $prof_name = !empty($booking['professional_name']) 
                        ? $booking['professional_name'] 
                        : trim(($booking['prof_first_name'] ?? '') . ' ' . ($booking['prof_last_name'] ?? ''));
                    if (empty($prof_name)) {
                        $prof_name = 'Profesional';
                    }
                    $prof_image = !empty($booking['prof_image']) 
                        ? buildProfileImageUrl($booking['prof_image']) 
                        : $assets_path . '/img/default-avatar.png';
                    $service_name = $booking['service_name'] ?? 'Servicio';
                    $booking_date = date('d/m/Y', strtotime($booking['booking_time']));
                    $booking_time = date('H:i', strtotime($booking['booking_time']));
                    $status = $booking['status'] ?? 'pending';
                    $status_labels = [
                        'pending' => 'Pendiente',
                        'confirmed' => 'Confirmado',
                        'completed' => 'Completado',
                        'cancelled' => 'Cancelado'
                    ];
                    $status_colors = [
                        'pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
                        'confirmed' => 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
                        'completed' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
                        'cancelled' => 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300'
                    ];
                ?>
                <div class="flex items-center justify-between p-4 bg-gray-50 dark:bg-gray-700/50 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                    <div class="flex items-center space-x-4 flex-1">
                        <img 
                            src="<?= Helper::escape($prof_image) ?>" 
                            alt="<?= Helper::escape($prof_name) ?>"
                            class="w-12 h-12 rounded-full object-cover border-2 border-gray-200 dark:border-gray-600"
                        >
                        <div class="flex-1">
                            <p class="font-semibold text-gray-900 dark:text-white">
                                <?= Helper::escape($service_name) ?>
                            </p>
                            <p class="text-sm text-gray-600 dark:text-gray-400">
                                <?= Helper::escape($prof_name) ?>
                                <?php if (!empty($booking['prof_zone']) || !empty($booking['prof_locality'])): ?>
                                    <span class="text-gray-500">•</span>
                                    <?= Helper::escape(trim(($booking['prof_locality'] ?? '') . ', ' . ($booking['prof_zone'] ?? ''), ', ')) ?>
                                <?php endif; ?>
                            </p>
                            <p class="text-sm text-gray-500 dark:text-gray-500 mt-1">
                                <svg class="w-4 h-4 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                </svg>
                                <?= $booking_date ?> 
                                <svg class="w-4 h-4 inline-block mr-1 ml-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                <?= $booking_time ?>
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-3">
                        <span class="px-3 py-1 text-xs font-medium rounded-full <?= $status_colors[$status] ?? $status_colors['pending'] ?>">
                            <?= $status_labels[$status] ?? ucfirst($status) ?>
                        </span>
                        <?php if (!empty($booking['price'])): ?>
                            <span class="text-sm font-semibold text-gray-900 dark:text-white">
                                $<?= number_format((float)$booking['price'], 2, ',', '.') ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700 mb-8">
            <div class="text-center py-8">
                <svg class="w-16 h-16 mx-auto text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                </svg>
                <p class="text-gray-600 dark:text-gray-400 mb-4">No tenés citas próximas</p>
                <a 
                    href="<?= $index_path ?>" 
                    class="inline-flex items-center px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                >
                    Buscar Servicios
                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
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

    <!-- Chat OnWebChat -->
    <script type='text/javascript'>
    var onWebChat={ar:[], set: function(a,b){if (typeof onWebChat_==='undefined'){this.ar.push([a,b]);}else{onWebChat_.set(a,b);}},get:function(a){return(onWebChat_.get(a));},
    w:(function(){ var ga=document.createElement('script'); ga.type = 'text/javascript';
    ga.async=1;ga.src=('https:'==document.location.protocol?'https:':'http:') + 
    '//www.onwebchat.com/clientchat/3e6aedb22ab432c02055188ba42317c4';var s=
    document.getElementsByTagName('script')[0];s.parentNode.insertBefore(ga,s);})()}
    </script>
</body>
</html>
