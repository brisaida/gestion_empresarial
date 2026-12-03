# Cambios

Lo que cambió en el sistema, de lo más reciente a lo más antiguo.
Cada versión se publica en producción al subirla a `main` (Railway despliega solo).

## Sin publicar

- Bancos: en las cuentas sin apartados, la franja Apartado / Disponible muestra **"+ Agregar apartado"** para que se vea que ahí se agregan.

## Publicado el 3 dic

- **Aviso cuando un pago no queda en bancos**: al cobrar o pagar con tarjeta, transferencia, débito o cheque (ventas, abonos, compras, pagos a proveedores y de tarjetas, devoluciones), si no se elige cuenta y la empresa no tiene una cuenta por defecto, el selector se marca en amarillo y avisa que no quedará registrado en ningún banco. En ventas con pago **mixto** se avisa que no se registran en bancos. Solo aparece en empresas que tienen cuentas bancarias.
- **Convertir cotización a venta**: ahora se elige la cuenta donde cae el pago con tarjeta o transferencia (antes solo usaba la cuenta por defecto y, sin ella, la venta no llegaba al banco).
- **Apartados en las cuentas bancarias** (Bancos → franja **Apartado / Disponible** de cada cuenta): montos fijos que se separan del saldo, como reserva, aguinaldo o compra de mercadería. Todas las tarjetas muestran el total apartado y el **disponible** (saldo menos apartados); al tocar la franja se agregan, editan o quitan. No son movimientos: no cambian el saldo del banco ni la conciliación. Crear, editar o quitar un apartado queda en la **Bitácora**.
- **Reporte de bancos** (Bancos → **Reporte**), con el formato de la hoja de bancos: por cada cuenta, el remanente al inicio del período, los movimientos (fecha, descripción, detalle, ingresos, egresos, saldo y la referencia en observaciones) y el saldo en bancos; debajo, el disponible y los apartados de la cuenta; al final, la **distribución de disponible en bancos** (disponible por banco, apartados y total en bancos, separados por lempiras y dólares). Se elige **qué ver**: un banco en particular (su hoja de movimientos y apartados), el **consolidado** (resumen por banco con remanente, ingresos, egresos, saldo, apartados y disponible, más la distribución) o todo junto; y el período (por defecto el mes actual). Se **exporta a Excel** o se imprime/guarda en PDF.
- Las cuentas bancarias tienen un campo opcional para el **número de cuenta completo**, que aparece en el reporte (si no se llena, se muestran los últimos 4 dígitos).

## Publicado el 1 dic

- **Cambiar la forma de pago de una venta** (Historial de ventas → clic en el método de pago): para corregir una factura de contado que se marcó con el método equivocado (p. ej. efectivo cuando fue transferencia). Pide el motivo y, si aplica, la cuenta bancaria; rehace el movimiento en bancos (y la comisión POS si es tarjeta). Cada cambio queda en la **Bitácora** con usuario, fecha, método anterior y nuevo, y el motivo. No aplica a ventas al crédito ni canceladas; el cierre de una caja ya cerrada no cambia.
- Dashboard: la variación de "Ventas del mes" ahora compara contra los **mismos días del mes anterior** (antes comparaba contra el mes anterior completo y cada inicio de mes salía cerca de −100%). El Excel de KPIs muestra las dos cifras del mes anterior: completo y mismos días.
- Top productos: la columna de ingreso aclara que es **sin ISV**.
- Corregido: **Reportes → Exportar Excel → Inventario** daba error siempre (buscaba la categoría en un campo que cambió cuando los productos pasaron a tener varias categorías). Ahora muestra todas las categorías del producto separadas por coma.
- Se quitó el saludo navideño del Dashboard; quedan solo los foquitos en la barra superior y en el login.
- Nueva venta: el encabezado quedó en una cuadrícula pareja de 3 columnas (factura, cliente, fecha / bodega, condición, método de pago) y el número de factura se ve completo.
- **Decoración navideña** (1 de diciembre al 6 de enero): foquitos en el logo del inicio de sesión y colgando de la barra superior del sistema, y un saludo en el Dashboard con las ventas de diciembre (cada usuario lo puede cerrar). Cada empresa la puede apagar en Configuración → Decoración de temporada. No aparece en facturas ni documentos.
- La pantalla de inicio de sesión siempre usa los colores de Vilena, sin importar con qué empresa se trabajó la última vez.
- **Precio sugerido al registrar una compra**: si el costo viene más alto, en la misma línea de la compra se muestra el costo anterior y el nuevo, el precio actual con la ganancia que quedaría, y un **precio nuevo sugerido** que mantiene la ganancia del producto. Se acepta, se ajusta o se desmarca. El precio cambia **al recibir la compra** (si se cancela, no cambia nada). Requiere el permiso de Catálogos.
- **Redondeo de precios** por empresa (Configuración → Precios de venta): sin redondeo, a lempira entero, terminado en 0 o 5, o terminado en 0. Siempre redondea hacia arriba.

- **Cambiar contraseña**: cada usuario puede cambiar la suya desde su menú (arriba a la derecha, o abajo en el panel de administración). Al cambiarla se cierran sus sesiones en otros equipos.
- **Empresas desactivadas bloqueadas por completo**: sus usuarios ya no pueden usarla aunque tuvieran la sesión abierta, y si no tienen otra empresa activa no pueden iniciar sesión.
- Al desactivar un usuario o cambiarle la contraseña desde el panel, se cierran sus sesiones abiertas.
- Las búsquedas (productos, clientes, proveedores, ventas, compras, devoluciones, usuarios, empresas) funcionan igual sin importar mayúsculas y ahora están cubiertas por pruebas automáticas.
- Nueva venta: los campos de Descuento y Envío ya no pierden el cursor mientras se escribe.
- Editar una requisición: si la pantalla se refresca sola, ya no se pierden los cambios que estabas haciendo.
- Los roles de ejemplo **Vendedor** (dashboard, ventas, cotizaciones) y **Bodeguero** (inventario, traslados) ya no tienen acceso total.

## Publicado el 27 nov (noche)

- **Bitácora de auditoría** (Sistema → Bitácora): registra quién crea, edita, cancela, anula o elimina productos, clientes, proveedores, ventas, compras, cotizaciones, requisiciones, traslados, ajustes de inventario, abonos, pagos, tarjetas, bancos y configuración, con los valores de antes y después. También los inicios de sesión (y los intentos fallidos). Se puede filtrar por usuario, módulo, acción y fechas, y ver el historial completo de un registro.
- El super admin tiene su propia bitácora con todas las empresas, roles y usuarios.
- **Panel de administración del sistema**: el super admin entra directo al panel (empresas, usuarios, roles, bitácora) sin pasar por ninguna empresa. Desde Empresas puede **entrar** a cualquiera para dar soporte y volver al panel con un clic. Al crear una empresa se puede crear también su primer administrador.
- **Selector de empresa**: quien tiene acceso a varias empresas puede cambiar de una a otra desde el nombre de la empresa en la barra superior; al volver a entrar abre la última que usó.
- Los permisos se actualizan solos: si a un usuario le cambian el rol o le dan acceso a otra empresa, lo ve sin cerrar sesión. Las empresas desactivadas ya no aparecen para sus usuarios.
- **Se quitó el módulo de restaurante** (mesas, comandas, pantalla de cocina, recetas e ingredientes) para desarrollarlo aparte. Nueva venta queda con la vista lista y mosaico de siempre. Ya no existe el "tipo" de producto (venta/ingrediente).

## Noviembre 2026

**27 nov**
- Corregido: al convertir una cotización a venta **al crédito** decía que no tenía cliente aunque sí lo tuviera.
- **Bancos** (Finanzas → Bancos): cuentas en lempiras y dólares, saldo inicial, comisión POS, movimientos automáticos desde ventas, abonos, compras y pagos, depósitos de caja, transferencias entre cuentas (con tipo de cambio) y conciliación.
- Nuevo permiso **Finanzas**: Cuentas por cobrar, Cuentas por pagar, Tarjetas de crédito y Bancos pasan a un menú propio.

**25 nov**
- **Tarjetas de crédito de la empresa**: varias tarjetas (banco + últimos 4 dígitos), cargos automáticos desde requisiciones y compras, pagos al banco y saldo adeudado.
- Reportes: el margen ya no incluye el ISV y descuenta las devoluciones.

**20 nov**
- **Devoluciones** de clientes (en Ventas) y a proveedores (en Compras), con comprobante interno.
- Costo de envío en compras (se suma al total).
- Al cancelar una venta o compra se pide el motivo y queda quién la canceló.
- **Compras al crédito** con Cuentas por pagar: saldo por proveedor, vencimientos y pagos.

**19 nov**
- **Ventas al crédito** con Cuentas por cobrar: días de crédito por defecto (empresa o cliente), límite de crédito, abonos con recibo y estado de cuenta.
- Cancelar una venta devuelve el stock.
- El código de un producto eliminado se puede volver a usar.

**16 nov**
- Ficha del producto con foto grande desde Stock.
- Corregido el ISV incluido al crear producto desde compras.

## Octubre 2026

- Corregir productos pendientes y unir duplicados desde el dashboard.
- Código obligatorio y revisión de duplicados al crear producto desde compras.
- Los productos inactivos se ocultan en selectores, existencias, dashboard y reportes.
- Eliminar un producto lo desactiva y descarta su stock con un ajuste de inventario.
- Resumen de confirmación antes de guardar un producto.
- Factura en formato SAR (CAI, numeración correlativa, ventas exoneradas); cotización y requisición con el mismo formato.

## Septiembre 2026

- Requisiciones a proveedores con firma y sello autorizados por PIN.
- Colores de la empresa en la interfaz, documentos y exportaciones a Excel.
- Artículos libres en cotizaciones.
- Cierre de sesión por inactividad, configurable.
- Traslados de stock y filtros en el historial de movimientos.
- Costo de envío en ventas.

## Agosto 2026

- Marcas, movimientos rediseñados, colores por empresa, precio con ISV incluido.
- Ticket de 80 mm y stock inicial al crear producto.

## Julio 2026

- Restaurante completo: mesas, rondas, pantalla de cocina y cobro por mesa.
- Método de pago, cierre de caja y bodega predeterminada.
- PWA, escáner de código de barras e importación de productos y categorías desde Excel.
- Categorías múltiples por producto.

## Mayo – Junio 2026

- Versión inicial: productos, inventario, compras, ventas, cotizaciones, traslados, reportes, dashboard.
- Multiempresa con roles y permisos por módulo; panel de super admin.
- Costeo de inventario por promedio ponderado.
- Despliegue en Railway.
