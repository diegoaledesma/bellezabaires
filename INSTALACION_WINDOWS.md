# Guía de Instalación JWT en Windows 10

## Paso 1: Habilitar Extensión ZIP de PHP

Para que Composer pueda descargar paquetes, necesitas habilitar la extensión ZIP de PHP:

1. Abre el archivo `C:\xampp\php\php.ini` en un editor de texto
2. Busca la línea que dice `;extension=zip` (tiene un punto y coma al inicio)
3. Quita el punto y coma para que quede: `extension=zip`
4. Guarda el archivo
5. Reinicia Apache si está corriendo

**Alternativa rápida con PowerShell:**

```powershell
# Hacer backup del php.ini
Copy-Item C:\xampp\php\php.ini C:\xampp\php\php.ini.backup

# Habilitar extensión zip
(Get-Content C:\xampp\php\php.ini) -replace ';extension=zip', 'extension=zip' | Set-Content C:\xampp\php\php.ini
```

## Paso 2: Verificar que ZIP está habilitado

Ejecuta en PowerShell o CMD:

```cmd
C:\xampp\php\php.exe -m | findstr zip
```

Deberías ver `zip` en la lista. Si no aparece, revisa el paso anterior.

## Paso 3: Instalar Dependencias de Composer

Una vez habilitada la extensión ZIP, ejecuta:

```cmd
C:\xampp\php\php.exe composer.phar update --no-dev
```

O si prefieres instalar solo lo necesario:

```cmd
C:\xampp\php\php.exe composer.phar require firebase/php-jwt --no-dev
```

## Paso 4: Verificar Instalación

Verifica que la librería se instaló correctamente:

```cmd
C:\xampp\php\php.exe composer.phar show firebase/php-jwt
```

## Paso 5: Generar Clave Secreta (Ya completado)

La clave secreta ya fue generada y configurada en `config/config.php`:

```
JWT_SECRET_KEY: 5830bb0ea5bfcdefeee0b3bc5fbcb517e1aca73dfaebdbb6104187951bab7da3
```

## Solución de Problemas

### Error: "zip extension is missing"

**Solución:** Sigue el Paso 1 para habilitar la extensión ZIP.

### Error: "git was not found"

**Solución:** Composer intentará descargar desde fuente si ZIP no funciona. 
Puedes instalar Git para Windows desde: https://git-scm.com/download/win

O simplemente habilita ZIP (más fácil).

### Error: "composer.phar not found"

**Solución:** Asegúrate de estar en el directorio del proyecto:
```cmd
cd C:\xampp\htdocs\Cursor\BellezaBaires
```

### Verificar PHP CLI

Para verificar que PHP funciona correctamente:
```cmd
C:\xampp\php\php.exe -v
```

Deberías ver la versión de PHP (debe ser >= 8.1).

## Comandos Rápidos (PowerShell)

```powershell
# 1. Habilitar ZIP
(Get-Content C:\xampp\php\php.ini) -replace ';extension=zip', 'extension=zip' | Set-Content C:\xampp\php\php.ini

# 2. Verificar ZIP
C:\xampp\php\php.exe -m | Select-String zip

# 3. Instalar dependencias
cd C:\xampp\htdocs\Cursor\BellezaBaires
C:\xampp\php\php.exe composer.phar update --no-dev

# 4. Verificar instalación
C:\xampp\php\php.exe composer.phar show firebase/php-jwt
```

## Estado Actual

✅ Clave secreta JWT generada y configurada  
⏳ Pendiente: Habilitar extensión ZIP de PHP  
⏳ Pendiente: Instalar dependencias de Composer  

## Próximos Pasos Después de Instalar

1. Probar el endpoint de login:
   ```cmd
   curl -X POST http://localhost/api/auth.php -H "Content-Type: application/json" -d "{\"email\":\"test@test.com\",\"password\":\"test\"}"
   ```

2. Verificar que el autoloader funciona correctamente

3. Integrar JWT en tus endpoints existentes

