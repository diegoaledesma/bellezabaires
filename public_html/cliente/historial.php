<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;

// Obtener historial (turnos pasados)
$turnos = [];
try {
    $stmt = $db->prepare("
        SELECT 
            b.id,
            b.booking_time,
            b.status,
            s.service_name,
            p.first_name AS prof_first_name,
            p.last_name AS prof_last_name,
            p.profile_image_url AS prof_picture
        FROM bbp_bookings b
        JOIN bbp_services s ON b.service_id = s.id
        JOIN bbp_profiles_professionals p ON s.professional_user_id = p.user_id
        WHERE b.client_user_id = ? AND b.booking_time < NOW()
        ORDER BY b.booking_time DESC
    ");
    
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $turnos[] = $row;
        }
        $stmt->close();
    }
} catch (\Exception $e) {
    error_log("Error al obtener historial: " . $e->getMessage());
}

// Contar notificaciones
$notif_count = 0;

?>
<!DOCTYPE html>
<html lang="es" class="h-full scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial - Belleza Baires</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        if (typeof tailwind !== 'undefined') {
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
            };
        }
    </script>
    <style>
        @layer base {
            * {
                box-sizing: border-box;
            }
            body {
                font-family: 'Poppins', sans-serif;
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
            }
        }
        @layer components {
            .card-turno {
                @apply bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700;
            }
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    
    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <!-- Main Content -->
    <main class="flex-1 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2 flex items-center gap-3">
                <svg class="w-8 h-8 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                Historial de Turnos
            </h1>
            <p class="text-gray-600 dark:text-gray-400">
                Revisá tus citas pasadas y calificaciones
            </p>
        </div>

        <?php if (empty($turnos)): ?>
            <!-- Estado vacío -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-200 dark:border-gray-700 p-8 sm:p-12 text-center">
                <div class="inline-flex items-center justify-center w-20 h-20 sm:w-24 sm:h-24 rounded-full bg-gray-100 dark:bg-gray-700 mb-6">
                    <svg class="w-10 h-10 sm:w-12 sm:h-12 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 dark:text-white mb-2">
                    Aún no tenés turnos completados
                </h3>
                <p class="text-gray-600 dark:text-gray-400 mb-6">
                    Cuando completes un turno, aparecerá aquí en tu historial.
                </p>
                <a 
                    href="dashboard.php" 
                    class="inline-flex items-center justify-center px-6 py-3 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200 shadow-md hover:shadow-lg"
                >
                    Volver al Panel
                </a>
            </div>
        <?php else: ?>
            <!-- Lista de turnos -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach ($turnos as $t): 
                    $fecha = date('d/m/Y', strtotime($t['booking_time']));
                    $hora = date('H:i', strtotime($t['booking_time']));
                ?>
                    <div class="card-turno">
                        <div class="flex items-start gap-4">
                            <!-- Avatar del profesional -->
                            <div class="flex-shrink-0">
                                <img 
                                        <?php
                                        require_once __DIR__ . '/includes/image_helper.php';
                                        $prof_img = buildProfileImageUrl($t['prof_picture'] ?? '');
                                        ?>
                                    src="<?= $prof_img ?>" 
                                    class="w-14 h-14 rounded-full object-cover border-2 border-gray-200 dark:border-gray-700"
                                    alt="<?= Helper::escape($t['prof_first_name']) ?>"
                                    onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                                >
                            </div>
                            
                            <!-- Información -->
                            <div class="flex-1 min-w-0">
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-1 truncate">
                                    <?= Helper::escape($t['service_name']) ?>
                                </h3>
                                <p class="text-sm text-gray-600 dark:text-gray-400 mb-2">
                                    <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                    </svg>
                                    <?= Helper::escape($t['prof_first_name'] . ' ' . $t['prof_last_name']) ?>
                                </p>
                                <div class="flex items-center gap-3 text-sm text-gray-600 dark:text-gray-400 mb-3">
                                    <span class="flex items-center">
                                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                        </svg>
                                        <?= $fecha ?>
                                    </span>
                                    <span class="flex items-center">
                                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <?= $hora ?>
                                    </span>
                                </div>
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200 border border-gray-200 dark:border-gray-600">
                                    <?= ucfirst(str_replace('_', ' ', $t['status'])) ?>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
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
