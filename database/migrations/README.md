# Migraciones — lacarta

Migraciones de Laravel para el modelo de datos de `Objetivo.md` §5. Se aplican con `php artisan migrate`.

## Requisitos previos

Estos archivos asumen un proyecto **Laravel 11 (PHP 8.2+)** ya inicializado. Si aún no existe:

```bash
composer create-project laravel/laravel lacarta
# copiar la carpeta database/migrations/ dentro del proyecto
```

Configurar `.env` con la conexión MySQL/MariaDB y luego:

```bash
php artisan migrate
```

## Orden de ejecución (por dependencias de FK)

Los timestamps del nombre garantizan el orden correcto:

| # | Tabla | Depende de |
|---|-------|-----------|
| 01 | tenants | — |
| 02 | clientes | — (global, sin tenant_id) |
| 03 | cliente_identidades | clientes |
| 04 | cliente_tenant | clientes, tenants |
| 05 | usuarios | tenants |
| 06 | categorias | tenants |
| 07 | menu_items | tenants, categorias |
| 08 | modificador_grupos | tenants, menu_items |
| 09 | modificador_opciones | tenants, modificador_grupos |
| 10 | mesas | tenants |
| 11 | cuentas | tenants, mesas |
| 12 | sesiones_mesa | tenants, cuentas, clientes |
| 13 | pedidos | tenants, cuentas, clientes, sesiones_mesa |
| 14 | items_pedido | tenants, pedidos, menu_items |
| 15 | items_pedido_modificadores | tenants, items_pedido, modificador_opciones |
| 16 | pagos | tenants, cuentas, clientes |
| 17 | pago_eventos | tenants, pagos |
| 18 | eventos | tenants, mesas, cuentas |
| 19 | audit_log | tenants, usuarios |
| 20 | jobs / job_batches / failed_jobs | — (cola por BD, §15) |

## Notas de diseño

- **Multi-tenant (§6):** `tenant_id` en todas las tablas de negocio salvo `clientes` (identidad global). Se recomienda aplicar el filtro por tenant con un *Global Scope* de Eloquent, no solo confiar en las FK.
- **Dinero (§5):** todos los importes son enteros en la **unidad mínima** de la moneda del tenant (CLP = peso, sin decimales; ARS = centavo). Nunca `float`/`decimal` para operar.
- **Una cuenta abierta por mesa:** `cuentas.mesa_abierta_uk` es una **columna generada** + índice único que impide dos cuentas `abierta` en la misma mesa. Requiere MySQL 5.7+/MariaDB 10.2+. Si el hosting no lo soporta, quitar esa columna y forzar la regla en el servicio dentro de una transacción con `SELECT ... FOR UPDATE`.
- **Snapshots:** `items_pedido` e `items_pedido_modificadores` guardan `nombre_snapshot` y precio al momento del pedido para no depender de cambios posteriores en la carta.
- **`usuarios.password_hash`:** el modelo `Authenticatable` debe sobreescribir `getAuthPassword()` para devolver `password_hash` (Laravel espera `password` por defecto).
- **Tiempo real:** `eventos` es append-only y se consulta por cursor (`id > :cursor`).
