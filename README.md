# Belleza Baires - Marketplace de Profesionales de Belleza

Proyecto PHP organizado según estándares PSR-4 con estructura moderna y escalable.

## Estructura del Proyecto

```
BellezaBaires/
├── public_html/              # Document root (carpeta pública del hosting)
│   ├── index.php            # Página principal
│   ├── login.php            # Login
│   ├── register.php         # Registro
│   ├── bootstrap.php        # Bootstrap de la aplicación
│   ├── assets/              # Recursos estáticos
│   │   ├── css/             # Estilos
│   │   ├── js/              # Scripts JavaScript
│   │   ├── img/             # Imágenes estáticas
│   │   └── uploads/         # Archivos subidos por usuarios
│   │       ├── profiles/   # Fotos de perfil
│   │       └── dni/         # Documentos DNI
│   ├── cliente/             # Módulo de cliente
│   ├── profesional/         # Módulo de profesional
│   └── admin/               # Módulo de administrador
│
├── src/                      # Código fuente (PSR-4)
│   └── App/
│       ├── Controllers/     # Controladores
│       ├── Models/           # Modelos
│       ├── Services/         # Servicios (MailerService)
│       └── Utils/            # Utilidades (Database, Helper, Security)
│
├── config/                   # Configuración
│   └── config.php           # Configuración principal
│
├── system/                   # Sistema legacy (compatibilidad)
│   ├── database.php         # Conexión a base de datos legacy
│   ├── functions.php         # Funciones helper legacy
│   └── PHPMailer/           # PHPMailer legacy
│
├── vendor/                   # Dependencias de Composer
│
├── .htaccess                # Configuración Apache
├── composer.json            # Configuración Composer
└── README.md                # Este archivo
```

## Estándar PSR-4

El proyecto cumple con el estándar PSR-4 para autoloading de clases:

- **Namespace base**: `App\`
- **Directorio base**: `src/App/`
- **Autoloader**: Composer (`vendor/autoload.php`)

### Ejemplo de uso:

```php
use App\Utils\Database;
use App\Utils\Helper;
use App\Utils\Security;
use App\Services\MailerService;

$db = Database::getInstance();
Helper::redirect('login.php');
```

## Configuración

### Desarrollo Local

1. Configurar el servidor web para que el document root apunte a `public_html/`
2. Copiar `config/config.production.php.example` a `config/config.php`
3. Configurar las constantes en `config/config.php`:
   ```php
   define('ENVIRONMENT', 'development');
   define('SITE_URL', 'http://bellezabaires.local');
   define('PUBLIC_PATH', ''); // Vacío si document root es public_html/
   ```

### Producción

1. Asegurar que el hosting apunte a `public_html/` como document root
2. Configurar `ENVIRONMENT` como `'production'`
3. Configurar `SITE_URL` con el dominio real
4. Configurar `PUBLIC_PATH` según la estructura del hosting

## Instalación

1. Clonar el repositorio
2. Instalar dependencias:
   ```bash
   composer install
   ```
3. Configurar la base de datos en `config/config.php`
4. Ejecutar el esquema de base de datos (`database_schema.sql`)

## Estructura de Rutas

- `/` → `public_html/index.php`
- `/login.php` → `public_html/login.php`
- `/register.php` → `public_html/register.php`
- `/cliente/*` → `public_html/cliente/*`
- `/profesional/*` → `public_html/profesional/*`
- `/admin/*` → `public_html/admin/*`

## Seguridad

- Los directorios `config/`, `src/`, `vendor/`, y `system/` están protegidos por `.htaccess`
- Las rutas sensibles están protegidas contra acceso directo
- Se implementan tokens CSRF para formularios
- Headers de seguridad configurados

## Tecnologías Utilizadas

- PHP 7.4+
- Composer (PSR-4 Autoloading)
- PHPMailer (envío de emails)
- Tailwind CSS (estilos)
- MySQL/MariaDB (base de datos)

## Licencia

Propietaria - Belleza Baires
