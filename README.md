# lacarta

SaaS **multi‑tenant de pedidos por QR** para restaurantes. Cada mesa tiene un QR opaco que abre
la carta; los comensales piden y todo se agrega a la **cuenta de la mesa**; el personal gestiona
pedidos en tiempo real, cierra cuentas y cobra. Pensado para hosting **cPanel + PHP + MySQL**.

Especificación funcional/técnica completa: **[Objetivo.md](Objetivo.md)**.

## Stack

- **Laravel 13** (PHP 8.2+), API REST `/api/v1`.
- **MySQL/MariaDB** multi‑tenant (single DB + `tenant_id` en todas las tablas + global scope).
- **JWT** (firebase/php-jwt) para el panel; **token de sesión de mesa** para el cliente.
- **Login social** de clientes con Laravel Socialite (Google/Facebook/Instagram/TikTok).
- **Pagos en línea** (checkout hospedado): Mercado Pago (Chile, Argentina, Perú, Colombia) y Webpay (Chile). Cada local
  carga sus propias credenciales en el panel, en *Negocio*; se guardan cifradas con `APP_KEY` (si cambia, hay que volver a cargarlas).
- **Países** en `config/paises.php`: Chile, Argentina, Perú, Colombia, Bolivia y Venezuela (los dos últimos, solo efectivo).
- **Empresas con varios locales**: el dueño cambia de local con un solo acceso y ve las ventas de todos.
- **Tiempo real** por AJAX polling con cursor (tabla `eventos`); listo para Pusher/Echo.

## Puesta en marcha (local)

### Prerrequisitos
- **PHP 8.3+**
- **Composer**
- **Node.js 18+** y **npm**
- **MySQL / MariaDB** (o **SQLite** para desarrollo rápido)

### Paso 1: Instalar dependencias
Instala tanto las dependencias de backend (PHP/Laravel) como de frontend (Vite + Tailwind CSS):
```bash
composer install
npm install
```

### Paso 2: Configurar entorno y base de datos
1. Copia el archivo de ejemplo de variables de entorno:
   ```bash
   cp .env.example .env
   ```
2. Genera la clave única de la aplicación:
   ```bash
   php artisan key:generate
   ```
3. Configura la base de datos en el archivo `.env`:
   - **Opción Rápida (SQLite):**
     Crea un archivo de base de datos SQLite vacío y edita el `.env`:
     ```bash
     # En Windows (PowerShell):
     New-Item database/database.sqlite -ItemType File
     
     # En Linux / macOS / Git Bash:
     touch database/database.sqlite
     ```
     Luego abre `.env` y configura lo siguiente:
     ```env
     DB_CONNECTION=sqlite
     # Comenta o elimina DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD
     ```
   - **Opción Estándar (MySQL/MariaDB):**
     Crea una base de datos vacía llamada `lacarta` (o el nombre que prefieras) y ajusta los valores de `DB_*` en tu `.env` con las credenciales correspondientes.

### Paso 3: Ejecutar migraciones y semilla (Seed)
Esto creará todas las tablas de la base de datos y la poblará con datos de prueba/demo (un restaurante ficticio "La Parrilla", su carta, mesas, usuarios, etc.):
```bash
php artisan migrate --seed
```

> **Importante:** Al terminar la migración y la semilla, la terminal imprimirá las URLs de acceso `/m/{token_qr}` para cada una de las mesas generadas.

### Paso 4: Ejecutar la aplicación
Tienes dos formas de iniciar todos los servicios necesarios (el servidor local de Laravel, el compilador/servidor de Vite y el procesador de colas en segundo plano para eventos de tiempo real):

#### Opción A (Recomendada): Todo en un solo comando
El proyecto tiene preconfigurado un script concurrente que levanta el servidor, el procesador de colas (queue worker), Vite y los logs en tiempo real:
```bash
composer dev
```

#### Opción B: Ejecución manual (en terminales separadas)
Si prefieres ver la salida de cada servicio por separado, abre tres terminales y ejecuta una tarea en cada una:
1. **Servidor PHP de Laravel:**
   ```bash
   php artisan serve
   ```
2. **Servidor de desarrollo Vite:**
   ```bash
   npm run dev
   ```
3. **Procesador de cola (necesario para eventos en tiempo real):**
   ```bash
   php artisan queue:listen
   ```

---

La demo (seeder) crea el restaurante **La Parrilla** (CLP) con carta, mesas y usuarios:

| Acceso | URL | Credenciales |
|--------|-----|--------------|
| Panel gestor | `/panel` | `admin@laparrilla.cl` / `secret123` (admin) · `juan@laparrilla.cl` / `secret123` (staff) |
| Cliente (QR) | `/m/{token_qr}` | los tokens se imprimen al final del `db:seed` |

> `php artisan migrate --seed` imprime las URLs `/m/{token}` de cada mesa. En el panel, pestaña **Mesas/QR**, también aparece la URL de cada mesa.

Con `MP_SANDBOX=true` el pago abre una página `/pago-simulado/{id}` con un botón que dispara el webhook y marca la cuenta como pagada — permite probar el flujo sin cuenta de Mercado Pago.

## Estructura

```
app/
  Models/            Modelos Eloquent (+ Concerns/BelongsToTenant, Scopes/TenantScope)
  Http/Middleware/   AuthSesionMesa, AuthAdminJwt, EnsureRol
  Http/Controllers/  Cliente/*, Admin/*, Webhook/*, Auth/AuthSocialController (OAuth)
  Services/          CuentaService, PedidoService, PagoService, EventoService, CartaService,
                     ClienteSocialService, Pagos/PasarelaPago (interfaz) + MercadoPagoGateway
  Support/           TenantContext, Presenter
database/migrations/ Esquema multi-tenant (§5 de Objetivo.md)
database/seeders/    DatabaseSeeder (demo)
resources/views/     cliente/app (móvil), admin/panel (gestor), pago-simulado
routes/              api.php (REST v1), web.php, console.php (scheduler)
```

## Flujos verificados (end‑to‑end)

- Abrir mesa por QR → carta + cuenta + token de sesión.
- Crear pedido (con modificadores y snapshot de precio) · **idempotencia** por `Idempotency-Key`.
- IVA incluido calculado por tenant · propina · total.
- Solicitar pago → iniciar Mercado Pago → confirmación por **webhook** → cuenta pagada.
- Panel: tablero en tiempo real, detalle de cuenta, cambio de estado, **KDS**, cerrar/cobrar.
- Reportes de ventas · control de **rol** (403) · **aislamiento multi‑tenant**.
- **Login social** (Google/Facebook/Instagram/TikTok): OAuth por `/auth/{proveedor}/redirect`;
  cliente global (find‑or‑create + vínculo por email) asociado a la sesión de mesa. El token de
  sesión viaja en la sesión PHP durante el round‑trip (no en la URL). Falta solo cargar las
  credenciales OAuth reales de cada proveedor en `.env`.

## Despliegue en cPanel

Ver **[Objetivo.md §15](Objetivo.md)** (document root a `public/`, `composer install`, `.env`,
`php artisan migrate`, AutoSSL, cron `schedule:run`, backups MySQL).



PENDIENTES:
