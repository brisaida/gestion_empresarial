# Cambios

Lo que cambió en el sistema, de lo más reciente a lo más antiguo.
Cada versión se publica en producción al subirla a `main` (Railway despliega solo).

## Publicado el 29 dic

- **Lo pendiente de cada tarjeta, en su propia pantalla.** En Tarjetas de crédito, el botón **Pendiente** muestra solo los cargos que faltan por pagar al banco: cuánto era, cuánto se ha abonado y cuánto falta.
  - Desde ahí se abona a un cargo, o se marcan varios y se pagan juntos.

## Publicado el 28 dic (más anulaciones con aprobación)

- **Más anulaciones piden aprobación.** Con **Pedir aprobación para anular** activado (Finanzas → Anulaciones), ahora también la piden: cancelar ventas y compras, y anular abonos de clientes, pagos a proveedores y gastos (también los pagados desde la caja).
  - Mientras está pendiente, el documento muestra **Anulación pendiente** y nada cambia: ni saldos, ni stock, ni caja, ni bancos.
  - Quien vende o compra ve en **Anulaciones** sus propias solicitudes y si se aprobaron o rechazaron. Finanzas y quien aprueba ven todas.
  - Los retiros y entradas de efectivo de la caja se siguen anulando directo mientras la caja está abierta.
- **Corregido:** al recibir o cancelar una compra, el sistema ahora verifica que el usuario tenga permiso de compras en esa empresa.

## Publicado el 28 dic (PIN)

- **PIN de autorización en Configuración.** Los usuarios con **acceso total** ven quiénes autorizan documentos o aprueban anulaciones en su empresa, si ya tienen PIN, y pueden asignarlo o cambiarlo confirmando con su propia contraseña. Cada cambio queda en la bitácora (nunca el PIN).
  - Los demás usuarios ya no crean ni cambian su PIN: lo piden a alguien con acceso total. Los PIN que ya existían siguen funcionando.
  - Si la persona también trabaja en otra empresa donde quien hace el cambio no tiene acceso total, lo cambia el administrador del sistema.

## Publicado el 28 dic

- **Anulaciones con aprobación en tarjetas de crédito y bancos** (Finanzas → Anulaciones). Es opcional: se activa por empresa con **Pedir aprobación para anular en tarjetas y bancos**.
  - Aprueba quien tenga el nuevo permiso **Aprobar anulaciones** en su rol, sin importar cómo se llame el rol. Los roles con acceso total también aprueban.
  - Quien no aprueba escribe el motivo y envía una solicitud. El movimiento queda como **Anulación pendiente de aprobar** y los saldos no cambian hasta que se aprueba.
  - Quien aprueba entra a **Anulaciones** (el menú muestra cuántas hay pendientes) y la aprueba con su PIN o la rechaza con una nota. Si anula algo directamente, escribe el motivo y su PIN y se anula en el momento.
  - Aplica a pagos de tarjeta, otros cargos, movimientos manuales de banco, depósitos de caja y transferencias. Lo que viene de una venta, compra, gasto o pago muestra un enlace a su documento, y se anula desde ahí.
  - Tras 5 intentos fallidos de PIN hay que esperar un minuto.
- **Movimientos de cada cuenta de banco como página** (`/bancos/3`) en lugar de una ventana.
- **Corregido:** en Tarjetas de crédito, para abonar solo una parte de un cargo basta con cambiar el **Monto pagado**; lo aplicado al cargo se ajusta solo. Antes salía "Lo aplicado a los cargos es más que el monto del pago". Con varios cargos marcados, el monto se reparte en el orden de la lista.

## Publicado el 20 dic (noche)

- **Tarjetas de crédito: abonar a un cargo específico.** Al registrar un pago al banco puedes elegir entre **Pago general** y **Aplicar a cargos**. Con la segunda opción marcas uno o varios cargos pendientes, con el monto para cada uno. Los pagos generales, incluidos todos los que ya existían, cubren los cargos más antiguos primero.
  - En **Movimientos**, cada cargo dice si está **Pagado**, **Abonado** (y cuánto falta) o **Pendiente**, y tiene un botón para abonarle directo. Cada pago dice a qué cargos se aplicó.
  - Si se anula un pago, los cargos que cubría vuelven a quedar pendientes.
- **Facturas con su propia página.** En Cuentas por cobrar y Cuentas por pagar, el botón **Ver** o el número de factura abren la factura en su página (`/ventas/123`, `/compras/45`). Ahí ves el cliente o proveedor, las líneas, los totales, lo abonado o pagado, el saldo y la lista de abonos o pagos. Desde ahí puedes abonar o pagar, y en las ventas también imprimir. El botón **Volver** te regresa a donde estabas.
  - Quien tiene solo el permiso de **Finanzas** ahora también puede ver estas facturas.
- **Estado de cuenta del cliente y cuenta con el proveedor como página** (`/cuentas-por-cobrar/clientes/8`, `/cuentas-por-pagar/proveedores/3`) en lugar de una ventana emergente. El botón "atrás" del navegador funciona, y el enlace se puede copiar y compartir.
- **Movimientos de cada tarjeta como página** (`/tarjetas-credito/2`) en lugar de una ventana. Desde ahí puedes pagar al banco, registrar otro cargo o abonar a un cargo, sin que se abra una ventana encima de otra.

## Publicado el 20 dic

- **Apartados de bancos (Reserva, Aguinaldo…): agregar y retirar.** Cada apartado tiene ahora los botones **Agregar** y **Retirar**. Escribes el monto y, si quieres, un motivo. Lo que agregas sale del disponible de la cuenta, y lo que retiras vuelve a él. El saldo del banco no cambia. No se puede retirar más de lo que tiene el apartado.
  - **Historial** de cada apartado: fecha, quién lo hizo, monto agregado o retirado, motivo y cuánto quedó. Los apartados que ya existían empiezan con su monto actual como "Monto inicial".
  - Ventana de apartados más ordenada: arriba el saldo, el total apartado y el disponible; cada apartado en su tarjeta con el monto grande y su último movimiento. Editar el nombre y eliminar quedan en el menú **⋯**, y el monto solo se cambia con Agregar o Retirar. "Nuevo apartado" es un botón que abre el formulario.

## Publicado el 7 dic

- **Nueva compra pagada con tarjeta:** la pregunta "¿Ya se cargó a la tarjeta en una requisición?" ahora muestra las requisiciones pagadas con tarjeta aunque todavía no se haya elegido el proveedor, con el nombre del proveedor en cada una. Al elegir una, el proveedor y la tarjeta se llenan solos. Antes la lista quedaba vacía y desactivada hasta elegir el proveedor.

## Publicado el 4 dic

- **Corregido:** la pantalla **Nueva compra** se quedaba en blanco al abrirla si las bodegas aún no estaban cargadas (por ejemplo, al recargar la página o entrar directo).

## Publicado el 3 dic (noche)

- **Gastos** (Finanzas → Gastos): registro de los gastos de operación (alquiler, luz, combustible, honorarios…).
  - Cada gasto lleva número `GAS-`, categoría, a quién se pagó (proveedor o nombre libre) y documento: factura (con N°, CAI y RTN), recibo o sin documento. El ISV es opcional, con un botón para calcular el 15 % incluido.
  - Se paga en efectivo (puede salir de la caja abierta), por banco (transferencia, débito o cheque: crea el movimiento en la cuenta elegida o en la de pagos por defecto) o con tarjeta de la empresa (crea el cargo en la tarjeta).
  - Se puede adjuntar la foto o el PDF del documento.
  - Arriba se ve el total del período, el ISV, cómo se pagó y los gastos por categoría. Se filtra por fechas, categoría, forma de pago y texto, y se **exporta a Excel**.
  - Se pueden corregir los datos que no mueven dinero. El monto, la fecha y la forma de pago se corrigen anulando con motivo y registrando de nuevo, con el botón **Duplicar**. Al anular se revierte el movimiento del banco o el cargo de la tarjeta.
  - Las categorías iniciales (Alquiler, Energía eléctrica, Planilla, Combustible…) se crean solas; se agregan, renombran o desactivan desde **Categorías**.
  - En Bancos, una salida manual recuerda que los gastos se registran en Gastos.
- **Gastos fijos** (Finanzas → Gastos → franja **Gastos fijos**): alquiler, luz, internet, planilla… se definen una vez con su monto (o "cambia cada mes"), el día de pago y la forma de pago habitual.
  - El sistema **no los registra solo**. La franja muestra cada gasto fijo del mes como *pendiente*, *vence pronto* (5 días antes), *vencido* o *registrado* (con su número `GAS-`), y se puede revisar otros meses.
  - **Registrar** abre el formulario ya lleno: solo se confirma el monto y el número de factura. Cada gasto fijo se registra una sola vez por mes; si se anula, vuelve a quedar pendiente.
  - Si el día de pago no existe en el mes (31 en febrero), vence el último día.
  - Se editan o desactivan desde **Administrar**; los gastos anteriores se conservan.
- **Dashboard**: quien tiene el permiso Finanzas ve los gastos del mes y un aviso de gastos fijos vencidos o por vencer, con enlace para registrarlos. No aparece en empresas que no usan gastos.
- **Gastos y retiros en la caja** (Ventas → Caja): en la sesión abierta hay dos botones nuevos.
  - **Gasto en efectivo**: lo que se paga con dinero de la caja (fletes, compras menores…), con categoría, a quién se le pagó y el documento (recibo o factura). Recibe un número `GAS-` y queda en los gastos de la empresa.
  - **Retiro / Entrada**: efectivo que sale (resguardo, retiro del dueño, préstamo a un empleado) o que entra (fondo para cambio).
  - Ambos aparecen en una lista del turno, restan o suman al **efectivo esperado** y se guardan en el cierre y en el historial. Mientras la caja está abierta se pueden anular con un motivo. Todo queda en la **Bitácora**.
  - Avisa si el monto es mayor que el efectivo que debería haber en caja.
- Corregido: solo los usuarios de la empresa pueden ver el detalle de una sesión de caja o cerrarla.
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
