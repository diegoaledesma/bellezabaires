<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;

// Mensaje de éxito
$successMessage = '';
if (isset($_GET['success']) && $_GET['success'] === 'reserva_creada') {
    $successMessage = '¡Reserva creada exitosamente! Tu turno ha sido confirmado.';
}

// Filtros
$filterStatus = $_GET['status'] ?? 'all';
$searchQuery = trim($_GET['search'] ?? '');

// Obtener turnos del cliente
$turnos = [];
try {
    $stmt = $db->prepare("
        SELECT 
            b.id,
            b.booking_time,
            b.status,
            b.notes,
            b.professional_user_id,
            s.title AS service_name,
            s.price,
            s.duration,
            p.first_name AS prof_first_name,
            p.last_name AS prof_last_name,
            p.display_name AS prof_display_name,
            p.profile_image_url AS prof_picture,
            p.locality AS prof_locality,
            p.zone AS prof_zone
        FROM bbp_bookings b
        LEFT JOIN bbp_services s ON b.service_id = s.id
        LEFT JOIN bbp_profiles_professionals p ON b.professional_user_id = p.user_id
        WHERE b.client_user_id = ?
        AND (? = 'all' OR b.status = ?)
        AND (? = '' OR s.title LIKE ? OR CONCAT(p.first_name, ' ', p.last_name) LIKE ? OR p.display_name LIKE ?)
        ORDER BY 
            CASE 
                WHEN b.status = 'confirmed' AND b.booking_time >= NOW() THEN 1
                WHEN b.status = 'pending' AND b.booking_time >= NOW() THEN 2
                WHEN b.status = 'completed' THEN 3
                ELSE 4
            END,
            b.booking_time ASC
    ");
    
    $searchPattern = '%' . $searchQuery . '%';
    
    if ($stmt) {
        $stmt->bind_param("issssss", 
            $user_id,
            $filterStatus, $filterStatus,
            $searchQuery, $searchPattern, $searchPattern, $searchPattern
        );
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $turnos[] = $row;
        }
        $stmt->close();
    }
} catch (\Exception $e) {
    error_log("Error al obtener turnos: " . $e->getMessage());
}

// Contar turnos por estado (obtener todos para contar correctamente)
$counts = [
    'all' => 0,
    'confirmed' => 0,
    'pending' => 0,
    'completed' => 0,
    'cancelled' => 0,
];

try {
    $countStmt = $db->prepare("
        SELECT status, COUNT(*) as total
        FROM bbp_bookings
        WHERE client_user_id = ?
        GROUP BY status
    ");
    if ($countStmt) {
        $countStmt->bind_param("i", $user_id);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        while ($countRow = $countResult->fetch_assoc()) {
            $status = $countRow['status'];
            $total = (int)$countRow['total'];
            if (isset($counts[$status])) {
                $counts[$status] = $total;
            }
            $counts['all'] += $total;
        }
        $countStmt->close();
    }
} catch (\Exception $e) {
    error_log("Error al contar turnos: " . $e->getMessage());
    // Fallback: contar desde los turnos filtrados
    $counts['all'] = count($turnos);
    foreach ($turnos as $t) {
        if (isset($counts[$t['status']])) {
            $counts[$t['status']]++;
        }
    }
}

// Contar notificaciones
$notif_count = 0;

?>
<!DOCTYPE html>
<html lang="es" class="h-full scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Turnos - Belleza Baires</title>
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
                @apply bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700 overflow-hidden group;
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
            .card-turno:hover {
                transform: translateY(-4px);
                box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
                border-color: rgba(0, 129, 126, 0.3);
            }
            .dark .card-turno:hover {
                border-color: rgba(0, 165, 162, 0.5);
                box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3), 0 10px 10px -5px rgba(0, 0, 0, 0.2);
            }
        }
        @keyframes pulse-slow {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.7;
            }
        }
        .animate-pulse-slow {
            animation: pulse-slow 3s ease-in-out infinite;
        }
        @keyframes fade-in-up {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .animate-fade-in-up {
            animation: fade-in-up 0.5s ease-out forwards;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    
    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <!-- Main Content -->
    <main class="flex-1 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Header -->
        <div class="mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                <div>
                    <h1 class="text-3xl sm:text-4xl font-bold text-gray-900 dark:text-white mb-2">
                        Mis Turnos
                    </h1>
                    <p class="text-gray-600 dark:text-gray-400">
                        Gestioná tus citas y reservas
                    </p>
                </div>
                <?php if (!empty($turnos)): ?>
                    <div class="flex items-center gap-3">
                        <div class="flex items-center gap-2 px-4 py-2 bg-primary/10 dark:bg-primary/20 rounded-full">
                            <svg class="w-5 h-5 text-primary dark:text-primary-light" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                            </svg>
                            <span class="text-sm font-semibold text-primary dark:text-primary-light">
                                <?= count($turnos) ?> <?= count($turnos) === 1 ? 'turno' : 'turnos' ?>
                            </span>
                        </div>
                        <a 
                            href="<?= $index_path ?? '../index.php' ?>" 
                            class="hidden sm:flex items-center gap-2 px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-all duration-200 text-sm font-semibold shadow-md hover:shadow-lg transform hover:scale-105"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                            </svg>
                            Nuevo turno
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Filtros y Búsqueda -->
            <?php if (!empty($turnos) || !empty($searchQuery) || $filterStatus !== 'all'): ?>
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700 p-4 sm:p-6 mb-6">
                <!-- Barra de búsqueda -->
                <form method="GET" action="" class="mb-4">
                    <div class="relative">
                        <input 
                            type="text" 
                            name="search" 
                            value="<?= htmlspecialchars($searchQuery) ?>"
                            placeholder="Buscar por servicio o profesional..." 
                            class="w-full pl-12 pr-4 py-3 bg-gray-50 dark:bg-gray-700 border-2 border-gray-200 dark:border-gray-600 rounded-xl text-gray-900 dark:text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-all duration-200"
                        >
                        <svg class="absolute left-4 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                        <?php if ($filterStatus !== 'all'): ?>
                            <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus) ?>">
                        <?php endif; ?>
                        <?php if (!empty($searchQuery)): ?>
                            <button 
                                type="button"
                                onclick="window.location.href='mis-turnos.php<?= $filterStatus !== 'all' ? '?status=' . urlencode($filterStatus) : '' ?>'"
                                class="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors"
                                aria-label="Limpiar búsqueda"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                </svg>
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
                
                <!-- Filtros por estado -->
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-gray-700 dark:text-gray-300 mr-2">Filtrar:</span>
                    <a 
                        href="mis-turnos.php<?= !empty($searchQuery) ? '?search=' . urlencode($searchQuery) : '' ?>"
                        class="px-4 py-2 rounded-lg text-sm font-semibold transition-all duration-200 <?= $filterStatus === 'all' ? 'bg-primary text-white shadow-md' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600' ?>"
                    >
                        Todos (<?= $counts['all'] ?>)
                    </a>
                    <a 
                        href="mis-turnos.php?status=confirmed<?= !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : '' ?>"
                        class="px-4 py-2 rounded-lg text-sm font-semibold transition-all duration-200 flex items-center gap-2 <?= $filterStatus === 'confirmed' ? 'bg-green-500 text-white shadow-md' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600' ?>"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        Confirmados (<?= $counts['confirmed'] ?>)
                    </a>
                    <a 
                        href="mis-turnos.php?status=pending<?= !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : '' ?>"
                        class="px-4 py-2 rounded-lg text-sm font-semibold transition-all duration-200 flex items-center gap-2 <?= $filterStatus === 'pending' ? 'bg-yellow-500 text-white shadow-md' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600' ?>"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        Pendientes (<?= $counts['pending'] ?>)
                    </a>
                    <a 
                        href="mis-turnos.php?status=completed<?= !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : '' ?>"
                        class="px-4 py-2 rounded-lg text-sm font-semibold transition-all duration-200 flex items-center gap-2 <?= $filterStatus === 'completed' ? 'bg-blue-500 text-white shadow-md' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600' ?>"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                        Completados (<?= $counts['completed'] ?>)
                    </a>
                    <a 
                        href="mis-turnos.php?status=cancelled<?= !empty($searchQuery) ? '&search=' . urlencode($searchQuery) : '' ?>"
                        class="px-4 py-2 rounded-lg text-sm font-semibold transition-all duration-200 flex items-center gap-2 <?= $filterStatus === 'cancelled' ? 'bg-red-500 text-white shadow-md' : 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600' ?>"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        Cancelados (<?= $counts['cancelled'] ?>)
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Mensaje de éxito -->
            <?php if (!empty($successMessage)): ?>
                <div id="success-message" class="mb-6 p-4 rounded-xl bg-gradient-to-r from-green-50 to-emerald-50 dark:from-green-900/30 dark:to-emerald-900/30 border-2 border-green-200 dark:border-green-800 shadow-lg animate-slide-down" role="alert">
                    <div class="flex items-start gap-3">
                        <div class="flex-shrink-0">
                            <div class="w-10 h-10 rounded-full bg-green-500 flex items-center justify-center">
                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                            </div>
                        </div>
                        <div class="flex-1">
                            <h3 class="text-base font-bold text-green-900 dark:text-green-100 mb-1">
                                ¡Reserva confirmada!
                            </h3>
                            <p class="text-sm text-green-800 dark:text-green-200">
                                <?= Helper::escape($successMessage) ?>
                            </p>
                        </div>
                        <button 
                            onclick="document.getElementById('success-message').classList.add('hidden')"
                            class="flex-shrink-0 text-green-600 dark:text-green-400 hover:text-green-800 dark:hover:text-green-200 transition-colors"
                            aria-label="Cerrar mensaje"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if (empty($turnos)): ?>
            <!-- Estado vacío -->
            <div class="bg-gradient-to-br from-white to-gray-50 dark:from-gray-800 dark:to-gray-900 rounded-2xl shadow-xl border-2 border-gray-200 dark:border-gray-700 p-8 sm:p-12 md:p-16 text-center">
                <div class="inline-flex items-center justify-center w-24 h-24 sm:w-28 sm:h-28 rounded-full bg-gradient-to-br from-primary/20 to-primary/10 dark:from-primary/30 dark:to-primary/20 mb-6 animate-pulse-slow">
                    <svg class="w-12 h-12 sm:w-14 sm:h-14 text-primary dark:text-primary-light" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                </div>
                <?php if (!empty($searchQuery) || $filterStatus !== 'all'): ?>
                    <h3 class="text-2xl font-bold text-gray-900 dark:text-white mb-3">
                        No se encontraron turnos
                    </h3>
                    <p class="text-gray-600 dark:text-gray-400 mb-8 max-w-md mx-auto">
                        No hay turnos que coincidan con tu búsqueda o filtro seleccionado.
                    </p>
                    <a 
                        href="mis-turnos.php" 
                        class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 text-sm font-semibold rounded-lg transition-all duration-200 shadow-sm hover:shadow-md"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        Limpiar filtros
                    </a>
                <?php else: ?>
                    <h3 class="text-2xl font-bold text-gray-900 dark:text-white mb-3">
                        Aún no tenés turnos reservados
                    </h3>
                    <p class="text-gray-600 dark:text-gray-400 mb-8 max-w-md mx-auto">
                        Cuando reserves un turno, aparecerá aquí. Explorá nuestros servicios y profesionales disponibles.
                    </p>
                    <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
                        <a 
                            href="<?= $index_path ?? '../index.php' ?>" 
                            class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-primary hover:bg-primary-dark text-white text-sm font-semibold rounded-lg transition-all duration-200 shadow-md hover:shadow-lg transform hover:scale-105"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            Buscar Servicios
                        </a>
                        <a 
                            href="dashboard.php" 
                            class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 text-sm font-semibold rounded-lg transition-all duration-200 shadow-sm hover:shadow-md"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Volver al Panel
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- Lista de turnos -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach ($turnos as $index => $t):
                    $animationDelay = $index * 0.1; 
                    $bookingDateTime = new DateTime($t['booking_time']);
                    $now = new DateTime();
                    $isPast = $bookingDateTime < $now;
                    $isToday = $bookingDateTime->format('Y-m-d') === $now->format('Y-m-d');
                    $isTomorrow = $bookingDateTime->format('Y-m-d') === $now->modify('+1 day')->format('Y-m-d');
                    $now = new DateTime(); // Reset
                    
                    $fecha = $bookingDateTime->format('d/m/Y');
                    $hora = $bookingDateTime->format('H:i');
                    $diaSemana = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'][(int)$bookingDateTime->format('w')];
                    
                    // Calcular días hasta el turno
                    $diff = $now->diff($bookingDateTime);
                    $diasHasta = $diff->days;
                    if ($isPast) {
                        $diasTexto = 'Pasado';
                    } elseif ($isToday) {
                        $diasTexto = 'Hoy';
                    } elseif ($isTomorrow) {
                        $diasTexto = 'Mañana';
                    } elseif ($diasHasta <= 7) {
                        $diasTexto = "En $diasHasta " . ($diasHasta === 1 ? 'día' : 'días');
                    } else {
                        $diasTexto = "En $diasHasta días";
                    }
                    
                    $statusClass = match($t['status']) {
                        'confirmed' => 'bg-green-500 text-white',
                        'pending' => 'bg-yellow-500 text-white',
                        'completed' => 'bg-blue-500 text-white',
                        'cancelled' => 'bg-red-500 text-white',
                        default => 'bg-gray-500 text-white',
                    };
                    
                    $statusText = match($t['status']) {
                        'confirmed' => 'Confirmado',
                        'pending' => 'Pendiente',
                        'completed' => 'Completado',
                        'cancelled' => 'Cancelado',
                        default => ucfirst($t['status']),
                    };
                    
                    $statusIcon = match($t['status']) {
                        'confirmed' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>',
                        'pending' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>',
                        'completed' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>',
                        'cancelled' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>',
                        default => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>',
                    };
                    
                    require_once __DIR__ . '/includes/image_helper.php';
                    $prof_img = buildProfileImageUrl($t['prof_picture'] ?? '');
                    $prof_name = !empty($t['prof_display_name']) ? $t['prof_display_name'] : trim($t['prof_first_name'] . ' ' . $t['prof_last_name']);
                    $prof_location = trim(($t['prof_locality'] ?? '') . ($t['prof_zone'] ? ', ' . $t['prof_zone'] : ''));
                ?>
                    <div class="card-turno animate-fade-in-up" style="animation-delay: <?= $animationDelay ?>s; opacity: 0;">
                        <!-- Header con estado -->
                        <div class="relative bg-gradient-to-r from-primary/10 via-primary/5 to-transparent dark:from-primary/20 dark:via-primary/10 p-4 border-b border-gray-200 dark:border-gray-700">
                            <div class="flex items-center justify-between mb-2">
                                <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold <?= $statusClass ?> shadow-sm">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <?= $statusIcon ?>
                                    </svg>
                                    <?= $statusText ?>
                                </span>
                                <?php if ($isToday): ?>
                                    <span class="px-2.5 py-1 bg-orange-100 dark:bg-orange-900/30 text-orange-700 dark:text-orange-300 rounded-full text-xs font-semibold">
                                        Hoy
                                    </span>
                                <?php elseif ($isTomorrow): ?>
                                    <span class="px-2.5 py-1 bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 rounded-full text-xs font-semibold">
                                        Mañana
                                    </span>
                                <?php endif; ?>
                            </div>
                            <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-1 line-clamp-2 group-hover:text-primary dark:group-hover:text-primary-light transition-colors">
                                <?= Helper::escape($t['service_name'] ?: 'Servicio') ?>
                            </h3>
                        </div>
                        
                        <!-- Body -->
                        <div class="p-5">
                            <!-- Profesional -->
                            <div class="flex items-center gap-3 mb-4">
                                <div class="relative flex-shrink-0">
                                    <img 
                                        src="<?= $prof_img ?>" 
                                        class="w-12 h-12 rounded-full object-cover border-2 border-gray-200 dark:border-gray-700 ring-2 ring-white dark:ring-gray-800"
                                        alt="<?= Helper::escape($prof_name) ?>"
                                        onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                                    >
                                    <?php if ($t['status'] === 'confirmed' && !$isPast): ?>
                                        <div class="absolute -bottom-1 -right-1 w-4 h-4 bg-green-500 rounded-full border-2 border-white dark:border-gray-800"></div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">
                                        <?= Helper::escape($prof_name) ?>
                                    </p>
                                    <?php if (!empty($prof_location)): ?>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 truncate flex items-center gap-1">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                            </svg>
                                            <?= Helper::escape($prof_location) ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Fecha y Hora -->
                            <div class="bg-gray-50 dark:bg-gray-700/50 rounded-xl p-4 mb-4">
                                <div class="flex items-center justify-between mb-2">
                                    <div class="flex items-center gap-2">
                                        <div class="w-10 h-10 rounded-lg bg-primary/10 dark:bg-primary/20 flex items-center justify-center">
                                            <svg class="w-5 h-5 text-primary dark:text-primary-light" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                            </svg>
                                        </div>
                                        <div>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">Fecha</p>
                                            <p class="text-sm font-bold text-gray-900 dark:text-white">
                                                <?= $diaSemana ?>, <?= $fecha ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <div class="w-10 h-10 rounded-lg bg-primary/10 dark:bg-primary/20 flex items-center justify-center">
                                            <svg class="w-5 h-5 text-primary dark:text-primary-light" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                        </div>
                                        <div>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">Hora</p>
                                            <p class="text-sm font-bold text-gray-900 dark:text-white">
                                                <?= $hora ?>
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <div class="pt-3 border-t border-gray-200 dark:border-gray-600">
                                    <p class="text-xs font-semibold text-gray-600 dark:text-gray-400">
                                        <?= $diasTexto ?>
                                    </p>
                                </div>
                            </div>
                            
                            <!-- Precio y Duración -->
                            <?php if (!empty($t['price']) || !empty($t['duration'])): ?>
                                <div class="flex items-center gap-4 mb-4">
                                    <?php if (!empty($t['price'])): ?>
                                        <div class="flex-1">
                                            <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">Precio</p>
                                            <p class="text-lg font-bold text-primary dark:text-primary-light">
                                                $<?= number_format((float)$t['price'], 0, ',', '.') ?>
                                            </p>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($t['duration'])): ?>
                                        <div class="flex-1">
                                            <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">Duración</p>
                                            <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                                <?= (int)$t['duration'] ?> min
                                            </p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Footer con acciones -->
                        <div class="px-5 pb-5 pt-0 border-t border-gray-200 dark:border-gray-700">
                            <div class="flex gap-2 mt-4">
                                <a 
                                    href="../profesional/public-profile.php?id=<?= (int)($t['professional_user_id'] ?? 0) ?>" 
                                    class="flex-1 px-4 py-2.5 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-lg transition-all duration-200 text-center text-sm font-semibold shadow-sm hover:shadow-md flex items-center justify-center gap-2"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                    </svg>
                                    Ver perfil
                                </a>
                                <?php if ($t['status'] === 'confirmed' && !$isPast): ?>
                                    <button 
                                        onclick="if(confirm('¿Estás seguro de que deseas cancelar este turno?')) { alert('Función de cancelación próximamente disponible'); }"
                                        class="px-4 py-2.5 border-2 border-red-300 dark:border-red-700 text-red-600 dark:text-red-400 rounded-lg hover:bg-red-50 dark:hover:bg-red-900/20 hover:border-red-400 dark:hover:border-red-600 transition-all duration-200 text-sm font-semibold flex items-center justify-center gap-2 transform hover:scale-105 active:scale-95"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                        <span class="hidden sm:inline">Cancelar</span>
                                    </button>
                                <?php endif; ?>
                                <?php if ($isToday && $t['status'] === 'confirmed'): ?>
                                    <button 
                                        onclick="alert('Recordatorio: Tu turno es hoy a las <?= $hora ?>')"
                                        class="px-4 py-2.5 bg-orange-500 hover:bg-orange-600 text-white rounded-lg transition-all duration-200 text-sm font-semibold shadow-md hover:shadow-lg flex items-center justify-center gap-2 transform hover:scale-105 active:scale-95"
                                        title="Recordatorio"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
                                        </svg>
                                        <span class="hidden sm:inline">Recordatorio</span>
                                    </button>
                                <?php endif; ?>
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
    <script>
        // Auto-ocultar mensaje de éxito después de 5 segundos
        document.addEventListener('DOMContentLoaded', function() {
            const successMessage = document.getElementById('success-message');
            if (successMessage) {
                setTimeout(function() {
                    successMessage.style.transition = 'opacity 0.5s ease-out';
                    successMessage.style.opacity = '0';
                    setTimeout(function() {
                        successMessage.classList.add('hidden');
                    }, 500);
                }, 5000);
            }
        });
    </script>
    <style>
        @keyframes slide-down {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .animate-slide-down {
            animation: slide-down 0.3s ease-out;
        }
    </style>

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
