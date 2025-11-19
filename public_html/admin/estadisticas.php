<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;

$db = Database::getInstance();

// Obtener estadísticas detalladas
$stats = [];
try {
    // Usuarios por rol
    $result = $db->query("SELECT role, COUNT(*) as total FROM bbp_users GROUP BY role");
    $stats['by_role'] = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $stats['by_role'][$row['role']] = (int)$row['total'];
        }
        $result->close();
    }

    // Verificaciones por estado (usando los valores correctos del enum: pending, approved, rejected)
    $result = $db->query("SELECT status, COUNT(*) as total FROM bbp_verification_docs GROUP BY status");
    $stats['verifications'] = [
        'pending' => 0,
        'approved' => 0,
        'rejected' => 0
    ];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $status = $row['status'];
            if (isset($stats['verifications'][$status])) {
                $stats['verifications'][$status] = (int)$row['total'];
            }
        }
        $result->close();
    }

    // Turnos por mes (últimos 6 meses)
    $result = $db->query("
        SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as total 
        FROM bbp_bookings 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY month 
        ORDER BY month ASC
    ");
    $stats['bookings_by_month'] = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $stats['bookings_by_month'][$row['month']] = (int)$row['total'];
        }
        $result->close();
    }
} catch (\Exception $e) {
    error_log("Error al obtener estadísticas: " . $e->getMessage());
    $stats = [
        'by_role' => [],
        'verifications' => [
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0
        ],
        'bookings_by_month' => []
    ];
}
?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estadísticas - Panel Administrativo</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-white mb-2">Estadísticas</h1>
            <p class="text-gray-600 dark:text-gray-400">Análisis y reportes del sistema</p>
        </div>

        <!-- Gráficos -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <!-- Usuarios por Rol -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Usuarios por Rol</h2>
                <div class="relative" style="height: 300px; max-height: 300px;">
                    <canvas id="roleChart"></canvas>
                </div>
            </div>

            <!-- Verificaciones por Estado -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Estado de Verificaciones</h2>
                <div class="relative" style="height: 300px; max-height: 300px;">
                    <canvas id="verificationChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Turnos por Mes -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Turnos por Mes (Últimos 6 meses)</h2>
            <div class="relative" style="height: 400px; max-height: 400px;">
                <canvas id="bookingsChart"></canvas>
            </div>
        </div>
    </main>

    <footer class="mt-auto border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                &copy; <?= date('Y') ?> Belleza Baires - Todos los derechos reservados
            </p>
        </div>
    </footer>

    <script src="<?= $assets_path ?>/js/theme.js"></script>
    <script>
        // Usuarios por Rol
        const roleCtx = document.getElementById('roleChart');
        if (roleCtx) {
            new Chart(roleCtx.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: ['Clientes', 'Profesionales', 'Admins', 'Superadmins'],
                    datasets: [{
                        data: [
                            <?= $stats['by_role']['cliente'] ?? 0 ?>,
                            <?= $stats['by_role']['profesional'] ?? 0 ?>,
                            <?= $stats['by_role']['admin'] ?? 0 ?>,
                            <?= $stats['by_role']['superadmin'] ?? 0 ?>
                        ],
                        backgroundColor: ['#00817e', '#00a5a2', '#006d6a', '#004d4a']
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    aspectRatio: 1.5,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        }

        // Verificaciones
        const verificationCtx = document.getElementById('verificationChart');
        if (verificationCtx) {
            new Chart(verificationCtx.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: ['Aprobadas', 'Rechazadas', 'Pendientes'],
                    datasets: [{
                        label: 'Documentos',
                        data: [
                            <?= $stats['verifications']['approved'] ?? 0 ?>,
                            <?= $stats['verifications']['rejected'] ?? 0 ?>,
                            <?= $stats['verifications']['pending'] ?? 0 ?>
                        ],
                        backgroundColor: ['#10b981', '#ef4444', '#f59e0b']
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    aspectRatio: 1.5,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }

        // Turnos por Mes
        const bookingsCtx = document.getElementById('bookingsChart');
        if (bookingsCtx) {
            const bookingsData = <?= json_encode($stats['bookings_by_month']) ?>;
            const months = Object.keys(bookingsData);
            const values = months.map(m => bookingsData[m]);
            
            // Si no hay datos, mostrar mensaje
            if (months.length === 0) {
                const container = bookingsCtx.parentElement;
                container.innerHTML = '<div class="flex items-center justify-center h-full"><p class="text-gray-600 dark:text-gray-400 text-center">No hay datos de turnos disponibles</p></div>';
            } else {
                new Chart(bookingsCtx.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: months.map(m => {
                            const [year, month] = m.split('-');
                            const date = new Date(year, month - 1);
                            return date.toLocaleDateString('es-AR', { month: 'short', year: 'numeric' });
                        }),
                        datasets: [{
                            label: 'Turnos',
                            data: values,
                            borderColor: '#00817e',
                            backgroundColor: 'rgba(0, 129, 126, 0.1)',
                            tension: 0.4,
                            fill: true
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        aspectRatio: 2,
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            }
        }
    </script>
</body>
</html>

