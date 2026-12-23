# Guía de Uso y Perfiles de Usuario — lacarta

¡Bienvenido a **lacarta**! Este manual contiene la guía rápida de uso y la descripción detallada de los perfiles de usuario del sistema. 

**lacarta** es una plataforma SaaS *multi-tenant* de pedidos por QR para restaurantes que permite a los comensales ordenar desde su mesa de forma ágil, segura y colaborativa, mientras que el personal del local gestiona la operación en tiempo real.

---

## 📌 Tabla de Contenidos
1. [Resumen del Ecosistema](#-resumen-del-ecosistema)
2. [Perfiles de Usuario y Capacidades](#-perfiles-de-usuario-y-capacidades)
   - [Superadmin (Global)](#1-superadmin-global)
   - [Dueño](#2-dueño)
   - [Administrador del Restaurante](#3-administrador-del-restaurante)
   - [Staff / Personal del Local (Garzones y Cocina)](#4-staff--personal-del-local-garzones-y-cocina)
   - [Cliente / Comensal](#5-cliente--comensal-global)
3. [Guía Rápida de Uso Paso a Paso](#-guía-rápida-de-uso-paso-a-paso)
   - [Para el Administrador (Configuración inicial)](#paso-a-paso-para-el-administrador)
   - [Para el Garzón / Mozo (Atención en salón)](#paso-a-paso-para-el-garzón--mozo)
   - [Para el Personal de Cocina (KDS en tiempo real)](#paso-a-paso-para-cocina-kds)
   - [Para el Cliente (Flujo en mesa)](#paso-a-paso-para-el-cliente)
4. [Flujos Técnicos y Seguridad Clave](#-flujos-técnicos-y-seguridad-clave)
5. [Localización y Monedas (Chile / Argentina)](#-localización-y-monedas-chile--argentina)

---

## 🌐 Resumen del Ecosistema

El ecosistema de **lacarta** funciona mediante el flujo interactivo que conecta al comensal con el personal de servicio y cocina:

```mermaid
graph TD
    A[Cliente: Escanea QR] --> B(Abre Carta y Cuenta de Mesa)
    B --> C[Cliente: Agrega pedidos concurrentes]
    C --> D{Servidor: Valida y registra pedido}
    D -->|Evento en tiempo real| E[Cocina: Visualiza en KDS]
    D -->|Notifica en tiempo real| F[Garzón: Monitorea Mesa]
    E -->|Prepara y marca 'Listo'| F
    F -->|Sirve pedido a la mesa| A
    A --> G[Cliente: Pide la Cuenta y Paga]
    G -->|Mercado Pago / Webpay / Efectivo| H[Garzón/Admin: Cierra Cuenta y Libera Mesa]
```

---

## 👥 Perfiles de Usuario y Capacidades

### 1. Superadmin (Global)
* **Ámbito:** Toda la plataforma.
* **Responsabilidades:** 
  * Dar de alta o baja restaurantes (*tenants*).
  * Monitorear el estado de salud del sistema, bases de datos y colas de eventos.
  * Gestionar planes de suscripción y facturación del SaaS.
  * Proporcionar soporte técnico de segundo nivel (sin interferir directamente en los datos de negocio del restaurante a menos que sea necesario).

### 2. Dueño
* **Ámbito:** Todos los locales de su empresa, con un solo acceso. Es quien registra el restaurante.
* **Responsabilidades** (además de las del administrador, en la pestaña **Negocio**):
  * **Locales:** Crear sucursales, copiando la carta si quiere, y cambiar de una a otra desde el selector junto al menú.
  * **Perfil del local:** Cambiar el nombre, el logo, la foto de portada, la frase de presentación, el horario, el contacto y el wifi que ven los clientes en la carta. Cada local tiene los suyos.
  * **Pagos en línea:** Elegir Mercado Pago o Webpay y cargar las credenciales de cada local.
  * **Impuesto:** Ajustar la tasa incluida en los precios.
  * **Reportes:** Ver las ventas del día de todos sus locales.

### 3. Administrador del Restaurante
* **Ámbito:** Exclusivo de su restaurante (*tenant*).
* **Responsabilidades:**
  * **Configuración del local:** Datos del comercio, horarios y zona horaria.
  * **Gestión de la Carta Digital:** Crear categorías, platos, bebidas, modificadores (opciones de personalización como ingredientes extra, términos de cocción, etc.), precios y disponibilidad.
  * **Gestión de Mesas y QRs:** Crear y editar mesas. Descargar o regenerar los códigos QR de acceso (que utilizan UUID v4 seguros).
  * **Asignación de Sectores y Personal:** Configurar salones (Sectores) y asignar garzones a mesas o sectores completos.
  * **Gestión de Usuarios:** Crear las cuentas de acceso para el personal (garzones, cajeros, cocineros).
  * **Reportes:** Visualizar analíticas de ventas por día, mesa, platos más vendidos y ticket promedio.

### 4. Staff / Personal del Local (Garzones y Cocina)
Este perfil opera la dinámica diaria del local. Sus accesos están divididos según el rol asignado en sus estaciones de trabajo:

* **Garzones / Mozos:**
  * **Tablero de Mesas:** Ver el estado actual de las mesas asignadas (libre, ocupada, solicita pago, cobrada).
  * **Bandeja de Llamadas (Timbre):** Recibir alertas sonoras y visuales cuando un cliente "toca el timbre" digital (asistencia en mesa, traer cubiertos, solicitar pago en efectivo).
  * **Gestión de Comandas:** Modificar el estado de pedidos del salón.
  * **Cobros Manuales:** Registrar pagos hechos directamente en la mesa (efectivo, tarjeta física en terminal de pago del local).
  * **Cierre de Cuentas:** Finalizar las cuentas cerradas y liberar la mesa para nuevos clientes.
* **Personal de Cocina (KDS - Kitchen Display System):**
  * Pantalla táctil en cocina que muestra en tiempo real los ítems solicitados por las mesas, ordenados por prioridad y tiempo de espera.
  * Capacidad de marcar platos individuales como: *Pendiente* ➡️ *Preparando* ➡️ *Listo* ➡️ *Servido*.

### 5. Cliente / Comensal (Global)
* **Ámbito:** Vista pública móvil de la mesa asociada.
* **Capacidades:**
  * **Acceso Simple:** No requiere descargar ninguna aplicación móvil (funciona sobre navegador web móvil).
  * **Identidad Reutilizable:** Puede navegar como invitado o iniciar sesión con sus redes sociales (**Google, Facebook, Instagram, TikTok** o email). Su cuenta es global; si inicia sesión una vez, el sistema lo reconocerá automáticamente cuando visite cualquier otro restaurante afiliado a **lacarta**.
  * **Cuenta de Mesa Compartida:** Si hay varios comensales en la misma mesa, todos agregan platos a la misma cuenta común y pueden ver qué ha ordenado el resto del grupo en tiempo real.
  * **Pedidos Personalizables:** Configurar opciones de platos (ej: "Sin cebolla", "Tamaño Grande").
  * **Timbre Virtual:** Enviar llamadas al garzón asignado sin tener que buscarlo visualmente.
  * **Cierre Autónomo:** Ver el subtotal, impuestos y agregar la propina sugerida (10% u otra cantidad) para luego pagar de forma digital (Mercado Pago / Webpay) sin esperar al garzón.

---

## 🚀 Guía Rápida de Uso Paso a Paso

### Paso a Paso para el Administrador

> [!NOTE]
> Para ingresar al panel administrativo, debes dirigirte a la ruta pública de tu restaurante: `/panel` (ej. `https://lacarta.app/panel` o la ruta local configurada) e iniciar sesión con tu cuenta administradora.

#### A. Configurar la Carta del Restaurante
1. Dirígete al menú **Carta > Categorías** en la barra lateral.
2. Crea categorías principales (ej: *Entradas, Carnes, Bebidas, Postres*) asignándoles un orden de visualización.
3. Ve a **Carta > Ítems de Menú** y haz clic en **Nuevo Ítem**.
4. Completa la información básica: Nombre, descripción, precio base, alérgenos y sube una fotografía del plato.
5. *(Opcional)* Si el plato tiene variantes, ve a la sección de **Grupos de Modificadores** y crea reglas de selección (ej: *"Elige el término de la carne"*, obligatorio, máximo 1 opción; o *"Agrega extras"*, opcional, múltiple selección).

#### B. Generar y Configurar Mesas (Salón)
1. Ve a **Configuración > Mesas / Sectores**.
2. Define los sectores físicos del local (ej: *Terraza, Salón Principal, Barra*).
3. Haz clic en **Crear Mesa**. Asigna un nombre (ej: "Mesa 1"), capacidad y asóciala a un sector.
4. Al guardarla, el sistema generará automáticamente un código QR único (basado en un UUID v4 seguro). 
5. Haz clic en **Descargar QR** para imprimirlo y colocarlo en el soporte de mesa correspondiente.
6. *(Medida de Seguridad)* Si en algún momento sospechas que un cliente se llevó una foto del QR y está ordenando desde fuera del local, puedes ir a la mesa en el panel y presionar **Regenerar QR** y confirmar. El código anterior quedará inmediatamente inservible y se generará uno nuevo que deberás volver a imprimir.

#### C. Gestionar Personal y Asignar Garzones
1. Dirígete a **Configuración > Usuarios** y crea las cuentas para tus empleados seleccionando el rol `staff`.
2. Ve a la pestaña **Asignación de Sectores**. 
3. Selecciona un sector o mesa específica y asígnale un garzón. De esta forma, ese empleado solo recibirá alertas (timbres) y solicitudes de pago de las mesas que tiene a su cargo, organizando el flujo de trabajo.

---

### Paso a Paso para el Garzón / Mozo

> [!TIP]
> Mantén el panel abierto en una tableta o teléfono móvil mientras estás en el salón. El sistema actualiza los estados automáticamente mediante *polling* de alta velocidad.

#### A. Monitorear el Salón (Tablero de Mesas)
* **Libre (tarjeta plana, en gris):** La mesa está disponible. No hay sesión activa.
* **Ocupada (tarjeta blanca con el total):** Los clientes han escaneado el QR y están interactuando con la carta o tienen pedidos activos. Puedes pulsar la mesa para ver qué ha ordenado cada integrante en tiempo real.
* **Pide la cuenta (etiqueta ámbar bajo el total):** El cliente ha presionado "Pedir la Cuenta" desde su móvil. Debes acercarte a la mesa con el lector de tarjetas físicas o cobrar en efectivo si es lo que solicitó.
* **Llama al mozo (tarjeta teñida de vino con una campana):** La mesa tocó el timbre o envió un mensaje. Pulsa la tarjeta para leerlo y marcarlo como atendido.
* **Inactiva (tarjeta plana):** Mesa fuera de servicio.

#### B. Atender Llamadas de Clientes (Bandeja de Timbres)
1. Cuando un cliente presione el timbre en su teléfono, se emitirá una alerta visual y sonora en tu bandeja de **Llamadas**.
2. Verás la mesa que solicita asistencia y el tipo de solicitud (ej: *"Mesa 4: Solicita cubiertos"* o *"Mesa 2: Llama al garzón"*).
3. Pulsa **Atender** en el panel para registrar que vas en camino. La llamada desaparecerá de la lista del resto del staff para evitar duplicidad de atención.

#### C. Registrar Pagos y Liberar Mesas
1. Si un cliente prefiere pagar en efectivo o con tarjeta en el punto de venta (POS) del restaurante:
   * Dirígete al detalle de la cuenta de esa mesa en el Tablero.
   * Selecciona **Cobrar Efectivo/POS**.
   * Confirma el monto y el sistema marcará automáticamente la cuenta como `pagada`.
2. Una vez confirmado el pago (ya sea manual por tu parte, o automático porque el cliente pagó con Mercado Pago y el sistema recibió el webhook aprobatorio):
   * Presiona el botón **Cerrar cuenta** y confirma. Si falta algo por pagar, el aviso te muestra el monto.
   * La mesa volverá a aparecer como **Libre**, lista para recibir nuevos comensales, invalidando todos los tokens de sesión de los clientes anteriores por seguridad.

---

### Paso a Paso para Cocina (KDS)

#### A. Recepción de Pedidos
1. En la pantalla de Cocina (KDS), verás aparecer las tarjetas de comanda a medida que los clientes confirmen sus pedidos desde la mesa.
2. Cada tarjeta muestra:
   * Número / Nombre de la Mesa.
   * Tiempo transcurrido desde que se creó el pedido (con alertas de color si pasa del tiempo estándar).
   * Lista detallada de platos y cantidades con sus modificadores destacados (ej: **Hamburguesa Italiana** ➡️ *Sin cebolla*, *Con queso extra*).

#### B. Control de Estados de Preparación
* **Paso 1:** Al comenzar a preparar el plato, pulsa **Preparar** para cambiar su estado a **En preparación** (el salón verá que ya está en proceso).
* **Paso 2:** Al finalizar la preparación, toca nuevamente el ítem para marcarlo como **Listo**. El garzón asignado recibirá una alerta instantánea para pasar a retirar la comanda y llevarla a la mesa.
* **Paso 3:** Una vez entregado en la mesa, el garzón o el sistema lo marcará como **Servido**.

---

### Paso a Paso para el Cliente

> [!IMPORTANT]
> No necesitas instalar ninguna aplicación. Simplemente activa la cámara de tu smartphone, apunta al código QR que se encuentra pegado en tu mesa y abre el enlace web sugerido.

#### A. Ingresar a la Mesa
1. Al escanear el QR, verás el nombre del restaurante y tu número de mesa.
2. Si lo deseas, puedes identificarte con **Google, Facebook, Instagram o TikTok** al revisar tu pedido, antes de enviarlo. Esto te permitirá guardar un historial de tus consumos y que otros restaurantes del sistema te reconozcan en el futuro sin tener que volver a registrarte.
3. Si prefieres no registrarte, puedes presionar **Ingresar como Invitado** y escribir tu nombre para que el garzón y tus acompañantes sepan quién eres dentro de la mesa.

#### B. Ordenar en Grupo (Cuenta Compartida)
1. Navega por las categorías del menú digital, selecciona tus platos, configúralos con las opciones disponibles y agrégalos al carrito.
2. Verás en todo momento una sección llamada **Mi Mesa**, donde se listan los platos que tú y tus acompañantes han ido agregando.
3. Presiona **Ver pedido**, revisa los platos y pulsa **Enviar pedido**. Tus platos se enviarán directamente a la cocina.
4. En tu pantalla móvil podrás monitorear el estado de tu pedido: *Recibido ➡️ En preparación ➡️ Listo para Servir*.

#### C. Solicitar Asistencia (Timbre Digital)
* Si necesitas servilletas, cubiertos, agua, o si deseas consultar algo directamente con el personal, presiona la **campana** en la esquina superior derecha. Puedes pedir que el mozo venga a la mesa o enviarle un mensaje. El garzón asignado a tu mesa acudirá en breve.

#### D. Pagar la Cuenta
1. Cuando decidan retirarse, presiona **Pedir la Cuenta**.
2. Verás el desglose completo del consumo de toda la mesa.
3. Selecciona la opción de propina sugerida (ej: 10%, 15% o sin propina).
4. Elige tu método de pago:
   * **Mercado Pago / Webpay (Pago Online):** Se abrirá la pasarela segura para que pagues con tus tarjetas bancarias, billetera digital o saldo. Una vez completado, el sistema recibirá la confirmación, cerrará tu cuenta automáticamente y verás un mensaje de agradecimiento. Ya puedes retirarte de la mesa.
   * **Efectivo / Tarjeta en Mesa:** Se enviará una alerta al garzón para que se acerque a tu mesa a realizar el cobro de manera tradicional.

---

## 🌟 Funcionalidades Avanzadas

**lacarta** evoluciona constantemente. A continuación, se detallan las funcionalidades avanzadas más recientes que potencian la experiencia tanto para los administradores como para los comensales:

### 1. 📦 Control de Stock en Tiempo Real
* **Para el Admin:** Al crear o editar un plato, puedes definir su stock exacto. 
* **Para el Cliente:** Si un producto está a punto de agotarse (entre 1 y 5 unidades), aparecerá un aviso indicando "Quedan X". Si el stock llega a cero, el botón de agregar desaparece automáticamente y muestra "Agotado", previniendo que los clientes ordenen algo que ya no tienes.

### 2. 💳 Pagos Divididos Concurrentes
* Al pedir la cuenta, ya no es necesario que una sola persona pague el total. 
* Múltiples comensales en la misma mesa pueden presionar "Pagar mi parte", ver exactamente qué consumieron, y pagar de forma individual al mismo tiempo desde sus respectivos teléfonos. El sistema mantendrá sincronizado el saldo restante de la mesa hasta que se cubra el 100%.

### 3. 🥡 Soporte para Pedidos Takeaway (Delivery Local)
* **Mesas Virtuales:** El administrador puede generar mesas de tipo "Takeaway" y utilizar el botón "Copiar enlace" para enviar un enlace directo a clientes por WhatsApp o Instagram.
* **KDS de Cocina:** Cuando un cliente ingresa a través de este enlace, todo lo que pida llegará a la pantalla de cocina con una gran etiqueta de **Takeaway**, para que el chef sepa que debe empaquetarlo para llevar y no emplatarlo para salón.

### 4. 🌍 Soporte Multi-idioma Inteligente
* **Para el Admin:** En la edición de categorías y platos, verás campos con el ícono `🇬🇧` para ingresar las traducciones al inglés.
* **Para el Cliente:** Los comensales extranjeros pueden cambiar el idioma de la aplicación al vuelo desde el selector en la cabecera. La carta se traducirá en tiempo real sin recargar la página.
* **Para la Cocina:** Aunque el cliente haya navegado y ordenado en inglés (ej. "Beef Burger"), el ticket que llega al sistema KDS (Cocina) **siempre mostrará el nombre original en español**. Esto elimina completamente la barrera del idioma y evita confusiones en la preparación.

### 5. 🏷️ Filtros Dietéticos e Íconos de Alérgenos
* **Etiquetas 100% Personalizables:** En la sección "Administración", el gerente puede crear etiquetas usando Emojis y Textos (ej. `🌱 Vegano`, `🌶️ Picante`, `🥜 Sin Maní`).
* **Editor Inteligente:** Al crear un plato, aparecerán como casillas de verificación para marcarlas fácilmente.
* **Búsqueda Rápida en la Mesa:** El cliente verá una elegante barra deslizable (estilo *pills*) encima de la carta. Al tocar un filtro, el menú se reorganizará al instante ocultando los platos que no correspondan.

---

## 🔒 Flujos Técnicos y Seguridad Clave

Para garantizar una operación sin contratiempos, **lacarta** incorpora varios mecanismos automáticos tras bambalinas:

1. **Aislamiento Multi-Tenant:** La base de datos está estrictamente aislada por código. Es físicamente imposible que un usuario de un restaurante acceda a la carta, pedidos o cuentas de otro comercio, incluso si intentan alterar parámetros en la URL.
2. **Seguridad del Token QR:** El QR no expone números secuenciales de mesas (ej. `mesa/5`). En su lugar, utiliza un identificador largo e indescifrable (`UUID v4`). El acceso a la cuenta común expira automáticamente cuando la mesa se libera o transcurrido un periodo de inactividad de 3 horas.
3. **Idempotencia de Pedidos (Anti-Duplicidad):** Si realizas un pedido y pierdes la conexión de red justo al presionar enviar, el sistema utiliza una clave única interna (`Idempotency-Key`). Si tu teléfono reintenta enviar la petición al recuperar señal, el servidor detecta que es el mismo pedido y no lo duplica, evitando cargos extra no deseados.
4. **Precios Congelados (Snapshots):** Al momento de enviar un plato a producción, el sistema guarda una copia exacta del precio unitario y sus modificadores. Si el administrador del restaurante actualiza el precio de la carta minutos después, tu cuenta final se respetará basándose en el precio que aceptaste al ordenar.

---

## 🌎 Localización y Monedas (Chile / Argentina)

La plataforma está diseñada para adaptarse de forma nativa a las legislaciones y monedas de los mercados de lanzamiento:

| Región | Moneda | Exponente Decimal | Impuesto Configurado | Métodos de Pago Disponibles |
| :--- | :--- | :--- | :--- | :--- |
| 🇨🇱 **Chile** | **CLP** (Pesos Chilenos) | **0 decimales** *(ej. $15.500)* | IVA del 19% (incluido por defecto) | Mercado Pago, Webpay, Efectivo |
| 🇦🇷 **Argentina** | **ARS** (Pesos Argentinos) | **2 decimales** *(ej. $15.500,00)* | IVA del 21% (incluido por defecto) | Mercado Pago Checkout Pro, Efectivo |
| 🇵🇪 **Perú** | **PEN** (Soles) | **2 decimales** | IGV del 18% (editable, por el régimen MYPE de restaurantes) | Mercado Pago, Efectivo |
| 🇨🇴 **Colombia** | **COP** (Pesos Colombianos) | **0 decimales** | Impuesto al consumo del 8% (editable: las franquicias usan IVA) | Mercado Pago, Efectivo |
| 🇧🇴 **Bolivia** | **BOB** (Bolivianos) | **2 decimales** | IVA del 13% sobre el precio final | Efectivo |
| 🇻🇪 **Venezuela** | **VES** (Bolívares) | **2 decimales** | IVA del 16% | Efectivo |

> [!TIP]
> El sistema formatea automáticamente los montos visuales basándose en la configuración del país de cada restaurante para asegurar que la visualización de los totales en pantalla y en los tickets sea familiar y correcta para los usuarios locales.
