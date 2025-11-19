<?php

declare(strict_types=1);

// Incluir lógica de autenticación y configuración común
require_once __DIR__ . '/includes/auth.php';

use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;
use App\Utils\ImageUploader;

$message = '';
$error = '';

// Mostrar mensaje de éxito después del redirect
if (isset($_GET['success']) && $_GET['success'] == '1') {
    $message = "Servicio actualizado correctamente.";
}

$db = Database::getInstance();

// Cargar servicios
$services = [];
$stmt = $db->prepare("SELECT * FROM bbp_services WHERE professional_user_id = ? ORDER BY id DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $row['gallery'] = json_decode($row['image_gallery'] ?? '[]', true);
    $row['gallery'] = is_array($row['gallery']) ? $row['gallery'] : [];
    
    // Procesar modalidades de forma robusta
    $modalities_raw = $row['modalities'] ?? '[]';
    if (is_numeric($modalities_raw)) {
        // Si es un número, convertir a array vacío
        $row['modalities'] = [];
    } else {
        $modalities_decoded = json_decode($modalities_raw, true);
        $row['modalities'] = is_array($modalities_decoded) ? $modalities_decoded : [];
    }
    $services[] = $row;
}
$stmt->close();

// Categorías
$categories = [];
$stmt = $db->query("SELECT service_type FROM bbp_service_types WHERE is_active = 1 ORDER BY service_type");
while ($row = $stmt->fetch_assoc()) {
    $categories[] = $row['service_type'];
}
$stmt->close();

// Opciones de modalidad
$modality_options = ['local' => 'En mi local', 'domicilio' => 'A domicilio', 'virtual' => 'Virtual'];

// Procesar formulario
if ($_POST) {
    $action = $_POST['action'] ?? 'add';
    $service_id_raw = $_POST['service_id'] ?? null;
    // Convertir service_id a int o null (manejar string vacío)
    $service_id = ($service_id_raw === null || $service_id_raw === '') ? null : (int)$service_id_raw;
    // Leer valores del POST
    $name_raw = $_POST['name'] ?? '';
    $name = trim($name_raw);
    $description = trim($_POST['description'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $duration = intval($_POST['duration'] ?? 0);
    $category = $_POST['category'] ?? '';
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $modalities = $_POST['modalities'] ?? [];
    
    // Debug visible: Mostrar qué se está recibiendo
    $debug_info = [];
    $debug_info[] = "POST completo: " . print_r($_POST, true);
    $debug_info[] = "name_raw del POST: " . var_export($name_raw, true);
    $debug_info[] = "name después de trim: " . var_export($name, true);
    $debug_info[] = "Tipo de name_raw: " . gettype($name_raw);
    $debug_info[] = "Longitud de name_raw: " . strlen($name_raw);
    $debug_info[] = "Modalities recibidas: " . print_r($modalities, true);
    $debug_info[] = "Es array?: " . (is_array($modalities) ? 'Sí' : 'No');
    
    // Debug: Verificar que las modalidades se están recibiendo
    // Si no vienen como array, puede ser un problema con el formulario
    if (!is_array($modalities) && isset($_POST['modalities'])) {
        // Si viene como string único, convertirlo a array
        $modalities = [$_POST['modalities']];
        $debug_info[] = "Convertido a array: " . print_r($modalities, true);
    }

    // Validación
    if (empty($name) || $price <= 0 || $duration <= 0 || empty($category)) {
        $error = "Completa nombre, precio, duración y categoría.";
    } elseif (empty($modalities) || !is_array($modalities)) {
        $error = "Selecciona al menos una modalidad. Debug: " . implode(" | ", $debug_info);
    } else {
        // Asegurar que modalities es un array válido
        $modalities = is_array($modalities) ? $modalities : [];
        // Filtrar valores vacíos y reindexar el array
        $modalities = array_values(array_filter($modalities, function($mod) {
            return !empty($mod) && is_string($mod);
        }));
        
        if (empty($modalities)) {
            $error = "Selecciona al menos una modalidad válida.";
        } else {
            // Subir imágenes de galería (máximo 5)
            // Solo procesar archivos que realmente se subieron (no vacíos)
            $gallery = [];
            if (isset($_FILES['gallery']) && is_array($_FILES['gallery']['name'])) {
                // Filtrar solo los archivos que realmente se subieron
                $files_to_upload = [];
                foreach ($_FILES['gallery']['name'] as $key => $name) {
                    if (!empty($name) && $_FILES['gallery']['error'][$key] === UPLOAD_ERR_OK) {
                        $files_to_upload[$key] = [
                            'name' => $_FILES['gallery']['name'][$key],
                            'type' => $_FILES['gallery']['type'][$key],
                            'tmp_name' => $_FILES['gallery']['tmp_name'][$key],
                            'error' => $_FILES['gallery']['error'][$key],
                            'size' => $_FILES['gallery']['size'][$key]
                        ];
                    }
                }
                
                // Solo subir si hay archivos nuevos
                if (!empty($files_to_upload)) {
                    // Reconstruir el array $_FILES para ImageUploader
                    $reconstructed_files = [
                        'name' => array_column($files_to_upload, 'name'),
                        'type' => array_column($files_to_upload, 'type'),
                        'tmp_name' => array_column($files_to_upload, 'tmp_name'),
                        'error' => array_column($files_to_upload, 'error'),
                        'size' => array_column($files_to_upload, 'size')
                    ];
                    
                    $result = ImageUploader::uploadServiceGallery($reconstructed_files, $user_id, $service_id);
                    
                    if ($result['success']) {
                        $gallery = $result['paths'];
                    } else {
                        if (!empty($result['errors'])) {
                            $error = implode(' ', $result['errors']);
                        }
                    }
                }
            }

            if (!$error) {
                // Asegurar que gallery es un array válido
                $gallery = is_array($gallery) ? $gallery : [];
                $gallery_json = json_encode($gallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $modalities_json = json_encode($modalities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                
                // Verificar que el JSON se codificó correctamente
                if ($modalities_json === false) {
                    $error = "Error al codificar modalidades: " . json_last_error_msg();
                }

                if (!$error && $action === 'add') {
                    // Re-leer el nombre directamente del POST para asegurarnos de que tenemos el valor correcto
                    $name_final = trim($_POST['name'] ?? '');
                    if (empty($name_final) && !empty($name_raw)) {
                        // Si name_final está vacío pero name_raw no, puede haber un problema con trim
                        $name_final = $name_raw;
                    }
                    
                    // Debug: Verificar valores antes de INSERT
                    $debug_info[] = "Valores antes de INSERT:";
                    $debug_info[] = "  name_raw original: " . var_export($name_raw, true);
                    $debug_info[] = "  name después de trim: " . var_export($name, true);
                    $debug_info[] = "  name_final (re-leído): " . var_export($name_final, true);
                    $debug_info[] = "  isset POST[name]: " . (isset($_POST['name']) ? 'Sí' : 'No');
                    $debug_info[] = "  POST[name] directo: " . var_export($_POST['name'] ?? 'NO EXISTE', true);
                    $debug_info[] = "  description: " . var_export($description, true);
                    $debug_info[] = "  price: " . var_export($price, true);
                    $debug_info[] = "  duration: " . var_export($duration, true);
                    $debug_info[] = "  category: " . var_export($category, true);
                    $debug_info[] = "  gallery_json: " . var_export($gallery_json, true);
                    $debug_info[] = "  modalities_json: " . var_export($modalities_json, true);
                    $debug_info[] = "  is_active: " . var_export($is_active, true);
                    $debug_info[] = "  user_id: " . var_export($user_id, true);
                    
                    // Usar name_final en lugar de name
                    $name_to_insert = !empty($name_final) ? $name_final : $name;
                    
                    // Asegurar que el nombre no esté vacío
                    if (empty($name_to_insert)) {
                        $error = "El nombre del servicio es requerido. Debug: " . implode(" | ", $debug_info);
                    } else {
                        $stmt = $db->prepare("
                            INSERT INTO bbp_services 
                            (professional_user_id, title, description, price, duration, service_type, 
                             image_gallery, modalities, is_active)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->bind_param("issdisssi", $user_id, $name_to_insert, $description, $price, $duration, $category, 
                            $gallery_json, $modalities_json, $is_active);
                        if ($stmt->execute()) {
                            // Verificar qué se guardó realmente
                            $new_service_id = $stmt->insert_id;
                            $check_stmt = $db->prepare("SELECT title FROM bbp_services WHERE id = ?");
                            $check_stmt->bind_param("i", $new_service_id);
                            $check_stmt->execute();
                            $check_result = $check_stmt->get_result()->fetch_assoc();
                            $check_stmt->close();
                            
                            $debug_info[] = "Servicio insertado con ID: " . $new_service_id;
                            $debug_info[] = "Título guardado en BD: " . var_export($check_result['title'] ?? 'NULL', true);
                            
                            $message = "Servicio agregado. Debug: " . implode(" | ", $debug_info);
                        } else {
                            $error = "Error al insertar: " . $stmt->error . " | Debug: " . implode(" | ", $debug_info);
                        }
                        $stmt->close();
                    }
                } elseif (!$error && $action === 'edit' && $service_id) {
                    // Verificar que el servicio existe y pertenece al usuario
                    $stmt = $db->prepare("SELECT * FROM bbp_services WHERE id = ? AND professional_user_id = ?");
                    $stmt->bind_param("ii", $service_id, $user_id);
                    $stmt->execute();
                    $old = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    
                    if (!$old) {
                        $error = "Servicio no encontrado o no tienes permisos para editarlo.";
                    } else {
                        $old_gallery = json_decode($old['image_gallery'] ?? '[]', true);
                        $old_gallery = is_array($old_gallery) ? $old_gallery : [];

                        // Procesar imágenes eliminadas desde el formulario
                        $removed_images = $_POST['removed_images'] ?? '';
                        $removed_array = [];
                        if (!empty($removed_images)) {
                            $removed_array = json_decode($removed_images, true);
                            $removed_array = is_array($removed_array) ? $removed_array : [];
                        }
                        
                        // Filtrar imágenes eliminadas de la galería antigua
                        $old_gallery_filtered = array_filter($old_gallery, function($img) use ($removed_array) {
                            return !in_array($img, $removed_array);
                        });
                        $old_gallery_filtered = array_values($old_gallery_filtered); // Reindexar
                        
                        // Combinar imágenes antiguas (filtradas) con las nuevas subidas
                        // Las nuevas imágenes van al principio
                        $gallery = array_merge($gallery, $old_gallery_filtered);
                        // Limitar a 5 imágenes máximo
                        $gallery = array_slice($gallery, 0, 5);
                        
                        // Las modalidades siempre vienen del formulario (pueden estar vacías si se desmarcaron todas)
                        // No mantener las antiguas, usar las del formulario
                        // Asegurar que es un array válido y reindexar
                        $modalities = is_array($modalities) ? $modalities : [];
                        // Filtrar valores vacíos y validar que sean modalidades válidas
                        $valid_modality_keys = ['local', 'domicilio', 'virtual'];
                        $modalities = array_values(array_filter($modalities, function($mod) use ($valid_modality_keys) {
                            $mod_str = strval($mod);
                            return !empty($mod_str) && in_array($mod_str, $valid_modality_keys, true);
                        }));

                        $gallery_json = json_encode($gallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        $modalities_json = json_encode($modalities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        
                        // Debug visible: Agregar información de debugging al mensaje
                        $debug_info[] = "Modalidades antes de JSON: " . print_r($modalities, true);
                        $debug_info[] = "JSON generado: " . $modalities_json;
                        
                        // Verificar que el JSON se codificó correctamente
                        if ($modalities_json === false) {
                            $error = "Error al codificar modalidades: " . json_last_error_msg() . " | Debug: " . implode(" | ", $debug_info);
                        } elseif (empty($modalities_json) || $modalities_json === 'null') {
                            // Si está vacío pero pasó la validación, usar array vacío
                            $modalities_json = '[]';
                        }

                        if (!$error) {
                            // Debug: Verificar el valor antes de guardar
                            $debug_info[] = "Antes de UPDATE - modalities_json: " . var_export($modalities_json, true);
                            $debug_info[] = "Tipo de modalities_json: " . gettype($modalities_json);
                            $debug_info[] = "Longitud de modalities_json: " . strlen($modalities_json);
                            
                            // Siempre ejecutar el UPDATE si llegamos aquí (ya pasó todas las validaciones)
                            // Asegurar que modalities_json es un string válido
                            $modalities_json = (string)$modalities_json;
                            
                            // Debug: Verificar valores antes de bind_param
                            $debug_info[] = "Valores antes de bind_param:";
                            $debug_info[] = "  name: " . var_export($name, true);
                            $debug_info[] = "  description: " . var_export($description, true);
                            $debug_info[] = "  price: " . var_export($price, true);
                            $debug_info[] = "  duration: " . var_export($duration, true);
                            $debug_info[] = "  category: " . var_export($category, true);
                            $debug_info[] = "  gallery_json: " . var_export($gallery_json, true);
                            $debug_info[] = "  modalities_json: " . var_export($modalities_json, true);
                            $debug_info[] = "  is_active: " . var_export($is_active, true);
                            $debug_info[] = "  service_id: " . var_export($service_id, true);
                            $debug_info[] = "  user_id: " . var_export($user_id, true);
                            
                            // Preparar el UPDATE con el orden correcto de parámetros
                            $stmt = $db->prepare("
                                UPDATE bbp_services SET
                                title = ?, 
                                description = ?, 
                                price = ?, 
                                duration = ?, 
                                service_type = ?,
                                image_gallery = ?, 
                                modalities = ?, 
                                is_active = ?
                                WHERE id = ? AND professional_user_id = ?
                            ");
                            
                            // Verificar que el prepare fue exitoso
                            if (!$stmt) {
                                $error = "Error al preparar UPDATE: " . $db->error;
                            } else {
                                // Bind parameters en el orden correcto
                                $bind_result = $stmt->bind_param("ssdissiiii", 
                                    $name,           // 1. title (s)
                                    $description,    // 2. description (s)
                                    $price,          // 3. price (d)
                                    $duration,       // 4. duration (i)
                                    $category,       // 5. service_type (s)
                                    $gallery_json,   // 6. image_gallery (s)
                                    $modalities_json,// 7. modalities (s)
                                    $is_active,      // 8. is_active (i)
                                    $service_id,     // 9. WHERE id (i)
                                    $user_id         // 10. AND professional_user_id (i)
                                );
                                
                                if (!$bind_result) {
                                    $error = "Error al hacer bind_param: " . $stmt->error;
                                }
                            }
                            
                            if (!$error && isset($stmt) && $stmt) {
                                if ($stmt->execute()) {
                                    // Verificar qué se guardó realmente
                                    $check_stmt = $db->prepare("SELECT modalities, CHAR_LENGTH(modalities) as len FROM bbp_services WHERE id = ?");
                                    $check_stmt->bind_param("i", $service_id);
                                    $check_stmt->execute();
                                    $check_result = $check_stmt->get_result()->fetch_assoc();
                                    $check_stmt->close();
                                    
                                    $debug_info[] = "Guardado en BD: " . var_export($check_result['modalities'] ?? 'NULL', true);
                                    $debug_info[] = "Longitud guardada: " . ($check_result['len'] ?? 'NULL');
                                    $debug_info[] = "affected_rows: " . $stmt->affected_rows;
                                    
                                    // Si se guardó como '0', hay un problema - intentar solución alternativa
                                    if (($check_result['modalities'] ?? '') === '0' || ($check_result['modalities'] ?? '') === 0) {
                                        // Verificar que tenemos todos los valores antes de hacer el UPDATE directo
                                        // Re-leer los valores del POST para asegurarnos de que están disponibles
                                        $name_for_update = trim($_POST['name'] ?? $name);
                                        $description_for_update = trim($_POST['description'] ?? $description);
                                        $category_for_update = $_POST['category'] ?? $category;
                                        
                                        // Intentar UPDATE directo con escape de strings
                                        $modalities_escaped = $db->real_escape_string($modalities_json);
                                        $gallery_escaped = $db->real_escape_string($gallery_json);
                                        $name_escaped = $db->real_escape_string($name_for_update);
                                        $description_escaped = $db->real_escape_string($description_for_update);
                                        $category_escaped = $db->real_escape_string($category_for_update);
                                        
                                        $direct_update = "UPDATE bbp_services SET 
                                            title = '{$name_escaped}', 
                                            description = '{$description_escaped}', 
                                            price = {$price}, 
                                            duration = {$duration}, 
                                            service_type = '{$category_escaped}',
                                            image_gallery = '{$gallery_escaped}', 
                                            modalities = '{$modalities_escaped}', 
                                            is_active = {$is_active}
                                            WHERE id = {$service_id} AND professional_user_id = {$user_id}";
                                        
                                        $debug_info[] = "Intentando UPDATE directo: " . substr($direct_update, 0, 200) . "...";
                                        $debug_info[] = "name_for_update: " . var_export($name_for_update, true);
                                        
                                        if ($db->query($direct_update)) {
                                            // Verificar nuevamente todos los campos
                                            $check_stmt2 = $db->prepare("SELECT title, modalities FROM bbp_services WHERE id = ?");
                                            $check_stmt2->bind_param("i", $service_id);
                                            $check_stmt2->execute();
                                            $check_result2 = $check_stmt2->get_result()->fetch_assoc();
                                            $check_stmt2->close();
                                            
                                            $debug_info[] = "Después de UPDATE directo - title: " . var_export($check_result2['title'] ?? 'NULL', true);
                                            $debug_info[] = "Después de UPDATE directo - modalities: " . var_export($check_result2['modalities'] ?? 'NULL', true);
                                            
                                            if (($check_result2['modalities'] ?? '') !== '0' && ($check_result2['modalities'] ?? '') !== 0) {
                                                $message = "Servicio actualizado correctamente (usando UPDATE directo). Debug: " . implode(" | ", $debug_info);
                                            } else {
                                                $error = "Error: Las modalidades aún no se guardaron correctamente después del UPDATE directo. Debug: " . implode(" | ", $debug_info);
                                            }
                                        } else {
                                            $error = "Error en UPDATE directo: " . $db->error . " | Debug: " . implode(" | ", $debug_info);
                                        }
                                    } else {
                                        // Siempre considerar éxito si la ejecución fue exitosa
                                        // MySQL puede reportar 0 affected_rows si los valores son idénticos,
                                        // pero si llegamos aquí significa que pasó todas las validaciones
                                        $message = "Servicio actualizado correctamente. Debug: " . implode(" | ", $debug_info);
                                    }
                                } else {
                                    $error = "Error al ejecutar UPDATE: " . $stmt->error . " | Debug: " . implode(" | ", $debug_info);
                                }
                                $stmt->close();
                            }
                        }
                    }
                }
            }
        }
    }
}

// Recargar servicios siempre (después de procesar el formulario o si no hay POST)
$stmt = $db->prepare("SELECT * FROM bbp_services WHERE professional_user_id = ? ORDER BY id DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$services = [];
while ($row = $result->fetch_assoc()) {
    $row['gallery'] = json_decode($row['image_gallery'] ?? '[]', true);
    $row['gallery'] = is_array($row['gallery']) ? $row['gallery'] : [];
    
    // Procesar modalidades de forma robusta
    $modalities_raw = $row['modalities'] ?? '[]';
    if (is_numeric($modalities_raw)) {
        // Si es un número, convertir a array vacío
        $row['modalities'] = [];
    } else {
        $modalities_decoded = json_decode($modalities_raw, true);
        $row['modalities'] = is_array($modalities_decoded) ? $modalities_decoded : [];
    }
    $services[] = $row;
}
$stmt->close();

// Eliminar
if (isset($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    $stmt = $db->prepare("SELECT image_gallery FROM bbp_services WHERE id = ? AND professional_user_id = ?");
    $stmt->bind_param("ii", $delete_id, $user_id);
    $stmt->execute();
    $old = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($old) {
        $gallery = json_decode($old['image_gallery'] ?? '[]', true);
        foreach ($gallery as $img) {
            $img_path = __DIR__ . '/../../' . $img;
            if (file_exists($img_path)) {
                @unlink($img_path);
            }
        }
        $stmt = $db->prepare("DELETE FROM bbp_services WHERE id = ? AND professional_user_id = ?");
        $stmt->bind_param("ii", $delete_id, $user_id);
        $stmt->execute();
        $stmt->close();
    }
    $message = "Servicio eliminado.";
    header("Location: servicios.php");
    exit;
}

// Editar - Solo cargar servicio si hay parámetro GET o si hay error en POST
$edit_service = null;
$edit_id_to_use = null;
if (isset($_GET['edit'])) {
    $edit_id_to_use = intval($_GET['edit']);
} elseif ($_POST && isset($_POST['action']) && $_POST['action'] === 'edit' && isset($_POST['service_id']) && !empty($error)) {
    // Solo mantener el servicio cargado si hay un error (para que el usuario pueda corregir)
    $edit_id_to_use = intval($_POST['service_id']);
}

if ($edit_id_to_use) {
    $stmt = $db->prepare("SELECT * FROM bbp_services WHERE id = ? AND professional_user_id = ?");
    $stmt->bind_param("ii", $edit_id_to_use, $user_id);
    $stmt->execute();
    $edit_service = $stmt->get_result()->fetch_assoc();
    if ($edit_service) {
        $edit_service['gallery'] = json_decode($edit_service['image_gallery'] ?? '[]', true);
        $edit_service['gallery'] = is_array($edit_service['gallery']) ? $edit_service['gallery'] : [];
        
        // Procesar modalidades de forma robusta
        $modalities_raw = $edit_service['modalities'] ?? '[]';
        
        // Debug visible: Guardar información para mostrar
        $edit_service['_debug_modalities_raw'] = $modalities_raw;
        
        if (is_numeric($modalities_raw)) {
            $edit_service['modalities'] = [];
        } else {
            $modalities_decoded = json_decode($modalities_raw, true);
            if (is_array($modalities_decoded)) {
                // Asegurar que todas las modalidades son strings y están en las opciones válidas
                $valid_keys = ['local', 'domicilio', 'virtual'];
                $edit_service['modalities'] = array_values(array_filter($modalities_decoded, function($mod) use ($valid_keys) {
                    return in_array(strval($mod), $valid_keys, true);
                }));
            } else {
                $edit_service['modalities'] = [];
            }
        }
        
        // Debug visible: Guardar información procesada
        $edit_service['_debug_modalities_processed'] = print_r($edit_service['modalities'], true);
        
        // Debug: Log para verificar qué se está cargando después del procesamiento
        error_log("Modalidades procesadas para edición: " . print_r($edit_service['modalities'], true));
    }
    $stmt->close();
}

?>
<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Servicios - Belleza Baires</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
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
        .upload-box {
            border: 2px dashed #00817e;
            border-radius: 12px;
            padding: 15px;
            text-align: center;
            height: 140px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #f8f9fa;
            cursor: pointer;
            position: relative;
        }
        .upload-box:hover {
            background: #e6f2f2;
        }
        .dark .upload-box {
            background: #1f2937;
            border-color: #00a5a2;
        }
        .dark .upload-box:hover {
            background: #374151;
        }
        .remove-img {
            position: absolute;
            top: 5px;
            right: 5px;
            background: #dc3545;
            color: white;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            cursor: pointer;
            z-index: 10;
        }
        .sortable .gallery-item {
            cursor: move;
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
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white mb-2">Mis Servicios</h1>
                <p class="text-gray-600 dark:text-gray-400">Gestioná tus servicios y precios</p>
            </div>
            <a 
                href="servicios.php?new=1"
                class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors font-medium flex items-center space-x-2"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                <span>Agregar Servicio</span>
            </a>
        </div>


        <!-- Services Grid -->
        <?php if (empty($services)): ?>
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-12 border border-gray-200 dark:border-gray-700 text-center">
                <svg class="w-16 h-16 mx-auto text-gray-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                </svg>
                <p class="text-gray-600 dark:text-gray-400 mb-4">¡Agregá tu primer servicio!</p>
                <button 
                    onclick="document.getElementById('serviceModal').classList.remove('hidden')"
                    class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors font-medium"
                >
                    Agregar Servicio
                </button>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php 
                require_once __DIR__ . '/../cliente/includes/image_helper.php';
                foreach ($services as $s): 
                    $main_img = $s['gallery'][0] ?? null;
                    $img_url = $main_img ? buildProfileImageUrl($main_img) : '';
                ?>
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md hover:shadow-xl transition-all duration-300 border border-gray-200 dark:border-gray-700 overflow-hidden flex flex-col h-full">
                        <!-- Header: Imagen -->
                        <div class="relative w-full h-48 bg-gray-100 dark:bg-gray-700 overflow-hidden">
                            <?php if ($img_url): ?>
                                <img 
                                    src="<?= htmlspecialchars($img_url) ?>" 
                                    class="w-full h-full object-cover" 
                                    alt="<?= Helper::escape($s['title'] ?? 'Servicio') ?>" 
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                >
                            <?php endif; ?>
                            <div class="w-full h-full <?= $img_url ? 'hidden' : 'flex' ?> items-center justify-center bg-gradient-to-br from-gray-100 to-gray-200 dark:from-gray-700 dark:to-gray-800">
                                <svg class="w-16 h-16 text-gray-400 dark:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                </svg>
                            </div>
                            <!-- Badge de categoría -->
                            <div class="absolute top-3 left-3">
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-white/90 dark:bg-gray-800/90 text-gray-700 dark:text-gray-300 backdrop-blur-sm shadow-sm">
                                    <?= Helper::escape($s['service_type'] ?? '') ?>
                                </span>
                            </div>
                        </div>
                        
                        <!-- Body: Contenido -->
                        <div class="p-5 flex-1 flex flex-col">
                            <!-- Título -->
                            <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-3 line-clamp-2 min-h-[3.5rem]">
                                <?= Helper::escape($s['title'] ?? 'Servicio') ?>
                            </h3>
                            
                            <!-- Modalidades -->
                            <?php 
                            $service_modalities = $s['modalities'] ?? [];
                            if (!is_array($service_modalities)) {
                                $service_modalities = [];
                            }
                            if (!empty($service_modalities)): 
                            ?>
                                <div class="flex flex-wrap gap-2 mb-4">
                                    <?php foreach ($service_modalities as $mod): ?>
                                        <span class="px-3 py-1 text-xs font-medium rounded-full bg-primary/10 dark:bg-primary/20 text-primary dark:text-primary-light border border-primary/20">
                                            <?= Helper::escape($modality_options[$mod] ?? $mod) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Descripción -->
                            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4 line-clamp-3 flex-1 min-h-[3.75rem]">
                                <?= Helper::escape($s['description'] ?: 'Sin descripción') ?>
                            </p>
                            
                            <!-- Precio y Duración -->
                            <div class="flex items-baseline justify-between mb-5 pt-4 border-t border-gray-200 dark:border-gray-700">
                                <div>
                                    <span class="text-3xl font-bold text-primary dark:text-primary-light">
                                        $<?= number_format((float)($s['price'] ?? 0), 0, ',', '.') ?>
                                    </span>
                                </div>
                                <div class="flex items-center gap-1 text-sm text-gray-500 dark:text-gray-400">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    <span class="font-medium"><?= number_format((int)($s['duration'] ?? 0), 0, ',', '.') ?> min</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Footer: Acciones -->
                        <div class="px-5 pb-5 pt-0 border-t border-gray-200 dark:border-gray-700">
                            <div class="flex gap-3 mt-4">
                                <a 
                                    href="servicios.php?edit=<?= $s['id'] ?>" 
                                    class="flex-1 px-4 py-2.5 bg-primary hover:bg-primary-dark text-white rounded-lg transition-all duration-200 text-center text-sm font-semibold shadow-sm hover:shadow-md flex items-center justify-center gap-2"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                    </svg>
                                    Editar
                                </a>
                                <a 
                                    href="servicios.php?delete=<?= $s['id'] ?>" 
                                    onclick="return confirm('¿Eliminar este servicio?')"
                                    class="px-4 py-2.5 border-2 border-red-500 text-red-500 rounded-lg hover:bg-red-500 hover:text-white transition-all duration-200 text-center text-sm font-semibold shadow-sm hover:shadow-md flex items-center justify-center gap-2"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                    </svg>
                                    <span class="hidden sm:inline">Eliminar</span>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- Modal -->
    <div id="serviceModal" class="<?= $edit_service ? '' : 'hidden' ?> fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl max-w-4xl w-full my-8 max-h-[90vh] overflow-y-auto">
            <form method="POST" enctype="multipart/form-data" class="p-6" id="serviceForm" onsubmit="return validateServiceForm(event)">
                <?php if (isset($edit_service['_debug_modalities_raw'])): ?>
                    <div class="mb-4 p-3 bg-yellow-100 dark:bg-yellow-900/30 border border-yellow-400 rounded text-xs">
                        <strong>DEBUG:</strong><br>
                        RAW desde BD: <?= htmlspecialchars($edit_service['_debug_modalities_raw']) ?><br>
                        Procesadas: <?= htmlspecialchars($edit_service['_debug_modalities_processed']) ?>
                    </div>
                <?php endif; ?>
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-2xl font-bold text-gray-900 dark:text-white"><?= $edit_service ? 'Editar' : 'Nuevo' ?> Servicio</h2>
                    <button 
                        type="button" 
                        onclick="closeServiceModal()"
                        class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>

                <!-- Messages dentro del modal -->
                <?php if ($message): ?>
                    <div id="successMessage" class="mb-6 p-4 bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800/50 rounded-lg flex items-center justify-between shadow-md">
                        <p class="text-green-800 dark:text-green-200 text-sm font-medium flex items-center">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <?= Helper::escape($message) ?>
                        </p>
                        <button onclick="document.getElementById('successMessage').remove()" class="text-green-800 dark:text-green-200 hover:text-green-900 dark:hover:text-green-100 ml-4">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div id="errorMessage" class="mb-6 p-4 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800/50 rounded-lg flex items-center justify-between shadow-md">
                        <p class="text-red-800 dark:text-red-200 text-sm font-medium flex items-center">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <?= Helper::escape($error) ?>
                        </p>
                        <button onclick="document.getElementById('errorMessage').remove()" class="text-red-800 dark:text-red-200 hover:text-red-900 dark:hover:text-red-100 ml-4">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                <?php endif; ?>

                <input type="hidden" name="action" value="<?= $edit_service ? 'edit' : 'add' ?>">
                <input type="hidden" name="service_id" value="<?= $edit_service['id'] ?? '' ?>">

                <div class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Nombre *</label>
                            <input 
                                type="text" 
                                name="name" 
                                value="<?= Helper::escape($edit_service['title'] ?? '') ?>" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Categoría *</label>
                            <select 
                                name="category" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                                <option value="">Seleccionar...</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= Helper::escape($cat) ?>" <?= ($edit_service['service_type'] ?? '') === $cat ? 'selected' : '' ?>>
                                        <?= Helper::escape($cat) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Modalidades -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Modalidad * (múltiples)</label>
                        <?php if (isset($edit_service['_debug_modalities_raw'])): ?>
                            <div class="mb-2 p-2 bg-blue-100 dark:bg-blue-900/30 border border-blue-400 rounded text-xs">
                                <strong>DEBUG Checkbox:</strong><br>
                                <?php 
                                $current_modalities = is_array($edit_service['modalities'] ?? null) ? $edit_service['modalities'] : [];
                                echo "Modalidades actuales: " . print_r($current_modalities, true);
                                ?>
                            </div>
                        <?php endif; ?>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <?php foreach ($modality_options as $key => $label): ?>
                                <?php 
                                $current_modalities = is_array($edit_service['modalities'] ?? null) ? $edit_service['modalities'] : [];
                                // Normalizar: convertir todas las modalidades a strings y comparar
                                $current_modalities_normalized = array_map('strval', $current_modalities);
                                $is_checked = in_array(strval($key), $current_modalities_normalized, true);
                                ?>
                                <label class="flex items-center space-x-2 cursor-pointer p-3 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                    <input 
                                        type="checkbox" 
                                        name="modalities[]" 
                                        value="<?= $key ?>" 
                                        id="mod_<?= $key ?>"
                                        <?= $is_checked ? 'checked' : '' ?>
                                        class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary"
                                    >
                                    <span class="text-sm text-gray-700 dark:text-gray-300"><?= Helper::escape($label) ?></span>
                                    <?php if (isset($edit_service['_debug_modalities_raw'])): ?>
                                        <span class="text-xs text-gray-500">(<?= $is_checked ? '✓' : '✗' ?>)</span>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 5 Imágenes -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                            Imágenes (5 máx, 5MB c/u) — La primera es principal
                        </label>
                        <!-- Campo oculto para imágenes eliminadas -->
                        <input type="hidden" name="removed_images" id="removed_images" value="">
                        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 sortable" id="galleryContainer">
                            <?php 
                            if (!function_exists('buildProfileImageUrl')) {
                                require_once __DIR__ . '/../cliente/includes/image_helper.php';
                            }
                            for ($i = 0; $i < 5; $i++): 
                                $img = $edit_service['gallery'][$i] ?? null;
                                $img_url = $img ? buildProfileImageUrl($img) : '';
                                $has_img = !empty($img_url);
                            ?>
                                <div class="gallery-item" data-image-index="<?= $i ?>" data-image-path="<?= htmlspecialchars($img ?? '') ?>">
                                    <div class="upload-box position-relative" onclick="document.getElementById('file_<?= $i ?>').click()">
                                        <?php if ($has_img): ?>
                                            <span class="remove-img" onclick="event.stopPropagation(); removeImg(<?= $i ?>, '<?= htmlspecialchars($img) ?>')">×</span>
                                        <?php endif; ?>
                                        <img id="preview_<?= $i ?>" src="<?= htmlspecialchars($img_url) ?>" 
                                             class="max-h-20 mx-auto object-contain"
                                             style="display:<?= $has_img ? 'block' : 'none' ?>;"
                                             onerror="this.style.display='none'; document.getElementById('text_<?= $i ?>').style.display='block';">
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-0" id="text_<?= $i ?>" style="display:<?= $has_img ? 'none' : 'block' ?>;">
                                            <?= $i === 0 ? 'Principal' : ($i + 1) ?>
                                        </p>
                                        <input type="file" name="gallery[]" id="file_<?= $i ?>" accept="image/*" style="display:none;" onchange="previewImg(this, <?= $i ?>)">
                                    </div>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Descripción</label>
                        <textarea 
                            name="description" 
                            rows="2"
                            class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                        ><?= Helper::escape($edit_service['description'] ?? '') ?></textarea>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Precio *</label>
                            <input 
                                type="number" 
                                name="price" 
                                step="0.01" 
                                value="<?= $edit_service['price'] ?? '' ?>" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Duración (min) *</label>
                            <input 
                                type="number" 
                                name="duration" 
                                value="<?= $edit_service['duration'] ?? '' ?>" 
                                required
                                class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                            >
                        </div>
                    </div>


                    <div>
                        <label class="flex items-center space-x-2 cursor-pointer">
                            <input 
                                type="checkbox" 
                                name="is_active" 
                                <?= ($edit_service['is_active'] ?? 1) ? 'checked' : '' ?>
                                class="w-4 h-4 text-primary border-gray-300 rounded focus:ring-primary"
                            >
                            <span class="text-sm text-gray-700 dark:text-gray-300">Servicio activo</span>
                        </label>
                    </div>
                </div>

                <div class="flex justify-end space-x-4 mt-6">
                    <button 
                        type="button" 
                        onclick="closeServiceModal()"
                        class="px-6 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors"
                    >
                        Cancelar
                    </button>
                    <button 
                        type="submit" 
                        class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg transition-colors font-medium"
                    >
                        Guardar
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
    <script src="<?= $assets_path ?>/js/theme.js"></script>
    <script>
        function previewImg(input, i) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = e => {
                    document.getElementById('preview_' + i).src = e.target.result;
                    document.getElementById('preview_' + i).style.display = 'block';
                    document.getElementById('text_' + i).style.display = 'none';
                    
                    // Mostrar botón de eliminar si no está visible
                    const galleryItem = document.querySelector(`[data-image-index="${i}"]`);
                    if (galleryItem) {
                        let removeBtn = galleryItem.querySelector('.remove-img');
                        if (!removeBtn) {
                            // Crear botón de eliminar si no existe
                            removeBtn = document.createElement('span');
                            removeBtn.className = 'remove-img';
                            removeBtn.innerHTML = '×';
                            removeBtn.onclick = function(event) {
                                event.stopPropagation();
                                removeImg(i, ''); // Nueva imagen, no tiene path aún
                            };
                            const uploadBox = galleryItem.querySelector('.upload-box');
                            if (uploadBox) {
                                uploadBox.insertBefore(removeBtn, uploadBox.firstChild);
                            }
                        } else {
                            removeBtn.style.display = 'block';
                        }
                    }
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        function removeImg(i, imagePath) {
            // Ocultar la imagen visualmente
            document.getElementById('preview_' + i).style.display = 'none';
            document.getElementById('text_' + i).style.display = 'block';
            document.getElementById('file_' + i).value = '';
            
            // Si hay una imagen existente (no solo una nueva subida), agregarla a la lista de eliminadas
            if (imagePath && imagePath.trim() !== '') {
                const removedInput = document.getElementById('removed_images');
                let removedArray = [];
                
                try {
                    const currentValue = removedInput.value;
                    if (currentValue) {
                        removedArray = JSON.parse(currentValue);
                    }
                } catch (e) {
                    removedArray = [];
                }
                
                // Agregar la imagen a la lista de eliminadas si no está ya
                if (!removedArray.includes(imagePath)) {
                    removedArray.push(imagePath);
                    removedInput.value = JSON.stringify(removedArray);
                }
            }
            
            // Ocultar el botón de eliminar
            const galleryItem = document.querySelector(`[data-image-index="${i}"]`);
            if (galleryItem) {
                const removeBtn = galleryItem.querySelector('.remove-img');
                if (removeBtn) {
                    removeBtn.style.display = 'none';
                }
            }
        }

        // Cerrar modal solo si hay mensaje de éxito Y no hay errores (después de recargar la página)
        // Y solo si el mensaje está DENTRO del modal (no fuera)
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('serviceModal');
            if (!modal) return;
            
            // Buscar mensajes DENTRO del modal
            const successMsg = modal.querySelector('#successMessage');
            const errorMsg = modal.querySelector('#errorMessage');
            
            // NO cerrar el modal automáticamente - dejar que el usuario lo cierre manualmente
            // Si hay error dentro del modal, asegurar que el modal permanezca abierto
            if (errorMsg && modal.classList.contains('hidden')) {
                modal.classList.remove('hidden');
            }
        });
        
        // Validación del formulario antes de enviar
        window.validateServiceForm = function(event) {
            const form = event.target;
            const name = form.querySelector('[name="name"]').value.trim();
            const category = form.querySelector('[name="category"]').value;
            const price = parseFloat(form.querySelector('[name="price"]').value);
            const duration = parseInt(form.querySelector('[name="duration"]').value);
            const modalities = form.querySelectorAll('[name="modalities[]"]:checked');
            
            // Validar campos requeridos
            if (!name) {
                alert('Completa el nombre del servicio.');
                event.preventDefault();
                return false;
            }
            
            if (!category) {
                alert('Selecciona una categoría.');
                event.preventDefault();
                return false;
            }
            
            if (!price || price <= 0 || isNaN(price)) {
                alert('Ingresa un precio válido mayor a 0.');
                event.preventDefault();
                return false;
            }
            
            if (!duration || duration <= 0 || isNaN(duration)) {
                alert('Ingresa una duración válida mayor a 0.');
                event.preventDefault();
                return false;
            }
            
            if (modalities.length === 0) {
                alert('Selecciona al menos una modalidad.');
                event.preventDefault();
                return false;
            }
            
            // Mostrar indicador de carga
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Guardando...';
            }
            
            // Permitir que el formulario se envíe normalmente
            // NO prevenir el evento, solo validar
            return true;
        };
        
        // Asegurar que si hay un error, el botón se rehabilite
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('serviceForm');
            if (form) {
                // Si hay un error, rehabilitar el botón
                const errorMsg = document.getElementById('errorMessage');
                if (errorMsg) {
                    const submitBtn = form.querySelector('button[type="submit"]');
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Guardar';
                    }
                }
            }
        });
        
        // Función para cerrar modal y limpiar URL
        window.openNewServiceModal = function() {
            const modal = document.getElementById('serviceModal');
            const form = document.getElementById('serviceForm');
            
            if (!modal || !form) return;
            
            // Limpiar campos de texto explícitamente ANTES de reset
            const nameInput = form.querySelector('input[name="name"]');
            const descriptionInput = form.querySelector('textarea[name="description"]');
            const priceInput = form.querySelector('input[name="price"]');
            const durationInput = form.querySelector('input[name="duration"]');
            const categorySelect = form.querySelector('select[name="category"]');
            const isActiveCheckbox = form.querySelector('input[name="is_active"]');
            
            if (nameInput) nameInput.value = '';
            if (descriptionInput) descriptionInput.value = '';
            if (priceInput) priceInput.value = '';
            if (durationInput) durationInput.value = '';
            if (categorySelect) categorySelect.selectedIndex = 0; // Primera opción (Seleccionar...)
            if (isActiveCheckbox) isActiveCheckbox.checked = true;
            
            // Limpiar campos ocultos
            const actionInput = form.querySelector('input[name="action"]');
            const serviceIdInput = form.querySelector('input[name="service_id"]');
            const removedImagesInput = document.getElementById('removed_images');
            
            if (actionInput) actionInput.value = 'add';
            if (serviceIdInput) serviceIdInput.value = '';
            if (removedImagesInput) removedImagesInput.value = '';
            
            // Cambiar el título del modal
            const modalTitle = modal.querySelector('h2');
            if (modalTitle) {
                modalTitle.textContent = 'Nuevo Servicio';
            }
            
            // Limpiar todas las imágenes de preview
            for (let i = 0; i < 5; i++) {
                const preview = document.getElementById('preview_' + i);
                const text = document.getElementById('text_' + i);
                const fileInput = document.getElementById('file_' + i);
                const galleryItem = document.querySelector(`[data-image-index="${i}"]`);
                const removeBtn = galleryItem ? galleryItem.querySelector('.remove-img') : null;
                
                if (preview) {
                    preview.style.display = 'none';
                    preview.src = '';
                    preview.onerror = null;
                }
                if (text) {
                    text.style.display = 'block';
                }
                if (fileInput) {
                    fileInput.value = '';
                }
                if (removeBtn) {
                    removeBtn.style.display = 'none';
                }
            }
            
            // Limpiar checkboxes de modalidades
            const modalityCheckboxes = form.querySelectorAll('input[name="modalities[]"]');
            modalityCheckboxes.forEach(cb => {
                cb.checked = false;
            });
            
            // Limpiar mensajes de éxito/error
            const successMsg = modal.querySelector('#successMessage');
            const errorMsg = modal.querySelector('#errorMessage');
            if (successMsg) successMsg.remove();
            if (errorMsg) errorMsg.remove();
            
            // Limpiar debug info si existe
            const debugDivs = modal.querySelectorAll('[class*="bg-yellow"], [class*="bg-blue"]');
            debugDivs.forEach(div => div.remove());
            
            // Limpiar parámetro edit de la URL y recargar sin parámetros
            if (window.history.replaceState) {
                const url = new URL(window.location);
                url.searchParams.delete('edit');
                window.history.replaceState({}, '', url);
            }
            
            // Mostrar el modal
            modal.classList.remove('hidden');
        };
        
        window.closeServiceModal = function() {
            const modal = document.getElementById('serviceModal');
            if (modal) {
                modal.classList.add('hidden');
            }
            // Limpiar parámetro edit de la URL si existe
            if (window.location.search.includes('edit=')) {
                const url = new URL(window.location);
                url.searchParams.delete('edit');
                window.history.replaceState({}, '', url);
            }
        };

        // Auto-cerrar notificaciones después de 5 segundos
        setTimeout(() => {
            const successMsg = document.getElementById('successMessage');
            if (successMsg) {
                successMsg.style.transition = 'opacity 0.5s';
                successMsg.style.opacity = '0';
                setTimeout(() => successMsg.remove(), 500);
            }
        }, 5000);

        setTimeout(() => {
            const errorMsg = document.getElementById('errorMessage');
            if (errorMsg) {
                errorMsg.style.transition = 'opacity 0.5s';
                errorMsg.style.opacity = '0';
                setTimeout(() => errorMsg.remove(), 500);
            }
        }, 7000);

        // Sortable para galería
        new Sortable(document.getElementById('galleryContainer'), {
            animation: 150,
            onEnd: () => {
                document.querySelectorAll('.gallery-item p.text-xs').forEach((el, i) => {
                    el.textContent = i === 0 ? 'Principal' : (i + 1);
                });
            }
        });

        // Abrir modal si hay servicio para editar (solo si viene de GET o hay error)
        <?php if ($edit_service && (isset($_GET['edit']) || !empty($error))): ?>
            document.getElementById('serviceModal').classList.remove('hidden');
        <?php elseif (isset($_GET['new']) && $_GET['new'] == '1'): ?>
            // Si viene el parámetro new=1, abrir el modal para nuevo servicio
            document.getElementById('serviceModal').classList.remove('hidden');
            // Limpiar el parámetro de la URL sin recargar
            if (window.history.replaceState) {
                const url = new URL(window.location);
                url.searchParams.delete('new');
                window.history.replaceState({}, '', url);
            }
        <?php endif; ?>
        
        // Función para abrir modal de nuevo servicio (ya no se usa, se usa el enlace directo)
        window.openNewServiceModal = function() {
            window.location.href = 'servicios.php?new=1';
        };

        // El theme toggle está manejado por el navbar
    </script>
</body>
</html>
