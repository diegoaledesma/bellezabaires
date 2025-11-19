<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;

// Obtener favoritos
$favoritos = [];
try {
    $stmt = $db->prepare("
        SELECT 
            p.user_id AS prof_user_id,
            p.first_name,
            p.last_name,
            p.profile_image_url,
            p.company_name,
            p.city,
            p.zone
        FROM bbp_favoritos f
        JOIN bbp_profiles_professionals p ON f.professional_user_id = p.user_id
        WHERE f.client_user_id = ?
        ORDER BY f.created_at DESC
    ");
    
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $favoritos[] = $row;
        }
        $stmt->close();
    }
} catch (\Exception $e) {
    error_log("Error al obtener favoritos: " . $e->getMessage());
}

// Contar notificaciones
$notif_count = 0;

?>
<!DOCTYPE html>
<html lang="es" class="h-full scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Favoritos - Belleza Baires</title>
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
            .card-prof {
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
                <svg class="w-8 h-8 text-red-500" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
                </svg>
                Mis Favoritos
            </h1>
            <p class="text-gray-600 dark:text-gray-400">
                Profesionales que guardaste para acceso rápido
            </p>
        </div>

        <?php if (empty($favoritos)): ?>
            <!-- Estado vacío -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-200 dark:border-gray-700 p-8 sm:p-12 text-center">
                <div class="inline-flex items-center justify-center w-20 h-20 sm:w-24 sm:h-24 rounded-full bg-gray-100 dark:bg-gray-700 mb-6">
                    <svg class="w-10 h-10 sm:w-12 sm:h-12 text-gray-400 dark:text-gray-500" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-semibold text-gray-900 dark:text-white mb-2">
                    Aún no tenés profesionales favoritos
                </h3>
                <p class="text-gray-600 dark:text-gray-400 mb-6">
                    Guardá tus profesionales favoritos para encontrarlos fácilmente.
                </p>
                <a 
                    href="dashboard.php" 
                    class="inline-flex items-center justify-center px-6 py-3 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200 shadow-md hover:shadow-lg"
                >
                    Volver al Panel
                </a>
            </div>
        <?php else: ?>
            <!-- Lista de favoritos -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach ($favoritos as $f): ?>
                    <div class="card-prof">
                        <div class="flex items-start gap-4">
                            <!-- Avatar del profesional -->
                            <div class="flex-shrink-0">
                                <?php
                                require_once __DIR__ . '/includes/image_helper.php';
                                $prof_img = buildProfileImageUrl($f['profile_image_url'] ?? '');
                                ?>
                                <img 
                                    src="<?= $prof_img ?>" 
                                    class="w-16 h-16 rounded-full object-cover border-2 border-gray-200 dark:border-gray-700"
                                    alt="<?= Helper::escape($f['first_name']) ?>"
                                    onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                                >
                            </div>
                            
                            <!-- Información -->
                            <div class="flex-1 min-w-0">
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-1">
                                    <?= Helper::escape($f['first_name'] . ' ' . $f['last_name']) ?>
                                </h3>
                                <?php if (!empty($f['company_name'])): ?>
                                    <p class="text-sm text-gray-600 dark:text-gray-400 mb-2">
                                        <?= Helper::escape($f['company_name']) ?>
                                    </p>
                                <?php endif; ?>
                                <div class="flex items-center gap-2 mb-4">
                                    <svg class="w-4 h-4 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                    <span class="text-sm text-gray-600 dark:text-gray-400">
                                        <?= Helper::escape($f['city']) ?>
                                    </span>
                                    <?php if (!empty($f['zone'])): ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-primary/10 text-primary dark:bg-primary/20 dark:text-primary-light">
                                            <?= Helper::escape($f['zone']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <a 
                                    href="<?= defined('SITE_URL') ? SITE_URL : 'http://172.16.25.17:8080' ?>/public/index.php" 
                                    class="inline-flex items-center justify-center w-full px-4 py-2 bg-primary hover:bg-primary-dark text-white text-sm font-medium rounded-lg transition-colors duration-200"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Ver Perfil
                                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </a>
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
