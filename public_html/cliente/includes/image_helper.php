<?php
/**
 * Helper para construir URLs de imágenes de perfil y otras imágenes
 * 
 * Soporta múltiples estructuras:
 * - Nueva: assets/uploads/users/{user_id}/{type}/{filename}
 * - Antigua: assets/uploads/{type}/{filename}
 * - URLs completas: http://...
 * 
 * @param string $image_path Ruta de la imagen desde la BD
 * @return string URL completa de la imagen
 */
function buildProfileImageUrl($image_path) {
    if (empty($image_path)) {
        $public_path = defined('PUBLIC_PATH') ? PUBLIC_PATH : '';
        $assets_path = ($public_path ? rtrim($public_path, '/') . '/' : '/') . 'assets';
        return $assets_path . '/img/default-avatar.png';
    }
    
    // Las imágenes están en assets/uploads/ dentro de public_html/
    // Usar ruta absoluta desde document root
    $uploads_base = '/assets/uploads';
    
    // Si ya es una URL completa (http/https), usarla directamente
    if (strpos($image_path, 'http') === 0) {
        return htmlspecialchars($image_path);
    }
    
    // Si empieza con /assets/uploads/, usar directamente (ya es ruta absoluta correcta)
    // Esto cubre tanto la nueva estructura (users/{id}/{type}/) como la antigua
    if (strpos($image_path, '/assets/uploads/') === 0) {
        return htmlspecialchars($image_path);
    }
    
    // Si empieza con assets/uploads/ (sin barra inicial), construir ruta absoluta
    // Soporta: assets/uploads/users/1/profiles/... (nueva estructura)
    // Y también: assets/uploads/profiles/... (estructura antigua)
    if (strpos($image_path, 'assets/uploads/') === 0) {
        return '/' . $image_path; // Agregar barra inicial
    }
    
    // Compatibilidad con rutas antiguas que solo tienen uploads/
    if (strpos($image_path, 'uploads/') === 0) {
        $relative_path = substr($image_path, 8); // Remover 'uploads/'
        return $uploads_base . '/' . $relative_path;
    }
    
    // Si empieza con / pero no es /assets/uploads, puede ser ruta absoluta desde root
    if (strpos($image_path, '/') === 0) {
        return htmlspecialchars($image_path);
    }
    
    // Cualquier otra cosa: asumir que es relativa desde assets/uploads/
    return $uploads_base . '/' . ltrim($image_path, '/');
}

/**
 * Helper para construir URLs de imágenes de servicios
 * 
 * @param string $service_image_path Ruta de la imagen desde la BD (puede ser JSON array o string)
 * @return string URL completa de la imagen (primera del array si es JSON)
 */
function buildServiceImageUrl($service_image_path) {
    if (empty($service_image_path)) {
        return '';
    }
    
    // Si es un JSON array, tomar el primer elemento
    if (strpos($service_image_path, '[') === 0) {
        $images = json_decode($service_image_path, true);
        if (is_array($images) && !empty($images)) {
            $service_image_path = $images[0];
        } else {
            return '';
        }
    }
    
    return buildProfileImageUrl($service_image_path);
}

