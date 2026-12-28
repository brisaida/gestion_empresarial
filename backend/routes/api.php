<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BancoController;
use App\Http\Controllers\Api\BitacoraController;
use App\Http\Controllers\Api\BodegaController;
use App\Http\Controllers\Api\SuperAdmin\DashboardAdminController;
use App\Http\Controllers\Api\SuperAdmin\EmpresaAdminController;
use App\Http\Controllers\Api\SuperAdmin\RolAdminController;
use App\Http\Controllers\Api\SuperAdmin\UsuarioAdminController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\CompraController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DevolucionController;
use App\Http\Controllers\Api\ExistenciaController;
use App\Http\Controllers\Api\GastoController;
use App\Http\Controllers\Api\GastoFijoController;
use App\Http\Controllers\Api\MarcaController;
use App\Http\Controllers\Api\MovimientoCajaController;
use App\Http\Controllers\Api\MovimientoController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\ProveedorController;
use App\Http\Controllers\Api\TransferenciaController;
use App\Http\Controllers\Api\UnidadMedidaController;
use App\Http\Controllers\Api\AnulacionController;
use App\Http\Controllers\Api\CotizacionController;
use App\Http\Controllers\Api\CuentasPorCobrarController;
use App\Http\Controllers\Api\CuentasPorPagarController;
use App\Http\Controllers\Api\EmpresaController;
use App\Http\Controllers\Api\VentaController;
use App\Http\Controllers\Api\ImportarCategoriasController;
use App\Http\Controllers\Api\ImportarProductosController;
use App\Http\Controllers\Api\PinController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\RequisicionController;
use App\Http\Controllers\Api\SesionCajaController;
use App\Http\Controllers\Api\TarjetaCreditoController;
use Illuminate\Support\Facades\Route;

// ── Autenticación (sin token) ──────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
});

// ── Rutas protegidas ───────────────────────────────────────────────────────
Route::middleware('auth:sanctum')->group(function () {

    // Auth
    Route::get('auth/me',      [AuthController::class, 'me']);
    Route::get('auth/empresas', [AuthController::class, 'empresas']);
    Route::post('auth/password', [AuthController::class, 'cambiarPassword'])->middleware('throttle:5,1');
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // PIN de autorización: el controller exige acceso total en la empresa
    Route::get('pines',           [PinController::class, 'index']);
    Route::put('pines/{usuario}', [PinController::class, 'update'])->middleware('throttle:10,1');

    // Empresa — GET siempre accesible (sidebar, PDFs); mutaciones requieren configuracion
    Route::get('empresa',             [EmpresaController::class, 'show']);
    Route::get('empresa/logo-base64', [EmpresaController::class, 'logoBase64']);
    Route::middleware('permiso:configuracion')->group(function () {
        Route::put('empresa',         [EmpresaController::class, 'update']);
        Route::post('empresa/logo',   [EmpresaController::class, 'uploadLogo']);
        Route::delete('empresa/logo', [EmpresaController::class, 'deleteLogo']);
        Route::get('bitacora',          [BitacoraController::class, 'index']);
        Route::get('bitacora/opciones', [BitacoraController::class, 'opciones']);
        Route::get('empresa/firma-sello',       [EmpresaController::class, 'firmaSello']);
        Route::post('empresa/{tipo}/imagen',    [EmpresaController::class, 'uploadFirmaSello'])->whereIn('tipo', ['firma', 'sello']);
        Route::delete('empresa/{tipo}/imagen',  [EmpresaController::class, 'deleteFirmaSello'])->whereIn('tipo', ['firma', 'sello']);
    });

    // Dashboard
    Route::middleware('permiso:dashboard')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index']);
        Route::get('dashboard/productos-pendientes', [DashboardController::class, 'productosPendientes']);
    });

    // Catálogos
    Route::middleware('permiso:catalogos')->group(function () {
        Route::get('categorias/importar/plantilla', [ImportarCategoriasController::class, 'plantilla']);
        Route::post('categorias/importar',          [ImportarCategoriasController::class, 'importar']);
        Route::apiResource('categorias',            CategoriaController::class);
        Route::apiResource('marcas',          MarcaController::class);
        Route::apiResource('unidades-medida', UnidadMedidaController::class);
        Route::apiResource('proveedores',     ProveedorController::class);
        Route::apiResource('clientes',        ClienteController::class);
        Route::apiResource('bodegas',         BodegaController::class);
        Route::patch('bodegas/{bodega}/predeterminada', [BodegaController::class, 'setPredeterminada']);

        Route::apiResource('productos',       ProductoController::class);
        Route::post('productos/{producto}/imagen',  [ProductoController::class, 'uploadImagen']);
        Route::post('productos/eliminar-masivo',    [ProductoController::class, 'destroyMasivo']);
        Route::post('productos/{producto}/unir',    [ProductoController::class, 'unir']);
        Route::get('productos/importar/plantilla',  [ImportarProductosController::class, 'plantilla']);
        Route::post('productos/importar',           [ImportarProductosController::class, 'importar']);
    });

    // Inventario
    Route::middleware('permiso:inventario')->group(function () {
        Route::get('existencias',                       [ExistenciaController::class, 'index']);
        Route::get('existencias/resumen-por-producto',  [ExistenciaController::class, 'resumenPorProducto']);
        Route::get('movimientos',                       [MovimientoController::class, 'index']);
        Route::post('movimientos',                      [MovimientoController::class, 'store']);
        Route::get('movimientos/{movimientoInventario}', [MovimientoController::class, 'show']);
    });

    // Compras
    Route::middleware('permiso:compras')->group(function () {
        Route::post('compras/escanear-factura',  [CompraController::class, 'escanearFactura']);
        Route::apiResource('compras', CompraController::class)->only(['index', 'store']);
        Route::post('compras/{compra}/recibir',  [CompraController::class, 'recibir']);
        Route::post('compras/{compra}/cancelar', [CompraController::class, 'cancelar']);
        Route::patch('compras/{compra}/condicion', [CompraController::class, 'cambiarCondicion']);

        Route::get('requisiciones-con-tarjeta',             [CompraController::class, 'requisicionesConTarjeta']);

        // Devoluciones a proveedores
        Route::post('compras/{compra}/devoluciones',        [DevolucionController::class, 'devolverCompra']);
        Route::get('devoluciones-compra',                   [DevolucionController::class, 'indexCompra']);
        Route::get('devoluciones-compra/{devolucion}',      [DevolucionController::class, 'showCompra']);

        // Requisiciones (pedido a proveedor, solo documento)
        Route::get('requisiciones/siguiente-numero', [RequisicionController::class, 'siguienteNumero']);
        Route::apiResource('requisiciones', RequisicionController::class)
            ->only(['index', 'store', 'show', 'update'])
            ->parameters(['requisiciones' => 'requisicion']);
        Route::post('requisiciones/{requisicion}/estado', [RequisicionController::class, 'cambiarEstado']);
        Route::patch('requisiciones/{requisicion}/forma-pago', [RequisicionController::class, 'formaPago']);
        Route::get('requisiciones/{requisicion}/firma',   [RequisicionController::class, 'firma']);
        Route::post('requisiciones/{requisicion}/autorizar', [RequisicionController::class, 'autorizar'])->middleware('throttle:5,1');
    });

    // Cotizaciones
    Route::middleware('permiso:cotizaciones')->group(function () {
        Route::get('cotizaciones/siguiente-numero', [CotizacionController::class, 'siguienteNumero']);
        Route::apiResource('cotizaciones', CotizacionController::class)
            ->only(['index', 'store', 'show', 'update'])
            ->parameters(['cotizaciones' => 'cotizacion']);
        Route::post('cotizaciones/{cotizacion}/estado',    [CotizacionController::class, 'cambiarEstado']);
        Route::post('cotizaciones/{cotizacion}/convertir', [CotizacionController::class, 'convertirAVenta']);
        Route::get('cotizaciones/{cotizacion}/firma',      [CotizacionController::class, 'firma']);
        Route::post('cotizaciones/{cotizacion}/autorizar', [CotizacionController::class, 'autorizar'])->middleware('throttle:5,1');
    });

    // Ventas, devoluciones de clientes y caja
    Route::middleware('permiso:ventas')->group(function () {
        Route::get('ventas/siguiente-numero', [VentaController::class, 'siguienteNumero']);
        Route::apiResource('ventas', VentaController::class)->only(['index', 'store']);
        Route::post('ventas/{venta}/cancelar', [VentaController::class, 'cancelar']);
        Route::patch('ventas/{venta}/metodo-pago', [VentaController::class, 'cambiarMetodoPago']);

        // Devoluciones de clientes
        Route::post('ventas/{venta}/devoluciones',          [DevolucionController::class, 'devolverVenta']);
        Route::get('devoluciones-venta',                    [DevolucionController::class, 'indexVenta']);
        Route::get('devoluciones-venta/{devolucion}',       [DevolucionController::class, 'showVenta']);

        // Sesiones de caja
        Route::get('caja/actual',              [SesionCajaController::class, 'actual']);
        Route::post('caja',                    [SesionCajaController::class, 'store']);
        Route::post('caja/{sesion}/cerrar',    [SesionCajaController::class, 'cerrar']);
        Route::get('caja',                     [SesionCajaController::class, 'index']);
        Route::get('caja/{sesion}',            [SesionCajaController::class, 'show']);
    });

    // ── Finanzas: cuentas por cobrar y por pagar, tarjetas y bancos ─────────
    Route::middleware('permiso:finanzas')->group(function () {
        Route::get('cuentas-por-cobrar',                    [CuentasPorCobrarController::class, 'resumen']);
        Route::get('cuentas-por-cobrar/clientes/{cliente}', [CuentasPorCobrarController::class, 'estadoCuenta']);
        Route::get('abonos',                                [CuentasPorCobrarController::class, 'abonos']);
        Route::post('abonos/{abono}/anular',                [CuentasPorCobrarController::class, 'anular']);

        Route::get('cuentas-por-pagar',                          [CuentasPorPagarController::class, 'resumen']);
        Route::get('cuentas-por-pagar/proveedores/{proveedor}',  [CuentasPorPagarController::class, 'estadoCuenta']);
        Route::get('pagos-compra',                               [CuentasPorPagarController::class, 'pagos']);
        Route::post('pagos-compra/{pago}/anular',                [CuentasPorPagarController::class, 'anular']);

        Route::get('tarjetas-credito',                      [TarjetaCreditoController::class, 'index']);
        Route::post('tarjetas-credito',                     [TarjetaCreditoController::class, 'store']);
        Route::put('tarjetas-credito/{tarjeta}',            [TarjetaCreditoController::class, 'update']);
        Route::get('tarjetas-credito/{tarjeta}/movimientos', [TarjetaCreditoController::class, 'movimientos']);
        Route::get('tarjetas-credito/{tarjeta}/cargos-pendientes', [TarjetaCreditoController::class, 'cargosPendientes']);
        Route::post('tarjetas-credito/{tarjeta}/pagos',     [TarjetaCreditoController::class, 'pagar']);
        Route::post('tarjetas-credito/{tarjeta}/cargos',    [TarjetaCreditoController::class, 'cargo']);
        Route::post('pagos-tarjeta/{pago}/anular',          [TarjetaCreditoController::class, 'anularPago']);
        Route::post('cargos-tarjeta/{cargo}/anular',        [TarjetaCreditoController::class, 'anularCargo']);

        Route::get('bancos/configuracion',                  [BancoController::class, 'configuracion']);
        Route::put('bancos/configuracion',                  [BancoController::class, 'guardarConfiguracion']);
        Route::post('bancos/categorias',                    [BancoController::class, 'guardarCategoria']);
        Route::put('bancos/categorias/{categoria}',         [BancoController::class, 'guardarCategoria']);
        Route::get('bancos/reporte',                        [BancoController::class, 'reporte']);
        Route::post('cuentas-bancarias/{cuenta}/apartados', [BancoController::class, 'crearApartado']);
        Route::put('apartados-banco/{apartado}',            [BancoController::class, 'actualizarApartado']);
        Route::post('apartados-banco/{apartado}/movimiento', [BancoController::class, 'moverApartado']);
        Route::delete('apartados-banco/{apartado}',         [BancoController::class, 'eliminarApartado']);
        Route::post('bancos/transferencias',                [BancoController::class, 'transferencia']);
        Route::get('cuentas-bancarias',                     [BancoController::class, 'index']);
        Route::post('cuentas-bancarias',                    [BancoController::class, 'store']);
        Route::put('cuentas-bancarias/{cuenta}',            [BancoController::class, 'update']);
        Route::get('cuentas-bancarias/{cuenta}/movimientos', [BancoController::class, 'movimientos']);
        Route::post('cuentas-bancarias/{cuenta}/movimientos', [BancoController::class, 'movimiento']);
        Route::post('cuentas-bancarias/{cuenta}/deposito-caja', [BancoController::class, 'depositoCaja']);
        Route::post('movimientos-banco/{movimiento}/anular',    [BancoController::class, 'anular']);
        Route::post('movimientos-banco/{movimiento}/conciliar', [BancoController::class, 'conciliar']);

        Route::get('gastos/resumen',               [GastoController::class, 'resumen']);
        Route::get('gastos-fijos',                 [GastoFijoController::class, 'index']);
        Route::post('gastos-fijos',                [GastoFijoController::class, 'store']);
        Route::put('gastos-fijos/{gastoFijo}',     [GastoFijoController::class, 'update']);
        Route::apiResource('gastos', GastoController::class)->only(['index', 'store', 'show', 'update']);
        Route::post('gastos/{gasto}/anular',       [GastoController::class, 'anular']);
        Route::post('gastos/{gasto}/adjunto',      [GastoController::class, 'adjunto']);
        Route::get('categorias-gasto',             [GastoController::class, 'categorias']);
        Route::post('categorias-gasto',            [GastoController::class, 'guardarCategoria']);
        Route::put('categorias-gasto/{categoria}', [GastoController::class, 'guardarCategoria']);
    });

    // Anulaciones de tarjetas y bancos con aprobación (quién aprueba lo decide el permiso del rol)
    Route::middleware('permiso:finanzas|aprobar_anulaciones')->group(function () {
        Route::get('anulaciones',                      [AnulacionController::class, 'index']);
        Route::get('anulaciones/resumen',              [AnulacionController::class, 'resumen']);
        Route::put('anulaciones/configuracion',        [AnulacionController::class, 'configurar']);
        Route::post('anulaciones/{solicitud}/aprobar', [AnulacionController::class, 'aprobar']);
        Route::post('anulaciones/{solicitud}/rechazar', [AnulacionController::class, 'rechazar']);
    });

    // Cobrar abonos lo puede hacer quien vende o quien lleva finanzas; pagar a proveedores, quien compra o finanzas
    Route::middleware('permiso:ventas|finanzas')->group(function () {
        Route::get('opciones/categorias-gasto',        [MovimientoCajaController::class, 'categorias']);
        Route::post('caja/{sesion}/gastos',            [MovimientoCajaController::class, 'gasto']);
        Route::post('caja/{sesion}/movimientos',       [MovimientoCajaController::class, 'movimiento']);
        Route::post('caja/gastos/{gasto}/anular',      [MovimientoCajaController::class, 'anularGasto']);
        Route::post('movimientos-caja/{movimiento}/anular', [MovimientoCajaController::class, 'anularMovimiento']);
        Route::get('ventas/{venta}',                        [VentaController::class, 'show']); // ver factura desde CxC
        Route::post('ventas/{venta}/abonos',                [CuentasPorCobrarController::class, 'abonar']);
        Route::post('cuentas-por-cobrar/clientes/{cliente}/abonos', [CuentasPorCobrarController::class, 'abonarCliente']);
    });
    Route::middleware('permiso:compras|finanzas')->group(function () {
        Route::get('compras/{compra}',                           [CompraController::class, 'show']); // ver factura desde CxP
        Route::post('compras/{compra}/pagos',                    [CuentasPorPagarController::class, 'pagar']);
        Route::post('cuentas-por-pagar/proveedores/{proveedor}/pagos', [CuentasPorPagarController::class, 'pagarProveedor']);
    });
    // Listas para los selectores (sin saldos)
    Route::middleware('permiso:ventas|compras|finanzas')->group(function () {
        Route::get('opciones/cuentas-bancarias', [BancoController::class, 'opcionesCuentas']);
        Route::get('opciones/tarjetas',          [BancoController::class, 'opcionesTarjetas']);
    });

    // Traslados
    Route::middleware('permiso:traslados')->group(function () {
        Route::apiResource('transferencias', TransferenciaController::class)->only(['index', 'store', 'show']);
    });

    // Reportes
    Route::middleware('permiso:reportes')->group(function () {
        Route::get('reportes/ingresos',      [ReporteController::class, 'ingresos']);
        Route::get('reportes/top-productos', [ReporteController::class, 'topProductos']);
        Route::get('reportes/inventario',    [ReporteController::class, 'inventario']);
    });
});

// ── Super Admin ────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'super.admin'])->prefix('sa')->group(function () {

    Route::get('dashboard', [DashboardAdminController::class, 'index']);

    Route::get('empresas',                    [EmpresaAdminController::class, 'index']);
    Route::post('empresas',                   [EmpresaAdminController::class, 'store']);
    Route::put('empresas/{empresa}',          [EmpresaAdminController::class, 'update']);
    Route::patch('empresas/{empresa}/toggle', [EmpresaAdminController::class, 'toggle']);

    Route::get('usuarios',                                    [UsuarioAdminController::class, 'index']);
    Route::post('usuarios',                                   [UsuarioAdminController::class, 'store']);
    Route::put('usuarios/{usuario}',                          [UsuarioAdminController::class, 'update']);
    Route::patch('usuarios/{usuario}/toggle',                 [UsuarioAdminController::class, 'toggle']);
    Route::get('usuarios/{usuario}/empresas',                 [UsuarioAdminController::class, 'empresas']);
    Route::post('usuarios/{usuario}/empresas',                [UsuarioAdminController::class, 'asignarEmpresa']);
    Route::patch('usuarios/{usuario}/empresas/{empresa}/rol', [UsuarioAdminController::class, 'cambiarRol']);
    Route::delete('usuarios/{usuario}/empresas/{empresa}',    [UsuarioAdminController::class, 'quitarEmpresa']);

    Route::get('bitacora',          [BitacoraController::class, 'indexGlobal']);
    Route::get('bitacora/opciones', [BitacoraController::class, 'opcionesGlobal']);

    Route::get('roles',             [RolAdminController::class, 'index']);
    Route::post('roles',            [RolAdminController::class, 'store']);
    Route::put('roles/{rol}',       [RolAdminController::class, 'update']);
    Route::delete('roles/{rol}',    [RolAdminController::class, 'destroy']);
});
