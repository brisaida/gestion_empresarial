<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReporteController extends ApiController
{
    public function ingresos(Request $request): JsonResponse
    {
        $empresaId  = $request->integer('empresa_id');
        $desde      = $request->input('fecha_desde', now()->subDays(29)->toDateString());
        $hasta      = $request->input('fecha_hasta', now()->toDateString());
        $agrupacion = $request->input('agrupacion', 'dia'); // dia | semana | mes

        $trunc = match ($agrupacion) {
            'mes'    => 'month',
            'semana' => 'week',
            default  => 'day',
        };

        $filas = DB::table('ventas')
            ->selectRaw("DATE_TRUNC('{$trunc}', fecha_venta::date) as periodo, SUM(total - monto_devuelto) as total, COUNT(*) as cantidad,
                SUM(CASE WHEN condicion = 'credito' THEN total - monto_devuelto ELSE 0 END) as credito")
            ->where('empresa_id', $empresaId)
            ->where('estado', 'completada')
            ->whereDate('fecha_venta', '>=', $desde)
            ->whereDate('fecha_venta', '<=', $hasta)
            ->groupByRaw("DATE_TRUNC('{$trunc}', fecha_venta::date)")
            ->orderBy('periodo')
            ->get()
            ->map(fn ($r) => [
                'periodo'  => substr($r->periodo, 0, 10),
                'total'    => (float) $r->total,
                'cantidad' => (int) $r->cantidad,
                'credito'  => round((float) $r->credito, 2),
            ]);

        $resumen = DB::table('ventas')
            ->where('empresa_id', $empresaId)
            ->where('estado', 'completada')
            ->whereDate('fecha_venta', '>=', $desde)
            ->whereDate('fecha_venta', '<=', $hasta)
            ->selectRaw("COALESCE(SUM(total - monto_devuelto), 0) as total, COUNT(*) as cantidad,
                COALESCE(SUM(CASE WHEN condicion = 'credito' THEN total - monto_devuelto ELSE 0 END), 0) as credito")
            ->first();

        return response()->json([
            'success' => true,
            'data'    => [
                'filas'   => $filas,
                'resumen' => [
                    'total'    => (float) $resumen->total,
                    'cantidad' => (int) $resumen->cantidad,
                    'credito'  => round((float) $resumen->credito, 2),
                    'promedio' => $resumen->cantidad > 0
                        ? round((float) $resumen->total / $resumen->cantidad, 2)
                        : 0,
                ],
            ],
        ]);
    }

    public function topProductos(Request $request): JsonResponse
    {
        $empresaId = $request->integer('empresa_id');
        $desde     = $request->input('fecha_desde', now()->subDays(29)->toDateString());
        $hasta     = $request->input('fecha_hasta', now()->toDateString());
        $limit     = min($request->integer('limit', 10), 200);

        $productos = DB::table('detalle_ventas as dv')
            ->join('ventas as v', 'dv.venta_id', '=', 'v.id')
            ->join('productos as p', 'dv.producto_id', '=', 'p.id')
            ->leftJoinSub(DashboardController::devueltoPorLinea(), 'dev', 'dev.detalle_venta_id', '=', 'dv.id')
            ->selectRaw('p.id, p.nombre, p.codigo, SUM(dv.cantidad - COALESCE(dev.cantidad, 0)) as total_unidades, SUM(dv.subtotal - COALESCE(dev.monto, 0)) as total_monto')
            ->where('v.empresa_id', $empresaId)
            ->where('v.estado', 'completada')
            ->whereDate('v.fecha_venta', '>=', $desde)
            ->whereDate('v.fecha_venta', '<=', $hasta)
            ->groupBy('p.id', 'p.nombre', 'p.codigo')
            ->havingRaw('SUM(dv.cantidad - COALESCE(dev.cantidad, 0)) > 0')
            ->orderByDesc('total_monto')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'producto_id'    => $r->id,
                'nombre'         => $r->nombre,
                'codigo'         => $r->codigo,
                'total_unidades' => (float) $r->total_unidades,
                'total_monto'    => (float) $r->total_monto,
            ]);

        return response()->json([
            'success' => true,
            'data'    => $productos,
        ]);
    }

    public function inventario(Request $request): JsonResponse
    {
        $empresaId = $request->integer('empresa_id');

        $datos = DB::table('existencias as e')
            ->join('productos as p', 'e.producto_id', '=', 'p.id')
            ->where('p.empresa_id', $empresaId)
            ->where('p.activo', true)
            ->selectRaw('p.id, p.nombre, p.codigo, p.costo, SUM(e.cantidad) as stock_total, SUM(e.cantidad * p.costo) as valor_total')
            ->groupBy('p.id', 'p.nombre', 'p.codigo', 'p.costo')
            ->having(DB::raw('SUM(e.cantidad)'), '>', 0)
            ->orderBy('p.nombre')
            ->get();

        // Un producto puede tener varias categorías (tabla producto_categorias): se listan separadas por coma
        $categorias = DB::table('producto_categorias as pc')
            ->join('categorias as c', 'pc.categoria_id', '=', 'c.id')
            ->whereIn('pc.producto_id', $datos->pluck('id'))
            ->orderBy('c.nombre')
            ->get(['pc.producto_id', 'c.nombre'])
            ->groupBy('producto_id')
            ->map(fn($filas) => $filas->pluck('nombre')->implode(', '));

        $datos = $datos->map(fn ($r) => [
            'producto_id' => $r->id,
            'nombre'      => $r->nombre,
            'codigo'      => $r->codigo,
            'categoria'   => $categorias[$r->id] ?? '',
            'costo'       => (float) $r->costo,
            'stock_total' => (float) $r->stock_total,
            'valor_total' => (float) $r->valor_total,
        ])->values();

        return response()->json(['success' => true, 'data' => $datos]);
    }
}
