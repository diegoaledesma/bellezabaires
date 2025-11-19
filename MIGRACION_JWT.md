# Guía de Migración a JWT

## Estado Actual

**El sitio actualmente usa SESIONES PHP (`$_SESSION`), NO JWT.**

- ✅ Sistema JWT implementado y funcionando
- ⚠️ Solo disponible en endpoints de ejemplo (`/api/auth.php`)
- ❌ Login principal (`login.php`) usa sesiones PHP
- ❌ Archivos de autenticación (`includes/auth.php`) usan sesiones PHP

## Opciones de Integración

### Opción 1: Sistema Híbrido (Recomendado para transición)

Mantener sesiones PHP para el sitio web tradicional y agregar JWT para APIs.

**Ventajas:**
- No rompe funcionalidad existente
- Permite migración gradual
- APIs pueden usar JWT mientras el sitio web usa sesiones

**Implementación:**
- El login actual sigue funcionando con sesiones
- Agregar endpoint `/api/auth.php` que también genere token JWT
- Las páginas web siguen usando `$_SESSION`
- Las APIs usan JWT

### Opción 2: Generar Token en Login Actual

Modificar `login.php` para que además de crear sesión, también genere token JWT.

**Ventajas:**
- Compatibilidad total con código existente
- Token disponible para uso futuro
- No requiere cambios en otros archivos

**Implementación:**
```php
// En login.php, después de crear la sesión:
use App\Auth\JwtServiceFactory;

$jwtService = JwtServiceFactory::create();
$payload = [
    'user_id' => $user['id'],
    'email' => $email,
    'role' => $user['role'],
];
$token = $jwtService->generateToken($payload);
$_SESSION['jwt_token'] = $token; // Guardar token en sesión también
```

### Opción 3: Migración Completa a JWT

Reemplazar todas las sesiones PHP por tokens JWT.

**Ventajas:**
- Sistema moderno y escalable
- Mejor para APIs y aplicaciones móviles
- Stateless (no requiere almacenamiento en servidor)

**Desventajas:**
- Requiere cambios en todos los archivos que usan `$_SESSION`
- Más complejo de implementar
- Requiere manejo de tokens en frontend

**Archivos que necesitarían cambios:**
- `login.php` - Generar token en lugar de sesión
- `cliente/includes/auth.php` - Validar token en lugar de sesión
- `profesional/includes/auth.php` - Validar token en lugar de sesión
- Todos los archivos que verifican `$_SESSION['user_id']`

## Recomendación

**Para tu caso, recomiendo la Opción 2:**

1. Mantener el sistema actual funcionando (sesiones PHP)
2. Agregar generación de token JWT en el login
3. Usar JWT para nuevas funcionalidades (APIs, móvil, etc.)
4. Migrar gradualmente si es necesario

Esto te da:
- ✅ Cero riesgo de romper funcionalidad existente
- ✅ JWT disponible para nuevas características
- ✅ Flexibilidad para migrar cuando quieras

## Próximos Pasos

Si quieres que implemente alguna de estas opciones, dime cuál prefieres y procedo.

