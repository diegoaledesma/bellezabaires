# Guía de Instalación y Configuración JWT

## Requisitos Previos

- PHP >= 8.1
- Composer instalado
- Proyecto con autoloading PSR-4 configurado

## Instalación

### 1. Instalar dependencias de Composer

```bash
composer install
```

Esto instalará automáticamente `firebase/php-jwt` y actualizará el autoloader.

### 2. Configurar clave secreta JWT

**Opción A: Usar el script generador (Recomendado)**

```bash
php scripts/generate-jwt-secret.php
```

El script generará una clave segura de 64 caracteres. Copia la clave generada.

**Opción B: Generar manualmente**

```bash
# Generar clave aleatoria de 64 caracteres
php -r "echo bin2hex(random_bytes(32));"
```

Luego editar `config/config.php` y reemplazar:

```php
define('JWT_SECRET_KEY', 'clave-generada-aqui');
```

**IMPORTANTE**: 
- Usa una clave diferente para producción
- La clave debe tener al menos 32 caracteres (64 recomendado)
- No compartas la clave públicamente

### 3. Verificar configuración

Las siguientes constantes deben estar definidas en `config/config.php`:

- `JWT_SECRET_KEY`: Clave secreta para firmar tokens
- `JWT_EXPIRATION`: Tiempo de expiración en segundos (por defecto: 3600)
- `JWT_ISSUER`: Emisor del token (por defecto: 'bellezabaires')

## Estructura Creada

```
src/App/
├── Auth/
│   ├── JwtService.php          ✅ Servicio JWT
│   ├── JwtServiceFactory.php  ✅ Factory para crear instancias
│   ├── JwtMiddleware.php       ✅ Middleware de validación
│   ├── README.md               ✅ Documentación técnica
│   └── USAGE_EXAMPLES.md       ✅ Ejemplos prácticos de uso
├── Controllers/
│   └── AuthController.php      ✅ Controlador de autenticación
├── Exceptions/
│   └── UnauthorizedException.php  ✅ Excepción personalizada
├── Helpers/
│   └── BearerTokenHelper.php   ✅ Helper para tokens Bearer
└── Traits/
    └── RespondsWithJson.php    ✅ Trait para respuestas JSON

public_html/api/
├── auth.php                    ✅ Endpoint de autenticación (ejemplo)
└── protected.php               ✅ Endpoint protegido (ejemplo)

scripts/
└── generate-jwt-secret.php     ✅ Script para generar clave secreta
```

## Pruebas Rápidas

### 1. Probar Login (Generar Token)

```bash
curl -X POST http://localhost/api/auth.php \
  -H "Content-Type: application/json" \
  -d '{
    "email": "usuario@example.com",
    "password": "contraseña"
  }'
```

Respuesta esperada:
```json
{
    "status": "success",
    "token": "eyJ0eXAiOiJKV1QiLCJhbGc...",
    "user": {
        "id": 1,
        "email": "usuario@example.com",
        "role": "cliente"
    }
}
```

### 2. Probar Endpoint Protegido

```bash
curl -X GET http://localhost/api/protected.php \
  -H "Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGc..."
```

Respuesta esperada:
```json
{
    "status": "success",
    "message": "Acceso autorizado",
    "user": {
        "id": 1,
        "email": "usuario@example.com",
        "role": "cliente"
    }
}
```

### 3. Probar Token Inválido

```bash
curl -X GET http://localhost/api/protected.php \
  -H "Authorization: Bearer token-invalido"
```

Respuesta esperada (401):
```json
{
    "status": "error",
    "message": "Token con formato inválido",
    "code": 401
}
```

## Uso en tu Código

### Ejemplo 1: Proteger un endpoint

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtService;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;

try {
    $jwtService = new JwtService(JWT_SECRET_KEY, JWT_EXPIRATION, JWT_ISSUER);
    $decoded = JwtMiddleware::validate($jwtService);
    
    // Usuario autenticado, continuar...
    $userId = $decoded->user_id;
    
} catch (UnauthorizedException $e) {
    $e->sendHttpResponse();
}
```

### Ejemplo 2: Generar token en login

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtService;
use App\Controllers\AuthController;

$jwtService = new JwtService(JWT_SECRET_KEY, JWT_EXPIRATION, JWT_ISSUER);
$authController = new AuthController($jwtService);

// Desde POST
$authController->login($_POST['email'], $_POST['password']);
```

## Características Implementadas

✅ Generación de tokens JWT con claims estándar (iat, exp, iss)  
✅ Validación de tokens con manejo de errores robusto  
✅ Middleware para proteger endpoints  
✅ Excepción personalizada con código HTTP 401  
✅ Helper para extraer tokens Bearer del header  
✅ Trait para respuestas JSON estandarizadas  
✅ Tipado fuerte (PHP 8.1+)  
✅ Docblocks completos  
✅ Código PSR-4 y PSR-12 compliant  
✅ Arquitectura limpia orientada a capas  

## Seguridad

- ✅ Tokens firmados con HS256
- ✅ Validación de expiración automática
- ✅ Validación de issuer
- ✅ Manejo seguro de errores
- ✅ Headers HTTP apropiados
- ✅ Verificación de contraseñas con `password_verify()`

## Próximos Pasos

1. Cambiar `JWT_SECRET_KEY` por una clave segura en producción
2. Ajustar `JWT_EXPIRATION` según tus necesidades
3. Integrar en tus endpoints existentes
4. Considerar implementar refresh tokens si es necesario
5. Agregar logging de intentos de autenticación fallidos

## Archivos de Documentación

- `JWT_SETUP.md` - Esta guía de instalación
- `src/App/Auth/README.md` - Documentación técnica detallada
- `src/App/Auth/USAGE_EXAMPLES.md` - Ejemplos prácticos de uso
- `public_html/api/auth.php` - Ejemplo de endpoint de login
- `public_html/api/protected.php` - Ejemplo de endpoint protegido

## Uso del Factory (Recomendado)

Para facilitar el uso, se recomienda usar `JwtServiceFactory`:

```php
use App\Auth\JwtServiceFactory;

// Crear servicio con configuración predefinida
$jwtService = JwtServiceFactory::create();
```

Esto usa automáticamente las constantes de `config/config.php`.

