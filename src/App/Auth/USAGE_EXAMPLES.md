# Ejemplos de Uso - Autenticación JWT

Este documento proporciona ejemplos prácticos de cómo usar el sistema de autenticación JWT en diferentes escenarios.

## Tabla de Contenidos

1. [Configuración Inicial](#configuración-inicial)
2. [Login y Generación de Token](#login-y-generación-de-token)
3. [Proteger Endpoints](#proteger-endpoints)
4. [Usar el Factory](#usar-el-factory)
5. [Manejo de Errores](#manejo-de-errores)
6. [Integración con Controladores Existentes](#integración-con-controladores-existentes)

## Configuración Inicial

### 1. Generar Clave Secreta

```bash
php scripts/generate-jwt-secret.php
```

Copia la clave generada en `config/config.php`:

```php
define('JWT_SECRET_KEY', 'clave-generada-aqui');
```

### 2. Instalar Dependencias

```bash
composer install
```

## Login y Generación de Token

### Ejemplo 1: Usando AuthController

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Controllers\AuthController;
use App\Exceptions\UnauthorizedException;

try {
    $jwtService = JwtServiceFactory::create();
    $authController = new AuthController($jwtService);
    
    // Desde POST
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    $authController->login($email, $password);
    // El método envía la respuesta JSON automáticamente
    
} catch (UnauthorizedException $e) {
    $e->sendHttpResponse();
}
```

### Ejemplo 2: Generar Token Manualmente

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;

$jwtService = JwtServiceFactory::create();

$payload = [
    'user_id' => 123,
    'email' => 'usuario@example.com',
    'role' => 'cliente',
    'custom_data' => 'valor personalizado'
];

$token = $jwtService->generateToken($payload);
echo $token;
```

## Proteger Endpoints

### Ejemplo 1: Protección Simple

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;

try {
    $jwtService = JwtServiceFactory::create();
    $decoded = JwtMiddleware::validate($jwtService);
    
    // Usuario autenticado
    $userId = $decoded->user_id;
    $email = $decoded->email;
    $role = $decoded->role;
    
    // Continuar con la lógica...
    echo json_encode([
        'status' => 'success',
        'user_id' => $userId
    ]);
    
} catch (UnauthorizedException $e) {
    $e->sendHttpResponse();
}
```

### Ejemplo 2: Protección con Controlador

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;
use App\Traits\RespondsWithJson;

class MiControlador
{
    use RespondsWithJson;
    
    public function endpointProtegido(): void
    {
        try {
            $jwtService = JwtServiceFactory::create();
            $decoded = JwtMiddleware::validate($jwtService);
            
            // Verificar rol específico
            if ($decoded->role !== 'admin') {
                $this->jsonError('Acceso denegado', 403);
                return;
            }
            
            // Lógica del endpoint
            $this->jsonSuccess([
                'message' => 'Acceso autorizado',
                'data' => []
            ]);
            
        } catch (UnauthorizedException $e) {
            $e->sendHttpResponse();
        }
    }
}
```

### Ejemplo 3: Protección con Middleware Reutilizable

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;
use stdClass;

/**
 * Función helper para proteger endpoints
 */
function requireAuth(): stdClass
{
    try {
        $jwtService = JwtServiceFactory::create();
        return JwtMiddleware::validate($jwtService);
    } catch (UnauthorizedException $e) {
        $e->sendHttpResponse();
        exit; // Nunca debería llegar aquí, pero por seguridad
    }
}

// Uso en endpoint
$user = requireAuth();
$userId = $user->user_id;
```

## Usar el Factory

### Crear con Configuración Predefinida

```php
use App\Auth\JwtServiceFactory;

// Usa las constantes de config/config.php
$jwtService = JwtServiceFactory::create();
```

### Crear con Configuración Personalizada

```php
use App\Auth\JwtServiceFactory;

$jwtService = JwtServiceFactory::createCustom(
    'mi-clave-secreta',
    7200, // 2 horas
    'mi-aplicacion'
);
```

## Manejo de Errores

### Ejemplo Completo con Try-Catch

```php
<?php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;

try {
    $jwtService = JwtServiceFactory::create();
    $decoded = JwtMiddleware::validate($jwtService);
    
    // Token válido
    echo json_encode([
        'status' => 'success',
        'user' => [
            'id' => $decoded->user_id,
            'email' => $decoded->email
        ]
    ]);
    
} catch (UnauthorizedException $e) {
    // Token inválido, expirado o no proporcionado
    $e->sendHttpResponse();
    
} catch (\Exception $e) {
    // Otros errores
    error_log("Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Error interno del servidor'
    ]);
}
```

## Integración con Controladores Existentes

### Ejemplo: Proteger Dashboard

```php
<?php
// public_html/cliente/dashboard.php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;

// Si ya hay sesión PHP, puedes usar ambas autenticaciones
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isAuthenticated = false;
$userData = null;

// Intentar autenticación JWT primero
try {
    $jwtService = JwtServiceFactory::create();
    $decoded = JwtMiddleware::validate($jwtService);
    $isAuthenticated = true;
    $userData = [
        'id' => $decoded->user_id,
        'email' => $decoded->email,
        'role' => $decoded->role
    ];
} catch (UnauthorizedException $e) {
    // Si falla JWT, intentar con sesión PHP
    if (isset($_SESSION['user_id'])) {
        $isAuthenticated = true;
        $userData = [
            'id' => $_SESSION['user_id'],
            'email' => $_SESSION['email'] ?? '',
            'role' => $_SESSION['role'] ?? 'cliente'
        ];
    } else {
        // Redirigir a login si no hay autenticación
        header('Location: /login.php');
        exit;
    }
}

// Continuar con el dashboard...
?>
<!DOCTYPE html>
<html>
<head>
    <title>Dashboard</title>
</head>
<body>
    <h1>Bienvenido, <?= htmlspecialchars($userData['email']) ?></h1>
    <!-- Resto del contenido -->
</body>
</html>
```

### Ejemplo: API REST Completa

```php
<?php
// public_html/api/users.php
require_once __DIR__ . '/../bootstrap.php';

use App\Auth\JwtServiceFactory;
use App\Auth\JwtMiddleware;
use App\Exceptions\UnauthorizedException;
use App\Traits\RespondsWithJson;
use App\Utils\Database;

class UsersApiController
{
    use RespondsWithJson;
    
    public function handleRequest(): void
    {
        $method = $_SERVER['REQUEST_METHOD'];
        
        try {
            // Autenticar usuario
            $jwtService = JwtServiceFactory::create();
            $decoded = JwtMiddleware::validate($jwtService);
            
            // Verificar que sea admin para ciertas operaciones
            if (in_array($method, ['POST', 'PUT', 'DELETE']) && $decoded->role !== 'admin') {
                $this->jsonError('Acceso denegado. Se requiere rol de administrador.', 403);
                return;
            }
            
            switch ($method) {
                case 'GET':
                    $this->getUsers($decoded);
                    break;
                case 'POST':
                    $this->createUser($decoded);
                    break;
                default:
                    $this->jsonError('Método no permitido', 405);
            }
            
        } catch (UnauthorizedException $e) {
            $e->sendHttpResponse();
        }
    }
    
    private function getUsers(stdClass $user): void
    {
        // Solo puede ver sus propios datos si no es admin
        if ($user->role !== 'admin') {
            $this->jsonSuccess([
                'user' => [
                    'id' => $user->user_id,
                    'email' => $user->email,
                    'role' => $user->role
                ]
            ]);
            return;
        }
        
        // Admin puede ver todos los usuarios
        $db = Database::getInstance();
        $result = $db->query("SELECT id, email, role FROM bbp_users LIMIT 100");
        $users = [];
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
        
        $this->jsonSuccess(['users' => $users]);
    }
    
    private function createUser(stdClass $user): void
    {
        // Solo admin puede crear usuarios
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validar y crear usuario...
        $this->jsonSuccess(['message' => 'Usuario creado']);
    }
}

// Ejecutar
$controller = new UsersApiController();
$controller->handleRequest();
```

## Pruebas con cURL

### Login

```bash
curl -X POST http://localhost/api/auth.php \
  -H "Content-Type: application/json" \
  -d '{
    "email": "usuario@example.com",
    "password": "contraseña"
  }'
```

### Acceder a Endpoint Protegido

```bash
curl -X GET http://localhost/api/protected.php \
  -H "Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGc..."
```

### Con Variables de Entorno

```bash
TOKEN="eyJ0eXAiOiJKV1QiLCJhbGc..."
curl -X GET http://localhost/api/protected.php \
  -H "Authorization: Bearer $TOKEN"
```

## Notas Importantes

1. **Siempre usa HTTPS en producción** para proteger los tokens
2. **No almacenes tokens en localStorage** si la aplicación es vulnerable a XSS
3. **Implementa refresh tokens** si necesitas sesiones largas
4. **Valida el rol del usuario** antes de permitir operaciones sensibles
5. **Registra intentos de autenticación fallidos** para detectar ataques

