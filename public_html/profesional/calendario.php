<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

$message = $error = '';

// Cargar citas (plataforma + personales)
$events = [];
$colors = [
    'pending' => '#ffc107',
    'confirmed' => '#00817e',
    'completed' => '#28a745',
    'cancelled' => '#dc3545',
    'personal' => '#6c757d'
];

$db = Database::getInstance();

// Citas de la plataforma
$stmt = $db->query("SHOW TABLES LIKE 'bbp_bookings'");
if ($stmt && $stmt->num_rows > 0) {
    $sql = "
        SELECT b.id, 
               b.booking_time AS start, 
               DATE_ADD(b.booking_time, INTERVAL COALESCE(s.duration, 60) MINUTE) AS end,
               COALESCE(s.title, 'Servicio') AS title,
               'pagado' AS type, 
               b.status
        FROM bbp_bookings b
        LEFT JOIN bbp_services s ON b.service_id = s.id
        WHERE b.professional_user_id = ?
    ";
    $stmt = $db->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $events[] = [
            'id' => 'booking_' . $row['id'],
            'title' => $row['title'],
            'start' => $row['start'],
            'end' => $row['end'],
            'color' => $colors[$row['status']] ?? '#17a2b8',
            'editable' => false,
            'type' => 'booking'
        ];
    }
    $stmt->close();
}

// Citas personales
$stmt = $db->query("SHOW TABLES LIKE 'bbp_personal_appointments'");
if ($stmt && $stmt->num_rows > 0) {
    $sql = "SELECT * FROM bbp_personal_appointments WHERE professional_user_id = ?";
    $stmt = $db->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $events[] = [
            'id' => 'personal_' . $row['id'],
            'title' => $row['title'],
            'start' => $row['start_datetime'],
            'end' => $row['end_datetime'],
            'color' => $colors['personal'],
            'editable' => true,
            'type' => 'personal'
        ];
    }
    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Agenda - Belleza Baires</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css" rel="stylesheet">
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
        .fc {
            margin-top: 20px;
        }
        .fc .fc-toolbar-title,
        .fc .fc-button,
        .fc .fc-col-header-cell-cushion,
        .fc .fc-timegrid-axis-cushion,
        .fc .fc-daygrid-day-number,
        .fc .fc-timegrid-slot-label {
            font-family: 'Poppins', sans-serif !important;
            font-weight: 500 !important;
        }
        .fc .fc-col-header-cell {
            background-color: #00817e !important;
            color: white !important;
            font-weight: 600 !important;
        }
        .fc .fc-col-header-cell .fc-col-header-cell-cushion {
            color: white !important;
            font-weight: 600 !important;
            padding: 8px !important;
        }
        .fc .fc-button-primary {
            background-color: #00817e !important;
            border-color: #00817e !important;
        }
        .fc .fc-button-primary:hover {
            background-color: #006d6a !important;
            border-color: #006d6a !important;
        }
        .fc .fc-button-primary:disabled {
            background-color: #00817e !important;
            border-color: #00817e !important;
            opacity: 0.5;
        }
        .dark .fc {
            color: #e5e7eb;
        }
        .dark .fc .fc-daygrid-day-frame {
            background-color: #1f2937;
        }
        .dark .fc .fc-timegrid-slot {
            background-color: #1f2937;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    
    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <!-- Main Content -->
    <main class="flex-1 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Header -->
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">Mi Agenda</h1>
                <p class="text-gray-600 dark:text-gray-400">Gestioná tus citas y disponibilidad</p>
            </div>
            <button 
                onclick="document.getElementById('newAppointmentModal').classList.remove('hidden')"
                class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors font-medium flex items-center space-x-2"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                <span>Nueva Cita</span>
            </button>
        </div>

        <!-- Calendar -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
            <div id="calendar"></div>
        </div>
    </main>

    <!-- Modal Nueva Cita -->
    <div id="newAppointmentModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <form method="POST" action="add_personal_appointment.php" class="p-6">
                <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Nueva Cita Personal</h2>
                    <button 
                        type="button" 
                        onclick="document.getElementById('newAppointmentModal').classList.add('hidden')"
                        class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
                
                <div class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Título</label>
                            <input 
                                type="text" 
                                name="title" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Cliente (opcional)</label>
                            <input 
                                type="text" 
                                name="client"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Fecha</label>
                            <input 
                                type="date" 
                                name="date" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Hora Inicio</label>
                            <input 
                                type="time" 
                                name="time_start" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Hora Fin</label>
                            <input 
                                type="time" 
                                name="time_end" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Detalles</label>
                        <textarea 
                            name="details" 
                            rows="3"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        ></textarea>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Recordatorio por email</label>
                        <select 
                            name="reminder_hours"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        >
                            <option value="0">Sin recordatorio</option>
                            <option value="1">1 hora antes</option>
                            <option value="2">2 horas antes</option>
                            <option value="24">1 día antes</option>
                            <option value="48">2 días antes</option>
                        </select>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-4 mt-6">
                    <button 
                        type="button" 
                        onclick="document.getElementById('newAppointmentModal').classList.add('hidden')"
                        class="px-6 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                    >
                        Cancelar
                    </button>
                    <button 
                        type="submit" 
                        class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors font-medium"
                    >
                        Guardar Cita
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Footer -->
    <footer class="mt-auto border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                &copy; <?= date('Y') ?> Belleza Baires - Todos los derechos reservados
            </p>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
    <script src="<?= $assets_path ?>/js/theme.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const calendarEl = document.getElementById('calendar');
            const calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'timeGridWeek',
                locale: 'es',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                buttonText: {
                    today: 'Hoy',
                    month: 'Mes',
                    week: 'Semana',
                    day: 'Día'
                },
                allDaySlot: false,
                events: <?= json_encode($events) ?>,
                editable: true,
                selectable: true,
                selectOverlap: false,
                select: function(info) {
                    const date = info.startStr.split('T')[0];
                    const startTime = info.startStr.split('T')[1] ? info.startStr.split('T')[1].slice(0,5) : '';
                    const endTime = info.endStr && info.endStr.split('T')[1] ? info.endStr.split('T')[1].slice(0,5) : '';
                    
                    const dateInput = document.querySelector('[name="date"]');
                    const startInput = document.querySelector('[name="time_start"]');
                    const endInput = document.querySelector('[name="time_end"]');
                    
                    if (dateInput) dateInput.value = date;
                    if (startInput) startInput.value = startTime;
                    if (endInput) endInput.value = endTime || startTime;
                    
                    document.getElementById('newAppointmentModal').classList.remove('hidden');
                    calendar.unselect();
                }
            });
            calendar.render();
        });

        // El theme toggle está manejado por el navbar
    </script>
</body>
</html>
