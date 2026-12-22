# lacarta — Especificación Técnica y Funcional del Proyecto

**Sistema multi‑tenant de pedidos por QR para restaurantes**
Compatible con hosting tradicional (cPanel, PHP 8.x, MySQL/MariaDB). Backend Laravel con API REST.

> Este documento es la especificación de referencia para el equipo de desarrollo: define objetivos, arquitectura, modelo de datos, API, seguridad, pagos, tiempo real, despliegue y criterios de aceptación del MVP.

---

## 1. Objetivo del proyecto

Ofrecer, como servicio SaaS multi‑tenant, una plataforma en la que cada restaurante coloca un **QR por mesa**. El cliente escanea, ve la carta específica de esa mesa y realiza pedidos que se agregan a la **cuenta de la mesa**. Varios clientes en la misma mesa comparten la misma cuenta. El personal del restaurante gestiona las mesas y sus pedidos en **tiempo real**, cierra cuentas y cobra. Un mismo cliente registrado en el sistema "lacarta" es reconocido en **cualquier** restaurante de la plataforma sin volver a registrarse.

### Objetivos medibles
- Reducir el tiempo desde "cliente escanea" hasta "pedido recibido en cocina" a menos de 60 s.
- Soportar pedidos concurrentes de varios comensales sobre la misma cuenta sin inconsistencias en el total.
- Aislamiento estricto entre restaurantes (ningún dato de un tenant es accesible desde otro).
- Alta de un nuevo restaurante (tenant) operativo en menos de 1 día.

---

## 2. Alcance

### Dentro del MVP
- Alta de restaurantes (tenants) y de su personal.
- Gestión de carta: categorías, ítems, modificadores/opciones, disponibilidad, precios.
- Generación de mesas con **token QR opaco**.
- Vista de carta y pedido para el cliente (móvil web).
- Registro/login de cliente con redes sociales (Google, Facebook, Instagram, TikTok) y correo.
- Cuenta de mesa compartida, pedidos concurrentes, cálculo de totales con impuestos/propina/descuento.
- Panel del gestor con tablero de mesas en tiempo real (polling) y flujo de cocina (KDS básico).
- Cierre de cuenta y cobro con **Mercado Pago** (única pasarela del MVP; Webpay en fase 2).
- Historial y reportes básicos.

### Fuera del MVP (backlog)
- App móvil nativa, propinas repartidas por comensal, división de cuenta por ítem, fidelización avanzada, inventario/stock avanzado, multi‑idioma de la carta, tiempo real vía WebSockets (Pusher) — dejado *ready* pero no activado.
- **Facturación electrónica** (boleta/factura): **SII** en Chile y **AFIP** en Argentina. No entra en el MVP, pero el modelo de `pagos`/`cuentas` guarda los datos necesarios para integrarla después (montos, impuestos, referencia de pago).

### Mercados y localización
- **Lanzamiento por fases: Chile primero, Argentina después.** El sistema es multi‑país por diseño: moneda, zona horaria, impuestos y pasarela se configuran **por tenant** (`tenants.moneda`, `tenants.zona_horaria`, `tenants.config`).
- Chile: CLP, `America/Santiago`, IVA 19%, **Mercado Pago** (Webpay en fase 2).
- Argentina: ARS, `America/Argentina/Buenos_Aires`, IVA 21%, **Mercado Pago**. *(Considerar precios con actualización frecuente por inflación → los snapshots de precio de §12 ya lo cubren.)*

---

## 3. Roles y permisos

| Rol | Ámbito | Capacidades principales |
|-----|--------|--------------------------|
| **Superadmin** | Plataforma (global) | Alta/baja de tenants, gestión de planes, métricas globales, soporte. No opera datos de negocio de un tenant salvo soporte. |
| **Administrador del restaurante** | Su tenant | Gestión de carta, mesas, personal, precios, impuestos, reportes, configuración de pagos. |
| **Staff** (mesero/cocina) | Su tenant | Ver tablero de mesas, cambiar estado de pedidos/ítems, cerrar cuenta, registrar cobro. Sin acceso a configuración ni reportes financieros globales. |
| **Cliente** | Global (plataforma) | Escanear QR, ver carta, crear pedidos en la cuenta de su mesa, ver su consumo, pagar. Identidad global reutilizable entre restaurantes. |

Los permisos se gestionan en base de datos (tabla `usuarios.rol` + middleware de autorización). El acceso del cliente a una cuenta se controla por **token de sesión de mesa** (ver §8), no por rol.

---

## 4. Arquitectura

```
┌───────────────────────┐        ┌───────────────────────┐
│  Cliente (móvil web)   │        │  Gestor (panel web)    │
│  HTML5 + JS (Vue opc.) │        │  Laravel Blade + Vue    │
└──────────┬────────────┘        └───────────┬───────────┘
           │  HTTPS / REST (JSON)             │  HTTPS / REST (JWT)
           ▼                                  ▼
        ┌───────────────────────────────────────────┐
        │         API REST — Laravel 11 (PHP 8.x)     │
        │  Middleware: tenant-scope, auth, throttle   │
        │  Servicios: Cuentas, Pedidos, Pagos, Eventos│
        └───────────────────┬───────────────────────┘
                            ▼
        ┌───────────────────────────────────────────┐
        │            MySQL / MariaDB (multi‑tenant)   │
        │      Todas las tablas de negocio con        │
        │      tenant_id + índices por tenant         │
        └───────────────────────────────────────────┘

  Integraciones externas: Mercado Pago / Webpay (Redbanc) · OAuth social
  Tiempo real MVP: polling con cursor  →  (Pusher/Echo listo para activar)
```

- **Multi‑tenancy:** base de datos única compartida con columna `tenant_id` en todas las tablas de negocio (modelo *single database, shared schema*). Es el más compatible con cPanel y el más simple de respaldar. El aislamiento se garantiza por middleware + *global scopes* de Eloquent (§6).
- **Estilo API:** REST con rutas versionadas (`/api/v1/...`). Se abandona el esquema de archivos sueltos (`menu.php`, `pedido.php`) del brief original a favor de controladores Laravel.

---

## 5. Modelo de datos

Convenciones: toda tabla de negocio incluye `id` (BIGINT PK), `tenant_id` (salvo entidades globales), `created_at`, `updated_at`. Estados como `ENUM`/string con valores fijos. `moneda` ISO‑4217 por tenant.

**Representación monetaria (importante por los mercados objetivo):** los importes se guardan como **entero en la unidad mínima según el exponente ISO‑4217** de la moneda del tenant, no en flotante.
- **CLP (Chile)** tiene **0 decimales**: el entero *es* el peso (ej.: `12000` = $12.000). No hay "centavos".
- **ARS (Argentina)** tiene 2 decimales: el entero está en centavos (ej.: `1200000` = $12.000,00).
El código debe leer el exponente de la moneda para formatear/redondear; nunca asumir 2 decimales.

### 5.1 Entidades globales (plataforma)

**tenants** (restaurantes)
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| nombre | VARCHAR | |
| slug | VARCHAR UNIQUE | subdominio/identificador público |
| moneda | CHAR(3) | ISO‑4217 (p. ej. CLP, ARS, MXN) |
| zona_horaria | VARCHAR | IANA (p. ej. America/Santiago) |
| config | JSON | impuestos, propina sugerida, branding |
| estado | ENUM | activo, suspendido |
| created_at / updated_at | TIMESTAMP | |

**clientes** (identidad **global**, sin `tenant_id` — se reutiliza entre restaurantes)
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| nombre | VARCHAR | |
| email | VARCHAR UNIQUE NULL | puede faltar según proveedor |
| avatar_url | VARCHAR NULL | |
| telefono | VARCHAR NULL | |
| estado | ENUM | activo, bloqueado |
| created_at / updated_at | | |

**cliente_identidades** (login social; un cliente puede tener varias)
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| cliente_id | FK clientes | |
| proveedor | ENUM | google, facebook, instagram, tiktok, email |
| proveedor_uid | VARCHAR | id del usuario en el proveedor |
| email_verificado | BOOL | |
| — | UNIQUE (proveedor, proveedor_uid) | evita duplicados |

**cliente_tenant** (relación por restaurante: visitas / fidelización — opcional MVP)
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| cliente_id | FK clientes | |
| tenant_id | FK tenants | |
| primera_visita | TIMESTAMP | |
| num_visitas | INT | |
| — | UNIQUE (cliente_id, tenant_id) | |

**usuarios** (personal: superadmin/admin/staff)
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| tenant_id | FK tenants NULL | NULL solo para superadmin |
| rol | ENUM | superadmin, admin_restaurante, staff |
| nombre | VARCHAR | |
| email | VARCHAR UNIQUE | |
| password_hash | VARCHAR | bcrypt/argon2 |
| estado | ENUM | activo, inactivo |
| created_at / updated_at | | |

### 5.2 Carta

**categorias**: id, **tenant_id**, nombre, orden, activa, timestamps.

**menu_items**
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| tenant_id | FK | |
| categoria_id | FK categorias | |
| nombre | VARCHAR | |
| descripcion | TEXT NULL | |
| precio | INT | centavos |
| imagen_url | VARCHAR NULL | |
| disponible | BOOL | corte rápido de disponibilidad |
| stock | INT NULL | NULL = sin control de stock |
| alergenos | JSON NULL | lista de etiquetas |
| orden | INT | |
| activo | BOOL | |
| created_at / updated_at | | |

**modificador_grupos** (p. ej. "Tamaño", "Sin ingredientes"): id, tenant_id, menu_item_id, nombre, tipo (`unico`/`multiple`), min, max, obligatorio, timestamps.

**modificador_opciones**: id, tenant_id, grupo_id, nombre, precio_extra (INT centavos), disponible, timestamps.

### 5.3 Mesas y cuentas

**mesas**
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| tenant_id | FK | |
| nombre | VARCHAR | "Mesa 5", "Terraza 2" |
| token_qr | CHAR(36) UNIQUE | **UUID opaco**, es lo que codifica el QR |
| capacidad | INT NULL | |
| estado | ENUM | libre, ocupada, inactiva |
| created_at / updated_at | | |

**cuentas** (una sesión de consumo de una mesa; una mesa tiene muchas cuentas a lo largo del tiempo)
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| tenant_id | FK | |
| mesa_id | FK mesas | |
| codigo | VARCHAR | código público corto para el ticket |
| estado | ENUM | abierta, solicita_pago, cerrada, pagada, cancelada |
| subtotal | INT | centavos |
| impuestos | INT | |
| propina | INT | |
| descuento | INT | |
| total | INT | subtotal + impuestos + propina − descuento |
| moneda | CHAR(3) | copiada del tenant |
| abierta_at | TIMESTAMP | |
| cerrada_at | TIMESTAMP NULL | |
| created_at / updated_at | | |

**Regla:** como máximo **una** cuenta en estado `abierta` por `mesa_id`. Se garantiza con índice único parcial/condicional o control en el servicio de dominio dentro de transacción.

**sesiones_mesa** (participación de un cliente/dispositivo en una cuenta — base de la seguridad del QR, §8)
| campo | tipo | notas |
|------|------|------|
| id | BIGINT PK | |
| tenant_id | FK | |
| cuenta_id | FK cuentas | |
| cliente_id | FK clientes NULL | NULL si el comensal no inició sesión social |
| token | CHAR(64) UNIQUE | token opaco entregado al dispositivo |
| nombre_display | VARCHAR NULL | "Aarón", para diferenciar comensales |
| estado | ENUM | activa, expirada, cerrada |
| expira_at | TIMESTAMP | |
| created_at / updated_at | | |

### 5.4 Pedidos

**pedidos**: id, **tenant_id**, cuenta_id (FK), cliente_id (FK NULL), sesion_mesa_id (FK), estado `ENUM(recibido, en_preparacion, listo, servido, cancelado)`, subtotal, total, notas, timestamps.

**items_pedido**: id, **tenant_id**, pedido_id (FK), menu_item_id (FK), **nombre_snapshot** (nombre al momento del pedido), cantidad, **precio_unitario** (snapshot), precio_total, notas, estado_cocina `ENUM(pendiente, preparando, listo, servido)`, timestamps.

**items_pedido_modificadores**: id, item_pedido_id (FK), modificador_opcion_id (FK), nombre_snapshot, precio_extra. *(Los snapshots preservan el precio histórico aunque luego cambie la carta.)*

### 5.5 Pagos

**pagos**: id, **tenant_id**, cuenta_id (FK), cliente_id (FK NULL), metodo `ENUM(mercadopago, webpay, efectivo)`, proveedor_pago_id (VARCHAR NULL), monto (INT), moneda, estado `ENUM(pendiente, aprobado, rechazado, reembolsado)`, payload (JSON), timestamps.

**pago_eventos** (log de webhooks): id, tenant_id, pago_id (FK), proveedor, tipo_evento, payload (JSON), firma_valida (BOOL), recibido_at.

### 5.6 Tiempo real y auditoría

**eventos** (cola de eventos para polling con cursor): id, **tenant_id**, mesa_id (FK NULL), cuenta_id (FK NULL), tipo (`pedido.creado`, `pedido.estado`, `cuenta.cerrada`, `pago.aprobado`, …), payload (JSON), created_at. El panel consulta `eventos` con `id > cursor`.

**audit_log** (opcional MVP): id, tenant_id, usuario_id, accion, entidad, entidad_id, payload, created_at.

---

## 6. Multi‑tenant: aislamiento completo (crítico #3)

1. **`tenant_id` en TODAS las tablas de negocio** (mesas, categorías, menu_items, modificadores, cuentas, sesiones_mesa, pedidos, items_pedido, pagos, eventos). No se depende de joins para aislar.
2. **Resolución de tenant** por middleware mediante un `TenantResolver` con estrategias intercambiables (ver §6.1). El `tenant_id` resuelto se guarda en el contexto de la petición.
3. **Global Scope de Eloquent**: todos los modelos de negocio aplican automáticamente `where tenant_id = :actual`. Ningún query puede leer otro tenant por olvido del desarrollador.
4. **Asignación automática** de `tenant_id` al crear registros (trait/observer), nunca desde input del cliente.
5. **Validación cruzada**: al recibir un `menu_item_id`, `mesa_id`, etc., se verifica que pertenezca al tenant activo antes de usarlo (defensa contra IDOR).
6. **Índices**: claves e índices compuestos con `tenant_id` como prefijo (p. ej. `INDEX(tenant_id, estado)` en `cuentas`).
7. **`clientes` es global** por diseño (login reutilizable entre restaurantes): no lleva `tenant_id`. Su vínculo con un restaurante concreto vive en `cliente_tenant` y en los pedidos/cuentas (que sí llevan `tenant_id`). Un cliente no obtiene ningún permiso sobre datos de un tenant salvo a través de una `sesion_mesa` activa.

### 6.1 Organización de tenants y routing (decisión)

**MVP: routing por *path* sobre un único dominio y un único certificado SSL.** Motivo: en cPanel compartido los subdominios por tenant exigen wildcard DNS + SSL wildcard (engorroso y no self‑service), y el cliente no escribe URL — llega por QR. Se descarta subdominio por tenant en el MVP.

El `TenantResolver` aplica estrategias por prioridad:
1. **Cliente** → resuelve tenant+mesa desde el **`token_qr`** (o `sesion_mesa.token`). El host/URL es irrelevante.
2. **Panel gestor** → la UI vive en el path `https://lacarta.app/r/{slug}/admin`; las llamadas a la API admin resuelven el tenant desde el **JWT** (que embebe `tenant_id`), no desde el path (defensa extra: aunque manipulen el slug, el JWT manda).
3. **Superadmin** → dominio/base raíz `https://lacarta.app/admin`.

**Escalado futuro (fase 2), sin reescritura:** añadir estrategias de resolución por **subdominio** (`{slug}.lacarta.app`) o **dominio propio** del restaurante (`pedidos.mirestaurante.cl`) es solo otro resolver; la lógica de negocio no cambia. Se guarda `tenants.slug` (y opcionalmente `tenants.dominio`) para soportarlo.

---

## 7. Identidad de clientes y login social (crítico #1)

- El cliente es un **usuario global de la plataforma**. Al registrarse una vez (en cualquier restaurante), queda disponible en todos los demás.
- **Proveedores**: Google, Facebook, Instagram, TikTok y correo. Implementación con **Laravel Socialite** (o driver comunitario para TikTok/Instagram) vía OAuth2.
- **Flujo**: el cliente pulsa "Entrar con Google" → OAuth → callback recibe `proveedor_uid` + perfil → se busca en `cliente_identidades`:
  - Si existe → se recupera el `cliente`.
  - Si no existe pero el email coincide con un cliente → se vincula una nueva identidad.
  - Si no existe → se crea `clientes` + `cliente_identidades`.
- **Invitado (opcional)**: se permite pedir sin registro con una sesión anónima (`sesiones_mesa.cliente_id = NULL`); al pagar se puede solicitar identificación. Esto reduce fricción sin romper el flujo.
- **Datos mínimos** y consentimiento (GDPR/ley local): guardar solo nombre, email y avatar; permitir borrado de cuenta.

---

## 8. Seguridad del QR y sesión de mesa (crítico #2)

**Problema que resuelve:** que nadie pueda leer ni pedir sobre la cuenta de otra mesa.

1. **QR opaco:** el QR codifica una URL con el **`token_qr` (UUID v4)** de la mesa, no su `id` secuencial. No es enumerable ni adivinable, y el propio token resuelve tenant+mesa (no hace falta slug en la URL). Ej.: `https://lacarta.app/m/9f1c2e77-4b0a-4d2e-8b1a-...`.
2. **Rotación:** el `token_qr` puede regenerarse (p. ej. si se sospecha filtración) reimprimiendo el QR; los tokens viejos quedan inválidos.
3. **Apertura de mesa:** al escanear, el backend resuelve tenant+mesa desde `token_qr`, obtiene/crea la **cuenta abierta** de esa mesa y emite una **`sesion_mesa`** con un `token` opaco de 64 chars, con `expira_at` (p. ej. 3 h o hasta el cierre de la cuenta).
4. **Autorización de pedidos:** todo pedido/consulta de cuenta del cliente exige el **token de sesión de mesa** (cabecera `X-Sesion-Mesa`). El backend valida que la sesión esté `activa`, no expirada, y que su `cuenta_id`/`mesa_id` coincida con el recurso. **Es imposible pedir sobre otra mesa** porque el token solo autoriza su propia cuenta.
5. **Sin confianza en IDs del cliente:** el `mesa_id`/`cuenta_id` nunca se toman del body; se derivan de la sesión.
6. **Expiración y cierre:** al cerrar/pagar la cuenta, sus sesiones pasan a `cerrada` y dejan de autorizar.
7. **Rate limiting** por IP y por token en creación de pedidos.

**Panel del gestor:** autenticación de `usuarios` con **JWT** (o Sanctum) + refresh; toda ruta admin bajo middleware `auth` + `tenant-scope` + verificación de rol.

**Transporte y datos:** HTTPS obligatorio; cookies `HttpOnly`/`Secure`/`SameSite`; validación estricta de input; protección CSRF en formularios de sesión web; hashing de contraseñas con argon2/bcrypt.

---

## 9. API REST (Laravel, crítico #6)

Prefijo `/api/v1`. Respuestas JSON. Autenticación:
- **Cliente**: cabecera `X-Sesion-Mesa: <token>` (tras abrir mesa). Login social opcional para asociar `cliente_id`.
- **Gestor**: `Authorization: Bearer <JWT>`.

### 9.1 Público / Cliente
| Método | Ruta | Descripción |
|-------|------|-------------|
| GET | `/api/v1/m/{tokenQr}` | Resuelve mesa por token QR; abre/recupera cuenta; devuelve **carta + datos de mesa + token de sesión de mesa**. |
| GET | `/api/v1/carta` | Carta del tenant (categorías, ítems, modificadores, disponibilidad). |
| GET | `/api/v1/cuenta` | Detalle de la cuenta de la sesión (pedidos, ítems, totales). |
| POST | `/api/v1/pedidos` | Crea pedido (JSON con ítems + modificadores + notas). Requiere `Idempotency-Key`. |
| POST | `/api/v1/cuenta/solicitar-pago` | Marca la cuenta `solicita_pago`, calcula propina/total. |
| POST | `/api/v1/pagos` | Inicia pago (Mercado Pago/Webpay); devuelve URL/preferencia. |
| GET | `/api/v1/eventos?since={cursor}` | Novedades de la cuenta del cliente (estados de pedido). |
| POST | `/api/v1/auth/social/{proveedor}` | Inicia/valida login social y asocia `cliente_id` a la sesión. |

### 9.2 Gestor / Admin
| Método | Ruta | Descripción |
|-------|------|-------------|
| POST | `/api/v1/admin/login` | Login de personal → JWT. |
| GET | `/api/v1/admin/mesas` | Tablero de mesas con estado y totales. |
| GET | `/api/v1/admin/mesas/{id}/cuenta` | Detalle de la cuenta abierta de una mesa. |
| PATCH | `/api/v1/admin/pedidos/{id}` | Cambia estado del pedido. |
| PATCH | `/api/v1/admin/items-pedido/{id}` | Cambia `estado_cocina` (KDS). |
| POST | `/api/v1/admin/cuentas/{id}/cerrar` | Cierra cuenta y libera mesa. |
| POST | `/api/v1/admin/cuentas/{id}/pago` | Registra cobro (incl. efectivo). |
| GET | `/api/v1/admin/eventos?since={cursor}` | Novedades del tenant para tiempo real. |
| CRUD | `/api/v1/admin/categorias`, `/menu-items`, `/modificadores`, `/mesas`, `/usuarios` | Gestión de carta, mesas y personal. |
| GET | `/api/v1/admin/reportes` | Ventas por día/mesa/ítem, ticket medio, etc. |

### 9.3 Webhooks
| Método | Ruta | Descripción |
|-------|------|-------------|
| POST | `/api/v1/webhooks/mercadopago` | Notificación de pago; verifica firma; actualiza `pagos`. |
| POST | `/api/v1/webhooks/webpay` | Confirmación de transacción Webpay/Redbanc. |

Ejemplo de payload `POST /api/v1/pedidos`:
```json
{
  "items": [
    { "menu_item_id": 12, "cantidad": 2, "notas": "sin hielo",
      "modificadores": [45, 46] },
    { "menu_item_id": 30, "cantidad": 1 }
  ]
}
```
El servidor calcula precios con snapshots; **nunca** confía en precios enviados por el cliente.

---

## 10. Tiempo real (crítico #5 — decisión)

**Decisión: polling con cursor para el MVP; arquitectura de eventos lista para Pusher.**

- **Por qué no WebSockets ahora:** cPanel compartido no admite procesos long‑running ni puertos abiertos → Ratchet/soketi inviables sin VPS.
- **MVP (polling):** el panel llama `GET /admin/eventos?since={cursor}` cada 2–4 s; el servidor devuelve solo los `eventos` con `id > cursor`. Barato, sin infraestructura, funciona en cualquier hosting.
- **Capa desacoplada:** los servicios de dominio emiten eventos de dominio (`PedidoCreado`, `PedidoCambioEstado`, `CuentaCerrada`) que hoy se persisten en la tabla `eventos`. 
- **Upgrade sin reescritura:** cuando se requiera instantaneidad (o al migrar a VPS), esos mismos eventos se publican también por **Laravel Echo + Pusher** (o soketi self‑hosted). El frontend cambia el `poll()` por `Echo.channel(...).listen(...)`. La lógica de negocio no cambia.
- **Recomendación de cadencia:** polling adaptativo (2 s con mesa activa, 8–10 s en inactividad) para reducir carga.

---

## 11. Pagos (crítico #4)

**Decisión MVP: una sola pasarela — Mercado Pago — en ambos mercados.**

| Mercado | Moneda | Pasarela MVP | Fase 2 |
|--------|--------|--------------|--------|
| **Chile** (primero) | CLP (0 decimales) | **Mercado Pago** | Añadir **Transbank Webpay** (estándar local de tarjetas). |
| **Argentina** (después) | ARS (2 decimales) | **Mercado Pago** | — (Mercado Pago domina el mercado). |

La integración se abstrae tras una **interfaz `PasarelaPago`** con implementación `MercadoPagoGateway` en el MVP. Sumar `WebpayGateway` en fase 2 no requiere reescribir el flujo: se implementa la misma interfaz y el tenant la elige en configuración. Empezar con una sola pasarela reduce el alcance y el tiempo de integración del MVP.

- **PCI:** el sistema **no** almacena ni procesa datos de tarjeta. Se usa **checkout hospedado / redirección** (Mercado Pago Checkout Pro o Webpay redirect). lacarta solo guarda referencias (`proveedor_pago_id`, estado, monto).
- **Flujo Mercado Pago:**
  1. `POST /pagos` crea una *preference* con el monto de la cuenta → URL de pago.
  2. El cliente paga en el entorno de Mercado Pago.
  3. **Webhook** `/webhooks/mercadopago` confirma → se actualiza `pagos.estado = aprobado` y `cuentas.estado = pagada`.
  4. Se emite evento `pago.aprobado` (aparece en el panel).
- **Flujo Webpay (fase 2):** `init transaction` → redirección a formulario Webpay → `commit` server‑to‑server en el retorno → verificación → actualización de `pagos`/`cuentas`. La misma abstracción `PasarelaPago` lo soporta sin cambiar el resto del flujo.
- **Seguridad:** verificación de **firma/idempotencia** de webhooks; conciliación por `proveedor_pago_id`; nunca marcar pagada una cuenta solo por el *return* del navegador (siempre confirmar por webhook/commit servidor a servidor).
- **Efectivo:** el staff puede registrar cobro manual (`metodo = efectivo`) desde el panel.

> Nota (fase 2): en Chile el estándar de tarjetas es **Transbank Webpay** ("Redbanc" es la red interbancaria/cajeros, no una pasarela de e‑commerce). Requiere alta comercial (código de comercio) en Transbank. El valor `webpay` ya existe en `pagos.metodo` para no migrar el esquema al añadirlo.

---

## 12. Concurrencia y cálculo de totales (mejora)

- **Pedidos concurrentes** sobre una misma cuenta se resuelven con **transacciones** y bloqueo de fila: al crear un pedido se hace `SELECT ... FOR UPDATE` sobre la `cuenta`, se insertan pedido+ítems, se **recalcula** `subtotal/impuestos/propina/total` y se confirma. Así dos comensales que piden a la vez no corrompen el total.
- **Idempotencia:** `POST /pedidos` exige `Idempotency-Key`; reintentos de red no duplican pedidos.
- **Snapshots de precio:** el total se calcula con `precio_unitario`/`precio_extra` guardados en el ítem, no releyendo la carta (que puede cambiar).
- **Impuestos/propina/descuento:** parametrizados en `tenants.config`; propina sugerida configurable y editable por el comensal al pagar.

---

## 13. Flujos de UI

### Cliente (móvil web)
1. Escanea QR → carga carta de su mesa + (opcional) login social.
2. Explora por categorías, ve foto/precio/alérgenos, elige modificadores, agrega al pedido.
3. Envía pedido → ve confirmación y estado en vivo ("recibido → en preparación → servido").
4. Ve el total acumulado de la cuenta (incluye pedidos de otros comensales).
5. "Pedir la cuenta" → elige propina → paga (Mercado Pago/Webpay) o solicita cobro en mesa.

### Gestor (panel web)
1. Login (JWT) → **tablero de mesas** (color por estado, total, tiempo abierto).
2. Clic en mesa → detalle de cuenta, pedidos e ítems.
3. **Vista cocina (KDS):** ítems pendientes por preparar; cambio de `estado_cocina`.
4. Cierre de cuenta + cobro; liberación de mesa.
5. Gestión de carta, mesas (genera/reimprime QR), personal y reportes.

*Entregable asociado:* mockups de ambas vistas (wireframes en el documento de diseño).

---

## 14. Requisitos no funcionales

- **Rendimiento:** respuesta API < 300 ms p95 en operaciones de carta/pedido; polling que soporte ≥ 50 mesas activas por tenant.
- **Escalabilidad:** modelo de datos indexado por `tenant_id`; preparado para réplica de lectura si crece.
- **Disponibilidad:** objetivo 99.5% (hosting compartido); degradación elegante del tiempo real (si falla polling, reintenta).
- **Zona horaria y moneda por tenant** (`tenants.zona_horaria`, `moneda`).
- **Observabilidad:** logs estructurados, `audit_log`, alertas de fallos de webhook de pago.
- **Accesibilidad y móvil primero** en la vista cliente; carga rápida (imágenes optimizadas).
- **Backups:** respaldo diario de MySQL (§15).
- **Privacidad:** consentimiento y borrado de datos de cliente.

---

## 15. Despliegue en cPanel (paso a paso)

1. **Dominio (routing por path, §6.1):** un **único dominio** `lacarta.app` con *document root* apuntando a `.../lacarta/public` (raíz pública de Laravel). Los tenants se resuelven por path (`/r/{slug}/...`) y los clientes por `token_qr`; **no** se crean subdominios por restaurante en el MVP → un solo certificado SSL, alta de tenant instantánea. (Subdominios/dominios propios: fase 2.)
2. **PHP 8.x** seleccionado en cPanel (MultiPHP); extensiones: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `bcmath`, `fileinfo`.
3. **Subir código:** vía Git Deploy de cPanel o subida del build. Ejecutar `composer install --no-dev --optimize-autoloader` (Terminal/SSH de cPanel).
4. **`.env`:** credenciales de BD, `APP_KEY` (`php artisan key:generate`), claves de Mercado Pago/Webpay, credenciales OAuth social, `APP_URL` con HTTPS.
5. **Base de datos:** crear BD y usuario MySQL en cPanel; `php artisan migrate --seed`.
6. **SSL:** activar **AutoSSL/Let's Encrypt**; forzar HTTPS (redirección + `APP_URL` https).
7. **Cron (scheduler):** una entrada cron `* * * * * php /ruta/artisan schedule:run` para tareas programadas (expirar sesiones, conciliación de pagos, reportes).
8. **Colas:** driver `database` + worker disparado por cron (`schedule:run` invoca `queue:work --stop-when-empty`), ya que no hay procesos persistentes.
9. **Permisos:** `storage/` y `bootstrap/cache/` escribibles.
10. **Backups automáticos:** programar respaldo MySQL desde cPanel (Backup Wizard / cron `mysqldump`) con retención; verificar restauración.
11. **Optimización:** `php artisan config:cache route:cache view:cache`.
12. **Webhooks:** registrar las URLs `/api/v1/webhooks/...` en los paneles de Mercado Pago/Transbank.

> Tiempo real vía Pusher: solo requiere credenciales Pusher en `.env` y activar el broadcaster; no necesita procesos en el servidor. soketi self‑hosted requeriría VPS.

---

## 16. Casos de prueba

**Funcionales (MVP)**
1. Escanear QR válido → abre carta correcta del tenant y crea/recupera la cuenta abierta de la mesa.
2. Escanear con `token_qr` inexistente/rotado → 404, sin filtrar información.
3. Dos dispositivos en la misma mesa → sus pedidos se agregan a la **misma** cuenta; el total suma ambos.
4. Pedidos concurrentes simultáneos → total consistente (sin condiciones de carrera).
5. Reenvío de `POST /pedidos` con misma `Idempotency-Key` → no duplica.
6. Cambio de estado de pedido en panel → el cliente lo ve por polling en ≤ 4 s.
7. Cierre de cuenta → sesiones de mesa quedan inválidas; no se puede pedir más.
8. Pago Mercado Pago aprobado (webhook) → cuenta pasa a `pagada`; evento visible en panel.
9. Pago rechazado → cuenta sigue `solicita_pago`; se puede reintentar.
10. Login social nuevo → crea `clientes`; segundo restaurante reconoce al mismo cliente sin re‑registro.

**Seguridad**
11. Intentar `GET /cuenta` con token de sesión de **otra** mesa → 403.
12. Enviar `mesa_id`/`menu_item_id` de otro tenant → rechazado (validación cross‑tenant/IDOR).
13. Acceso a ruta admin sin JWT o con rol insuficiente → 401/403.
14. Manipular precio en el body del pedido → ignorado; se usa snapshot del servidor.
15. Webhook de pago con firma inválida → rechazado, no altera la cuenta.

**No funcionales**
16. 50 mesas activas por tenant con polling → API estable < 300 ms p95.
17. Restauración de backup MySQL → datos íntegros.

---

## 17. Entregables

- Este documento técnico‑funcional (arquitectura PHP/Laravel + MySQL multi‑tenant).
- **Scripts SQL** (migraciones Laravel) para todas las tablas de §5.
- API REST implementada (controladores, requests validados, recursos JSON).
- **Mockups** de UI cliente y panel gestor.
- Integraciones: OAuth social, Mercado Pago, Webpay.
- **Plan de despliegue en cPanel** (§15) reproducible.
- Suite de **casos de prueba** (§16) automatizados donde aplique (PHPUnit/Pest).

---

## 18. Criterios de aceptación del MVP

- [ ] El QR (token opaco) abre la carta correcta y crea/recupera la cuenta de la mesa; es imposible operar sobre otra mesa.
- [ ] Los clientes crean pedidos asociados a la cuenta de su mesa, incluso varios comensales a la vez, con total consistente.
- [ ] El cliente se registra/inicia sesión con redes sociales y es reconocido en cualquier restaurante de la plataforma.
- [ ] El gestor ve pedidos y cambios de estado en tiempo real (polling) y opera la cocina (KDS básico).
- [ ] Se cierra la cuenta y se cobra con Mercado Pago/Webpay (o efectivo), confirmado por webhook.
- [ ] Aislamiento multi‑tenant verificado: ningún dato cruza entre restaurantes.
- [ ] Despliegue funcional en cPanel con HTTPS y backups automáticos.
