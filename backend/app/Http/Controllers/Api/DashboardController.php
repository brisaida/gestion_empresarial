<?php

namespace App\Http\Controllers\Api;

use App\Models\Gasto;
use App\Models\GastoFijo;
use App\Services\GastoFijoService;
use App\Models\Compra;
use App\Models\Existencia;
use App\Models\Producto;
use App\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DashboardController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $empresaId = $request->integer('empresa_id');

        $totalProductos  = Producto::where('empresa_id', $empresaId)->where('activo', true)->count();
        $totalProveedores = \App\Models\Proveedor::where('empresa_id', $empresaId)->where('activo', true)->count();

        // Stock bajo: productos cuyo stock total <= stock_minimo
        $productosStockBajo = Existencia::query()
            ->selectRaw('producto_id, SUM(cantidad) as total')
            ->where('empresa_id', $empresaId)
            ->whereHas('producto', fn($q) => $q->where('activo', true))
            ->groupBy('producto_id')
            ->havingRaw('SUM(cantidad) <= (SELECT stock_minimo FROM productos WHERE id = existencias.producto_id AND stock_minimo > 0)')
            ->count();

        // Totales del mes actual
        $inicioMes = now()->startOfMonth()->toDateString();
        $finMes    = now()->endOfMonth()->toDateString();

        $comprasMes = Compra::where('empresa_id', $empresaId)
            ->whereIn('estado', ['recibida'])
            ->whereBetween('fecha_compra', [$inicioMes, $finMes])
            ->sum(DB::raw('total - monto_devuelto'));

        $ventasMes = Venta::where('empresa_id', $empresaId)
            ->where('estado', 'completada')
            ->whereBetween('fecha_venta', [$inicioMes, $finMes])
            ->sum(DB::raw('total - monto_devuelto'));   // neto de devoluciones

        // Ventas mes anterior (para variación %)
        $inicioMesAnt = now()->subMonth()->startOfMonth()->toDateString();
        $finMesAnt    = now()->subMonth()->endOfMonth()->toDateString();

        $ventasMesAnterior = Venta::where('empresa_id', $empresaId)
            ->where('estado', 'completada')
            ->whereBetween('fecha_venta', [$inicioMesAnt, $finMesAnt])
            ->sum(DB::raw('total - monto_devuelto'));

        // La variación se compara contra los MISMOS días del mes anterior (1 al día de hoy),
        // no contra el mes anterior completo: si no, cada inicio de mes sale cerca de −100%.
        $mismoDiaMesAnt = now()->subMonthNoOverflow()->toDateString();
        $ventasMesAnteriorAlDia = Venta::where('empresa_id', $empresaId)
            ->where('estado', 'completada')
            ->whereBetween('fecha_venta', [$inicioMesAnt, $mismoDiaMesAnt])
            ->sum(DB::raw('total - monto_devuelto'));

        $variacionVentas = $ventasMesAnteriorAlDia > 0
            ? round((((float) $ventasMes - (float) $ventasMesAnteriorAlDia) / (float) $ventasMesAnteriorAlDia) * 100, 1)
            : null;

        // Margen bruto del mes (ventas - costo de lo vendido)
        $costoVentasMes = DB::table('detalle_ventas as dv')
            ->join('ventas as v', 'dv.venta_id', '=', 'v.id')
            ->where('v.empresa_id', $empresaId)
            ->where('v.estado', 'completada')
            ->whereBetween('v.fecha_venta', [$inicioMes, $finMes])
            ->sum(DB::raw('dv.cantidad * dv.costo_unitario'));

        // Lo devuelto por clientes no cuenta como costo de lo vendido
        $costoDevueltoMes = DB::table('detalle_devoluciones_venta as dd')
            ->join('detalle_ventas as dv', 'dd.detalle_venta_id', '=', 'dv.id')
            ->join('ventas as v', 'dv.venta_id', '=', 'v.id')
            ->where('v.empresa_id', $empresaId)
            ->where('v.estado', 'completada')
            ->whereBetween('v.fecha_venta', [$inicioMes, $finMes])
            ->sum(DB::raw('dd.cantidad * dv.costo_unitario'));
        $costoVentasMes = (float) $costoVentasMes - (float) $costoDevueltoMes;

        // El margen se calcula sobre la venta sin ISV ni envío (el ISV es de la SAR),
        // neta de descuentos y de devoluciones
        $baseVentasMes = (float) Venta::where('empresa_id', $empresaId)
            ->where('estado', 'completada')
            ->whereBetween('fecha_venta', [$inicioMes, $finMes])
            ->sum(DB::raw('subtotal - descuento'));
        $baseDevueltaMes = (float) DB::table('devoluciones_venta as d')
            ->join('ventas as v', 'd.venta_id', '=', 'v.id')
            ->where('v.empresa_id', $empresaId)
            ->where('v.estado', 'completada')
            ->whereBetween('v.fecha_venta', [$inicioMes, $finMes])
            ->sum('d.subtotal');
        $baseNetaMes = $baseVentasMes - $baseDevueltaMes;

        $margenBruto = $baseNetaMes - (float) $costoVentasMes;
        $margenPct   = $baseNetaMes > 0
            ? round($margenBruto / $baseNetaMes * 100, 1)
            : 0;

        // Valor del inventario actual (stock × costo)
        $valorInventario = DB::table('existencias as e')
            ->join('productos as p', 'e.producto_id', '=', 'p.id')
            ->where('p.empresa_id', $empresaId)
            ->where('p.activo', true)
            ->sum(DB::raw('e.cantidad * p.costo'));

        // Compras pendientes
        $comprasPendientes = Compra::where('empresa_id', $empresaId)
            ->where('estado', 'pendiente')
            ->selectRaw('COUNT(*) as cantidad, COALESCE(SUM(total), 0) as monto')
            ->first();

        // Últimas 5 ventas
        $ultimasVentas = Venta::with('cliente')
            ->where('empresa_id', $empresaId)
            ->where('estado', 'completada')
            ->orderByDesc('fecha_venta')
            ->limit(5)
            ->get()
            ->map(fn($v) => [
                'id'          => $v->id,
                'cliente'     => $v->cliente?->nombre ?? 'Consumidor final',
                'total'       => (float) $v->total,
                'fecha_venta' => $v->fecha_venta?->toDateString(),
            ]);

        // Productos con más movimiento (top 5 por cantidad vendida)
        $topProductos = DB::table('detalle_ventas')
            ->join('ventas', 'ventas.id', '=', 'detalle_ventas.venta_id')
            ->join('productos', 'productos.id', '=', 'detalle_ventas.producto_id')
            ->where('ventas.empresa_id', $empresaId)
            ->where('ventas.estado', 'completada')
            ->whereBetween('ventas.fecha_venta', [$inicioMes, $finMes])
            ->leftJoinSub(self::devueltoPorLinea(), 'dev', 'dev.detalle_venta_id', '=', 'detalle_ventas.id')
            ->selectRaw('detalle_ventas.producto_id, productos.nombre, SUM(detalle_ventas.cantidad - COALESCE(dev.cantidad, 0)) as total_vendido')
            ->groupBy('detalle_ventas.producto_id', 'productos.nombre')
            ->havingRaw('SUM(detalle_ventas.cantidad - COALESCE(dev.cantidad, 0)) > 0')
            ->orderByDesc('total_vendido')
            ->limit(5)
            ->get();

        // Gastos del mes y gastos fijos por registrar: solo para quien tiene Finanzas
        // y solo si la empresa usa gastos (si no, null y el dashboard no muestra nada).
        $gastos = null;
        if ($request->user()->tienePermiso($empresaId, 'finanzas')
            && (Gasto::where('empresa_id', $empresaId)->exists() || GastoFijo::where('empresa_id', $empresaId)->where('activo', true)->exists())) {
            $fijos = app(GastoFijoService::class)->estadoDelMes($empresaId, now()->format('Y-m'));
            $gastos = [
                'gastos_mes'         => (float) Gasto::where('empresa_id', $empresaId)->where('anulado', false)
                    ->whereBetween('fecha', [$inicioMes, $finMes])->sum('total'),
                'fijos_vencidos'     => $fijos->where('estado', 'vencido')->count(),
                'fijos_vence_pronto' => $fijos->where('estado', 'vence_pronto')->count(),
                'fijos_pendientes'   => $fijos->where('estado', '!=', 'registrado')->count(),
            ];
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'gastos'  => $gastos,
                'resumen' => [
                    'total_productos'           => $totalProductos,
                    'total_proveedores'         => $totalProveedores,
                    'productos_stock_bajo'      => $productosStockBajo,
                    'compras_mes'               => (float) $comprasMes,
                    'ventas_mes'                => (float) $ventasMes,
                    'ventas_mes_anterior'       => (float) $ventasMesAnterior,
                    'ventas_mes_anterior_al_dia' => (float) $ventasMesAnteriorAlDia,
                    'variacion_ventas_pct'      => $variacionVentas,
                    'margen_bruto_mes'          => $margenBruto,
                    'margen_pct'                => $margenPct,
                    'valor_inventario'          => (float) $valorInventario,
                    'compras_pendientes_count'  => (int) $comprasPendientes->cantidad,
                    'compras_pendientes_monto'  => (float) $comprasPendientes->monto,
                ],
                'ultimas_ventas' => $ultimasVentas,
                'top_productos'  => $topProductos,
            ],
        ]);
    }

    /**
     * Productos activos con información pendiente: sin código (o sin letras/números), sin categoría,
     * sin costo, sin precio de venta o nombre duplicado.
     */
    public function productosPendientes(Request $request): JsonResponse
    {
        $empresaId = $request->integer('empresa_id');

        $productos = Producto::where('empresa_id', $empresaId)
            ->where('activo', true)
            ->withCount('categorias')
            ->withSum('existencias', 'cantidad')
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre', 'costo', 'precio_venta', 'created_at']);

        $normalizar = fn(string $t) => preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($t)));
        $repetidos  = $productos->countBy(fn($p) => $normalizar($p->nombre))->filter(fn($n) => $n > 1);

        $data = $productos->map(function ($p) use ($normalizar, $repetidos) {
            $pendientes = [];
            if (! preg_match('/[a-z0-9]/i', (string) $p->codigo))            $pendientes[] = 'Sin código';
            if ($p->categorias_count === 0)                                  $pendientes[] = 'Sin categoría';
            if ((float) $p->costo <= 0)                                      $pendientes[] = 'Sin costo';
            if ((float) $p->precio_venta <= 0) $pendientes[] = 'Sin precio de venta';
            if ($repetidos->has($normalizar($p->nombre)))                    $pendientes[] = 'Nombre duplicado';

            return [
                'id'         => $p->id,
                'codigo'     => $p->codigo,
                'nombre'     => $p->nombre,
                'pendientes' => $pendientes,
                'stock'      => (float) ($p->existencias_sum_cantidad ?? 0),
                'costo'      => (float) $p->costo,
                'grupo'      => $repetidos->has($normalizar($p->nombre)) ? $normalizar($p->nombre) : null,
                'created_at' => $p->created_at?->toDateString(),
            ];
        })->filter(fn($p) => count($p['pendientes']) > 0)->values();

        return $this->success($data);
    }

    /** Cantidad y monto devuelto por línea de venta. */
    public static function devueltoPorLinea()
    {
        return DB::table('detalle_devoluciones_venta')
            ->selectRaw('detalle_venta_id, SUM(cantidad) as cantidad, SUM(subtotal) as monto')
            ->groupBy('detalle_venta_id');
    }
}
