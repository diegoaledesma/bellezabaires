<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use App\Helpers\JwtAuthHelper;
use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

// Establecer headers de seguridad
Security::setSecurityHeaders();

// Verificar si está logueado usando JWT

$isLoggedIn = JwtAuthHelper::isAuthenticated();
$user_id = null;
$user_role = null;
$user_name = 'Usuario'; // Valor por defecto
$profile_picture = '';

if ($isLoggedIn) {
    try {
        $user = JwtAuthHelper::validateAndGetUser();
        $user_id = $user->user_id ?? null;
        $user_role = $user->role ?? null;
        $user_name = $user->name ?? 'Usuario';
    } catch (\App\Exceptions\UnauthorizedException $e) {
        $isLoggedIn = false;
    }
}

// Definir rutas base para navegación
// cliente/, profesional/, admin/ están en public_html/
$base = defined('BASE_PATH') ? BASE_PATH : '';
$public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
// Rutas para archivos en public_html/ (cliente/, profesional/, etc.)
$dashboard_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'cliente/dashboard.php';
$profesional_dashboard_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'profesional/dashboard.php';
$edit_profile_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'cliente/edit-profile.php';
$profesional_perfil_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'profesional/perfil.php';
$logout_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'cliente/logout.php';
$profesional_logout_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'logout.php';

// Obtener parámetros de búsqueda
$search_query = trim($_GET['q'] ?? '');
$search_location = trim($_GET['location'] ?? '');
$search_type = trim($_GET['type'] ?? 'especialista'); // 'especialista' o 'servicios'
$search_category = trim($_GET['category'] ?? '');
$current_page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 12;

// Si location es "Buenos Aires" o está vacío, tratarlo como "sin filtro de ubicación"
// "Buenos Aires" es el valor por defecto del formulario, no un filtro real
if ($search_location === 'Buenos Aires' || $search_location === '') {
    $search_location = '';
}

// Validar search_type
if (!in_array($search_type, ['especialista', 'servicios'])) {
    $search_type = 'especialista';
}

// Obtener categorías de servicios
$service_categories = [];
try {
    $db = Database::getInstance();
    $stmt_cats = $db->query("SELECT DISTINCT service_type FROM bbp_service_types WHERE is_active = 1 ORDER BY service_type");
    while ($row = $stmt_cats->fetch_assoc()) {
        $service_categories[] = $row['service_type'];
    }
    $stmt_cats->close();
} catch (\Exception $e) {
    error_log("Error al obtener categorías: " . $e->getMessage());
}

// Obtener profesionales destacados o servicios según el tipo de búsqueda
$featured_professionals = [];
$featured_services = [];
$total_results = 0;
$total_pages = 0;
try {
    $db = Database::getInstance();
    
    if ($search_type === 'servicios') {
        // Búsqueda de servicios
        $params = [];
        $param_types = '';
        $where_conditions = ["s.is_active = 1"];
        
        // Filtro por búsqueda de texto
        if (!empty($search_query)) {
            $search_param = '%' . $search_query . '%';
            $where_conditions[] = "(s.title LIKE ? OR s.description LIKE ? OR s.service_type LIKE ?)";
            $params[] = $search_param;
            $params[] = $search_param;
            $params[] = $search_param;
            $param_types .= 'sss';
        }
        
        // Filtro por categoría
        if (!empty($search_category)) {
            $where_conditions[] = "s.service_type = ?";
            $params[] = $search_category;
            $param_types .= 's';
        }
        
        // Filtro por ubicación (a través del profesional)
        if (!empty($search_location)) {
            $where_conditions[] = "(pp.locality LIKE ? OR pp.zone LIKE ? OR pp.province LIKE ?)";
            $location_param = '%' . $search_location . '%';
            $params[] = $location_param;
            $params[] = $location_param;
            $params[] = $location_param;
            $param_types .= 'sss';
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        // Contar total de resultados
        $count_query = "
            SELECT COUNT(DISTINCT s.id) as total
            FROM bbp_services s
            INNER JOIN bbp_profiles_professionals pp ON s.professional_user_id = pp.user_id
            INNER JOIN bbp_users u ON pp.user_id = u.id
            WHERE u.role = 'profesional' AND $where_clause
        ";
        
        $stmt_count = $db->prepare($count_query);
        if ($stmt_count) {
            if (!empty($params)) {
                $stmt_count->bind_param($param_types, ...$params);
            }
            $stmt_count->execute();
            $count_result = $stmt_count->get_result();
            $count_row = $count_result->fetch_assoc();
            $total_results = (int)$count_row['total'];
            $total_pages = ceil($total_results / $per_page);
            $stmt_count->close();
        }
        
        // Consulta principal con paginación
        $offset = ($current_page - 1) * $per_page;
        $query = "
            SELECT 
                s.id,
                s.title,
                s.description,
                s.price,
                s.duration,
                s.service_type,
                s.image_gallery,
                s.modalities,
                s.professional_user_id,
                pp.display_name,
                pp.first_name,
                pp.last_name,
                pp.profile_image_url,
                pp.zone,
                pp.locality,
                pp.province
            FROM bbp_services s
            INNER JOIN bbp_profiles_professionals pp ON s.professional_user_id = pp.user_id
            INNER JOIN bbp_users u ON pp.user_id = u.id
            WHERE u.role = 'profesional' AND $where_clause
            ORDER BY s.created_at DESC
            LIMIT ? OFFSET ?
        ";
        
        $stmt_serv = $db->prepare($query);
        if ($stmt_serv) {
            $limit_param = $per_page;
            $offset_param = $offset;
            if (!empty($params)) {
                // Combinar tipos de parámetros: los del WHERE + 'ii' para LIMIT y OFFSET
                $all_params = array_merge($params, [$limit_param, $offset_param]);
                $all_param_types = $param_types . 'ii';
                if (!$stmt_serv->bind_param($all_param_types, ...$all_params)) {
                    error_log("Error en bind_param servicios: " . $stmt_serv->error);
                }
            } else {
                if (!$stmt_serv->bind_param('ii', $limit_param, $offset_param)) {
                    error_log("Error en bind_param servicios: " . $stmt_serv->error);
                }
            }
            if (!$stmt_serv->execute()) {
                error_log("Error en execute servicios: " . $stmt_serv->error);
            } else {
                $result_serv = $stmt_serv->get_result();
                while ($row = $result_serv->fetch_assoc()) {
                    // Procesar gallery y modalities
                    $row['gallery'] = json_decode($row['image_gallery'] ?? '[]', true);
                    $row['gallery'] = is_array($row['gallery']) ? $row['gallery'] : [];
                    $modalities_raw = $row['modalities'] ?? '[]';
                    if (is_numeric($modalities_raw)) {
                        $row['modalities'] = [];
                    } else {
                        $modalities_decoded = json_decode($modalities_raw, true);
                        $row['modalities'] = is_array($modalities_decoded) ? $modalities_decoded : [];
                    }
                    $featured_services[] = $row;
                }
            }
            $stmt_serv->close();
        }
    } else {
        // Búsqueda de profesionales (lógica existente)
        $params = [];
        $param_types = '';
        
        // Si hay búsqueda de servicio, buscar en servicios Y en nombre del profesional
        if (!empty($search_query)) {
        $search_param = '%' . $search_query . '%';
        $search_param_json = '%' . $search_query . '%';
        
        // Buscar profesionales que coincidan por nombre O que tengan servicios que coincidan
        // Calcular min_price y services_count de TODOS los servicios activos del profesional (sin filtrar por búsqueda)
        $query = "
            SELECT 
                pp.user_id,
                pp.first_name,
                pp.last_name,
                pp.display_name,
                pp.profile_image_url,
                pp.zone,
                pp.locality,
                pp.province,
                pp.service_types,
                COALESCE((
                    SELECT MIN(s2.price) 
                    FROM bbp_services s2 
                    WHERE s2.professional_user_id = pp.user_id 
                    AND s2.is_active = 1
                ), 0) as min_price,
                COALESCE((
                    SELECT COUNT(DISTINCT s3.id)
                    FROM bbp_services s3
                    WHERE s3.professional_user_id = pp.user_id
                    AND s3.is_active = 1
                ), 0) as services_count
            FROM bbp_profiles_professionals pp
            INNER JOIN bbp_users u ON pp.user_id = u.id
            WHERE u.role = 'profesional' 
                AND pp.first_name IS NOT NULL 
                AND pp.first_name != ''
                AND (
                    -- Buscar en nombre del profesional
                    pp.display_name LIKE ?
                    OR CONCAT(pp.first_name, ' ', pp.last_name) LIKE ?
                    OR pp.company_name LIKE ?
                    -- Buscar en tipos de servicio del perfil (JSON)
                    OR pp.service_types LIKE ?
                    -- O tiene servicios que coinciden (priorizar service_type y title sobre description)
                    OR EXISTS (
                        SELECT 1 FROM bbp_services s4
                        WHERE s4.professional_user_id = pp.user_id
                        AND s4.is_active = 1
                        AND (
                            s4.service_type LIKE ?
                            OR s4.title LIKE ?
                            OR s4.description LIKE ?
                        )
                    )
                )
        ";
        
        // Parámetros solo para el WHERE (las subconsultas no necesitan parámetros)
        // Orden: primero service_type (más importante), luego title, luego description
        $params = [
            $search_param,  // display_name
            $search_param,  // first_name + last_name
            $search_param,  // company_name
            $search_param_json,  // service_types (JSON)
            $search_param,  // s4.service_type para EXISTS (más importante)
            $search_param,  // s4.title para EXISTS
            $search_param   // s4.description para EXISTS
        ];
        $param_types = 'sssssss';
        
        // Agregar filtro de ubicación si existe
        if (!empty($search_location)) {
            $query .= " AND (pp.locality LIKE ? OR pp.zone LIKE ? OR pp.province LIKE ?)";
            $location_param = '%' . $search_location . '%';
            $params[] = $location_param;
            $params[] = $location_param;
            $params[] = $location_param;
            $param_types .= 'sss';
        }
        
        // Agregar filtro de categoría si existe
        if (!empty($search_category)) {
            $query .= " AND EXISTS (
                SELECT 1 FROM bbp_services s5
                WHERE s5.professional_user_id = pp.user_id
                AND s5.is_active = 1
                AND s5.service_type = ?
            )";
            $params[] = $search_category;
            $param_types .= 's';
        }
        
        // Construir WHERE base para contar
        $count_where_base = "u.role = 'profesional' AND pp.first_name IS NOT NULL AND pp.first_name != ''";
        $count_params = [];
        $count_param_types = '';
        
        if (!empty($search_location)) {
            $count_where_base .= " AND (pp.locality LIKE ? OR pp.zone LIKE ? OR pp.province LIKE ?)";
            $location_param = '%' . $search_location . '%';
            $count_params[] = $location_param;
            $count_params[] = $location_param;
            $count_params[] = $location_param;
            $count_param_types .= 'sss';
        }
        
        if (!empty($search_category)) {
            $count_where_base .= " AND EXISTS (
                SELECT 1 FROM bbp_services s5
                WHERE s5.professional_user_id = pp.user_id
                AND s5.is_active = 1
                AND s5.service_type = ?
            )";
            $count_params[] = $search_category;
            $count_param_types .= 's';
        }
        
        // Contar total de profesionales
        $count_query_prof = "
            SELECT COUNT(DISTINCT pp.user_id) as total
            FROM bbp_profiles_professionals pp
            INNER JOIN bbp_users u ON pp.user_id = u.id
            WHERE $count_where_base
                AND (
                    pp.display_name LIKE ?
                    OR CONCAT(pp.first_name, ' ', pp.last_name) LIKE ?
                    OR pp.company_name LIKE ?
                    OR pp.service_types LIKE ?
                    OR EXISTS (
                        SELECT 1 FROM bbp_services s4
                        WHERE s4.professional_user_id = pp.user_id
                        AND s4.is_active = 1
                        AND (
                            s4.service_type LIKE ?
                            OR s4.title LIKE ?
                            OR s4.description LIKE ?
                        )
                    )
                )
        ";
        
        $count_params_prof = array_merge($count_params, [
            $search_param,
            $search_param,
            $search_param,
            $search_param_json,
            $search_param,
            $search_param,
            $search_param
        ]);
        $count_param_types_prof = $count_param_types . 'sssssss';
        
        $stmt_count_prof = $db->prepare($count_query_prof);
        if ($stmt_count_prof) {
            $stmt_count_prof->bind_param($count_param_types_prof, ...$count_params_prof);
            $stmt_count_prof->execute();
            $count_result_prof = $stmt_count_prof->get_result();
            $count_row_prof = $count_result_prof->fetch_assoc();
            $total_results = (int)$count_row_prof['total'];
            $total_pages = ceil($total_results / $per_page);
            $stmt_count_prof->close();
        }
        
        // Consulta principal con paginación
        $offset = ($current_page - 1) * $per_page;
        $query .= "
            ORDER BY services_count DESC, min_price ASC
            LIMIT ? OFFSET ?
        ";
    } else {
        // Sin búsqueda de servicio, usar consulta normal
        $where_conditions = [
            "u.role = 'profesional'",
            "s.is_active = 1",
            "pp.first_name IS NOT NULL",
            "pp.first_name != ''"
        ];
        
        // Filtro por categoría
        if (!empty($search_category)) {
            $where_conditions[] = "s.service_type = ?";
            $params[] = $search_category;
            $param_types = 's';
        }
        
        // Filtro por ubicación
        if (!empty($search_location)) {
            $where_conditions[] = "(pp.locality LIKE ? OR pp.zone LIKE ? OR pp.province LIKE ?)";
            $location_param = '%' . $search_location . '%';
            $params[] = $location_param;
            $params[] = $location_param;
            $params[] = $location_param;
            $param_types .= 'sss';
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        // Contar total de profesionales (sin búsqueda)
        $count_query_prof = "
            SELECT COUNT(DISTINCT pp.user_id) as total
            FROM bbp_profiles_professionals pp
            INNER JOIN bbp_users u ON pp.user_id = u.id
            INNER JOIN bbp_services s ON s.professional_user_id = pp.user_id
            WHERE $where_clause
        ";
        
        $stmt_count_prof = $db->prepare($count_query_prof);
        if ($stmt_count_prof) {
            if (!empty($params)) {
                $stmt_count_prof->bind_param($param_types, ...$params);
            }
            $stmt_count_prof->execute();
            $count_result_prof = $stmt_count_prof->get_result();
            $count_row_prof = $count_result_prof->fetch_assoc();
            $total_results = (int)$count_row_prof['total'];
            $total_pages = ceil($total_results / $per_page);
            $stmt_count_prof->close();
        }
        
        // Consulta principal con paginación
        $offset = ($current_page - 1) * $per_page;
        $query = "
            SELECT 
                pp.user_id,
                pp.first_name,
                pp.last_name,
                pp.display_name,
                pp.profile_image_url,
                pp.zone,
                pp.locality,
                pp.province,
                MIN(s.price) as min_price,
                COUNT(DISTINCT s.id) as services_count
            FROM bbp_profiles_professionals pp
            INNER JOIN bbp_users u ON pp.user_id = u.id
            INNER JOIN bbp_services s ON s.professional_user_id = pp.user_id
            WHERE $where_clause
            GROUP BY pp.user_id, pp.first_name, pp.last_name, pp.display_name, pp.profile_image_url, pp.zone, pp.locality, pp.province
            HAVING services_count > 0
            ORDER BY services_count DESC, min_price ASC
            LIMIT ? OFFSET ?
        ";
    }
    
        // Log de búsqueda (solo en desarrollo)
        if ((!empty($search_query) || !empty($search_location)) && defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
            error_log("Búsqueda - Query: " . substr($query, 0, 200) . "...");
            error_log("Búsqueda - search_query: " . $search_query . ", search_location: " . $search_location);
        }
        
        $stmt_prof = $db->prepare($query);
        if ($stmt_prof) {
            $limit_param = $per_page;
            $offset_param = $offset;
            if (!empty($params)) {
                // Combinar tipos de parámetros: los del WHERE + 'ii' para LIMIT y OFFSET
                $all_params = array_merge($params, [$limit_param, $offset_param]);
                $all_param_types = $param_types . 'ii';
                if (!$stmt_prof->bind_param($all_param_types, ...$all_params)) {
                    error_log("Error en bind_param: " . $stmt_prof->error);
                }
            } else {
                if (!$stmt_prof->bind_param('ii', $limit_param, $offset_param)) {
                    error_log("Error en bind_param: " . $stmt_prof->error);
                }
            }
            if (!$stmt_prof->execute()) {
                error_log("Error en execute: " . $stmt_prof->error);
                error_log("Query que falló: " . substr($query, 0, 500));
            } else {
                $result_prof = $stmt_prof->get_result();
                while ($row = $result_prof->fetch_assoc()) {
                    $featured_professionals[] = $row;
                }
            }
            $stmt_prof->close();
        } else {
            $error_msg = "Error preparando consulta: " . $db->error . " (Código: " . $db->errno . ")";
            error_log($error_msg);
            error_log("Query que falló: " . $query);
            if (!empty($search_query)) {
                $GLOBALS['search_debug_error'] = $error_msg;
            }
        }
    }
} catch (\Exception $e) {
    error_log("Error al obtener profesionales destacados: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
}

// Si está logueado, obtener datos del usuario (nombre y foto de perfil)
if ($isLoggedIn && $user_id) {
    try {
        
        // Obtener información completa del perfil según el rol
        if ($user_role === 'cliente') {
            $stmt = $db->prepare("
                SELECT 
                    pc.profile_picture,
                    pc.first_name,
                    pc.last_name,
                    u.email
                FROM bbp_users u
                LEFT JOIN bbp_profiles_clients pc ON pc.user_id = u.id
                WHERE u.id = ?
            ");
        } elseif ($user_role === 'profesional') {
            $stmt = $db->prepare("
                SELECT 
                    pp.profile_image_url,
                    pp.first_name,
                    pp.last_name,
                    u.email
                FROM bbp_users u
                LEFT JOIN bbp_profiles_professionals pp ON pp.user_id = u.id
                WHERE u.id = ?
            ");
        } else {
            $stmt = false;
        }
        
        if ($stmt) {
            // Cargar helper de imágenes una sola vez
            require_once __DIR__ . '/cliente/includes/image_helper.php';
            
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                // Construir URL de imagen según el rol
                if ($user_role === 'profesional') {
                    $profile_picture = buildProfileImageUrl($row['profile_image_url'] ?? '');
                } else {
                    $profile_picture = buildProfileImageUrl($row['profile_picture'] ?? '');
                }
                $user_first_name = trim($row['first_name'] ?? '');
                $user_last_name = trim($row['last_name'] ?? '');
                $email = $row['email'] ?? '';
                
                // Construir nombre completo directamente desde BD
                if (!empty($user_first_name) && !empty($user_last_name)) {
                    $user_name = trim($user_first_name . ' ' . $user_last_name);
                } elseif (!empty($user_first_name)) {
                    $user_name = $user_first_name;
                } elseif (!empty($user_last_name)) {
                    $user_name = $user_last_name;
                } else {
                    // Si no hay nombre en BD, usar email como fallback
                    if (!empty($email)) {
                        $user_name = explode('@', $email)[0];
                    } else {
                        $user_name = 'Usuario';
                    }
                }
            } else {
                // Si no hay resultado, obtener email de la BD
                $stmt_email = $db->prepare("SELECT email FROM bbp_users WHERE id = ?");
                if ($stmt_email) {
                    $stmt_email->bind_param("i", $user_id);
                    $stmt_email->execute();
                    $result_email = $stmt_email->get_result();
                    if ($row_email = $result_email->fetch_assoc()) {
                        $email = $row_email['email'] ?? '';
                        if (!empty($email)) {
                            $user_name = explode('@', $email)[0];
                        } else {
                            $user_name = 'Usuario';
                        }
                    } else {
                        $user_name = 'Usuario';
                    }
                    $stmt_email->close();
                } else {
                    $user_name = 'Usuario';
                }
            }
            $stmt->close();
        }
    } catch (\Exception $e) {
        error_log("Error al obtener datos del usuario en index.php: " . $e->getMessage());
        // Fallback: usar nombre del token JWT o email
        if (isset($user) && isset($user->name)) {
            $user_name = $user->name;
        } elseif (isset($user) && isset($user->email)) {
            $user_name = explode('@', $user->email)[0];
        } else {
            $user_name = 'Usuario';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="es" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Belleza Baires | Marketplace de Profesionales</title>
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
            .btn-primary {
                @apply bg-primary hover:bg-primary-dark text-white font-semibold py-3 px-6 rounded-xl transition-all duration-200 shadow-md hover:shadow-lg active:scale-[0.98];
            }
            .btn-sm {
                @apply bg-primary hover:bg-primary-dark text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors duration-200;
            }
            .btn-secondary {
                @apply bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-900 dark:text-gray-100 font-medium px-6 py-2.5 rounded-lg transition-colors duration-200;
            }
            .card {
                @apply bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-200 p-6 border border-gray-200 dark:border-gray-700;
            }
            .input-field {
                @apply w-full px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-500 dark:placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent transition-colors duration-200;
            }
            .label-field {
                @apply block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2;
            }
        }
    </style>
</head>
<body class="bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200">

    <!-- Navbar -->
    <nav class="sticky top-0 z-50 bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <!-- Logo -->
                <a href="index.php" class="flex items-center" aria-label="Ir al inicio">
                    <?php
                    $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                    $assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'assets';
                    ?>
                    <img 
                        src="<?= $assets_path ?>/img/logo.png" 
                        alt="Belleza Baires" 
                        class="h-10 object-contain"
                        onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/logo-blanco.png'"
                    >
                </a>

                <!-- Desktop Menu -->
                <div class="hidden lg:flex items-center space-x-1">
                    <a href="#como-funciona" class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary-light hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors">Cómo funciona</a>
                    <a href="#contacto" class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary-light hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors">Contacto</a>
                </div>

                <!-- Actions -->
                <div class="flex items-center space-x-3">
                    <!-- Theme Toggle -->
                    <button 
                        id="themeToggle" 
                        class="p-2 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-primary"
                        aria-label="Cambiar tema"
                    >
                        <span class="theme-icon"></span>
                    </button>
                    
                    <?php if ($isLoggedIn): ?>
                        <!-- User Menu (si está logueado) -->
                        <div class="relative group">
                            <button
                                type="button"
                                class="flex items-center space-x-2 p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors focus:outline-none focus:ring-2 focus:ring-primary"
                                aria-label="Menú de usuario"
                                id="userMenuButton"
                            >
                                <?php
                                // Construir URL de imagen con timestamp para evitar cache
                                $profile_img_url = !empty($profile_picture) ? $profile_picture : $assets_path . '/img/default-avatar.png';
                                if (strpos($profile_img_url, '?') === false) {
                                    $profile_img_url .= '?t=' . time();
                                } else {
                                    $profile_img_url .= '&t=' . time();
                                }
                                ?>
                                <img 
                                    src="<?= htmlspecialchars($profile_img_url) ?>" 
                                    class="w-8 h-8 rounded-full object-cover border-2 border-gray-200 dark:border-gray-600"
                                    alt="<?= Helper::escape($user_name) ?>"
                                    onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/default-avatar.png'"
                                >
                                <span class="hidden sm:block text-sm font-medium text-gray-700 dark:text-gray-300 max-w-[120px] truncate">
                                    <?= Helper::escape($user_name) ?>
                                </span>
                                <svg class="hidden sm:block w-4 h-4 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>

                            <!-- Dropdown Menu -->
                            <div
                                id="userMenu"
                                class="hidden absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 py-1 z-50"
                            >
                                <?php if ($user_role === 'cliente'): ?>
                                    <a 
                                        href="<?= $dashboard_path ?>" 
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                    >
                                        <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                                        </svg>
                                        Mi Panel
                                    </a>
                                <?php elseif ($user_role === 'profesional'): ?>
                                    <a 
                                        href="<?= $profesional_dashboard_path ?>" 
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                    >
                                        <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                                        </svg>
                                        Mi Panel
                                    </a>
                                <?php endif; ?>
                                <?php if ($user_role === 'cliente'): ?>
                                    <a 
                                        href="<?= $edit_profile_path ?>" 
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                    >
                                        <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                        </svg>
                                        Mi Perfil
                                    </a>
                                <?php elseif ($user_role === 'profesional'): ?>
                                    <a 
                                        href="<?= $profesional_perfil_path ?>" 
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                                    >
                                        <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                        </svg>
                                        Mi Perfil
                                    </a>
                                <?php endif; ?>
                                <hr class="my-1 border-gray-200 dark:border-gray-700">
                                <a 
                                    href="<?= $user_role === 'cliente' ? $logout_path : ($user_role === 'profesional' ? $profesional_logout_path : '/logout.php') ?>" 
                                    class="flex items-center px-4 py-2 text-sm text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors"
                                >
                                    <svg class="w-4 h-4 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                                    </svg>
                                    Salir
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <!-- Login Button - Solo visible si NO está logueado -->
                        <a href="login.php" class="hidden lg:flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-primary hover:bg-primary-dark rounded-lg transition-colors duration-200">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                            </svg>
                            <span>Iniciar sesión</span>
                        </a>
                    <?php endif; ?>
                    
                    <!-- Mobile Menu Button -->
                    <button 
                        type="button"
                        id="mobileMenuButton"
                        class="lg:hidden p-2 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors focus:outline-none focus:ring-2 focus:ring-primary"
                        aria-label="Menú"
                        aria-expanded="false"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </nav>

    <!-- Mobile Menu Overlay (Flotante) -->
    <div id="mobileMenuOverlay" class="hidden lg:hidden fixed inset-0 bg-black/50 backdrop-blur-sm z-40 transition-opacity duration-300" aria-hidden="true"></div>
    <div id="mobileMenu" class="hidden lg:hidden fixed top-0 right-0 h-full w-64 bg-white dark:bg-gray-800 shadow-2xl z-50 transform transition-transform duration-300 ease-in-out translate-x-full overflow-y-auto">
        <div class="p-4">
            <!-- Header del menú móvil -->
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Menú</h2>
                <button 
                    type="button"
                    id="mobileMenuClose"
                    class="p-2 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                    aria-label="Cerrar menú"
                >
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            
            <!-- Enlaces del menú -->
            <div class="space-y-2">
                <a href="#como-funciona" class="block px-4 py-3 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors">Cómo funciona</a>
                <a href="#contacto" class="block px-4 py-3 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors">Contacto</a>
                <?php if ($isLoggedIn): ?>
                    <hr class="my-2 border-gray-200 dark:border-gray-700">
                    <?php if ($user_role === 'cliente'): ?>
                        <a href="<?= $dashboard_path ?>" class="block px-4 py-3 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors">Mi Panel</a>
                    <?php elseif ($user_role === 'profesional'): ?>
                        <a href="<?= $profesional_dashboard_path ?>" class="block px-4 py-3 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition-colors">Mi Panel</a>
                    <?php endif; ?>
                <?php else: ?>
                    <hr class="my-2 border-gray-200 dark:border-gray-700">
                    <a href="login.php" class="flex items-center justify-center gap-2 px-4 py-3 text-sm font-medium text-white bg-primary hover:bg-primary-dark rounded-lg transition-colors duration-200">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                        <span>Iniciar sesión</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Scroll to Top Button -->
    <button
        id="scrollToTop"
        type="button"
        class="fixed bottom-6 right-6 p-3 bg-primary hover:bg-primary-dark text-white rounded-full shadow-lg hover:shadow-xl transition-all duration-300 opacity-0 pointer-events-none z-50 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2"
        aria-label="Volver arriba"
    >
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path>
        </svg>
    </button>

    <!-- Hero Section -->
    <section id="inicio" class="relative pt-20 md:pt-28 pb-16 md:pb-24 overflow-hidden">
        <!-- Background con gradiente moderno y patrones -->
        <div class="absolute inset-0 bg-gradient-to-br from-primary via-primary-dark to-primary/80 dark:from-gray-900 dark:via-gray-800 dark:to-gray-900"></div>
        
        <!-- Patrón decorativo sutil -->
        <div class="absolute inset-0 opacity-10">
            <div class="absolute inset-0" style="background-image: radial-gradient(circle at 2px 2px, rgba(255,255,255,0.15) 1px, transparent 0); background-size: 40px 40px;"></div>
        </div>
        
        <!-- Overlay con gradiente para mejor contraste -->
        <div class="absolute inset-0 bg-gradient-to-t from-black/30 via-transparent to-transparent"></div>
        
        <div class="container mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <div class="text-center max-w-5xl mx-auto">
                <!-- Badge destacado -->
                <div class="inline-flex items-center gap-2 px-5 py-2.5 bg-white/15 dark:bg-white/10 backdrop-blur-md rounded-full mb-8 shadow-lg border border-white/20">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                    <span class="text-sm font-bold text-white tracking-wide">Belleza y bienestar a tu alcance</span>
                </div>
                
                <!-- Título principal -->
                <h1 class="text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-extrabold mb-6 leading-tight text-white drop-shadow-lg">
                    Encontrá el profesional perfecto para vos
                </h1>
                
                <!-- Descripción -->
                <p class="text-lg sm:text-xl md:text-2xl mb-12 text-white/95 max-w-3xl mx-auto leading-relaxed font-light">
                    Conectamos clientes con profesionales certificados de belleza y bienestar. Reservá tu cita en pocos pasos.
                </p>
                
                <!-- Estadísticas destacadas -->
                <div class="flex flex-wrap items-center justify-center gap-6 md:gap-10 mb-12">
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-full bg-white/20 backdrop-blur-sm flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                        <div class="text-left">
                            <div class="text-2xl md:text-3xl font-bold text-white">+500</div>
                            <div class="text-sm text-white/80">Profesionales</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-full bg-white/20 backdrop-blur-sm flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                            </svg>
                        </div>
                        <div class="text-left">
                            <div class="text-2xl md:text-3xl font-bold text-white">+1000</div>
                            <div class="text-sm text-white/80">Servicios</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-full bg-white/20 backdrop-blur-sm flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <div class="text-left">
                            <div class="text-2xl md:text-3xl font-bold text-white">100%</div>
                            <div class="text-sm text-white/80">Certificados</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Search Box -->
            <form method="GET" action="#profesionales" class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl border border-gray-200 dark:border-gray-700 p-6 md:p-8 max-w-5xl mx-auto mt-8">
                <!-- Tipo de búsqueda -->
                <div class="mb-6">
                    <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">
                        <span class="flex items-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            Buscar por:
                        </span>
                    </label>
                    <div class="flex gap-3">
                        <label class="flex-1 group cursor-pointer">
                            <input type="radio" name="type" value="especialista" <?= $search_type === 'especialista' ? 'checked' : '' ?> class="sr-only peer">
                            <div class="flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl border-2 transition-all duration-200 <?= $search_type === 'especialista' ? 'border-primary bg-primary/5 dark:bg-primary/10 shadow-md' : 'border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 hover:border-gray-300 dark:hover:border-gray-600' ?>">
                                <svg class="w-5 h-5 <?= $search_type === 'especialista' ? 'text-primary' : 'text-gray-400 dark:text-gray-500' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                </svg>
                                <span class="font-semibold text-sm <?= $search_type === 'especialista' ? 'text-primary dark:text-primary-light' : 'text-gray-700 dark:text-gray-300' ?>">
                                    Especialistas
                                </span>
                            </div>
                        </label>
                        <label class="flex-1 group cursor-pointer">
                            <input type="radio" name="type" value="servicios" <?= $search_type === 'servicios' ? 'checked' : '' ?> class="sr-only peer">
                            <div class="flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl border-2 transition-all duration-200 <?= $search_type === 'servicios' ? 'border-primary bg-primary/5 dark:bg-primary/10 shadow-md' : 'border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 hover:border-gray-300 dark:hover:border-gray-600' ?>">
                                <svg class="w-5 h-5 <?= $search_type === 'servicios' ? 'text-primary' : 'text-gray-400 dark:text-gray-500' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                                <span class="font-semibold text-sm <?= $search_type === 'servicios' ? 'text-primary dark:text-primary-light' : 'text-gray-700 dark:text-gray-300' ?>">
                                    Servicios
                                </span>
                            </div>
                        </label>
                    </div>
                </div>
                    
                    <!-- Búsqueda principal -->
                    <div class="mb-6">
                        <label for="searchInput" class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">
                            <span class="flex items-center gap-2">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                                ¿Qué estás buscando?
                            </span>
                        </label>
                        <div class="relative">
                            <input 
                                type="text" 
                                id="searchInput"
                                name="q"
                                value="<?= htmlspecialchars($search_query) ?>"
                                placeholder="Ingresa un término de búsqueda" 
                                class="w-full px-4 py-3.5 pl-12 rounded-xl text-base text-gray-900 dark:text-gray-100 bg-white dark:bg-gray-900 border-2 border-gray-200 dark:border-gray-700 focus:outline-none focus:ring-2 focus:ring-primary/50 focus:border-primary transition-all placeholder-gray-400 dark:placeholder-gray-500"
                                aria-label="Buscar"
                            >
                            <svg class="absolute left-4 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>
                    </div>
                    
                    <!-- Filtros en fila -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                        <!-- Ubicación -->
                        <div>
                            <label for="locationSelect" class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">
                                <span class="flex items-center gap-2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                    Ubicación
                                </span>
                            </label>
                            <div class="relative">
                                <input type="hidden" name="location" id="locationInput" value="<?= htmlspecialchars($search_location) ?>">
                                <button
                                    type="button"
                                    id="locationButton"
                                    class="w-full px-4 py-3.5 pl-12 rounded-xl text-base text-gray-900 dark:text-gray-100 bg-white dark:bg-gray-900 border-2 border-gray-200 dark:border-gray-700 focus:outline-none focus:ring-2 focus:ring-primary/50 focus:border-primary transition-all cursor-pointer flex items-center justify-between hover:border-gray-300 dark:hover:border-gray-600"
                                    aria-label="Seleccionar ubicación"
                                    aria-expanded="false"
                                >
                                    <span id="locationText" class="flex items-center gap-2">
                                        <svg class="w-5 h-5 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                        <?= htmlspecialchars($search_location ?: 'Todas las ubicaciones') ?>
                                    </span>
                                    <svg class="w-5 h-5 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </button>
                                
                                <!-- Dropdown Menu -->
                                <div
                                    id="locationMenu"
                                    class="hidden absolute z-50 w-full mt-2 bg-white dark:bg-gray-800 rounded-xl shadow-xl border-2 border-gray-200 dark:border-gray-700 py-2 max-h-64 overflow-y-auto"
                                >
                                    <button
                                        type="button"
                                        class="w-full text-left flex items-center gap-3 px-4 py-3 text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors location-option"
                                        data-value=""
                                    >
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                        Todas las ubicaciones
                                    </button>
                                    <button
                                        type="button"
                                        class="w-full text-left flex items-center gap-3 px-4 py-3 text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors location-option"
                                        data-value="Buenos Aires"
                                    >
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                        Buenos Aires
                                    </button>
                                    <button
                                        type="button"
                                        class="w-full text-left flex items-center gap-3 px-4 py-3 text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors location-option"
                                        data-value="Palermo"
                                    >
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                        Palermo
                                    </button>
                                    <button
                                        type="button"
                                        class="w-full text-left flex items-center gap-3 px-4 py-3 text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors location-option"
                                        data-value="Belgrano"
                                    >
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                        Belgrano
                                    </button>
                                    <button
                                        type="button"
                                        class="w-full text-left flex items-center gap-3 px-4 py-3 text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors location-option"
                                        data-value="Recoleta"
                                    >
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                        Recoleta
                                    </button>
                                    <button
                                        type="button"
                                        class="w-full text-left flex items-center gap-3 px-4 py-3 text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors location-option"
                                        data-value="CABA"
                                    >
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                        CABA
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Categoría -->
                        <div>
                            <label for="categorySelect" class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">
                                <span class="flex items-center gap-2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                    </svg>
                                    Categoría
                                </span>
                            </label>
                            <div class="relative">
                                <select 
                                    name="category" 
                                    id="categorySelect"
                                    class="w-full px-4 py-3.5 pl-12 pr-10 rounded-xl text-base text-gray-900 dark:text-gray-100 bg-white dark:bg-gray-900 border-2 border-gray-200 dark:border-gray-700 focus:outline-none focus:ring-2 focus:ring-primary/50 focus:border-primary transition-all appearance-none cursor-pointer hover:border-gray-300 dark:hover:border-gray-600"
                                >
                                    <option value="">Todas las categorías</option>
                                    <?php foreach ($service_categories as $cat): ?>
                                        <option value="<?= htmlspecialchars($cat) ?>" <?= $search_category === $cat ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <svg class="absolute left-4 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400 dark:text-gray-500 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                </svg>
                                <svg class="absolute right-4 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400 dark:text-gray-500 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Botones de acción -->
                    <div class="flex flex-col sm:flex-row gap-3">
                        <button 
                            type="submit"
                            class="flex-1 px-6 py-3.5 rounded-xl text-base font-semibold text-white bg-primary hover:bg-primary-dark transition-all duration-200 shadow-lg hover:shadow-xl flex items-center justify-center gap-2 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2"
                            aria-label="Buscar"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            <span>Buscar</span>
                        </button>
                        <?php if (!empty($search_query) || !empty($search_location) || !empty($search_category)): ?>
                        <a 
                            href="index.php"
                            class="px-6 py-3.5 rounded-xl text-base font-semibold text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 transition-all duration-200 border-2 border-gray-200 dark:border-gray-600 flex items-center justify-center gap-2 focus:outline-none focus:ring-2 focus:ring-gray-400 focus:ring-offset-2"
                            aria-label="Limpiar filtros"
                            title="Limpiar filtros de búsqueda"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                            <span>Limpiar filtros</span>
                        </a>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!empty($search_query) || !empty($search_location) || !empty($search_category) || (empty($search_category) && (!empty($search_query) || !empty($search_location)))): ?>
                    <!-- Indicador de filtros activos -->
                    <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-gray-600 dark:text-gray-400">Filtros aplicados:</span>
                            <?php if (!empty($search_query)): ?>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-primary/10 dark:bg-primary/20 text-primary dark:text-primary-light rounded-lg text-sm font-medium">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                    </svg>
                                    <?= htmlspecialchars($search_query) ?>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($search_category)): ?>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-primary/10 dark:bg-primary/20 text-primary dark:text-primary-light rounded-lg text-sm font-medium">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                    </svg>
                                    <?= htmlspecialchars($search_category) ?>
                                </span>
                            <?php else: ?>
                                <!-- Mostrar "Todo" cuando no hay categoría seleccionada -->
                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-primary/10 dark:bg-primary/20 text-primary dark:text-primary-light rounded-lg text-sm font-medium">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                                    </svg>
                                    Todo
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($search_location)): ?>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-primary/10 dark:bg-primary/20 text-primary dark:text-primary-light rounded-lg text-sm font-medium">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                    <?= htmlspecialchars($search_location) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </form>
                
                <!-- Filtros rápidos por categoría -->
                <?php if (!empty($service_categories)): ?>
                <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700">
                    <div class="flex items-center gap-2 mb-4">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                        </svg>
                        <span class="text-sm font-semibold text-white">Filtros rápidos:</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 md:gap-3">
                <?php
                // Botón "Todo" - primer elemento
                $all_url = 'index.php?type=' . urlencode($search_type);
                if (!empty($search_query)) {
                    $all_url .= '&q=' . urlencode($search_query);
                }
                if (!empty($search_location)) {
                    $all_url .= '&location=' . urlencode($search_location);
                }
                ?>
                        <a href="<?= htmlspecialchars($all_url) ?>" class="group inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 border-2 border-gray-300 dark:border-gray-600 rounded-full font-semibold text-sm transition-all duration-200 shadow-sm hover:shadow-md transform hover:scale-105 active:scale-95 hover:border-primary dark:hover:border-primary <?= empty($search_category) ? 'border-primary dark:border-primary bg-primary/5 dark:bg-primary/10' : '' ?>">
                            <span>Todo</span>
                            <svg class="w-3.5 h-3.5 opacity-0 group-hover:opacity-100 transform group-hover:translate-x-0.5 transition-all duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                            </svg>
                        </a>
                <?php
                // Paleta de colores disponible (se asignan dinámicamente)
                $color_palette = [
                    ['bg-blue-100 dark:bg-blue-900/30', 'text-blue-700 dark:text-blue-300', 'border-blue-200 dark:border-blue-700', 'hover:bg-blue-200 dark:hover:bg-blue-800/50'],
                    ['bg-pink-100 dark:bg-pink-900/30', 'text-pink-700 dark:text-pink-300', 'border-pink-200 dark:border-pink-700', 'hover:bg-pink-200 dark:hover:bg-pink-800/50'],
                    ['bg-purple-100 dark:bg-purple-900/30', 'text-purple-700 dark:text-purple-300', 'border-purple-200 dark:border-purple-700', 'hover:bg-purple-200 dark:hover:bg-purple-800/50'],
                    ['bg-red-100 dark:bg-red-900/30', 'text-red-700 dark:text-red-300', 'border-red-200 dark:border-red-700', 'hover:bg-red-200 dark:hover:bg-red-800/50'],
                    ['bg-orange-100 dark:bg-orange-900/30', 'text-orange-700 dark:text-orange-300', 'border-orange-200 dark:border-orange-700', 'hover:bg-orange-200 dark:hover:bg-orange-800/50'],
                    ['bg-indigo-100 dark:bg-indigo-900/30', 'text-indigo-700 dark:text-indigo-300', 'border-indigo-200 dark:border-indigo-700', 'hover:bg-indigo-200 dark:hover:bg-indigo-800/50'],
                    ['bg-green-100 dark:bg-green-900/30', 'text-green-700 dark:text-green-300', 'border-green-200 dark:border-green-700', 'hover:bg-green-200 dark:hover:bg-green-800/50'],
                    ['bg-cyan-100 dark:bg-cyan-900/30', 'text-cyan-700 dark:text-cyan-300', 'border-cyan-200 dark:border-cyan-700', 'hover:bg-cyan-200 dark:hover:bg-cyan-800/50'],
                    ['bg-teal-100 dark:bg-teal-900/30', 'text-teal-700 dark:text-teal-300', 'border-teal-200 dark:border-teal-700', 'hover:bg-teal-200 dark:hover:bg-teal-800/50'],
                    ['bg-amber-100 dark:bg-amber-900/30', 'text-amber-700 dark:text-amber-300', 'border-amber-200 dark:border-amber-700', 'hover:bg-amber-200 dark:hover:bg-amber-800/50'],
                    ['bg-emerald-100 dark:bg-emerald-900/30', 'text-emerald-700 dark:text-emerald-300', 'border-emerald-200 dark:border-emerald-700', 'hover:bg-emerald-200 dark:hover:bg-emerald-800/50'],
                    ['bg-rose-100 dark:bg-rose-900/30', 'text-rose-700 dark:text-rose-300', 'border-rose-200 dark:border-rose-700', 'hover:bg-rose-200 dark:hover:bg-rose-800/50'],
                    ['bg-violet-100 dark:bg-violet-900/30', 'text-violet-700 dark:text-violet-300', 'border-violet-200 dark:border-violet-700', 'hover:bg-violet-200 dark:hover:bg-violet-800/50'],
                    ['bg-fuchsia-100 dark:bg-fuchsia-900/30', 'text-fuchsia-700 dark:text-fuchsia-300', 'border-fuchsia-200 dark:border-fuchsia-700', 'hover:bg-fuchsia-200 dark:hover:bg-fuchsia-800/50'],
                    ['bg-sky-100 dark:bg-sky-900/30', 'text-sky-700 dark:text-sky-300', 'border-sky-200 dark:border-sky-700', 'hover:bg-sky-200 dark:hover:bg-sky-800/50'],
                ];
                
                // Función para obtener color dinámicamente basado en el nombre de la categoría
                function getCategoryColor($category_name, $color_palette) {
                    $hash = crc32(strtolower($category_name));
                    $index = abs($hash) % count($color_palette);
                    return $color_palette[$index];
                }
                
                // Ordenar categorías alfabéticamente
                $sorted_categories = $service_categories;
                sort($sorted_categories);
                
                // Mostrar todas las categorías desde la base de datos ordenadas alfabéticamente
                if (!empty($sorted_categories)):
                    foreach ($sorted_categories as $cat):
                        $category_url = 'index.php?category=' . urlencode($cat) . '&type=servicios';
                        $colors = getCategoryColor($cat, $color_palette);
                        $color_classes = implode(' ', $colors);
                ?>
                        <a href="<?= htmlspecialchars($category_url) ?>" class="group inline-flex items-center justify-center gap-2 px-4 py-2.5 <?= $color_classes ?> border rounded-full font-semibold text-sm transition-all duration-200 shadow-sm hover:shadow-md transform hover:scale-105 active:scale-95">
                            <span><?= Helper::escape($cat) ?></span>
                            <svg class="w-3.5 h-3.5 opacity-0 group-hover:opacity-100 transform group-hover:translate-x-0.5 transition-all duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                            </svg>
                        </a>
                <?php 
                    endforeach;
                else: ?>
                    <p class="text-gray-600 dark:text-gray-400 text-center w-full py-8">No hay categorías disponibles en este momento.</p>
                <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Featured Professionals -->
    <section id="profesionales" class="py-16 md:py-24 bg-gradient-to-b from-white to-gray-50 dark:from-gray-900 dark:to-gray-800">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8">
            <!-- Header Section -->
            <div class="text-center mb-12">
                <div class="inline-flex items-center gap-2 px-4 py-2 bg-primary/10 dark:bg-primary/20 rounded-full mb-4">
                    <svg class="w-5 h-5 text-primary dark:text-primary-light" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                    <span class="text-sm font-semibold text-primary dark:text-primary-light">
                        <?php if ($search_type === 'servicios'): ?>
                            <?php if (!empty($search_query) || !empty($search_location) || !empty($search_category)): ?>
                                Resultados de búsqueda
                            <?php else: ?>
                                Catálogo de servicios
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (!empty($search_query) || !empty($search_location) || !empty($search_category)): ?>
                                Resultados de búsqueda
                            <?php else: ?>
                                Nuestros especialistas
                            <?php endif; ?>
                        <?php endif; ?>
                    </span>
                </div>
                <h2 class="text-4xl md:text-5xl font-bold mb-4 text-gray-900 dark:text-white">
                    <?php if ($search_type === 'servicios'): ?>
                        <?php if (!empty($search_query) || !empty($search_location) || !empty($search_category)): ?>
                            Servicios encontrados
                        <?php else: ?>
                            Servicios destacados
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if (!empty($search_query) || !empty($search_location) || !empty($search_category)): ?>
                            Especialistas encontrados
                        <?php else: ?>
                            Especialistas destacados
                        <?php endif; ?>
                    <?php endif; ?>
                </h2>
            </div>
            
            <?php if ($search_type === 'servicios' && empty($featured_services) && (!empty($search_query) || !empty($search_location) || !empty($search_category))): ?>
                <div class="text-center py-16">
                    <div class="max-w-md mx-auto">
                        <div class="w-24 h-24 mx-auto mb-6 bg-gray-100 dark:bg-gray-800 rounded-full flex items-center justify-center">
                            <svg class="w-12 h-12 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-2">No se encontraron resultados</h3>
                        <p class="text-gray-600 dark:text-gray-400 mb-6">Intenta ajustar tus filtros de búsqueda o explorar otras opciones.</p>
                        <a href="index.php" class="inline-flex items-center gap-2 px-6 py-3 bg-primary hover:bg-primary-dark text-white rounded-xl font-semibold transition-all shadow-lg hover:shadow-xl">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                            </svg>
                            Limpiar filtros
                        </a>
                    </div>
                </div>
            <?php elseif ($search_type === 'especialista' && empty($featured_professionals) && (!empty($search_query) || !empty($search_location) || !empty($search_category))): ?>
                <div class="text-center py-16">
                    <div class="max-w-md mx-auto">
                        <div class="w-24 h-24 mx-auto mb-6 bg-gray-100 dark:bg-gray-800 rounded-full flex items-center justify-center">
                            <svg class="w-12 h-12 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-2">No se encontraron especialistas</h3>
                        <p class="text-gray-600 dark:text-gray-400 mb-6">Intenta ajustar tus filtros de búsqueda o explorar otras ubicaciones.</p>
                        <a href="index.php" class="inline-flex items-center gap-2 px-6 py-3 bg-primary hover:bg-primary-dark text-white rounded-xl font-semibold transition-all shadow-lg hover:shadow-xl">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                            </svg>
                            Limpiar filtros
                        </a>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($search_type === 'servicios'): ?>
                <!-- Grid de Servicios -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 md:gap-8">
                <?php
                require_once __DIR__ . '/cliente/includes/image_helper.php';
                $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                $view_profesional_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'profesional/public-profile.php';
                $view_servicio_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'view-servicio.php';
                
                // Modalidades disponibles
                $modality_options = [
                    'local' => 'En mi Local',
                    'domicilio' => 'A Domicilio',
                    'virtual' => 'Virtual / On-Line'
                ];
                
                if (!empty($featured_services)):
                    foreach ($featured_services as $idx => $service):
                        $main_img = $service['gallery'][0] ?? null;
                        $service_img_url = $main_img ? buildProfileImageUrl($main_img) : '';
                        $prof_name = !empty($service['display_name']) ? $service['display_name'] : trim(($service['first_name'] ?? '') . ' ' . ($service['last_name'] ?? ''));
                        $prof_location = trim(($service['locality'] ?? '') . ($service['zone'] ? ' - ' . $service['zone'] : ''));
                        if (empty($prof_location)) {
                            $prof_location = $service['province'] ?? 'Buenos Aires';
                        }
                        $service_url = $view_servicio_path . '?id=' . urlencode((string)$service['id']);
                        $profesional_url = $view_profesional_path . '?id=' . urlencode((string)$service['professional_user_id']);
                ?>
                    <div class="group bg-white dark:bg-gray-800 rounded-2xl shadow-lg hover:shadow-2xl transition-all duration-300 border-2 border-gray-100 dark:border-gray-700 hover:border-primary/30 dark:hover:border-primary/50 overflow-hidden flex flex-col h-full transform hover:-translate-y-1">
                        <!-- Header: Imagen con overlay -->
                        <div class="relative w-full h-56 bg-gradient-to-br from-gray-100 to-gray-200 dark:from-gray-700 dark:to-gray-800 overflow-hidden">
                            <?php if ($service_img_url): ?>
                                <img src="<?= htmlspecialchars($service_img_url) ?>" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110" alt="<?= Helper::escape($service['title'] ?? 'Servicio') ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            <?php endif; ?>
                            <div class="w-full h-full <?= $service_img_url ? 'hidden' : 'flex' ?> items-center justify-center bg-gradient-to-br from-gray-100 to-gray-200 dark:from-gray-700 dark:to-gray-800">
                                <svg class="w-16 h-16 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                </svg>
                            </div>
                            <!-- Overlay gradient -->
                            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
                            <!-- Badge de categoría -->
                            <div class="absolute top-3 left-3">
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-white/90 dark:bg-gray-800/90 text-gray-700 dark:text-gray-300 backdrop-blur-sm shadow-sm">
                                    <?= Helper::escape($service['service_type'] ?? '') ?>
                                </span>
                            </div>
                        </div>
                        
                        <!-- Body: Contenido -->
                        <div class="p-6 flex-1 flex flex-col">
                            <!-- Título -->
                            <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-3 line-clamp-2 min-h-[3.5rem] group-hover:text-primary dark:group-hover:text-primary-light transition-colors">
                                <?= Helper::escape($service['title'] ?? 'Servicio') ?>
                            </h3>
                            
                            <!-- Modalidades -->
                            <?php if (!empty($service['modalities']) && is_array($service['modalities'])): ?>
                                <div class="flex flex-wrap gap-2 mb-4">
                                    <?php foreach ($service['modalities'] as $mod): ?>
                                        <span class="px-3 py-1 text-xs font-medium rounded-full bg-primary/10 dark:bg-primary/20 text-primary dark:text-primary-light border border-primary/20">
                                            <?= Helper::escape($modality_options[$mod] ?? $mod) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Descripción -->
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4 line-clamp-3 flex-1 min-h-[3.75rem]">
                                <?= Helper::escape($service['description'] ?: 'Sin descripción') ?>
                            </p>
                            
                            <!-- Precio y Duración -->
                            <div class="flex items-baseline justify-between mb-5 pt-4 border-t border-gray-200 dark:border-gray-700">
                                <div>
                                    <span class="text-3xl font-bold text-primary dark:text-primary-light">
                                        $<?= number_format((float)($service['price'] ?? 0), 0, ',', '.') ?>
                                    </span>
                                </div>
                                <div class="flex items-center gap-1 text-sm text-gray-500 dark:text-gray-400">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    <span class="font-medium"><?= number_format((int)($service['duration'] ?? 0), 0, ',', '.') ?> min</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Footer: Acciones -->
                        <div class="px-6 pb-6 space-y-2">
                            <a href="<?= htmlspecialchars($service_url) ?>" class="w-full px-6 py-3.5 bg-gradient-to-r from-primary to-primary-dark hover:from-primary-dark hover:to-primary text-white rounded-xl transition-all duration-200 text-center text-base font-semibold shadow-lg hover:shadow-xl flex items-center justify-center gap-2 transform hover:scale-[1.02] active:scale-[0.98]">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                </svg>
                                <span>Ver detalles del servicio</span>
                                <svg class="w-4 h-4 ml-1 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </a>
                            <a href="<?= htmlspecialchars($profesional_url) ?>" class="w-full px-6 py-3 text-sm text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary-light hover:bg-gray-100 dark:hover:bg-gray-700 rounded-xl transition-all duration-200 text-center font-medium flex items-center justify-center gap-2">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                </svg>
                                Ver perfil del profesional
                            </a>
                        </div>
                    </div>
                <?php
                    endforeach;
                endif;
                ?>
                </div>
            <?php else: ?>
                <!-- Grid de Profesionales -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 md:gap-8">
                <?php
                require_once __DIR__ . '/cliente/includes/image_helper.php';
                $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
                $view_profesional_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'profesional/public-profile.php';
                
                if (!empty($featured_professionals)):
                    foreach ($featured_professionals as $idx => $prof):
                        $prof_name = !empty($prof['display_name']) ? $prof['display_name'] : trim(($prof['first_name'] ?? '') . ' ' . ($prof['last_name'] ?? ''));
                        $prof_location = trim(($prof['locality'] ?? '') . ($prof['zone'] ? ' - ' . $prof['zone'] : ''));
                        if (empty($prof_location)) {
                            $prof_location = $prof['province'] ?? 'Buenos Aires';
                        }
                        $prof_img = buildProfileImageUrl($prof['profile_image_url'] ?? '');
                        if (strpos($prof_img, '?') === false) {
                            $prof_img .= '?t=' . time();
                        } else {
                            $prof_img .= '&t=' . time();
                        }
                        $prof_url = $view_profesional_path . '?id=' . urlencode((string)$prof['user_id']);
                        // Agregar parámetros de búsqueda si existen para poder volver con el filtro
                        $return_params = [];
                        if (!empty($search_query)) {
                            $return_params['q'] = $search_query;
                        }
                        if (!empty($search_location)) {
                            $return_params['location'] = $search_location;
                        }
                        if (!empty($search_category)) {
                            $return_params['category'] = $search_category;
                        }
                        if (!empty($search_type) && $search_type !== 'especialista') {
                            $return_params['type'] = $search_type;
                        }
                        if (!empty($return_params)) {
                            $return_url = '/index.php?' . http_build_query($return_params);
                            $prof_url .= '&return=' . urlencode($return_url);
                        }
                        $fallback_img = 'pof-' . (($idx % 4) + 1) . '.jpg';
                ?>
                    <div class="group bg-white dark:bg-gray-800 rounded-2xl shadow-lg hover:shadow-2xl transition-all duration-300 border-2 border-gray-100 dark:border-gray-700 hover:border-primary/30 dark:hover:border-primary/50 overflow-hidden flex flex-col h-full transform hover:-translate-y-1">
                        <!-- Header: Imagen con overlay -->
                        <div class="relative w-full h-56 bg-gradient-to-br from-gray-100 to-gray-200 dark:from-gray-700 dark:to-gray-800 overflow-hidden">
                            <img 
                                src="<?= htmlspecialchars($prof_img) ?>" 
                                alt="<?= Helper::escape($prof_name) ?>" 
                                class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110"
                                onerror="this.onerror=null; this.src='<?= $assets_path ?>/img/<?= $fallback_img ?>'"
                            >
                            <!-- Overlay gradient -->
                            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/20 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
                            
                            <!-- Badges de certificación -->
                            <div class="absolute top-3 right-3 flex gap-2">
                                <div class="bg-white/95 dark:bg-gray-800/95 backdrop-blur-sm rounded-full p-1.5 shadow-lg">
                                    <img src="<?= $assets_path ?>/img/ico-belleza.png" alt="Avalado" class="w-6 h-6 rounded-full">
                                </div>
                                <div class="bg-white/95 dark:bg-gray-800/95 backdrop-blur-sm rounded-full p-1.5 shadow-lg">
                                    <img src="<?= $assets_path ?>/img/ico-cifeta.png" alt="Avalado" class="w-6 h-6 rounded-full">
                                </div>
                            </div>
                            
                            <!-- Badge de servicios (en la esquina inferior izquierda) -->
                            <?php if (!empty($prof['services_count'])): ?>
                                <div class="absolute bottom-3 left-3">
                                    <div class="bg-white/95 dark:bg-gray-800/95 backdrop-blur-sm rounded-lg px-3 py-1.5 shadow-lg flex items-center gap-2">
                                        <svg class="w-4 h-4 text-primary dark:text-primary-light" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                        </svg>
                                        <span class="text-xs font-bold text-gray-900 dark:text-white">
                                            <?= (int)$prof['services_count'] ?> servicio<?= (int)$prof['services_count'] !== 1 ? 's' : '' ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Body: Contenido -->
                        <div class="p-6 flex-1 flex flex-col">
                            <!-- Título -->
                            <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-3 line-clamp-2 min-h-[3.5rem] group-hover:text-primary dark:group-hover:text-primary-light transition-colors">
                                <?= Helper::escape($prof_name) ?>
                            </h3>
                            
                            <!-- Ubicación -->
                            <div class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400 mb-5">
                                <div class="flex-shrink-0 w-8 h-8 rounded-full bg-primary/10 dark:bg-primary/20 flex items-center justify-center">
                                    <svg class="w-4 h-4 text-primary dark:text-primary-light" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    </svg>
                                </div>
                                <span class="font-medium"><?= Helper::escape($prof_location) ?></span>
                            </div>
                            
                            <!-- Separador decorativo -->
                            <div class="flex-1 flex items-end">
                                <div class="w-full h-px bg-gradient-to-r from-transparent via-gray-200 dark:via-gray-700 to-transparent"></div>
                            </div>
                        </div>
                        
                        <!-- Footer: Acciones -->
                        <div class="px-6 pb-6">
                            <a href="<?= htmlspecialchars($prof_url) ?>" class="w-full px-6 py-3.5 bg-gradient-to-r from-primary to-primary-dark hover:from-primary-dark hover:to-primary text-white rounded-xl transition-all duration-200 text-center text-base font-semibold shadow-lg hover:shadow-xl flex items-center justify-center gap-2 transform hover:scale-[1.02] active:scale-[0.98]">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                </svg>
                                <span>Ver perfil completo</span>
                                <svg class="w-4 h-4 ml-1 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </a>
                        </div>
                    </div>
                <?php
                    endforeach;
                endif;
                ?>
                </div>
                
                <!-- Paginación -->
                <?php if ($total_pages > 1): ?>
                <div class="mt-12 flex flex-col items-center gap-4">
                    <div class="flex items-center gap-2">
                        <?php
                        // Construir URL base con parámetros actuales
                        $pagination_base_url = 'index.php?type=' . urlencode($search_type);
                        if (!empty($search_query)) {
                            $pagination_base_url .= '&q=' . urlencode($search_query);
                        }
                        if (!empty($search_location)) {
                            $pagination_base_url .= '&location=' . urlencode($search_location);
                        }
                        if (!empty($search_category)) {
                            $pagination_base_url .= '&category=' . urlencode($search_category);
                        }
                        
                        // Botón anterior
                        if ($current_page > 1):
                            $prev_url = $pagination_base_url . '&page=' . ($current_page - 1);
                        ?>
                            <a href="<?= htmlspecialchars($prev_url) ?>" class="px-4 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all font-medium">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                                </svg>
                            </a>
                        <?php else: ?>
                            <span class="px-4 py-2 bg-gray-100 dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-400 dark:text-gray-600 cursor-not-allowed">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                                </svg>
                            </span>
                        <?php endif; ?>
                        
                        <!-- Números de página -->
                        <div class="flex items-center gap-1">
                            <?php
                            $start_page = max(1, $current_page - 2);
                            $end_page = min($total_pages, $current_page + 2);
                            
                            if ($start_page > 1): ?>
                                <a href="<?= htmlspecialchars($pagination_base_url . '&page=1') ?>" class="px-3 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all font-medium">1</a>
                                <?php if ($start_page > 2): ?>
                                    <span class="px-2 text-gray-500 dark:text-gray-400">...</span>
                                <?php endif; ?>
                            <?php endif; ?>
                            
                            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                                <?php if ($i == $current_page): ?>
                                    <span class="px-4 py-2 bg-primary text-white rounded-lg font-semibold"><?= $i ?></span>
                                <?php else: ?>
                                    <a href="<?= htmlspecialchars($pagination_base_url . '&page=' . $i) ?>" class="px-4 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all font-medium"><?= $i ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php if ($end_page < $total_pages): ?>
                                <?php if ($end_page < $total_pages - 1): ?>
                                    <span class="px-2 text-gray-500 dark:text-gray-400">...</span>
                                <?php endif; ?>
                                <a href="<?= htmlspecialchars($pagination_base_url . '&page=' . $total_pages) ?>" class="px-3 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all font-medium"><?= $total_pages ?></a>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Botón siguiente -->
                        <?php if ($current_page < $total_pages):
                            $next_url = $pagination_base_url . '&page=' . ($current_page + 1);
                        ?>
                            <a href="<?= htmlspecialchars($next_url) ?>" class="px-4 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all font-medium">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </a>
                        <?php else: ?>
                            <span class="px-4 py-2 bg-gray-100 dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-400 dark:text-gray-600 cursor-not-allowed">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Mostrando <?= min(($current_page - 1) * $per_page + 1, $total_results) ?>-<?= min($current_page * $per_page, $total_results) ?> de <?= $total_results ?> resultados
                    </p>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="relative py-20 md:py-28 overflow-hidden">
        <!-- Background con gradiente y patrones -->
        <div class="absolute inset-0 bg-gradient-to-br from-primary via-primary-dark to-primary/90 dark:from-gray-800 dark:via-gray-900 dark:to-gray-800"></div>
        
        <!-- Patrón decorativo -->
        <div class="absolute inset-0 opacity-5">
            <div class="absolute inset-0" style="background-image: radial-gradient(circle at 2px 2px, rgba(255,255,255,0.3) 1px, transparent 0); background-size: 50px 50px;"></div>
        </div>
        
        <!-- Elementos decorativos flotantes -->
        <div class="absolute top-10 left-10 w-32 h-32 bg-white/10 rounded-full blur-3xl"></div>
        <div class="absolute bottom-10 right-10 w-40 h-40 bg-white/10 rounded-full blur-3xl"></div>
        
        <div class="container mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <div class="max-w-4xl mx-auto text-center">
                <!-- Badge -->
                <div class="inline-flex items-center gap-2 px-4 py-2 bg-white/15 dark:bg-white/10 backdrop-blur-sm rounded-full mb-6 border border-white/20">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                    <span class="text-sm font-semibold text-white">Para profesionales</span>
                </div>
                
                <!-- Título -->
                <h2 class="text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-extrabold mb-6 text-white leading-tight">
                    ¿Sos profesional?
                </h2>
                
                <!-- Descripción -->
                <p class="text-xl md:text-2xl mb-10 text-white/95 max-w-2xl mx-auto leading-relaxed font-light">
                    Únete a Belleza Baires y llegá a miles de clientes. Creá tu perfil gratis y empezá a recibir reservas hoy mismo.
                </p>
                
                <!-- Botones de acción -->
                <div class="flex flex-col sm:flex-row items-center justify-center gap-4 mb-8">
                    <a href="register.php" class="group inline-flex items-center justify-center gap-3 bg-white text-primary px-8 py-4 rounded-xl font-bold text-lg hover:bg-gray-50 transition-all duration-200 shadow-xl hover:shadow-2xl transform hover:scale-105 active:scale-95">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                        </svg>
                        <span>Regístrate gratis</span>
                        <svg class="w-5 h-5 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </a>
                    <a href="#como-funciona" class="inline-flex items-center justify-center gap-2 px-8 py-4 rounded-xl font-semibold text-lg text-white border-2 border-white/30 hover:border-white/50 hover:bg-white/10 transition-all duration-200 backdrop-blur-sm">
                        <span>Saber más</span>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </a>
                </div>
                
                <!-- Beneficios destacados -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mt-12">
                    <div class="flex flex-col items-center gap-3 p-6 bg-white/10 dark:bg-white/5 backdrop-blur-sm rounded-xl border border-white/20">
                        <div class="w-12 h-12 rounded-full bg-white/20 flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <h3 class="text-lg font-bold text-white">Sin comisiones</h3>
                        <p class="text-sm text-white/80 text-center">Ganá más, sin costos ocultos</p>
                    </div>
                    <div class="flex flex-col items-center gap-3 p-6 bg-white/10 dark:bg-white/5 backdrop-blur-sm rounded-xl border border-white/20">
                        <div class="w-12 h-12 rounded-full bg-white/20 flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                            </svg>
                        </div>
                        <h3 class="text-lg font-bold text-white">Configuración rápida</h3>
                        <p class="text-sm text-white/80 text-center">Perfil listo en minutos</p>
                    </div>
                    <div class="flex flex-col items-center gap-3 p-6 bg-white/10 dark:bg-white/5 backdrop-blur-sm rounded-xl border border-white/20">
                        <div class="w-12 h-12 rounded-full bg-white/20 flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                        <h3 class="text-lg font-bold text-white">Más clientes</h3>
                        <p class="text-sm text-white/80 text-center">Alcance a miles de usuarios</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <?php
    // Definir variables necesarias para el footer modular
    if (!isset($assets_path)) {
        $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
        $assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'assets';
    }
    if (!isset($index_path)) {
        $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
        $index_path = ($public_path ? rtrim($public_path, '/') . '/' : '') . 'index.php';
    }
    include __DIR__ . '/includes/footer.php';
    ?>

    <script src="<?= $assets_path ?>/js/theme.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Location dropdown toggle
            const locationButton = document.getElementById('locationButton');
            const locationMenu = document.getElementById('locationMenu');
            const locationText = document.getElementById('locationText');
            
            if (locationButton && locationMenu) {
                locationButton.addEventListener('click', function(e) {
                    e.stopPropagation();
                    locationMenu.classList.toggle('hidden');
                    const isExpanded = locationMenu.classList.contains('hidden') ? 'false' : 'true';
                    locationButton.setAttribute('aria-expanded', isExpanded);
                });

                // Close menu when clicking outside
                document.addEventListener('click', function(e) {
                    if (!locationButton.contains(e.target) && !locationMenu.contains(e.target)) {
                        locationMenu.classList.add('hidden');
                        locationButton.setAttribute('aria-expanded', 'false');
                    }
                });

                // Handle option selection
                const locationInput = document.getElementById('locationInput');
                const locationOptions = locationMenu.querySelectorAll('.location-option');
                locationOptions.forEach(option => {
                    option.addEventListener('click', function() {
                        const value = this.getAttribute('data-value');
                        const displayText = value || 'Buenos Aires';
                        locationText.textContent = displayText;
                        if (locationInput) {
                            locationInput.value = value;
                        }
                        locationMenu.classList.add('hidden');
                        locationButton.setAttribute('aria-expanded', 'false');
                    });
                });
            }

            // Mobile menu toggle (flotante)
            const mobileMenuButton = document.getElementById('mobileMenuButton');
            const mobileMenu = document.getElementById('mobileMenu');
            const mobileMenuOverlay = document.getElementById('mobileMenuOverlay');
            const mobileMenuClose = document.getElementById('mobileMenuClose');
            
            function openMobileMenu() {
                if (mobileMenu && mobileMenuOverlay) {
                    mobileMenu.classList.remove('hidden');
                    mobileMenuOverlay.classList.remove('hidden');
                    mobileMenu.classList.remove('translate-x-full');
                    document.body.style.overflow = 'hidden'; // Prevenir scroll del body
                    if (mobileMenuButton) {
                        mobileMenuButton.setAttribute('aria-expanded', 'true');
                    }
                }
            }
            
            function closeMobileMenu() {
                if (mobileMenu && mobileMenuOverlay) {
                    mobileMenu.classList.add('translate-x-full');
                    setTimeout(() => {
                        mobileMenu.classList.add('hidden');
                        mobileMenuOverlay.classList.add('hidden');
                    }, 300);
                    document.body.style.overflow = ''; // Restaurar scroll del body
                    if (mobileMenuButton) {
                        mobileMenuButton.setAttribute('aria-expanded', 'false');
                    }
                }
            }
            
            if (mobileMenuButton && mobileMenu && mobileMenuOverlay) {
                mobileMenuButton.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    openMobileMenu();
                });
                
                if (mobileMenuClose) {
                    mobileMenuClose.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        closeMobileMenu();
                    });
                }
                
                // Cerrar al hacer clic en el overlay
                mobileMenuOverlay.addEventListener('click', function() {
                    closeMobileMenu();
                });
                
                // Cerrar al hacer clic en un enlace del menú
                const mobileMenuLinks = mobileMenu.querySelectorAll('a');
                mobileMenuLinks.forEach(link => {
                    link.addEventListener('click', function() {
                        closeMobileMenu();
                    });
                });
                
                // Cerrar con ESC
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape' && !mobileMenu.classList.contains('hidden')) {
                        closeMobileMenu();
                    }
                });
            }

            // Scroll to Top Button
            const scrollToTopButton = document.getElementById('scrollToTop');
            
            function toggleScrollButton() {
                if (scrollToTopButton) {
                    if (window.scrollY > 300) {
                        scrollToTopButton.classList.remove('opacity-0', 'pointer-events-none');
                        scrollToTopButton.classList.add('opacity-100');
                    } else {
                        scrollToTopButton.classList.add('opacity-0', 'pointer-events-none');
                        scrollToTopButton.classList.remove('opacity-100');
                    }
                }
            }
            
            if (scrollToTopButton) {
                // Mostrar/ocultar botón según scroll
                window.addEventListener('scroll', toggleScrollButton);
                
                // Scroll suave al hacer clic
                scrollToTopButton.addEventListener('click', function() {
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                });
            }

            // User menu toggle (si está logueado)
            const userMenuButton = document.getElementById('userMenuButton');
            const userMenu = document.getElementById('userMenu');
            
            if (userMenuButton && userMenu) {
                userMenuButton.addEventListener('click', function(e) {
                    e.stopPropagation();
                    userMenu.classList.toggle('hidden');
                    const isExpanded = userMenu.classList.contains('hidden') ? 'false' : 'true';
                    userMenuButton.setAttribute('aria-expanded', isExpanded);
                });

                // Close menu when clicking outside
                document.addEventListener('click', function(e) {
                    if (!userMenuButton.contains(e.target) && !userMenu.contains(e.target)) {
                        userMenu.classList.add('hidden');
                        userMenuButton.setAttribute('aria-expanded', 'false');
                    }
                });
            }

            // Theme toggle button
            const themeToggle = document.getElementById('themeToggle');
            if (themeToggle) {
                themeToggle.addEventListener('click', function() {
                    if (window.themeManager) {
                        window.themeManager.toggleTheme();
                    }
                });
            }

            // Radio buttons para tipo de búsqueda
            const searchTypeRadios = document.querySelectorAll('input[name="type"]');
            searchTypeRadios.forEach(radio => {
                radio.addEventListener('change', function() {
                    // Actualizar clases visuales
                    searchTypeRadios.forEach(r => {
                        const label = r.closest('label');
                        if (label) {
                            const div = label.querySelector('div');
                            const svg = label.querySelector('svg');
                            const span = label.querySelector('span');
                            if (div) {
                                if (r.checked) {
                                    div.classList.remove('border-gray-200', 'dark:border-gray-700', 'bg-gray-50', 'dark:bg-gray-900/50', 'hover:border-gray-300', 'dark:hover:border-gray-600');
                                    div.classList.add('border-primary', 'bg-primary/5', 'dark:bg-primary/10', 'shadow-md');
                                    if (svg) svg.classList.remove('text-gray-400', 'dark:text-gray-500');
                                    if (svg) svg.classList.add('text-primary');
                                    if (span) span.classList.remove('text-gray-700', 'dark:text-gray-300');
                                    if (span) span.classList.add('text-primary', 'dark:text-primary-light');
                                } else {
                                    div.classList.remove('border-primary', 'bg-primary/5', 'dark:bg-primary/10', 'shadow-md');
                                    div.classList.add('border-gray-200', 'dark:border-gray-700', 'bg-gray-50', 'dark:bg-gray-900/50', 'hover:border-gray-300', 'dark:hover:border-gray-600');
                                    if (svg) svg.classList.remove('text-primary');
                                    if (svg) svg.classList.add('text-gray-400', 'dark:text-gray-500');
                                    if (span) span.classList.remove('text-primary', 'dark:text-primary-light');
                                    if (span) span.classList.add('text-gray-700', 'dark:text-gray-300');
                                }
                            }
                        }
                    });
                });
            });
        });
    </script>
</body>
</html>
