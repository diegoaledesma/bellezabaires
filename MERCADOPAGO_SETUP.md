# Configuración de MercadoPago - Sistema de Pagos

Esta guía explica cómo configurar el sistema de pagos con MercadoPago para que todas las transacciones queden registradas en la base de datos.

## Requisitos Previos

1. Cuenta de MercadoPago activa
2. Credenciales de acceso (Access Token y Public Key)
3. Base de datos configurada y funcionando

## Paso 1: Crear la Tabla de Pagos

Ejecuta el script de configuración:

```bash
php scripts/setup-mercadopago-payments.php
```

O ejecuta manualmente el SQL:

```bash
mysql -u usuario -p nombre_base_datos < scripts/add-payments-table.sql
```

O desde MySQL:

```sql
SOURCE scripts/add-payments-table.sql;
```

## Paso 2: Configurar Credenciales de MercadoPago

### Opción A: Variables de Entorno (Recomendado para Producción)

#### En Linux/Mac:
```bash
export MP_ACCESS_TOKEN="tu-access-token-aqui"
export MP_PUBLIC_KEY="tu-public-key-aqui"
```

#### En Windows (PowerShell):
```powershell
$env:MP_ACCESS_TOKEN="tu-access-token-aqui"
$env:MP_PUBLIC_KEY="tu-public-key-aqui"
```

#### En Windows (CMD):
```cmd
set MP_ACCESS_TOKEN=tu-access-token-aqui
set MP_PUBLIC_KEY=tu-public-key-aqui
```

#### En Apache (.htaccess):
Agrega al archivo `.htaccess` en la raíz del proyecto:
```apache
SetEnv MP_ACCESS_TOKEN "tu-access-token-aqui"
SetEnv MP_PUBLIC_KEY "tu-public-key-aqui"
```

### Opción B: Configuración Directa (Solo Desarrollo)

Edita `config/config.php` y agrega:

```php
define('MP_ACCESS_TOKEN', 'tu-access-token-aqui');
define('MP_PUBLIC_KEY', 'tu-public-key-aqui');
```

**⚠️ IMPORTANTE**: No uses esta opción en producción. Las credenciales deben estar en variables de entorno.

## Paso 3: Obtener Credenciales de MercadoPago

### Para Desarrollo (Pruebas):
1. Ve a https://www.mercadopago.com.ar/developers/panel
2. Crea una aplicación de prueba
3. Copia el **Access Token** y **Public Key** de prueba

### Para Producción:
1. Ve a https://www.mercadopago.com.ar/developers/panel
2. Crea una aplicación de producción
3. Copia el **Access Token** y **Public Key** de producción

## Paso 4: Configurar el Webhook

El webhook permite que MercadoPago notifique automáticamente cuando cambia el estado de un pago.

### URL del Webhook

La URL se construye automáticamente según tu configuración:
- **Desarrollo**: `http://bellezabaires.local/api/payment-webhook.php`
- **Producción**: `https://bellezabaires.com.ar/api/payment-webhook.php`

### Configuración en MercadoPago:

1. Inicia sesión en https://www.mercadopago.com.ar/developers/panel
2. Ve a **"Tus integraciones"** > **"Webhooks"**
3. Haz clic en **"Crear webhook"**
4. Ingresa la URL del webhook (ver arriba)
5. Selecciona los eventos:
   - ✅ **payment** (obligatorio)
6. Guarda la configuración

### Verificar Webhook:

MercadoPago enviará una notificación de prueba. Verifica en los logs del servidor que se recibió correctamente.

## Paso 5: Verificar Configuración

Ejecuta el script de verificación:

```bash
php scripts/setup-mercadopago-payments.php
```

Este script verificará:
- ✅ Conexión a base de datos
- ✅ Existencia de la tabla `bbp_payments`
- ✅ Configuración de credenciales
- ✅ Validez del Access Token
- ✅ Existencia de archivos necesarios

## Estructura de la Tabla `bbp_payments`

La tabla almacena toda la información de las transacciones:

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | INT | ID único de la transacción |
| `client_user_id` | INT | ID del cliente que realizó el pago |
| `professional_user_id` | INT | ID del profesional que recibió el pago |
| `service_id` | INT | ID del servicio pagado |
| `booking_id` | INT | ID del turno asociado (si existe) |
| `mp_preference_id` | VARCHAR | ID de la preferencia de MercadoPago |
| `mp_payment_id` | VARCHAR | ID único del pago en MercadoPago |
| `mp_external_reference` | VARCHAR | Referencia externa (service_X_client_Y) |
| `amount` | DECIMAL | Monto del pago |
| `currency` | VARCHAR | Moneda (ARS) |
| `status` | ENUM | Estado: pending, approved, rejected, cancelled, refunded, charged_back |
| `payment_method` | VARCHAR | Método de pago usado |
| `payment_type` | VARCHAR | Tipo de pago |
| `mp_status` | VARCHAR | Estado según MercadoPago |
| `mp_status_detail` | VARCHAR | Detalle del estado |
| `mp_response_data` | TEXT | Datos completos de respuesta (JSON) |
| `created_at` | DATETIME | Fecha de creación |
| `updated_at` | DATETIME | Fecha de última actualización |

## Flujo de una Transacción

1. **Cliente inicia pago** → `create-payment.php` crea preferencia y guarda registro con estado `pending`
2. **Cliente completa pago** → MercadoPago procesa el pago
3. **MercadoPago notifica** → `payment-webhook.php` recibe notificación
4. **Webhook actualiza** → Consulta API de MercadoPago y actualiza el registro
5. **Pago exitoso** → Estado cambia a `approved` y booking se marca como `confirmed`

## Consultar Transacciones

### Ver todas las transacciones:
```sql
SELECT * FROM bbp_payments ORDER BY created_at DESC;
```

### Ver transacciones aprobadas:
```sql
SELECT * FROM bbp_payments WHERE status = 'approved' ORDER BY created_at DESC;
```

### Ver transacciones de un cliente:
```sql
SELECT * FROM bbp_payments WHERE client_user_id = ? ORDER BY created_at DESC;
```

### Ver transacciones de un profesional:
```sql
SELECT * FROM bbp_payments WHERE professional_user_id = ? ORDER BY created_at DESC;
```

## Solución de Problemas

### El webhook no recibe notificaciones:
1. Verifica que la URL sea accesible públicamente
2. Verifica que el archivo `payment-webhook.php` exista
3. Revisa los logs del servidor para errores
4. Verifica que MercadoPago tenga la URL correcta configurada

### Las transacciones no se guardan:
1. Verifica que la tabla `bbp_payments` exista
2. Verifica los permisos de la base de datos
3. Revisa los logs de PHP para errores
4. Verifica que `MP_ACCESS_TOKEN` esté configurado

### Error "Configuración de MercadoPago no disponible":
1. Verifica que `MP_ACCESS_TOKEN` esté configurado
2. Verifica que el token sea válido ejecutando el script de verificación
3. Verifica que las variables de entorno estén disponibles para PHP

## Seguridad

- ⚠️ **NUNCA** compartas tus credenciales de MercadoPago
- ⚠️ **NUNCA** subas credenciales al repositorio Git
- ✅ Usa variables de entorno en producción
- ✅ Usa credenciales de prueba para desarrollo
- ✅ Mantén las credenciales de producción seguras

## Soporte

Para más información sobre la API de MercadoPago:
- Documentación: https://www.mercadopago.com.ar/developers/es/docs
- Panel de desarrolladores: https://www.mercadopago.com.ar/developers/panel

