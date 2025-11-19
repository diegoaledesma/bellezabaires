# Configuración de Datos Maestros - Panel Administrativo

## Descripción

Se ha implementado un sistema completo para que el administrador pueda gestionar:
- **Categorías** de servicios
- **Subcategorías** de servicios (relacionadas con categorías)
- **Países** disponibles
- **Provincias/Estados** (relacionadas con países)

## Instalación

### Paso 1: Ejecutar el Script SQL

Antes de usar la página de configuración, es necesario crear las tablas en la base de datos:

```sql
-- Ejecutar el archivo: scripts/create-admin-tables.sql
```

O ejecutar directamente desde MySQL/phpMyAdmin:

```bash
mysql -u tu_usuario -p tu_base_de_datos < scripts/create-admin-tables.sql
```

### Paso 2: Acceder a la Configuración

1. Iniciar sesión como administrador
2. Ir al Dashboard del admin
3. Hacer clic en "Configuración" en el menú o en el acceso rápido del dashboard
4. O acceder directamente a: `admin/configuracion.php`

## Funcionalidades

### Categorías
- Crear nuevas categorías de servicios
- Editar categorías existentes
- Eliminar categorías
- Activar/desactivar categorías
- Ordenar categorías por orden de visualización
- Campos: Nombre, Slug, Descripción, Icono, Estado, Orden

### Subcategorías
- Crear nuevas subcategorías vinculadas a categorías
- Editar subcategorías existentes
- Eliminar subcategorías
- Activar/desactivar subcategorías
- Ordenar subcategorías por orden de visualización
- Campos: Categoría (relación), Nombre, Slug, Descripción, Estado, Orden

### Países
- Crear nuevos países
- Editar países existentes
- Eliminar países
- Activar/desactivar países
- Ordenar países por orden de visualización
- Campos: Nombre, Código ISO 3166-1 alpha-3, Código ISO 3166-1 alpha-2, Código Telefónico, Estado, Orden

### Provincias/Estados
- Crear nuevas provincias/estados vinculadas a países
- Editar provincias/estados existentes
- Eliminar provincias/estados
- Activar/desactivar provincias/estados
- Ordenar provincias/estados por orden de visualización
- Campos: País (relación), Nombre, Código, Estado, Orden

## Estructura de Tablas

### bbp_categories
- `id` (PK)
- `name` - Nombre de la categoría
- `slug` - URL amigable (único)
- `description` - Descripción opcional
- `icon` - Icono opcional
- `is_active` - Estado activo/inactivo
- `sort_order` - Orden de visualización
- `created_at`, `updated_at`

### bbp_subcategories
- `id` (PK)
- `category_id` (FK a bbp_categories)
- `name` - Nombre de la subcategoría
- `slug` - URL amigable (único por categoría)
- `description` - Descripción opcional
- `is_active` - Estado activo/inactivo
- `sort_order` - Orden de visualización
- `created_at`, `updated_at`

### bbp_countries
- `id` (PK)
- `name` - Nombre del país
- `code` - Código ISO 3166-1 alpha-3 (único)
- `code2` - Código ISO 3166-1 alpha-2 (único)
- `phone_code` - Código telefónico internacional
- `is_active` - Estado activo/inactivo
- `sort_order` - Orden de visualización
- `created_at`, `updated_at`

### bbp_provinces
- `id` (PK)
- `country_id` (FK a bbp_countries)
- `name` - Nombre de la provincia/estado
- `code` - Código de provincia/estado
- `is_active` - Estado activo/inactivo
- `sort_order` - Orden de visualización
- `created_at`, `updated_at`

## Datos Iniciales

El script SQL incluye datos iniciales:

### Países
- Argentina, Brasil, Chile, Colombia, España, México, Perú, Uruguay, Estados Unidos

### Provincias de Argentina
- Todas las 24 provincias argentinas incluyendo CABA

### Categorías
- Belleza Capilar
- Estética Facial
- Estética Corporal
- Manicura y Pedicura
- Maquillaje
- Masajes y Relajación

### Subcategorías
- Subcategorías iniciales para cada categoría principal

## Uso

1. **Navegar entre tabs**: Usa las pestañas en la parte superior para cambiar entre Categorías, Subcategorías, Países y Provincias.

2. **Crear nuevo elemento**: Haz clic en el botón "+ Nuevo..." correspondiente.

3. **Editar elemento**: Haz clic en "Editar" en la fila del elemento que deseas modificar.

4. **Eliminar elemento**: Haz clic en "Eliminar" en la fila del elemento. Se pedirá confirmación antes de eliminar.

5. **Activar/Desactivar**: Usa el checkbox "Activo/Activa" en el formulario para activar o desactivar elementos sin eliminarlos.

## Notas Importantes

- Las subcategorías están vinculadas a categorías. Si eliminas una categoría, se eliminarán todas sus subcategorías (CASCADE).
- Las provincias están vinculadas a países. Si eliminas un país, se eliminarán todas sus provincias (CASCADE).
- Los slugs deben ser únicos dentro de su contexto (categorías globalmente, subcategorías por categoría).
- El orden de visualización se controla con el campo `sort_order` (menor número = aparece primero).

