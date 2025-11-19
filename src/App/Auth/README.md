# Autenticación JWT

Implementación de autenticación JWT siguiendo estándares PSR-4, PSR-12 y arquitectura limpia.

## Estructura

```
src/App/
├── Auth/
│   ├── JwtService.php          # Servicio para generar y validar tokens
│   ├── JwtMiddleware.php       # Middleware para validar tokens en peticiones
│   └── README.md              # Este archivo
├── Controllers/
│   └── AuthController.php      # Controlador de autenticación
├── Exceptions/
│   └── UnauthorizedException.php  # Excepción para errores de autenticación
├── Helpers/
│   └── BearerTokenHelper.php   # Helper para extraer tokens Bearer
└── Traits/
    └── RespondsWithJson.php   # Trait para respuestas JSON
```

## Instalación

1. Instalar dependencias de Composer:
```bash
composer install
```

2. Configurar la clave secreta JWT en `config/config.php`:
```php
define('JWT_SECRET_KEY', 'tu-clave-secreta-super-segura');
define('JWT_EXPIRATION', 3600); // 1 hora
define('JWT_ISSUER', 'bellezabaires');
```

## Uso Básico

### 1. Generar un token (Login)

```php
<?php

require_once __DIR__ . '/../../public_html/bootstrap.php';

use App\Auth\JwtService;
use App\Controllers\AuthController;

// Crear instancia del servicio JWT
$jwtService = new JwtService(
    JWT_SECRET_KEY,
    JWT_EXPIRATION,
    JWT_ISSUER
);

// Crear controlador de autenticación
$authController = new AuthController($jwtService);

// Procesar login (desde POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    try {
        $authController->login($email, $password);
        // El método login() envía la respuesta JSON automáticamente
    } catch (\App\Exceptions\UnauthorizedException $e) {
        $e->sendHttpResponse();
    }
}
```

### 2. Validar un token (Proteger rutas)

```php
<?php

require_once __DIR__ . '/../../public_html/bootstrap.php';

use App\Auth\JwtService;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;

// Crear instancia del servicio JWT
$jwtService = new JwtService(
    JWT_SECRET_KEY,
    JWT_EXPIRATION,
    JWT_ISSUER
);

try {
    // Validar token usando el middleware
    $decoded = JwtMiddleware::validate($jwtService);
    
    // El token es válido, acceder a los datos del usuario
    $userId = $decoded->user_id;
    $email = $decoded->email;
    $role = $decoded->role;
    
    // Continuar con la lógica de la aplicación...
    
} catch (UnauthorizedException $e) {
    $e->sendHttpResponse();
}
```

### 3. Usar en un endpoint protegido

```php
<?php

require_once __DIR__ . '/../../public_html/bootstrap.php';

use App\Auth\JwtService;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;
use App\Traits\RespondsWithJson;

class ApiController
{
    use RespondsWithJson;
    
    private JwtService $jwtService;
    
    public function __construct()
    {
        $this->jwtService = new JwtService(
            JWT_SECRET_KEY,
            JWT_EXPIRATION,
            JWT_ISSUER
        );
    }
    
    public function protectedEndpoint(): void
    {
        try {
            // Validar token
            $decoded = JwtMiddleware::validate($this->jwtService);
            
            // Usar datos del usuario autenticado
            $userId = $decoded->user_id;
            
            // Lógica del endpoint...
            $this->jsonSuccess([
                'message' => 'Acceso autorizado',
                'user_id' => $userId
            ]);
            
        } catch (UnauthorizedException $e) {
            $e->sendHttpResponse();
        }
    }
}
```

## Formato del Token

El token JWT incluye los siguientes claims estándar:

- `iat` (issued at): Timestamp de emisión
- `exp` (expiration): Timestamp de expiración
- `iss` (issuer): Emisor del token
- `user_id`: ID del usuario
- `email`: Email del usuario
- `role`: Rol del usuario

## Headers HTTP

Para autenticar una petición, incluir el token en el header:

```
Authorization: Bearer <token>
```

## Respuestas

### Login exitoso (200)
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

### Error de autenticación (401)
```json
{
    "status": "error",
    "message": "Credenciales inválidas",
    "code": 0
}
```

### Token inválido (401)
```json
{
    "status": "error",
    "message": "Token expirado",
    "code": 401
}
```

## Seguridad

- La clave secreta debe ser única y segura (mínimo 32 caracteres)
- Los tokens expiran automáticamente según la configuración
- Los tokens están firmados con HS256
- Se valida el issuer del token
- Las contraseñas se verifican con `password_verify()`

## Notas

- El servicio JWT utiliza la librería `firebase/php-jwt`
- Todas las clases siguen PSR-4 y PSR-12
- El código está completamente tipado (PHP 8.1+)
- Se incluyen docblocks completos para todas las clases y métodos

