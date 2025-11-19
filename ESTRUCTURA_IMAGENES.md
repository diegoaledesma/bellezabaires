# Estructura de Almacenamiento de Imágenes

## 📁 Organización de Directorios

### Nueva Estructura (Implementada)

```
public_html/assets/uploads/
├── .htaccess                    # Protección de seguridad
│
├── users/                       # Carpeta principal de usuarios
│   ├── 1/                      # Usuario ID 1 (profesional o cliente)
│   │   ├── profiles/           # Fotos de perfil del usuario
│   │   │   ├── a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6.jpg
│   │   │   ├── b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7.jpg
│   │   │   └── ...
│   │   ├── services/           # Imágenes de servicios (solo profesionales)
│   │   │   ├── c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8.jpg
│   │   │   ├── d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9.jpg
│   │   │   └── ...
│   │   └── logos/             # Logos (solo profesionales)
│   │       ├── e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9t0.jpg
│   │       └── ...
│   │
│   ├── 2/                      # Usuario ID 2
│   │   ├── profiles/
│   │   │   └── ...
│   │   └── ...
│   │
│   └── 32/                     # Usuario ID 32
│       ├── profiles/
│       └── ...
│
└── dni/                        # Documentos DNI (estructura antigua, mantenida)
    ├── dni_front_32.jpg
    ├── dni_back_32.jpg
    └── ...
```

## 🔐 Características de Seguridad

### 1. Nombres de Archivo Seguros
- **Antes**: `prof_1_1234567890.jpg` (predecible)
- **Ahora**: `a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6.jpg` (hash SHA-256 de 32 caracteres)
- **Ventaja**: Imposible adivinar nombres de archivos

### 2. Validación Múltiple
- ✅ Validación de tipo MIME real (no solo extensión)
- ✅ Validación de extensión
- ✅ Validación de tamaño (2MB perfiles, 5MB servicios)
- ✅ Verificación de integridad del archivo

### 3. Redimensionamiento Automático
- **Perfiles**: Máximo 800x800px
- **Servicios**: Máximo 1200x1200px
- **Calidad**: 85% para JPEG, compresión 6 para PNG
- **Ventaja**: Reduce tamaño de archivo y previene exploits

### 4. Protección con .htaccess
```apache
# Bloquea ejecución de scripts PHP
<FilesMatch "\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$">
    Order allow,deny
    Deny from all
</FilesMatch>

# Solo permite imágenes y documentos específicos
<FilesMatch "\.(jpg|jpeg|png|gif|webp|pdf)$">
    Order allow,deny
    Allow from all
</FilesMatch>
```

## 📊 Ejemplo de Rutas en Base de Datos

### Antes (Estructura Antigua)
```sql
-- En bbp_profiles_professionals.profile_image_url
'assets/uploads/profiles/prof_1_1763145673.png'

-- En bbp_services.image_gallery (JSON)
'["assets/uploads/services/serv_1_1763145673_0.jpg"]'
```

### Ahora (Nueva Estructura)
```sql
-- En bbp_profiles_professionals.profile_image_url
'assets/uploads/users/1/profiles/a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6.jpg'

-- En bbp_services.image_gallery (JSON)
'["assets/uploads/users/1/services/c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8.jpg", 
  "assets/uploads/users/1/services/d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9.jpg"]'

-- Logo de profesional
'assets/uploads/users/1/logos/e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9t0.jpg'
```

## 🔄 Compatibilidad

### Rutas Antiguas
Las imágenes antiguas seguirán funcionando hasta que se reemplacen:
- `assets/uploads/profiles/profile_1_1763145673.png` ✅ Funciona
- `assets/uploads/services/serv_1_1234567890_0.jpg` ✅ Funciona

### Helper de Imágenes
El helper `buildProfileImageUrl()` maneja ambas estructuras automáticamente:
```php
// Funciona con rutas antiguas
buildProfileImageUrl('assets/uploads/profiles/profile_1.jpg');

// Funciona con rutas nuevas (organizadas por usuario)
buildProfileImageUrl('assets/uploads/users/1/profiles/abc123...jpg');
```

## 📝 Métodos Disponibles

### Clase ImageUploader

```php
use App\Utils\ImageUploader;

// Subir foto de perfil
$result = ImageUploader::uploadProfileImage(
    $_FILES['profile_image'],
    $user_id,
    $old_image_path // Opcional: elimina imagen anterior
);

// Subir logo
$result = ImageUploader::uploadLogo(
    $_FILES['logo'],
    $user_id,
    $old_logo_path // Opcional
);

// Subir imagen de servicio individual
$result = ImageUploader::uploadServiceImage(
    $_FILES['service_image'],
    $user_id,
    $service_id // Opcional
);

// Subir galería de servicios (hasta 5 imágenes)
$result = ImageUploader::uploadServiceGallery(
    $_FILES['gallery'],
    $user_id,
    $service_id // Opcional
);

// Eliminar imagen
ImageUploader::deleteImage('assets/uploads/profiles/2025/01/abc123.jpg');

// Eliminar múltiples imágenes
ImageUploader::deleteImages([
    'assets/uploads/users/1/services/img1.jpg',
    'assets/uploads/users/1/services/img2.jpg'
]);

// Eliminar todas las imágenes de un usuario (útil para limpieza)
$deleted_count = ImageUploader::deleteUserImages($user_id);
```

## ✅ Ventajas de la Nueva Estructura

1. **Seguridad**
   - Nombres no predecibles
   - Validación robusta
   - Protección contra ejecución de scripts

2. **Organización**
   - Estructura por usuario facilita gestión y privacidad
   - Cada usuario tiene su propia carpeta personal
   - Separación por tipo dentro de cada carpeta de usuario (profiles, services, logos)
   - Fácil mantenimiento y limpieza por usuario
   - Permite eliminar todas las imágenes de un usuario fácilmente

3. **Rendimiento**
   - Redimensionamiento automático reduce tamaño
   - Cache headers optimizados
   - Menor carga en servidor

4. **Escalabilidad**
   - Estructura preparada para millones de imágenes
   - Fácil migración a CDN en el futuro
   - Organización que facilita limpieza automática

## 🔍 Verificación de Estructura

Para verificar la estructura actual:

```bash
# Windows PowerShell
Get-ChildItem -Path "public_html\assets\uploads" -Recurse -Directory

# Linux/Mac
find public_html/assets/uploads -type d
```

## 📌 Notas Importantes

- Las imágenes antiguas **NO se migran automáticamente**
- Se migrarán cuando el usuario suba una nueva imagen
- La estructura antigua sigue siendo compatible
- El sistema crea automáticamente los directorios necesarios

