<?php

namespace App\Services;

use App\Exceptions\StockInsuficienteException;
use App\Models\Bodega;
use App\Models\Existencia;
use App\Models\MovimientoInventario;
use App\Models\DetalleMovimientoInventario;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;

class InventarioService
{
    /**
     * Registra un movimiento y ajusta existencias atómicamente.
     *
     * @param array $cabecera  Campos de movimientos_inventario
     * @param array $detalles  Array de ['producto_id', 'cantidad', 'costo_unitario', 'lote', ...]
     */
    public function registrarMovimiento(array $cabecera, array $detalles): MovimientoInventario
    {
        return DB::transaction(function () use ($cabecera, $detalles) {
            $movimiento = MovimientoInventario::create($cabecera);

            foreach ($detalles as $det) {
                $cantidad = abs((float) $det['cantidad']);

                DetalleMovimientoInventario::create([
                    'movimiento_inventario_id' => $movimiento->id,
                    'producto_id'              => $det['producto_id'],
                    'cantidad'                 => $cantidad,
                    'costo_unitario'           => $det['costo_unitario'] ?? 0,
                    'costo_total'              => $cantidad * ($det['costo_unitario'] ?? 0),
                    'lote'                     => $det['lote'] ?? null,
                    'fecha_vencimiento'        => $det['fecha_vencimiento'] ?? null,
                    'numero_serie'             => $det['numero_serie'] ?? null,
                ]);

                $this->ajustarExistencia(
                    empresaId:  $cabecera['empresa_id'],
                    bodegaId:   $cabecera['bodega_id'],
                    productoId: $det['producto_id'],
                    cantidad:   $cantidad,
                    tipo:       $cabecera['tipo_movimiento'],
                    lote:       $det['lote'] ?? null,
                    vencimiento: $det['fecha_vencimiento'] ?? null,
                    serie:      $det['numero_serie'] ?? null,
                );
            }

            return $movimiento->load('detalles.producto');
        });
    }

    private function ajustarExistencia(
        int $empresaId,
        ?int $bodegaId,
        int $productoId,
        float $cantidad,
        string $tipo,
        ?string $lote,
        ?string $vencimiento,
        ?string $serie,
    ): void {
        $existencia = Existencia::firstOrCreate(
            [
                'empresa_id'  => $empresaId,
                'bodega_id'   => $bodegaId,
                'producto_id' => $productoId,
                'lote'        => $lote,
                'numero_serie' => $serie,
            ],
            [
                'fecha_vencimiento'  => $vencimiento,
                'cantidad'           => 0,
                'cantidad_reservada' => 0,
            ]
        );

        $esEntrada = in_array($tipo, ['entrada', 'ajuste_positivo']);

        if ($esEntrada) {
            $existencia->increment('cantidad', $cantidad);
        } else {
            if ($existencia->cantidad < $cantidad) {
                throw new \DomainException(
                    "Stock insuficiente para el producto ID {$productoId}. "
                    . "Disponible: {$existencia->cantidad}, requerido: {$cantidad}."
                );
            }
            $existencia->decrement('cantidad', $cantidad);
        }
    }

    /**
     * Procesa una compra recibida: crea movimiento de entrada y actualiza
     * el costo promedio ponderado de cada producto.
     */
    public function procesarCompra(\App\Models\Compra $compra, int $usuarioId): void
    {
        // Actualizar costo promedio ponderado antes de registrar el movimiento
        foreach ($compra->detalles as $det) {
            $producto = Producto::lockForUpdate()->find($det->producto_id);
            if (! $producto) continue;

            // Stock total actual en toda la empresa (antes de esta entrada)
            $stockActual = Existencia::where('empresa_id', $compra->empresa_id)
                ->where('producto_id', $det->producto_id)
                ->sum('cantidad');

            $costoActual   = (float) $producto->costo;
            $costoNuevo    = (float) $det->costo_unitario;
            $cantidadNueva = (float) $det->cantidad;

            if ($stockActual + $cantidadNueva > 0) {
                $costoPromedio = (($stockActual * $costoActual) + ($cantidadNueva * $costoNuevo))
                               / ($stockActual + $cantidadNueva);

                $producto->update(['costo' => round($costoPromedio, 4)]);
            }
        }

        $detalles = $compra->detalles->map(fn($d) => [
            'producto_id'    => $d->producto_id,
            'cantidad'       => $d->cantidad,
            'costo_unitario' => $d->costo_unitario,
            'lote'           => $d->lote,
            'fecha_vencimiento' => $d->fecha_vencimiento?->toDateString(),
        ])->toArray();

        $this->registrarMovimiento([
            'empresa_id'      => $compra->empresa_id,
            'bodega_id'       => $compra->bodega_id,
            'usuario_id'      => $usuarioId,
            'tipo_movimiento' => 'entrada',
            'tipo_referencia' => 'compra',
            'referencia_id'   => $compra->id,
            'numero_documento' => $compra->numero_factura,
            'fecha'           => $compra->fecha_compra,
            'observaciones'   => "Recepción de compra #{$compra->id}",
        ], $detalles);
    }

    /**
     * Al recibir una compra: aplica los precios de venta que se eligieron al registrarla.
     * Devuelve cuántos productos cambiaron de precio (la bitácora registra cada cambio).
     */
    public function aplicarPreciosDeCompra(\App\Models\Compra $compra): int
    {
        $cambiados = 0;
        foreach ($compra->detalles->whereNotNull('precio_venta_nuevo') as $det) {
            $producto = Producto::find($det->producto_id);
            $nuevo = round((float) $det->precio_venta_nuevo, 2);
            if (! $producto || $nuevo <= 0 || abs((float) $producto->precio_venta - $nuevo) < 0.005) continue;
            $producto->update(['precio_venta' => $nuevo]);
            $cambiados++;
        }
        return $cambiados;
    }

    /**
     * Procesa una venta: crea movimiento de salida por cada línea con producto.
     */
    public function procesarVenta(\App\Models\Venta $venta, int $usuarioId): void
    {
        $detalles   = [];
        $requeridos = []; // producto_id => cantidad total acumulada

        foreach ($venta->detalles as $d) {
            if ($d->producto_id) {
                $qty = (float) $d->cantidad;
                $detalles[] = [
                    'producto_id'    => $d->producto_id,
                    'cantidad'       => $qty,
                    'costo_unitario' => (float) $d->costo_unitario,
                ];
                $requeridos[$d->producto_id] = ($requeridos[$d->producto_id] ?? 0.0) + $qty;
            }
        }

        // Artículos libres (sin producto) no mueven inventario
        if (empty($detalles)) return;

        $this->validarStockDisponible($venta->empresa_id, $venta->bodega_id, $requeridos);

        $this->registrarMovimiento([
            'empresa_id'      => $venta->empresa_id,
            'bodega_id'       => $venta->bodega_id,
            'usuario_id'      => $usuarioId,
            'tipo_movimiento' => 'salida',
            'tipo_referencia' => 'venta',
            'referencia_id'   => $venta->id,
            'numero_documento' => $venta->numero_factura,
            'fecha'           => $venta->fecha_venta,
            'observaciones'   => "Despacho de venta #{$venta->id}",
        ], $detalles);
    }

    /**
     * Devuelve al inventario lo que despachó una venta (al cancelarla).
     * Repite exactamente las salidas registradas: misma bodega, producto, lote y serie.
     * Si ya se devolvió, no hace nada.
     *
     * @return float unidades devueltas (0 si no había nada que devolver)
     */
    public function revertirVenta(\App\Models\Venta $venta, int $usuarioId): float
    {
        $yaDevuelta = MovimientoInventario::where('tipo_referencia', 'cancelacion_venta')
            ->where('referencia_id', $venta->id)->exists();
        if ($yaDevuelta) return 0;

        $salidas = MovimientoInventario::with('detalles')
            ->where('tipo_referencia', 'venta')
            ->where('referencia_id', $venta->id)
            ->where('tipo_movimiento', 'salida')
            ->get();

        $total = 0.0;
        foreach ($salidas as $mov) {
            if ($mov->detalles->isEmpty()) continue;

            $this->registrarMovimiento([
                'empresa_id'       => $mov->empresa_id,
                'bodega_id'        => $mov->bodega_id,
                'usuario_id'       => $usuarioId,
                'tipo_movimiento'  => 'entrada',
                'tipo_referencia'  => 'cancelacion_venta',
                'referencia_id'    => $venta->id,
                'numero_documento' => $venta->numero_factura,
                'fecha'            => today()->toDateString(),
                'observaciones'    => "Devolución por cancelación de la venta {$venta->numero_factura}",
            ], $mov->detalles->map(fn($d) => [
                'producto_id'       => $d->producto_id,
                'cantidad'          => (float) $d->cantidad,
                'costo_unitario'    => (float) $d->costo_unitario,
                'lote'              => $d->lote,
                'fecha_vencimiento' => $d->fecha_vencimiento,
                'numero_serie'      => $d->numero_serie,
            ])->all());

            $total += (float) $mov->detalles->sum('cantidad');
        }

        return $total;
    }

    private function validarStockDisponible(int $empresaId, int $bodegaId, array $requeridos): void
    {
        if (empty($requeridos)) return;

        $productoIds = array_keys($requeridos);

        $nombres = Producto::whereIn('id', $productoIds)->pluck('nombre', 'id');

        $existencias = Existencia::where('empresa_id', $empresaId)
            ->where('bodega_id', $bodegaId)
            ->whereIn('producto_id', $productoIds)
            ->groupBy('producto_id')
            ->selectRaw('producto_id, SUM(cantidad) as total')
            ->pluck('total', 'producto_id');

        $faltantes = [];
        $errores   = [];
        foreach ($requeridos as $productoId => $cantRequerida) {
            $disponible = (float) ($existencias[$productoId] ?? 0);
            if ($disponible < $cantRequerida) {
                $nombre      = $nombres[$productoId] ?? "Producto #$productoId";
                $faltantes[] = [
                    'producto_id' => $productoId,
                    'nombre'      => $nombre,
                    'disponible'  => $disponible,
                    'requerido'   => (float) $cantRequerida,
                ];
                $errores[] = "• {$nombre}: disponible " . number_format($disponible, 3, '.', '')
                           . ", requerido " . number_format($cantRequerida, 3, '.', '');
            }
        }

        if (empty($faltantes)) return;

        // Buscar bodegas alternativas que tengan stock suficiente para TODOS los productos
        $bodegasAlternativas = [];
        $otrasBodegas = Bodega::where('empresa_id', $empresaId)
            ->where('id', '!=', $bodegaId)
            ->where('activo', true)
            ->get(['id', 'nombre']);

        foreach ($otrasBodegas as $bodega) {
            $existAlt = Existencia::where('empresa_id', $empresaId)
                ->where('bodega_id', $bodega->id)
                ->whereIn('producto_id', $productoIds)
                ->groupBy('producto_id')
                ->selectRaw('producto_id, SUM(cantidad) as total')
                ->pluck('total', 'producto_id');

            $satisface = true;
            foreach ($requeridos as $productoId => $cantRequerida) {
                if ((float) ($existAlt[$productoId] ?? 0) < (float) $cantRequerida) {
                    $satisface = false;
                    break;
                }
            }

            if ($satisface) {
                $bodegasAlternativas[] = ['id' => $bodega->id, 'nombre' => $bodega->nombre];
            }
        }

        throw new StockInsuficienteException(
            "Stock insuficiente para completar la venta:\n" . implode("\n", $errores),
            $faltantes,
            $bodegasAlternativas,
        );
    }

    /**
     * Procesa una transferencia: salida en bodega origen, entrada en bodega destino.
     */
    public function procesarTransferencia(\App\Models\Transferencia $transferencia, int $usuarioId): void
    {
        $detalles = $transferencia->detalles->map(fn($d) => [
            'producto_id'      => $d->producto_id,
            'cantidad'         => $d->cantidad,
            'costo_unitario'   => 0,
            'lote'             => $d->lote,
            'fecha_vencimiento' => $d->fecha_vencimiento?->toDateString(),
            'numero_serie'     => $d->numero_serie,
        ])->toArray();

        $base = [
            'empresa_id'  => $transferencia->empresa_id,
            'usuario_id'  => $usuarioId,
            'fecha'       => $transferencia->fecha_transferencia,
            'tipo_referencia' => 'transferencia',
            'referencia_id'   => $transferencia->id,
        ];

        $this->registrarMovimiento(array_merge($base, [
            'bodega_id'       => $transferencia->bodega_origen_id,
            'tipo_movimiento' => 'salida',
            'observaciones'   => "Transferencia salida #{$transferencia->id}",
        ]), $detalles);

        $this->registrarMovimiento(array_merge($base, [
            'bodega_id'       => $transferencia->bodega_destino_id,
            'tipo_movimiento' => 'entrada',
            'observaciones'   => "Transferencia entrada #{$transferencia->id}",
        ]), $detalles);
    }

    /**
     * Costo resultante al unir dos productos: promedio ponderado por stock.
     * Si uno no tiene costo se toma el del otro.
     */
    public static function costoUnion(float $stockOrigen, float $costoOrigen, float $stockDestino, float $costoDestino): float
    {
        if ($costoOrigen <= 0) return $costoDestino;
        if ($costoDestino <= 0) return $costoOrigen;
        $stockTotal = $stockOrigen + $stockDestino;
        if ($stockTotal <= 0) return $costoDestino;

        return round((($stockOrigen * $costoOrigen) + ($stockDestino * $costoDestino)) / $stockTotal, 4);
    }

    /**
     * Une un producto duplicado ($origen) en el que se conserva ($destino):
     * pasa las existencias por bodega con ajustes (quedan en el kárdex),
     * recalcula el costo promedio, completa los datos vacíos del destino y
     * desactiva el origen. El historial de documentos no se modifica.
     */
    public function unirProductos(Producto $origen, Producto $destino, int $usuarioId): array
    {
        if ($origen->id === $destino->id) {
            throw new \DomainException('No se puede unir un producto consigo mismo.');
        }
        if ($origen->empresa_id !== $destino->empresa_id) {
            throw new \DomainException('Los productos pertenecen a empresas distintas.');
        }
        if (! $origen->activo || ! $destino->activo) {
            throw new \DomainException('Ambos productos deben estar activos.');
        }

        return DB::transaction(function () use ($origen, $destino, $usuarioId) {
            $existencias = Existencia::where('producto_id', $origen->id)
                ->where('cantidad', '>', 0)
                ->lockForUpdate()
                ->get();

            if ($existencias->sum('cantidad_reservada') > 0) {
                throw new \DomainException("{$origen->nombre} tiene unidades reservadas; libéralas antes de unir.");
            }

            $stockOrigen  = (float) $existencias->sum('cantidad');
            $stockDestino = (float) Existencia::where('producto_id', $destino->id)->sum('cantidad');
            $costoOrigen  = (float) $origen->costo;
            $costoFinal   = self::costoUnion($stockOrigen, $costoOrigen, $stockDestino, (float) $destino->costo);

            $nombreOrigen  = $origen->nombre . ($origen->codigo ? " ({$origen->codigo})" : '');
            $nombreDestino = $destino->nombre . ($destino->codigo ? " ({$destino->codigo})" : '');
            $nota = "Unión de producto duplicado: {$nombreOrigen} → {$nombreDestino}";

            foreach ($existencias->groupBy(fn($e) => (string) $e->bodega_id) as $grupo) {
                $base = [
                    'empresa_id'      => $origen->empresa_id,
                    'bodega_id'       => $grupo->first()->bodega_id,
                    'usuario_id'      => $usuarioId,
                    'tipo_referencia' => 'union_producto',
                    'referencia_id'   => $destino->id,
                    'fecha'           => now()->toDateString(),
                    'observaciones'   => $nota,
                ];
                $lineas = fn(int $productoId) => $grupo->map(fn($e) => [
                    'producto_id'       => $productoId,
                    'cantidad'          => (float) $e->cantidad,
                    'costo_unitario'    => $costoOrigen,
                    'lote'              => $e->lote,
                    'fecha_vencimiento' => $e->fecha_vencimiento?->toDateString(),
                    'numero_serie'      => $e->numero_serie,
                ])->all();

                $this->registrarMovimiento($base + ['tipo_movimiento' => 'ajuste_negativo'], $lineas($origen->id));
                $this->registrarMovimiento($base + ['tipo_movimiento' => 'ajuste_positivo'], $lineas($destino->id));
            }

            // Completar en el destino los datos que le falten, tomados del origen
            $cambios = ['costo' => $costoFinal];
            $tieneCodigo = fn($c) => (bool) preg_match('/[a-z0-9]/i', (string) $c);
            $liberarCodigo = false;
            if (! $tieneCodigo($destino->codigo) && $tieneCodigo($origen->codigo)) {
                $cambios['codigo'] = $origen->codigo;
                $liberarCodigo = true; // el código es único por empresa: se libera del origen
            }
            foreach (['codigo_barra', 'descripcion', 'marca_id', 'unidad_medida_id', 'imagen'] as $campo) {
                if (blank($destino->{$campo}) && filled($origen->{$campo})) {
                    $cambios[$campo] = $origen->{$campo};
                }
            }
            foreach (['precio_venta', 'stock_minimo'] as $campo) {
                if ((float) $destino->{$campo} <= 0 && (float) $origen->{$campo} > 0) {
                    $cambios[$campo] = $origen->{$campo};
                }
            }

            $origen->update(['activo' => false] + ($liberarCodigo ? ['codigo' => null] : []));
            $destino->update($cambios);

            if ($destino->categorias()->count() === 0) {
                $destino->categorias()->sync($origen->categorias()->pluck('categorias.id'));
            }

            return [
                'unidades_pasadas' => $stockOrigen,
                'costo_final'      => $costoFinal,
            ];
        });
    }
}
