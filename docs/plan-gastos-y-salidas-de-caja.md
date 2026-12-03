# Plan: Gastos y salidas de caja

Rama: `feat/gastos-salidas-caja` (sale de `feat/apartados-reporte-bancos`, que aún no está en `main`).

## Objetivo

1. Registrar **gastos operativos** (alquiler, luz, combustible, fletes, honorarios…) con su documento fiscal, pagados en efectivo, banco o tarjeta de la empresa.
2. Registrar **salidas y entradas de efectivo** dentro de la sesión de caja, para que el cierre cuadre.
3. Dejar la base para el estado de resultados y para el libro de compras/ISV (próximos bloques).

## Cómo encaja con lo que ya existe

| Ya existe | Cómo se usa |
|---|---|
| `BancoService::crear()` / `anularPor()` | Un gasto pagado con débito, transferencia o cheque crea un movimiento con `origen = gasto` y un `gasto_id` |
| `TarjetaService` / `cargos_tarjeta` | Un gasto pagado con tarjeta de la empresa crea un cargo con `origen = gasto` |
| `desde_caja` en pagos/devoluciones + `SesionCajaController::calcularResumen()` | Los gastos en efectivo de caja y los retiros restan del efectivo esperado |
| Aviso amarillo "no quedará en bancos" (3 dic) | Se reutiliza en el formulario de gasto |
| Bitácora (`Auditable`) | `Gasto`, `CategoriaGasto` y `MovimientoCaja` se registran solos |
| `categorias_banco` | **Se mantienen** para movimientos manuales del banco que *no* son gasto (préstamos, aportes, retiros de socios). Los gastos tienen catálogo propio para no mezclar ni contar dos veces |

## Modelo de datos

### `categorias_gasto`
`id, empresa_id, nombre, activo, timestamps`.
Se siembran al primer uso, igual que `BancoService::categoriasIniciales`: Alquiler, Energía eléctrica, Agua, Teléfono e internet, Planilla, Combustible, Fletes y transporte, Mantenimiento y reparaciones, Papelería y útiles, Publicidad, Honorarios profesionales, Impuestos y tasas municipales, Comisiones bancarias, Otros.

### `gastos`
| Campo | Nota |
|---|---|
| `empresa_id, usuario_id` | |
| `numero` | Correlativo interno `GAS-00001` por empresa |
| `fecha` | Fecha del documento |
| `categoria_gasto_id` | Obligatoria |
| `proveedor_id` (nullable) · `beneficiario` (texto) | Proveedor del catálogo o un nombre libre (p. ej. "Taxi") |
| `descripcion` | |
| `tipo_documento` | `factura` · `recibo` · `sin_documento` |
| `numero_documento, cai, rtn` (nullable) | Solo para `factura`. El RTN se copia del proveedor y se puede editar. Base del libro de compras |
| `subtotal, isv, total` | Se escribe el total; el ISV es opcional (solo la factura con CAI da crédito fiscal) |
| `metodo_pago` | `efectivo` · `debito` · `transferencia` · `cheque` · `tarjeta` |
| `sesion_caja_id` (nullable) | Si el efectivo salió de la caja abierta |
| `cuenta_bancaria_id, tarjeta_credito_id, referencia` | Según el método |
| `adjunto` (nullable) | Foto o PDF de la factura |
| `observaciones` | |
| `anulado, anulado_por, anulado_at, motivo_anulacion` | Nunca se borra |

### `movimientos_caja` (efectivo que no es gasto)
`id, empresa_id, sesion_caja_id, usuario_id, tipo (entrada|salida), concepto, monto, descripcion, anulado, anulado_por, anulado_at, timestamps`.
`concepto`: `retiro` (resguardo o el dueño se lleva efectivo), `fondo` (se agrega cambio), `otro`.
Un **gasto en efectivo de caja** no se guarda aquí; es un `gasto` con `sesion_caja_id`, para que no quede registrado dos veces.

### Cambios a tablas existentes
- `movimientos_banco.gasto_id`, `cargos_tarjeta.gasto_id` (FK nullable)
- `sesiones_caja`: `total_gastos`, `total_retiros`, `total_entradas` (se congelan al cerrar, como los demás totales)

> En las tablas nuevas la caja se enlaza por `sesion_caja_id` y no por la ventana de `created_at` que usan las tablas viejas. Es más exacto: un gasto con fecha anterior registrado hoy sigue saliendo de la caja de hoy.

## Backend

**`GastoService`** (todo dentro de `DB::transaction()`; los errores son `DomainException` y se devuelven como 422)
- `registrar(array $datos, int $usuarioId): Gasto`
  - efectivo + "sale de caja": exige una caja abierta y guarda `sesion_caja_id`; si no hay caja abierta, error claro
  - débito, transferencia o cheque → `BancoService::registrarGasto()` (cuenta elegida o `config_bancos.cuenta_pagos_id`)
  - tarjeta → `TarjetaService::cargarGasto()` (tarjeta obligatoria)
  - valida que `subtotal + isv = total` y que la categoría, el proveedor, la cuenta y la tarjeta sean de la empresa
- `anular(Gasto $g, string $motivo, int $usuarioId)`: marca el gasto como anulado y anula también su movimiento de banco y su cargo de tarjeta. Si su caja ya cerró, el cierre no cambia; se avisa, igual que al cambiar la forma de pago.
- No se edita el monto ni el método de pago: se anula y se registra de nuevo. Sí se pueden editar los datos sin efecto en dinero (categoría, descripción, documento, CAI, adjunto).

**`MovimientoCajaService`**: `registrar()` (exige una caja abierta) y `anular()`.

**`SesionCajaController::calcularResumen()`**: agrega `gastos`, `retiros` y `entradas`:
`efectivo_esperado = … − gastos_caja − retiros + entradas`.

**Rutas**
```
permiso:finanzas
  GET/POST   gastos                 · GET gastos/{gasto} · PUT gastos/{gasto} (solo campos sin dinero)
  POST       gastos/{gasto}/anular
  POST       gastos/{gasto}/adjunto
  GET        gastos/resumen         (totales por categoría y método en un rango de fechas)
  GET/POST/PUT categorias-gasto
permiso:ventas|finanzas            (el cajero registra desde Caja)
  POST       caja/{sesion}/gastos   (solo efectivo de esa caja)
  POST       caja/{sesion}/movimientos
  POST       movimientos-caja/{mov}/anular
  GET        opciones/categorias-gasto
```
Requests en `app/Http/Requests/` y `GastoResource`, `MovimientoCajaResource`. Agregar los tres modelos a `BitacoraService::MODELOS` (módulo `finanzas`).

## Frontend

- **Finanzas → Gastos** (`/gastos`, `Guard perm="finanzas"`, en el `Sidebar` junto a Bancos)
  - Lista con filtros (fechas, categoría, método, proveedor, anulados), totales arriba y exportación a Excel
  - Modal "Nuevo gasto": categoría, proveedor o beneficiario, documento (CAI y RTN solo si es factura), total con ISV opcional, método de pago con selector de cuenta o tarjeta y el aviso amarillo cuando no queda en bancos, adjunto
  - Pestaña o modal **Categorías** (crear, renombrar, desactivar)
  - Detalle con su movimiento de banco o cargo de tarjeta enlazado; botón Anular con motivo
- **Ventas → Caja** (`CierreCajaPage`)
  - Botones **"Gasto en efectivo"** (formulario corto: categoría, descripción, monto, documento opcional) y **"Retiro / Entrada de efectivo"**
  - Lista de las salidas y entradas de la sesión, cada una con su botón para anular
  - Líneas nuevas en el resumen y en el cierre: gastos, retiros, entradas
- `types/index.ts`: `Gasto`, `CategoriaGasto`, `MovimientoCaja`; `recursos.ts`: `gastosApi`, `categoriasGastoApi`, `movimientosCajaApi`
- Bancos y Tarjetas: un movimiento o cargo con `origen = gasto` muestra "Gasto GAS-00012" y enlaza al gasto

## Pruebas (`tests/Feature/GastosTest.php`, SQLite)

1. Un gasto en efectivo de caja baja el `efectivo_esperado`; sin caja abierta → 422
2. Gasto con transferencia → movimiento de banco en la cuenta por defecto; anularlo también lo anula
3. Gasto con tarjeta → cargo en la tarjeta; anularlo también lo anula
4. `subtotal + isv ≠ total` → 422; una categoría, cuenta o tarjeta de otra empresa → 422
5. Retiro y entrada de efectivo cambian el esperado; el cierre congela `total_gastos`, `total_retiros` y `total_entradas`
6. Permisos: un rol `ventas` registra gastos de caja pero no ve `/gastos`; un rol sin permiso → 403
7. Bitácora: crear y anular un gasto quedan registrados

## Fases (cada una se puede revisar en local)

> Estado 4 dic: fases 1–4 hechas (sin commit). Queda la fase 5 (pulido).

1. **Base de datos y servicio de gastos**: migraciones, modelos, `GastoService`, enlace a banco y tarjeta, rutas de `/gastos` y sus pruebas
2. **Caja**: `movimientos_caja`, gastos desde caja, el resumen y el cierre, la UI en `CierreCajaPage`
3. **Pantalla Gastos**: lista, formulario, categorías, adjunto, Excel
4. **Gastos fijos**: tabla, franja del mes, registrar prellenado, aviso en Dashboard, duplicar
5. **Pulido**: enlaces desde Bancos y Tarjetas, la tarjeta "Gastos del mes" en el Dashboard (solo si la empresa registró gastos), CHANGELOG

## Gastos fijos (recurrentes)

No se generan solos (moverían caja, banco o tarjeta sin confirmar y montos como la luz cambian): son **recordatorios** que se registran con un clic.

### `gastos_fijos`
`id, empresa_id, nombre, categoria_gasto_id, proveedor_id|beneficiario, descripcion, monto (nullable), monto_variable (bool), dia_mes (1–31), metodo_pago, cuenta_bancaria_id, tarjeta_credito_id, activo, timestamps`.
`gastos.gasto_fijo_id` + `gastos.periodo` (`2026-12`): un gasto fijo se registra una vez por mes (único por `gasto_fijo_id + periodo` entre los no anulados).

- Pantalla Gastos → franja **"Gastos fijos del mes"**: cada uno con estado *pendiente* · *vence en N días* · *vencido* · *registrado (GAS-…)*.
- **Registrar** abre el formulario prellenado (monto fijo o vacío si es variable), se confirma y guarda.
- Dashboard: aviso "N gastos fijos vencidos" solo si la empresa tiene gastos fijos.
- **Duplicar** cualquier gasto como atajo adicional.

## Decisiones (3 dic)

1. **Permiso**: dentro de `finanzas` (el cajero registra gastos de caja con `ventas`).
2. **Gastos al crédito**: fuera de esta versión; van por Compras/CxP.
3. **Límite en caja con PIN**: no.
4. **Recurrentes**: sí, en esta versión, como gastos fijos con recordatorio (arriba).
