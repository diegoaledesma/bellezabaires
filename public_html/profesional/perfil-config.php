<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

$message = '';

$db = Database::getInstance();

// Crear registro si no existe
$stmt = $db->prepare("INSERT IGNORE INTO bbp_professionals (user_id, country, currency, modality, global_reminder, work_zone_city, work_zone_neighborhood, work_radius) VALUES (?, 'AR', 'ARS', 'local', 24, '', '', 10)");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->close();

// Guardar config
if ($_POST) {
    $country = $_POST['country'] ?? 'AR';
    $currency = $_POST['currency'] ?? 'ARS';
    $payment_methods = implode(',', $_POST['payment_methods'] ?? []);
    $work_zone_city = $_POST['work_zone_city'] ?? '';
    $work_zone_neighborhood = $_POST['work_zone_neighborhood'] ?? '';
    $work_radius = (int)($_POST['work_radius'] ?? 10);
    $modality = $_POST['modality'] ?? 'local';
    $global_reminder = (int)($_POST['global_reminder'] ?? 24);

    $availability = [];
    if (isset($_POST['days']) && is_array($_POST['days'])) {
        foreach ($_POST['days'] as $day => $intervals) {
            if (isset($intervals['start']) && is_array($intervals['start'])) {
                foreach ($intervals['start'] as $i => $start) {
                    $end = $intervals['end'][$i] ?? '';
                    if ($start && $end) {
                        $availability[] = ['day' => $day, 'start' => $start, 'end' => $end];
                    }
                }
            }
        }
    }

    $avail_json = json_encode($availability);
    $stmt = $db->prepare("UPDATE bbp_professionals SET country=?, currency=?, payment_methods=?, work_zone_city=?, work_zone_neighborhood=?, work_radius=?, modality=?, global_reminder=?, availability_json=? WHERE user_id=?");
    $stmt->bind_param("sssssisisi", $country, $currency, $payment_methods, $work_zone_city, $work_zone_neighborhood, $work_radius, $modality, $global_reminder, $avail_json, $user_id);
    $stmt->execute();
    $stmt->close();

    $message = "Configuración guardada con éxito.";
}

// Cargar datos
$stmt = $db->prepare("SELECT * FROM bbp_professionals WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$prof = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

// Valores por defecto
$prof['country'] = $prof['country'] ?? 'AR';
$prof['currency'] = $prof['currency'] ?? 'ARS';
$prof['payment_methods'] = $prof['payment_methods'] ?? '';
$prof['work_zone_city'] = $prof['work_zone_city'] ?? '';
$prof['work_zone_neighborhood'] = $prof['work_zone_neighborhood'] ?? '';
$prof['work_radius'] = $prof['work_radius'] ?? 10;
$prof['modality'] = $prof['modality'] ?? 'local';
$prof['global_reminder'] = $prof['global_reminder'] ?? 24;
$prof['availability_json'] = $prof['availability_json'] ?? '[]';

$availability = json_decode($prof['availability_json'], true) ?: [];

// Países
$countries_raw = [
    'AR' => 'Argentina', 'BO' => 'Bolivia', 'CL' => 'Chile', 'CO' => 'Colombia',
    'CR' => 'Costa Rica', 'CU' => 'Cuba', 'DO' => 'República Dominicana',
    'EC' => 'Ecuador', 'SV' => 'El Salvador', 'GT' => 'Guatemala',
    'HN' => 'Honduras', 'MX' => 'México', 'NI' => 'Nicaragua', 'PA' => 'Panamá',
    'PY' => 'Paraguay', 'PE' => 'Perú', 'PR' => 'Puerto Rico', 'ES' => 'España',
    'UY' => 'Uruguay', 'VE' => 'Venezuela'
];
asort($countries_raw);
$countries = $countries_raw;

$methods = $prof['payment_methods'] ? explode(',', $prof['payment_methods']) : [];
$days = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración - Belleza Baires</title>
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
    <main class="flex-1 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-white mb-2">Configuración de Perfil</h1>
            <p class="text-gray-600 dark:text-gray-400">Configurá tus preferencias y horarios de trabajo</p>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="mb-6 p-4 bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50 rounded-lg">
                <p class="text-green-800 dark:text-green-200 text-sm font-medium"><?= Helper::escape($message) ?></p>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- País y Moneda -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">País y Moneda</h2>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">País</label>
                            <select 
                                name="country" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                                <?php foreach ($countries as $code => $name): ?>
                                    <option value="<?= $code ?>" <?= $prof['country']==$code?'selected':'' ?>>
                                        <?= Helper::escape($name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Moneda</label>
                            <select 
                                name="currency" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                                <option value="ARS" <?= $prof['currency']=='ARS'?'selected':'' ?>>ARS ($)</option>
                                <option value="USD" <?= $prof['currency']=='USD'?'selected':'' ?>>USD (USD)</option>
                                <option value="EUR" <?= $prof['currency']=='EUR'?'selected':'' ?>>EUR (€)</option>
                                <option value="MXN" <?= $prof['currency']=='MXN'?'selected':'' ?>>MXN ($)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Métodos de Pago -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Métodos de Pago Aceptados</h2>
                    <div class="space-y-3">
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input 
                                type="checkbox" 
                                name="payment_methods[]" 
                                value="mercado_pago" 
                                <?= in_array('mercado_pago', $methods)?'checked':'' ?>
                                class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300">Mercado Pago</span>
                        </label>
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input 
                                type="checkbox" 
                                name="payment_methods[]" 
                                value="transferencia" 
                                <?= in_array('transferencia', $methods)?'checked':'' ?>
                                class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300">Transferencia Bancaria (AR / EEUU)</span>
                        </label>
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input 
                                type="checkbox" 
                                name="payment_methods[]" 
                                value="paypal" 
                                <?= in_array('paypal', $methods)?'checked':'' ?>
                                class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300">PayPal</span>
                        </label>
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input 
                                type="checkbox" 
                                name="payment_methods[]" 
                                value="payoneer" 
                                <?= in_array('payoneer', $methods)?'checked':'' ?>
                                class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300">Payoneer</span>
                        </label>
                    </div>
                </div>

                <!-- Zona de Trabajo -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Zona de Trabajo</h2>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Ciudad</label>
                            <input 
                                type="text" 
                                name="work_zone_city" 
                                value="<?= Helper::escape($prof['work_zone_city']) ?>" 
                                placeholder="Ej: Buenos Aires" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Barrio</label>
                            <input 
                                type="text" 
                                name="work_zone_neighborhood" 
                                value="<?= Helper::escape($prof['work_zone_neighborhood']) ?>" 
                                placeholder="Ej: Palermo"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                Distancia que estás dispuesto a trasladarte para servicios a domicilio (en km)
                            </label>
                            <input 
                                type="number" 
                                name="work_radius" 
                                value="<?= $prof['work_radius'] ?>" 
                                min="0" 
                                max="200"
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                    </div>
                </div>

                <!-- Modalidad -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Modalidad Preferida</h2>
                    <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Indica cómo sueles atender. Puedes cambiarlo por servicio.</p>
                    <div class="space-y-3">
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input 
                                type="radio" 
                                name="modality" 
                                value="local" 
                                <?= $prof['modality']=='local'?'checked':'' ?>
                                class="w-4 h-4 text-primary border-gray-300 focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300">En mi local</span>
                        </label>
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input 
                                type="radio" 
                                name="modality" 
                                value="domicilio" 
                                <?= $prof['modality']=='domicilio'?'checked':'' ?>
                                class="w-4 h-4 text-primary border-gray-300 focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300">A domicilio</span>
                        </label>
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input 
                                type="radio" 
                                name="modality" 
                                value="virtual" 
                                <?= $prof['modality']=='virtual'?'checked':'' ?>
                                class="w-4 h-4 text-primary border-gray-300 focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300">Virtual</span>
                        </label>
                    </div>
                </div>

                <!-- Recordatorio -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Recordatorio por Defecto</h2>
                    <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Se aplica a citas de agenda y servicios.</p>
                    <select 
                        name="global_reminder"
                        class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                    >
                        <option value="0" <?= $prof['global_reminder']==0?'selected':'' ?>>Sin recordatorio</option>
                        <option value="1" <?= $prof['global_reminder']==1?'selected':'' ?>>1 hora antes</option>
                        <option value="2" <?= $prof['global_reminder']==2?'selected':'' ?>>2 horas antes</option>
                        <option value="24" <?= $prof['global_reminder']==24?'selected':'' ?>>1 día antes</option>
                    </select>
                </div>
            </div>

            <!-- Horarios -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6 border border-gray-200 dark:border-gray-700">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Horarios de Atención</h2>
                <p class="text-sm text-gray-600 dark:text-gray-400 mb-6">Define tus horarios disponibles. Puedes agregar varios intervalos por día (ej: almuerzo).</p>
                <div class="space-y-4">
                    <?php foreach ($days as $i => $day): 
                        $day_data = array_filter($availability, fn($a) => $a['day'] == $i);
                    ?>
                    <div>
                        <label class="block text-sm font-semibold text-gray-900 dark:text-white mb-2"><?= $day ?></label>
                        <div id="intervals-<?= $i ?>" class="space-y-2 mb-2">
                            <?php foreach ($day_data as $int): ?>
                            <div class="flex items-center gap-2 p-3 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-700/50">
                                <input 
                                    type="time" 
                                    name="days[<?= $i ?>][start][]" 
                                    value="<?= Helper::escape($int['start']) ?>" 
                                    class="px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                                >
                                <span class="text-gray-600 dark:text-gray-400">a</span>
                                <input 
                                    type="time" 
                                    name="days[<?= $i ?>][end][]" 
                                    value="<?= Helper::escape($int['end']) ?>" 
                                    class="px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                                >
                                <button 
                                    type="button" 
                                    onclick="this.parentElement.remove()"
                                    class="px-3 py-1 bg-red-500 hover:bg-red-600 text-white rounded-lg transition-colors text-sm"
                                >
                                    −
                                </button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button 
                            type="button" 
                            onclick="addInterval(<?= $i ?>)"
                            class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors text-sm"
                        >
                            + Agregar Intervalo
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Actions -->
            <div class="flex justify-center">
                <button 
                    type="submit" 
                    class="px-8 py-3 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors font-medium text-lg"
                >
                    Guardar Todo
                </button>
            </div>
        </form>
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
        function addInterval(day) {
            const container = document.getElementById('intervals-' + day);
            const div = document.createElement('div');
            div.className = 'flex items-center gap-2 p-3 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-700/50';
            div.innerHTML = `
                <input type="time" name="days[${day}][start][]" class="px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent">
                <span class="text-gray-600 dark:text-gray-400">a</span>
                <input type="time" name="days[${day}][end][]" class="px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent">
                <button type="button" onclick="this.parentElement.remove()" class="px-3 py-1 bg-red-500 hover:bg-red-600 text-white rounded-lg transition-colors text-sm">−</button>
            `;
            container.appendChild(div);
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Theme toggle
            if (window.themeManager) {
                const themeToggle = document.getElementById('themeToggle');
                if (themeToggle) {
                    themeToggle.addEventListener('click', function() {
                        window.themeManager.toggleTheme();
                    });
                }
            }
        });
    </script>
</body>
</html>
