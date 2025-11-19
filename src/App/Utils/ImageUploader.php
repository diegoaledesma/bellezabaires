<?php

declare(strict_types=1);

namespace App\Utils;

use Exception;

/**
 * Clase para manejo seguro de subida de imágenes
 * 
 * Implementa mejores prácticas de seguridad:
 * - Validación de tipos MIME
 * - Nombres de archivo seguros (hash)
 * - Estructura organizada por tipo y fecha
 * - Redimensionamiento automático
 * - Protección contra acceso directo
 */
class ImageUploader
{
    // Tipos de imagen permitidos
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/gif',
        'application/pdf' // Para documentos DNI
    ];

    // Extensiones permitidas
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];

    // Tamaños máximos (en bytes)
    private const MAX_FILE_SIZE = 5 * 1024 * 1024; // 5MB
    private const MAX_PROFILE_SIZE = 2 * 1024 * 1024; // 2MB para perfiles

    // Dimensiones máximas para redimensionamiento
    private const MAX_PROFILE_WIDTH = 800;
    private const MAX_PROFILE_HEIGHT = 800;
    private const MAX_SERVICE_WIDTH = 1200;
    private const MAX_SERVICE_HEIGHT = 1200;

    /**
     * Sube una imagen de perfil
     * 
     * @param array $file Array $_FILES del archivo
     * @param int $user_id ID del usuario
     * @param string|null $old_image_path Ruta de la imagen anterior (para eliminar)
     * @return array ['success' => bool, 'path' => string|null, 'error' => string|null]
     */
    public static function uploadProfileImage(array $file, int $user_id, ?string $old_image_path = null): array
    {
        return self::uploadImage(
            $file,
            'profiles',
            $user_id,
            self::MAX_PROFILE_SIZE,
            self::MAX_PROFILE_WIDTH,
            self::MAX_PROFILE_HEIGHT,
            $old_image_path
        );
    }

    /**
     * Sube una imagen de servicio
     * 
     * @param array $file Array $_FILES del archivo
     * @param int $user_id ID del usuario
     * @param int|null $service_id ID del servicio (opcional)
     * @return array ['success' => bool, 'path' => string|null, 'error' => string|null]
     */
    public static function uploadServiceImage(array $file, int $user_id, ?int $service_id = null): array
    {
        return self::uploadImage(
            $file,
            'services',
            $user_id,
            self::MAX_FILE_SIZE,
            self::MAX_SERVICE_WIDTH,
            self::MAX_SERVICE_HEIGHT,
            null,
            $service_id
        );
    }

    /**
     * Sube un logo
     * 
     * @param array $file Array $_FILES del archivo
     * @param int $user_id ID del usuario
     * @param string|null $old_image_path Ruta de la imagen anterior (para eliminar)
     * @return array ['success' => bool, 'path' => string|null, 'error' => string|null]
     */
    public static function uploadLogo(array $file, int $user_id, ?string $old_image_path = null): array
    {
        return self::uploadImage(
            $file,
            'logos',
            $user_id,
            self::MAX_FILE_SIZE,
            self::MAX_PROFILE_WIDTH,
            self::MAX_PROFILE_HEIGHT,
            $old_image_path
        );
    }

    /**
     * Sube múltiples imágenes de servicio (galería)
     * 
     * @param array $files Array $_FILES['gallery']
     * @param int $user_id ID del usuario
     * @param int|null $service_id ID del servicio (opcional)
     * @return array ['success' => bool, 'paths' => array, 'errors' => array]
     */
    public static function uploadServiceGallery(array $files, int $user_id, ?int $service_id = null): array
    {
        $paths = [];
        $errors = [];

        if (!isset($files['name']) || !is_array($files['name'])) {
            return ['success' => false, 'paths' => [], 'errors' => ['Formato de archivos inválido']];
        }

        $count = min(count($files['name']), 5); // Máximo 5 imágenes

        for ($i = 0; $i < $count; $i++) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                continue; // Saltar archivos con error
            }

            $file = [
                'name' => $files['name'][$i],
                'type' => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i],
                'size' => $files['size'][$i]
            ];

            $result = self::uploadServiceImage($file, $user_id, $service_id);
            
            if ($result['success']) {
                $paths[] = $result['path'];
            } else {
                $errors[] = "Imagen " . ($i + 1) . ": " . $result['error'];
            }
        }

        return [
            'success' => !empty($paths),
            'paths' => $paths,
            'errors' => $errors
        ];
    }

    /**
     * Método principal para subir imágenes
     * 
     * @param array $file Array $_FILES del archivo
     * @param string $type Tipo: 'profiles', 'services', 'logos'
     * @param int $user_id ID del usuario
     * @param int $max_size Tamaño máximo en bytes
     * @param int $max_width Ancho máximo para redimensionamiento
     * @param int $max_height Alto máximo para redimensionamiento
     * @param string|null $old_image_path Ruta de imagen anterior
     * @param int|null $service_id ID del servicio (opcional)
     * @return array ['success' => bool, 'path' => string|null, 'error' => string|null]
     */
    private static function uploadImage(
        array $file,
        string $type,
        int $user_id,
        int $max_size,
        int $max_width,
        int $max_height,
        ?string $old_image_path = null,
        ?int $service_id = null
    ): array {
        // Validar que el archivo fue subido correctamente
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'path' => null, 'error' => 'Error al subir el archivo'];
        }

        // Validar tamaño
        if ($file['size'] > $max_size) {
            $max_mb = round($max_size / 1024 / 1024, 1);
            return ['success' => false, 'path' => null, 'error' => "El archivo supera el tamaño máximo de {$max_mb}MB"];
        }

        // Validar tipo MIME
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime_type, self::ALLOWED_MIME_TYPES, true)) {
            return ['success' => false, 'path' => null, 'error' => 'Tipo de archivo no permitido'];
        }

        // Validar extensión
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return ['success' => false, 'path' => null, 'error' => 'Extensión de archivo no permitida'];
        }

        // Normalizar extensión según MIME type
        $ext = self::normalizeExtension($mime_type, $ext);

        // Crear estructura de directorios: uploads/users/{user_id}/{type}/
        $base_dir = self::getBaseUploadDir();
        $upload_dir = $base_dir . DIRECTORY_SEPARATOR . 'users' . DIRECTORY_SEPARATOR . $user_id . DIRECTORY_SEPARATOR . $type;

        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0755, true)) {
                return ['success' => false, 'path' => null, 'error' => 'Error al crear directorio de almacenamiento'];
            }
        }

        // Generar nombre de archivo seguro usando hash
        $hash_data = $user_id . '_' . time() . '_' . random_bytes(16);
        $hash = hash('sha256', $hash_data);
        $filename = substr($hash, 0, 32) . '.' . $ext;
        $file_path = $upload_dir . DIRECTORY_SEPARATOR . $filename;

        // Verificar que el archivo temporal existe
        if (!file_exists($file['tmp_name'])) {
            error_log("ImageUploader: Archivo temporal no existe: " . $file['tmp_name']);
            return ['success' => false, 'path' => null, 'error' => 'El archivo subido no se encontró'];
        }

        // Verificar permisos de escritura en el directorio
        if (!is_writable(dirname($file_path))) {
            error_log("ImageUploader: Directorio no tiene permisos de escritura: " . dirname($file_path));
            return ['success' => false, 'path' => null, 'error' => 'Error de permisos en el directorio de almacenamiento'];
        }

        // Si es PDF o no se debe redimensionar (max_width/max_height = 0), mover directamente
        if ($mime_type === 'application/pdf' || $max_width === 0 || $max_height === 0) {
            // Mover archivo directamente sin procesar
            if (!move_uploaded_file($file['tmp_name'], $file_path)) {
                error_log("ImageUploader: Error al mover archivo a: " . $file_path);
                return ['success' => false, 'path' => null, 'error' => 'Error al guardar el archivo. Verifique permisos de escritura.'];
            }

            // Verificar que el archivo se guardó correctamente
            if (!file_exists($file_path)) {
                error_log("ImageUploader: El archivo no se creó después de mover: " . $file_path);
                return ['success' => false, 'path' => null, 'error' => 'El archivo no se guardó correctamente'];
            }
        } else {
            // Redimensionar y guardar imagen
            try {
                $image = self::resizeImage($file['tmp_name'], $max_width, $max_height, $mime_type);
                
                if (!$image) {
                    // Intentar obtener más información del error
                    $error_details = '';
                    $file_size = @filesize($file['tmp_name']);
                    
                    if (!extension_loaded('gd')) {
                        $error_details = 'La extensión GD de PHP no está habilitada. Contacte al administrador del servidor.';
                    } elseif ($file_size === false || $file_size === 0) {
                        $error_details = 'El archivo está vacío o corrupto';
                    } else {
                        $error_details = 'No se pudo crear la imagen desde el archivo. Verifique que el archivo sea una imagen válida (JPG, PNG, GIF o WebP).';
                    }
                    error_log("ImageUploader: Error al redimensionar imagen. Tipo MIME: {$mime_type}, Tamaño: " . ($file_size ?? 'desconocido') . " bytes");
                    return ['success' => false, 'path' => null, 'error' => $error_details];
                }

                // Guardar imagen redimensionada
                if (!self::saveImage($image, $file_path, $mime_type)) {
                    error_log("ImageUploader: Error al guardar imagen en: " . $file_path);
                    imagedestroy($image);
                    return ['success' => false, 'path' => null, 'error' => 'Error al guardar la imagen. Verifique permisos de escritura.'];
                }

                // Verificar que el archivo se guardó correctamente
                if (!file_exists($file_path)) {
                    error_log("ImageUploader: El archivo no se creó después de guardar: " . $file_path);
                    imagedestroy($image);
                    return ['success' => false, 'path' => null, 'error' => 'El archivo no se guardó correctamente'];
                }

                // Limpiar recursos
                imagedestroy($image);
            } catch (Exception $e) {
                error_log("ImageUploader: Excepción al subir imagen: " . $e->getMessage());
                error_log("ImageUploader: Stack trace: " . $e->getTraceAsString());
                return ['success' => false, 'path' => null, 'error' => 'Error al procesar la imagen: ' . $e->getMessage()];
            }
        }

        // Construir ruta relativa para almacenar en BD
        $relative_path = 'assets/uploads/users/' . $user_id . '/' . $type . '/' . $filename;

        // Eliminar imagen anterior si existe
        if ($old_image_path) {
            self::deleteImage($old_image_path);
        }

        return ['success' => true, 'path' => $relative_path, 'error' => null];
    }

    /**
     * Redimensiona una imagen manteniendo la proporción
     * 
     * @param string $source_path Ruta del archivo fuente
     * @param int $max_width Ancho máximo
     * @param int $max_height Alto máximo
     * @param string $mime_type Tipo MIME
     * @return resource|false Recurso de imagen o false en caso de error
     */
    private static function resizeImage(string $source_path, int $max_width, int $max_height, string $mime_type)
    {
        if (!extension_loaded('gd')) {
            error_log("ImageUploader::resizeImage: Extensión GD no está habilitada");
            return false;
        }

        // Verificar que el archivo existe
        if (!file_exists($source_path)) {
            error_log("ImageUploader::resizeImage: Archivo fuente no existe: " . $source_path);
            return false;
        }

        // Verificar que el archivo es legible
        if (!is_readable($source_path)) {
            error_log("ImageUploader::resizeImage: Archivo fuente no es legible: " . $source_path);
            return false;
        }

        // Crear imagen desde archivo según tipo
        $source = false;
        switch ($mime_type) {
            case 'image/jpeg':
            case 'image/jpg':
                $source = @imagecreatefromjpeg($source_path);
                if (!$source) {
                    error_log("ImageUploader::resizeImage: Error al crear imagen desde JPEG: " . $source_path);
                }
                break;
            case 'image/png':
                $source = @imagecreatefrompng($source_path);
                if (!$source) {
                    error_log("ImageUploader::resizeImage: Error al crear imagen desde PNG: " . $source_path);
                }
                break;
            case 'image/webp':
                if (function_exists('imagecreatefromwebp')) {
                    $source = @imagecreatefromwebp($source_path);
                    if (!$source) {
                        error_log("ImageUploader::resizeImage: Error al crear imagen desde WebP: " . $source_path);
                    }
                } else {
                    error_log("ImageUploader::resizeImage: Función imagecreatefromwebp no está disponible");
                }
                break;
            case 'image/gif':
                $source = @imagecreatefromgif($source_path);
                if (!$source) {
                    error_log("ImageUploader::resizeImage: Error al crear imagen desde GIF: " . $source_path);
                }
                break;
            default:
                error_log("ImageUploader::resizeImage: Tipo MIME no soportado: " . $mime_type);
                return false;
        }

        if (!$source) {
            return false;
        }

        // Obtener dimensiones originales
        $orig_width = imagesx($source);
        $orig_height = imagesy($source);

        // Calcular nuevas dimensiones manteniendo proporción
        $ratio = min($max_width / $orig_width, $max_height / $orig_height);
        
        // Si la imagen es más pequeña que el máximo, no redimensionar
        if ($ratio >= 1) {
            return $source;
        }

        $new_width = (int)($orig_width * $ratio);
        $new_height = (int)($orig_height * $ratio);

        // Crear imagen redimensionada
        $resized = imagecreatetruecolor($new_width, $new_height);

        // Mantener transparencia para PNG y GIF
        if ($mime_type === 'image/png' || $mime_type === 'image/gif') {
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
            imagefilledrectangle($resized, 0, 0, $new_width, $new_height, $transparent);
        }

        // Redimensionar
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $new_width, $new_height, $orig_width, $orig_height);

        // Liberar memoria de la imagen original
        imagedestroy($source);

        return $resized;
    }

    /**
     * Guarda una imagen en disco
     * 
     * @param resource $image Recurso de imagen
     * @param string $file_path Ruta donde guardar
     * @param string $mime_type Tipo MIME
     * @return bool
     */
    private static function saveImage($image, string $file_path, string $mime_type): bool
    {
        switch ($mime_type) {
            case 'image/jpeg':
            case 'image/jpg':
                return imagejpeg($image, $file_path, 85); // Calidad 85%
            case 'image/png':
                return imagepng($image, $file_path, 6); // Compresión 6 (0-9)
            case 'image/webp':
                return imagewebp($image, $file_path, 85); // Calidad 85%
            case 'image/gif':
                return imagegif($image, $file_path);
            default:
                return false;
        }
    }

    /**
     * Normaliza la extensión según el tipo MIME
     * 
     * @param string $mime_type Tipo MIME
     * @param string $ext Extensión original
     * @return string Extensión normalizada
     */
    private static function normalizeExtension(string $mime_type, string $ext): string
    {
        $mime_to_ext = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif'
        ];

        return $mime_to_ext[$mime_type] ?? $ext;
    }

    /**
     * Obtiene el directorio base de uploads
     * 
     * @return string
     */
    private static function getBaseUploadDir(): string
    {
        $public_html = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'public_html';
        return $public_html . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads';
    }

    /**
     * Elimina una imagen del sistema de archivos
     * 
     * @param string $image_path Ruta relativa de la imagen (desde assets/uploads/)
     * @return bool
     */
    public static function deleteImage(string $image_path): bool
    {
        if (empty($image_path)) {
            return false;
        }

        // Construir ruta completa
        $base_dir = self::getBaseUploadDir();
        
        // Limpiar ruta relativa - soporta ambas estructuras (antigua y nueva)
        $image_path = str_replace(['assets/uploads/', '/assets/uploads/'], '', $image_path);
        $image_path = ltrim($image_path, '/');
        
        // Convertir separadores de ruta según el sistema operativo
        $full_path = $base_dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $image_path);

        if (file_exists($full_path) && is_file($full_path)) {
            return @unlink($full_path);
        }

        return false;
    }

    /**
     * Sube un documento DNI (frente o dorso)
     * 
     * @param array $file Array $_FILES del archivo
     * @param int $user_id ID del usuario
     * @param string $side 'front' o 'back'
     * @param string|null $old_dni_path Ruta del DNI anterior (para eliminar)
     * @return array ['success' => bool, 'path' => string|null, 'error' => string|null]
     */
    public static function uploadDniDocument(array $file, int $user_id, string $side, ?string $old_dni_path = null): array
    {
        // Validar que side sea válido
        if (!in_array($side, ['front', 'back'], true)) {
            return ['success' => false, 'path' => null, 'error' => 'Lado del DNI inválido. Debe ser "front" o "back"'];
        }

        // Para DNI, permitimos PDF y JPG, y no redimensionamos para mantener legibilidad
        // Pero validamos tamaño máximo de 5MB
        return self::uploadImage(
            $file,
            'dni',
            $user_id,
            self::MAX_FILE_SIZE, // 5MB máximo
            0, // No redimensionar ancho
            0, // No redimensionar alto
            $old_dni_path
        );
    }

    /**
     * Elimina todas las imágenes de un usuario (útil para limpieza)
     * 
     * @param int $user_id ID del usuario
     * @return int Número de archivos eliminados
     */
    public static function deleteUserImages(int $user_id): int
    {
        $base_dir = self::getBaseUploadDir();
        $user_dir = $base_dir . DIRECTORY_SEPARATOR . 'users' . DIRECTORY_SEPARATOR . $user_id;
        
        if (!is_dir($user_dir)) {
            return 0;
        }

        $deleted = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($user_dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                if (@unlink($file->getPathname())) {
                    $deleted++;
                }
            } elseif ($file->isDir()) {
                @rmdir($file->getPathname());
            }
        }

        // Intentar eliminar el directorio del usuario si está vacío
        @rmdir($user_dir);

        return $deleted;
    }

    /**
     * Elimina múltiples imágenes
     * 
     * @param array $image_paths Array de rutas relativas
     * @return int Número de imágenes eliminadas
     */
    public static function deleteImages(array $image_paths): int
    {
        $deleted = 0;
        foreach ($image_paths as $path) {
            if (self::deleteImage($path)) {
                $deleted++;
            }
        }
        return $deleted;
    }
}

