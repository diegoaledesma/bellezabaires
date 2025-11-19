<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;

$db = Database::getInstance();
$message = '';
$error = '';
$activeTab = $_GET['tab'] ?? 'categories';

// Parámetros de búsqueda y paginación
$search = trim($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10; // Elementos por página

// Procesar formularios según el tab activo
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $tab = $_POST['tab'] ?? $activeTab;
    $activeTab = $tab;
    
    // Validar CSRF
    if (!Security::validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido.";
    } else {
        try {
            switch ($tab) {
                case 'categories':
                    if ($action === 'create') {
                        $name = trim($_POST['name'] ?? '');
                        $slug = trim($_POST['slug'] ?? '');
                        $description = trim($_POST['description'] ?? '');
                        $icon = trim($_POST['icon'] ?? '');
                        $is_active = isset($_POST['is_active']) ? 1 : 0;
                        $sort_order = (int)($_POST['sort_order'] ?? 0);
                        
                        if (empty($name) || empty($slug)) {
                            $error = "El nombre y el slug son requeridos.";
                        } else {
                            $stmt = $db->prepare("INSERT INTO bbp_categories (name, slug, description, icon, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
                            $stmt->bind_param("ssssii", $name, $slug, $description, $icon, $is_active, $sort_order);
                            if ($stmt->execute()) {
                                $message = "Categoría creada exitosamente.";
                            } else {
                                $error = "Error al crear la categoría: " . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'update') {
                        $id = (int)($_POST['id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $slug = trim($_POST['slug'] ?? '');
                        $description = trim($_POST['description'] ?? '');
                        $icon = trim($_POST['icon'] ?? '');
                        $is_active = isset($_POST['is_active']) ? 1 : 0;
                        $sort_order = (int)($_POST['sort_order'] ?? 0);
                        
                        if (empty($name) || empty($slug)) {
                            $error = "El nombre y el slug son requeridos.";
                        } else {
                            $stmt = $db->prepare("UPDATE bbp_categories SET name = ?, slug = ?, description = ?, icon = ?, is_active = ?, sort_order = ? WHERE id = ?");
                            $stmt->bind_param("ssssiii", $name, $slug, $description, $icon, $is_active, $sort_order, $id);
                            if ($stmt->execute()) {
                                $message = "Categoría actualizada exitosamente.";
                            } else {
                                $error = "Error al actualizar la categoría: " . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'delete') {
                        $id = (int)($_POST['id'] ?? 0);
                        $stmt = $db->prepare("DELETE FROM bbp_categories WHERE id = ?");
                        $stmt->bind_param("i", $id);
                        if ($stmt->execute()) {
                            $message = "Categoría eliminada exitosamente.";
                        } else {
                            $error = "Error al eliminar la categoría: " . $stmt->error;
                        }
                        $stmt->close();
                    }
                    break;
                    
                case 'subcategories':
                    if ($action === 'create') {
                        $category_id = (int)($_POST['category_id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $slug = trim($_POST['slug'] ?? '');
                        $description = trim($_POST['description'] ?? '');
                        $is_active = isset($_POST['is_active']) ? 1 : 0;
                        $sort_order = (int)($_POST['sort_order'] ?? 0);
                        
                        if (empty($name) || empty($slug) || $category_id === 0) {
                            $error = "El nombre, slug y categoría son requeridos.";
                        } else {
                            $stmt = $db->prepare("INSERT INTO bbp_subcategories (category_id, name, slug, description, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
                            $stmt->bind_param("isssii", $category_id, $name, $slug, $description, $is_active, $sort_order);
                            if ($stmt->execute()) {
                                $message = "Subcategoría creada exitosamente.";
                            } else {
                                $error = "Error al crear la subcategoría: " . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'update') {
                        $id = (int)($_POST['id'] ?? 0);
                        $category_id = (int)($_POST['category_id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $slug = trim($_POST['slug'] ?? '');
                        $description = trim($_POST['description'] ?? '');
                        $is_active = isset($_POST['is_active']) ? 1 : 0;
                        $sort_order = (int)($_POST['sort_order'] ?? 0);
                        
                        if (empty($name) || empty($slug) || $category_id === 0) {
                            $error = "El nombre, slug y categoría son requeridos.";
                        } else {
                            $stmt = $db->prepare("UPDATE bbp_subcategories SET category_id = ?, name = ?, slug = ?, description = ?, is_active = ?, sort_order = ? WHERE id = ?");
                            $stmt->bind_param("isssiii", $category_id, $name, $slug, $description, $is_active, $sort_order, $id);
                            if ($stmt->execute()) {
                                $message = "Subcategoría actualizada exitosamente.";
                            } else {
                                $error = "Error al actualizar la subcategoría: " . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'delete') {
                        $id = (int)($_POST['id'] ?? 0);
                        $stmt = $db->prepare("DELETE FROM bbp_subcategories WHERE id = ?");
                        $stmt->bind_param("i", $id);
                        if ($stmt->execute()) {
                            $message = "Subcategoría eliminada exitosamente.";
                        } else {
                            $error = "Error al eliminar la subcategoría: " . $stmt->error;
                        }
                        $stmt->close();
                    }
                    break;
                    
                case 'countries':
                    if ($action === 'create') {
                        $name = trim($_POST['name'] ?? '');
                        $code = trim($_POST['code'] ?? '');
                        $code2 = trim($_POST['code2'] ?? '');
                        $phone_code = trim($_POST['phone_code'] ?? '');
                        $is_active = isset($_POST['is_active']) ? 1 : 0;
                        $sort_order = (int)($_POST['sort_order'] ?? 0);
                        
                        if (empty($name) || empty($code) || empty($code2)) {
                            $error = "El nombre y los códigos son requeridos.";
                        } else {
                            $stmt = $db->prepare("INSERT INTO bbp_countries (name, code, code2, phone_code, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
                            $stmt->bind_param("ssssii", $name, $code, $code2, $phone_code, $is_active, $sort_order);
                            if ($stmt->execute()) {
                                $message = "País creado exitosamente.";
                            } else {
                                $error = "Error al crear el país: " . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'update') {
                        $id = (int)($_POST['id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $code = trim($_POST['code'] ?? '');
                        $code2 = trim($_POST['code2'] ?? '');
                        $phone_code = trim($_POST['phone_code'] ?? '');
                        $is_active = isset($_POST['is_active']) ? 1 : 0;
                        $sort_order = (int)($_POST['sort_order'] ?? 0);
                        
                        if (empty($name) || empty($code) || empty($code2)) {
                            $error = "El nombre y los códigos son requeridos.";
                        } else {
                            $stmt = $db->prepare("UPDATE bbp_countries SET name = ?, code = ?, code2 = ?, phone_code = ?, is_active = ?, sort_order = ? WHERE id = ?");
                            $stmt->bind_param("ssssiii", $name, $code, $code2, $phone_code, $is_active, $sort_order, $id);
                            if ($stmt->execute()) {
                                $message = "País actualizado exitosamente.";
                            } else {
                                $error = "Error al actualizar el país: " . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'delete') {
                        $id = (int)($_POST['id'] ?? 0);
                        $stmt = $db->prepare("DELETE FROM bbp_countries WHERE id = ?");
                        $stmt->bind_param("i", $id);
                        if ($stmt->execute()) {
                            $message = "País eliminado exitosamente.";
                        } else {
                            $error = "Error al eliminar el país: " . $stmt->error;
                        }
                        $stmt->close();
                    }
                    break;
                    
                case 'provinces':
                    if ($action === 'create') {
                        $country_id = (int)($_POST['country_id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $code = trim($_POST['code'] ?? '');
                        $is_active = isset($_POST['is_active']) ? 1 : 0;
                        $sort_order = (int)($_POST['sort_order'] ?? 0);
                        
                        if (empty($name) || $country_id === 0) {
                            $error = "El nombre y el país son requeridos.";
                        } else {
                            $stmt = $db->prepare("INSERT INTO bbp_provinces (country_id, name, code, is_active, sort_order) VALUES (?, ?, ?, ?, ?)");
                            $stmt->bind_param("issii", $country_id, $name, $code, $is_active, $sort_order);
                            if ($stmt->execute()) {
                                $message = "Provincia creada exitosamente.";
                            } else {
                                $error = "Error al crear la provincia: " . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'update') {
                        $id = (int)($_POST['id'] ?? 0);
                        $country_id = (int)($_POST['country_id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $code = trim($_POST['code'] ?? '');
                        $is_active = isset($_POST['is_active']) ? 1 : 0;
                        $sort_order = (int)($_POST['sort_order'] ?? 0);
                        
                        if (empty($name) || $country_id === 0) {
                            $error = "El nombre y el país son requeridos.";
                        } else {
                            $stmt = $db->prepare("UPDATE bbp_provinces SET country_id = ?, name = ?, code = ?, is_active = ?, sort_order = ? WHERE id = ?");
                            $stmt->bind_param("issiii", $country_id, $name, $code, $is_active, $sort_order, $id);
                            if ($stmt->execute()) {
                                $message = "Provincia actualizada exitosamente.";
                            } else {
                                $error = "Error al actualizar la provincia: " . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'delete') {
                        $id = (int)($_POST['id'] ?? 0);
                        $stmt = $db->prepare("DELETE FROM bbp_provinces WHERE id = ?");
                        $stmt->bind_param("i", $id);
                        if ($stmt->execute()) {
                            $message = "Provincia eliminada exitosamente.";
                        } else {
                            $error = "Error al eliminar la provincia: " . $stmt->error;
                        }
                        $stmt->close();
                    }
                    break;
            }
        } catch (\Exception $e) {
            $error = "Error: " . $e->getMessage();
            error_log("Error en configuracion.php: " . $e->getMessage());
        }
    }
}

// Obtener datos para mostrar con búsqueda y paginación
$categories = [];
$subcategories = [];
$countries = [];
$provinces = [];

// Totales para paginación
$totalCategories = 0;
$totalSubcategories = 0;
$totalCountries = 0;
$totalProvinces = 0;

try {
    // Categorías
    $whereClause = '';
    $params = [];
    $types = '';
    
    if (!empty($search)) {
        $whereClause = "WHERE name LIKE ? OR slug LIKE ? OR description LIKE ?";
        $searchParam = "%$search%";
        $params = [$searchParam, $searchParam, $searchParam];
        $types = 'sss';
    }
    
    // Contar total
    $countQuery = "SELECT COUNT(*) as total FROM bbp_categories $whereClause";
    $countStmt = $db->prepare($countQuery);
    if (!empty($params)) {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $totalCategories = (int)$countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();
    
    // Obtener datos paginados
    $offset = ($page - 1) * $perPage;
    $query = "SELECT * FROM bbp_categories $whereClause ORDER BY sort_order, name LIMIT ? OFFSET ?";
    $stmt = $db->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types . 'ii', ...array_merge($params, [$perPage, $offset]));
    } else {
        $stmt->bind_param('ii', $perPage, $offset);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $categories[] = $row;
    }
    $stmt->close();
    
    // Subcategorías con nombre de categoría
    $whereClause = '';
    $params = [];
    $types = '';
    
    if (!empty($search)) {
        $whereClause = "WHERE sc.name LIKE ? OR sc.slug LIKE ? OR sc.description LIKE ? OR c.name LIKE ?";
        $searchParam = "%$search%";
        $params = [$searchParam, $searchParam, $searchParam, $searchParam];
        $types = 'ssss';
    }
    
    // Contar total
    $countQuery = "SELECT COUNT(*) as total FROM bbp_subcategories sc LEFT JOIN bbp_categories c ON sc.category_id = c.id $whereClause";
    $countStmt = $db->prepare($countQuery);
    if (!empty($params)) {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $totalSubcategories = (int)$countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();
    
    // Obtener datos paginados
    $query = "
        SELECT sc.*, c.name as category_name 
        FROM bbp_subcategories sc 
        LEFT JOIN bbp_categories c ON sc.category_id = c.id 
        $whereClause
        ORDER BY c.name, sc.sort_order, sc.name 
        LIMIT ? OFFSET ?
    ";
    $stmt = $db->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types . 'ii', ...array_merge($params, [$perPage, $offset]));
    } else {
        $stmt->bind_param('ii', $perPage, $offset);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $subcategories[] = $row;
    }
    $stmt->close();
    
    // Países
    $whereClause = '';
    $params = [];
    $types = '';
    
    if (!empty($search)) {
        $whereClause = "WHERE name LIKE ? OR code LIKE ? OR code2 LIKE ? OR phone_code LIKE ?";
        $searchParam = "%$search%";
        $params = [$searchParam, $searchParam, $searchParam, $searchParam];
        $types = 'ssss';
    }
    
    // Contar total
    $countQuery = "SELECT COUNT(*) as total FROM bbp_countries $whereClause";
    $countStmt = $db->prepare($countQuery);
    if (!empty($params)) {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $totalCountries = (int)$countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();
    
    // Obtener datos paginados
    $query = "SELECT * FROM bbp_countries $whereClause ORDER BY sort_order, name LIMIT ? OFFSET ?";
    $stmt = $db->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types . 'ii', ...array_merge($params, [$perPage, $offset]));
    } else {
        $stmt->bind_param('ii', $perPage, $offset);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $countries[] = $row;
    }
    $stmt->close();
    
    // Provincias con nombre de país
    $whereClause = '';
    $params = [];
    $types = '';
    
    if (!empty($search)) {
        $whereClause = "WHERE p.name LIKE ? OR p.code LIKE ? OR c.name LIKE ?";
        $searchParam = "%$search%";
        $params = [$searchParam, $searchParam, $searchParam];
        $types = 'sss';
    }
    
    // Contar total
    $countQuery = "SELECT COUNT(*) as total FROM bbp_provinces p LEFT JOIN bbp_countries c ON p.country_id = c.id $whereClause";
    $countStmt = $db->prepare($countQuery);
    if (!empty($params)) {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $totalProvinces = (int)$countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();
    
    // Obtener datos paginados
    $query = "
        SELECT p.*, c.name as country_name 
        FROM bbp_provinces p 
        LEFT JOIN bbp_countries c ON p.country_id = c.id 
        $whereClause
        ORDER BY c.name, p.sort_order, p.name 
        LIMIT ? OFFSET ?
    ";
    $stmt = $db->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types . 'ii', ...array_merge($params, [$perPage, $offset]));
    } else {
        $stmt->bind_param('ii', $perPage, $offset);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $provinces[] = $row;
    }
    $stmt->close();
    
} catch (\Exception $e) {
    error_log("Error obteniendo datos: " . $e->getMessage());
}

// Calcular total de páginas para cada tab
$totalPagesCategories = max(1, (int)ceil($totalCategories / $perPage));
$totalPagesSubcategories = max(1, (int)ceil($totalSubcategories / $perPage));
$totalPagesCountries = max(1, (int)ceil($totalCountries / $perPage));
$totalPagesProvinces = max(1, (int)ceil($totalProvinces / $perPage));

// Función helper para generar controles de paginación
function renderPagination($currentPage, $totalPages, $totalItems, $perPage, $activeTab, $search = '') {
    if ($totalPages <= 1) {
        return '';
    }
    
    $baseUrl = "?tab=$activeTab";
    if (!empty($search)) {
        $baseUrl .= "&search=" . urlencode($search);
    }
    
    $startItem = (($currentPage - 1) * $perPage) + 1;
    $endItem = min($currentPage * $perPage, $totalItems);
    
    $html = '<div class="mt-6 flex items-center justify-between border-t border-gray-200 dark:border-gray-700 pt-4">';
    $html .= '<div class="text-sm text-gray-700 dark:text-gray-300">';
    $html .= "Mostrando $startItem a $endItem de $totalItems resultados";
    $html .= '</div>';
    $html .= '<div class="flex items-center space-x-2">';
    
    // Botón Anterior
    if ($currentPage > 1) {
        $prevPage = $currentPage - 1;
        $html .= '<a href="' . $baseUrl . '&page=' . $prevPage . '" class="px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">Anterior</a>';
    } else {
        $html .= '<span class="px-3 py-2 text-sm font-medium text-gray-400 dark:text-gray-600 bg-gray-100 dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg cursor-not-allowed">Anterior</span>';
    }
    
    // Números de página
    $startPage = max(1, $currentPage - 2);
    $endPage = min($totalPages, $currentPage + 2);
    
    if ($startPage > 1) {
        $html .= '<a href="' . $baseUrl . '&page=1" class="px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">1</a>';
        if ($startPage > 2) {
            $html .= '<span class="px-3 py-2 text-sm font-medium text-gray-400 dark:text-gray-500">...</span>';
        }
    }
    
    for ($i = $startPage; $i <= $endPage; $i++) {
        if ($i == $currentPage) {
            $html .= '<span class="px-3 py-2 text-sm font-medium text-white bg-primary border border-primary rounded-lg">' . $i . '</span>';
        } else {
            $html .= '<a href="' . $baseUrl . '&page=' . $i . '" class="px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">' . $i . '</a>';
        }
    }
    
    if ($endPage < $totalPages) {
        if ($endPage < $totalPages - 1) {
            $html .= '<span class="px-3 py-2 text-sm font-medium text-gray-400 dark:text-gray-500">...</span>';
        }
        $html .= '<a href="' . $baseUrl . '&page=' . $totalPages . '" class="px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">' . $totalPages . '</a>';
    }
    
    // Botón Siguiente
    if ($currentPage < $totalPages) {
        $nextPage = $currentPage + 1;
        $html .= '<a href="' . $baseUrl . '&page=' . $nextPage . '" class="px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition-colors">Siguiente</a>';
    } else {
        $html .= '<span class="px-3 py-2 text-sm font-medium text-gray-400 dark:text-gray-600 bg-gray-100 dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg cursor-not-allowed">Siguiente</span>';
    }
    
    $html .= '</div>';
    $html .= '</div>';
    
    return $html;
}

// Obtener categorías y países para los selects
$categoriesForSelect = [];
$countriesForSelect = [];

try {
    $result = $db->query("SELECT id, name FROM bbp_categories WHERE is_active = 1 ORDER BY sort_order, name");
    while ($row = $result->fetch_assoc()) {
        $categoriesForSelect[] = $row;
    }
    
    $result = $db->query("SELECT id, name FROM bbp_countries WHERE is_active = 1 ORDER BY sort_order, name");
    while ($row = $result->fetch_assoc()) {
        $countriesForSelect[] = $row;
    }
} catch (\Exception $e) {
    error_log("Error obteniendo datos para selects: " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración - Panel Administrativo</title>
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
<body class="min-h-screen bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 transition-colors duration-200 flex flex-col">
    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <main class="flex-1 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 w-full">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900 dark:text-white mb-2">Configuración</h1>
            <p class="text-gray-600 dark:text-gray-400">Gestionar categorías, subcategorías, países y provincias</p>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="mb-6 p-4 bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50 rounded-lg">
                <p class="text-green-800 dark:text-green-200 text-sm font-medium"><?= Helper::escape($message) ?></p>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="mb-6 p-4 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50 rounded-lg">
                <p class="text-red-800 dark:text-red-200 text-sm font-medium"><?= Helper::escape($error) ?></p>
            </div>
        <?php endif; ?>

        <!-- Tabs -->
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md border border-gray-200 dark:border-gray-700 mb-6">
            <div class="border-b border-gray-200 dark:border-gray-700">
                <nav class="flex -mb-px">
                    <?php
                    $tabBaseUrl = function($tab) use ($search) {
                        $url = "?tab=$tab";
                        if (!empty($search)) {
                            $url .= "&search=" . urlencode($search);
                        }
                        return $url;
                    };
                    ?>
                    <a href="<?= $tabBaseUrl('categories') ?>" class="<?= $activeTab === 'categories' ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' ?> px-6 py-4 text-sm font-medium border-b-2 transition-colors">
                        Categorías
                    </a>
                    <a href="<?= $tabBaseUrl('subcategories') ?>" class="<?= $activeTab === 'subcategories' ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' ?> px-6 py-4 text-sm font-medium border-b-2 transition-colors">
                        Subcategorías
                    </a>
                    <a href="<?= $tabBaseUrl('countries') ?>" class="<?= $activeTab === 'countries' ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' ?> px-6 py-4 text-sm font-medium border-b-2 transition-colors">
                        Países
                    </a>
                    <a href="<?= $tabBaseUrl('provinces') ?>" class="<?= $activeTab === 'provinces' ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300' ?> px-6 py-4 text-sm font-medium border-b-2 transition-colors">
                        Provincias/Estados
                    </a>
                </nav>
            </div>

            <div class="p-6">
                <?php if ($activeTab === 'categories'): ?>
                    <!-- Categorías -->
                    <div class="mb-6">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4">
                            <h2 class="text-xl font-semibold text-gray-900 dark:text-white mb-4 sm:mb-0">Categorías</h2>
                            <div class="flex flex-col sm:flex-row gap-3">
                                <!-- Buscador -->
                                <form method="GET" class="flex gap-2">
                                    <input type="hidden" name="tab" value="categories">
                                    <input type="hidden" name="page" value="1">
                                    <input 
                                        type="text" 
                                        name="search" 
                                        value="<?= Helper::escape($search) ?>" 
                                        placeholder="Buscar categorías..." 
                                        class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                                    >
                                    <button type="submit" class="px-4 py-2 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-lg transition-colors">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                        </svg>
                                    </button>
                                    <?php if (!empty($search)): ?>
                                        <a href="?tab=categories" class="px-4 py-2 bg-red-100 dark:bg-red-900/30 hover:bg-red-200 dark:hover:bg-red-900/50 text-red-700 dark:text-red-400 rounded-lg transition-colors">
                                            Limpiar
                                        </a>
                                    <?php endif; ?>
                                </form>
                                <button onclick="openModal('category', null)" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors">
                                    + Nueva Categoría
                                </button>
                            </div>
                        </div>
                        <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
                            Total: <?= $totalCategories ?> categoría<?= $totalCategories !== 1 ? 's' : '' ?>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead class="bg-gray-50 dark:bg-gray-700">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">ID</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Nombre</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Slug</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Estado</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Orden</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                    <?php foreach ($categories as $cat): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= $cat['id'] ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= Helper::escape($cat['name']) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400"><?= Helper::escape($cat['slug']) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                                <span class="px-2 py-1 text-xs rounded-full <?= $cat['is_active'] ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' ?>">
                                                    <?= $cat['is_active'] ? 'Activa' : 'Inactiva' ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= $cat['sort_order'] ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                <button onclick="openModal('category', <?= $cat['id'] ?>)" class="text-primary hover:text-primary-dark mr-3">Editar</button>
                                                <button onclick="deleteItem('category', <?= $cat['id'] ?>)" class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300">Eliminar</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($categories)): ?>
                                        <tr>
                                            <td colspan="6" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                                <?= !empty($search) ? 'No se encontraron categorías que coincidan con la búsqueda.' : 'No hay categorías registradas.' ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= renderPagination($page, $totalPagesCategories, $totalCategories, $perPage, 'categories', $search) ?>
                    </div>

                <?php elseif ($activeTab === 'subcategories'): ?>
                    <!-- Subcategorías -->
                    <div class="mb-6">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4">
                            <h2 class="text-xl font-semibold text-gray-900 dark:text-white mb-4 sm:mb-0">Subcategorías</h2>
                            <div class="flex flex-col sm:flex-row gap-3">
                                <!-- Buscador -->
                                <form method="GET" class="flex gap-2">
                                    <input type="hidden" name="tab" value="subcategories">
                                    <input type="hidden" name="page" value="1">
                                    <input 
                                        type="text" 
                                        name="search" 
                                        value="<?= Helper::escape($search) ?>" 
                                        placeholder="Buscar subcategorías..." 
                                        class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                                    >
                                    <button type="submit" class="px-4 py-2 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-lg transition-colors">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                        </svg>
                                    </button>
                                    <?php if (!empty($search)): ?>
                                        <a href="?tab=subcategories" class="px-4 py-2 bg-red-100 dark:bg-red-900/30 hover:bg-red-200 dark:hover:bg-red-900/50 text-red-700 dark:text-red-400 rounded-lg transition-colors">
                                            Limpiar
                                        </a>
                                    <?php endif; ?>
                                </form>
                                <button onclick="openModal('subcategory', null)" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors">
                                    + Nueva Subcategoría
                                </button>
                            </div>
                        </div>
                        <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
                            Total: <?= $totalSubcategories ?> subcategoría<?= $totalSubcategories !== 1 ? 's' : '' ?>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead class="bg-gray-50 dark:bg-gray-700">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">ID</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Categoría</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Nombre</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Slug</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Estado</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Orden</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                    <?php foreach ($subcategories as $sub): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= $sub['id'] ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= Helper::escape($sub['category_name'] ?? 'N/A') ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= Helper::escape($sub['name']) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400"><?= Helper::escape($sub['slug']) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                                <span class="px-2 py-1 text-xs rounded-full <?= $sub['is_active'] ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' ?>">
                                                    <?= $sub['is_active'] ? 'Activa' : 'Inactiva' ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= $sub['sort_order'] ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                <button onclick="openModal('subcategory', <?= $sub['id'] ?>)" class="text-primary hover:text-primary-dark mr-3">Editar</button>
                                                <button onclick="deleteItem('subcategory', <?= $sub['id'] ?>)" class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300">Eliminar</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($subcategories)): ?>
                                        <tr>
                                            <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                                <?= !empty($search) ? 'No se encontraron subcategorías que coincidan con la búsqueda.' : 'No hay subcategorías registradas.' ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= renderPagination($page, $totalPagesSubcategories, $totalSubcategories, $perPage, 'subcategories', $search) ?>
                    </div>

                <?php elseif ($activeTab === 'countries'): ?>
                    <!-- Países -->
                    <div class="mb-6">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4">
                            <h2 class="text-xl font-semibold text-gray-900 dark:text-white mb-4 sm:mb-0">Países</h2>
                            <div class="flex flex-col sm:flex-row gap-3">
                                <!-- Buscador -->
                                <form method="GET" class="flex gap-2">
                                    <input type="hidden" name="tab" value="countries">
                                    <input type="hidden" name="page" value="1">
                                    <input 
                                        type="text" 
                                        name="search" 
                                        value="<?= Helper::escape($search) ?>" 
                                        placeholder="Buscar países..." 
                                        class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                                    >
                                    <button type="submit" class="px-4 py-2 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-lg transition-colors">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                        </svg>
                                    </button>
                                    <?php if (!empty($search)): ?>
                                        <a href="?tab=countries" class="px-4 py-2 bg-red-100 dark:bg-red-900/30 hover:bg-red-200 dark:hover:bg-red-900/50 text-red-700 dark:text-red-400 rounded-lg transition-colors">
                                            Limpiar
                                        </a>
                                    <?php endif; ?>
                                </form>
                                <button onclick="openModal('country', null)" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors">
                                    + Nuevo País
                                </button>
                            </div>
                        </div>
                        <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
                            Total: <?= $totalCountries ?> país<?= $totalCountries !== 1 ? 'es' : '' ?>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead class="bg-gray-50 dark:bg-gray-700">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">ID</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Nombre</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Código</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Código 2</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Teléfono</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Estado</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Orden</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                    <?php foreach ($countries as $country): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= $country['id'] ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= Helper::escape($country['name']) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400"><?= Helper::escape($country['code']) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400"><?= Helper::escape($country['code2']) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400"><?= Helper::escape($country['phone_code'] ?? '') ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                                <span class="px-2 py-1 text-xs rounded-full <?= $country['is_active'] ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' ?>">
                                                    <?= $country['is_active'] ? 'Activo' : 'Inactivo' ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= $country['sort_order'] ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                <button onclick="openModal('country', <?= $country['id'] ?>)" class="text-primary hover:text-primary-dark mr-3">Editar</button>
                                                <button onclick="deleteItem('country', <?= $country['id'] ?>)" class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300">Eliminar</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($countries)): ?>
                                        <tr>
                                            <td colspan="8" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                                <?= !empty($search) ? 'No se encontraron países que coincidan con la búsqueda.' : 'No hay países registrados.' ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= renderPagination($page, $totalPagesCountries, $totalCountries, $perPage, 'countries', $search) ?>
                    </div>

                <?php elseif ($activeTab === 'provinces'): ?>
                    <!-- Provincias -->
                    <div class="mb-6">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4">
                            <h2 class="text-xl font-semibold text-gray-900 dark:text-white mb-4 sm:mb-0">Provincias/Estados</h2>
                            <div class="flex flex-col sm:flex-row gap-3">
                                <!-- Buscador -->
                                <form method="GET" class="flex gap-2">
                                    <input type="hidden" name="tab" value="provinces">
                                    <input type="hidden" name="page" value="1">
                                    <input 
                                        type="text" 
                                        name="search" 
                                        value="<?= Helper::escape($search) ?>" 
                                        placeholder="Buscar provincias..." 
                                        class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                                    >
                                    <button type="submit" class="px-4 py-2 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 rounded-lg transition-colors">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                        </svg>
                                    </button>
                                    <?php if (!empty($search)): ?>
                                        <a href="?tab=provinces" class="px-4 py-2 bg-red-100 dark:bg-red-900/30 hover:bg-red-200 dark:hover:bg-red-900/50 text-red-700 dark:text-red-400 rounded-lg transition-colors">
                                            Limpiar
                                        </a>
                                    <?php endif; ?>
                                </form>
                                <button onclick="openModal('province', null)" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors">
                                    + Nueva Provincia/Estado
                                </button>
                            </div>
                        </div>
                        <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
                            Total: <?= $totalProvinces ?> provincia<?= $totalProvinces !== 1 ? 's' : '' ?>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead class="bg-gray-50 dark:bg-gray-700">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">ID</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">País</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Nombre</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Código</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Estado</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Orden</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                    <?php foreach ($provinces as $province): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= $province['id'] ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= Helper::escape($province['country_name'] ?? 'N/A') ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= Helper::escape($province['name']) ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400"><?= Helper::escape($province['code'] ?? '') ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                                <span class="px-2 py-1 text-xs rounded-full <?= $province['is_active'] ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' ?>">
                                                    <?= $province['is_active'] ? 'Activa' : 'Inactiva' ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-100"><?= $province['sort_order'] ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                <button onclick="openModal('province', <?= $province['id'] ?>)" class="text-primary hover:text-primary-dark mr-3">Editar</button>
                                                <button onclick="deleteItem('province', <?= $province['id'] ?>)" class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300">Eliminar</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($provinces)): ?>
                                        <tr>
                                            <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                                <?= !empty($search) ? 'No se encontraron provincias que coincidan con la búsqueda.' : 'No hay provincias registradas.' ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= renderPagination($page, $totalPagesProvinces, $totalProvinces, $perPage, 'provinces', $search) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- Modal -->
    <div id="modal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white dark:bg-gray-800">
            <div class="mt-3">
                <h3 id="modalTitle" class="text-lg font-medium text-gray-900 dark:text-white mb-4"></h3>
                <form id="modalForm" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                    <input type="hidden" name="tab" value="<?= $activeTab ?>">
                    <input type="hidden" name="action" id="formAction" value="create">
                    <input type="hidden" name="id" id="formId" value="">
                    <div id="modalContent" class="space-y-4"></div>
                    <div class="flex justify-end space-x-3 mt-6">
                        <button type="button" onclick="closeModal()" class="px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition-colors">
                            Cancelar
                        </button>
                        <button type="submit" class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors">
                            Guardar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <footer class="mt-auto border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                &copy; <?= date('Y') ?> Belleza Baires - Todos los derechos reservados
            </p>
        </div>
    </footer>

    <script src="<?= $assets_path ?>/js/theme.js"></script>
    <script>
        const categoriesData = <?= json_encode($categories) ?>;
        const subcategoriesData = <?= json_encode($subcategories) ?>;
        const countriesData = <?= json_encode($countries) ?>;
        const provincesData = <?= json_encode($provinces) ?>;
        const categoriesForSelect = <?= json_encode($categoriesForSelect) ?>;
        const countriesForSelect = <?= json_encode($countriesForSelect) ?>;

        function openModal(type, id) {
            const modal = document.getElementById('modal');
            const modalTitle = document.getElementById('modalTitle');
            const modalContent = document.getElementById('modalContent');
            const formAction = document.getElementById('formAction');
            const formId = document.getElementById('formId');
            
            let data = null;
            if (id) {
                switch(type) {
                    case 'category':
                        data = categoriesData.find(c => c.id == id);
                        formAction.value = 'update';
                        formId.value = id;
                        modalTitle.textContent = 'Editar Categoría';
                        break;
                    case 'subcategory':
                        data = subcategoriesData.find(s => s.id == id);
                        formAction.value = 'update';
                        formId.value = id;
                        modalTitle.textContent = 'Editar Subcategoría';
                        break;
                    case 'country':
                        data = countriesData.find(c => c.id == id);
                        formAction.value = 'update';
                        formId.value = id;
                        modalTitle.textContent = 'Editar País';
                        break;
                    case 'province':
                        data = provincesData.find(p => p.id == id);
                        formAction.value = 'update';
                        formId.value = id;
                        modalTitle.textContent = 'Editar Provincia/Estado';
                        break;
                }
            } else {
                formAction.value = 'create';
                formId.value = '';
                switch(type) {
                    case 'category':
                        modalTitle.textContent = 'Nueva Categoría';
                        break;
                    case 'subcategory':
                        modalTitle.textContent = 'Nueva Subcategoría';
                        break;
                    case 'country':
                        modalTitle.textContent = 'Nuevo País';
                        break;
                    case 'province':
                        modalTitle.textContent = 'Nueva Provincia/Estado';
                        break;
                }
            }
            
            let html = '';
            switch(type) {
                case 'category':
                    html = `
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nombre *</label>
                            <input type="text" name="name" value="${data?.name || ''}" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Slug *</label>
                            <input type="text" name="slug" value="${data?.slug || ''}" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Descripción</label>
                            <textarea name="description" rows="3" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">${data?.description || ''}</textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Icono</label>
                            <input type="text" name="icon" value="${data?.icon || ''}" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Orden</label>
                            <input type="number" name="sort_order" value="${data?.sort_order || 0}" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div class="flex items-center">
                            <input type="checkbox" name="is_active" id="is_active" ${data?.is_active ? 'checked' : ''} class="w-4 h-4 text-primary border-gray-300 rounded">
                            <label for="is_active" class="ml-2 text-sm text-gray-700 dark:text-gray-300">Activa</label>
                        </div>
                    `;
                    break;
                case 'subcategory':
                    html = `
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Categoría *</label>
                            <select name="category_id" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                <option value="">Seleccionar categoría</option>
                                ${categoriesForSelect.map(c => `<option value="${c.id}" ${data?.category_id == c.id ? 'selected' : ''}>${c.name}</option>`).join('')}
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nombre *</label>
                            <input type="text" name="name" value="${data?.name || ''}" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Slug *</label>
                            <input type="text" name="slug" value="${data?.slug || ''}" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Descripción</label>
                            <textarea name="description" rows="3" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">${data?.description || ''}</textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Orden</label>
                            <input type="number" name="sort_order" value="${data?.sort_order || 0}" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div class="flex items-center">
                            <input type="checkbox" name="is_active" id="is_active" ${data?.is_active ? 'checked' : ''} class="w-4 h-4 text-primary border-gray-300 rounded">
                            <label for="is_active" class="ml-2 text-sm text-gray-700 dark:text-gray-300">Activa</label>
                        </div>
                    `;
                    break;
                case 'country':
                    html = `
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nombre *</label>
                            <input type="text" name="name" value="${data?.name || ''}" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Código (ISO 3166-1 alpha-3) *</label>
                            <input type="text" name="code" value="${data?.code || ''}" required maxlength="3" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Código 2 (ISO 3166-1 alpha-2) *</label>
                            <input type="text" name="code2" value="${data?.code2 || ''}" required maxlength="2" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Código Telefónico</label>
                            <input type="text" name="phone_code" value="${data?.phone_code || ''}" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Orden</label>
                            <input type="number" name="sort_order" value="${data?.sort_order || 0}" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div class="flex items-center">
                            <input type="checkbox" name="is_active" id="is_active" ${data?.is_active ? 'checked' : ''} class="w-4 h-4 text-primary border-gray-300 rounded">
                            <label for="is_active" class="ml-2 text-sm text-gray-700 dark:text-gray-300">Activo</label>
                        </div>
                    `;
                    break;
                case 'province':
                    html = `
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">País *</label>
                            <select name="country_id" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                <option value="">Seleccionar país</option>
                                ${countriesForSelect.map(c => `<option value="${c.id}" ${data?.country_id == c.id ? 'selected' : ''}>${c.name}</option>`).join('')}
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nombre *</label>
                            <input type="text" name="name" value="${data?.name || ''}" required class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Código</label>
                            <input type="text" name="code" value="${data?.code || ''}" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Orden</label>
                            <input type="number" name="sort_order" value="${data?.sort_order || 0}" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div class="flex items-center">
                            <input type="checkbox" name="is_active" id="is_active" ${data?.is_active ? 'checked' : ''} class="w-4 h-4 text-primary border-gray-300 rounded">
                            <label for="is_active" class="ml-2 text-sm text-gray-700 dark:text-gray-300">Activa</label>
                        </div>
                    `;
                    break;
            }
            
            modalContent.innerHTML = html;
            modal.classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('modal').classList.add('hidden');
        }

        function deleteItem(type, id) {
            if (!confirm('¿Estás seguro de que deseas eliminar este elemento?')) {
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="csrf_token" value="<?= Security::generateCsrfToken() ?>">
                <input type="hidden" name="tab" value="<?= $activeTab ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="${id}">
            `;
            document.body.appendChild(form);
            form.submit();
        }

        // Cerrar modal al hacer clic fuera
        document.getElementById('modal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
    </script>
</body>
</html>

