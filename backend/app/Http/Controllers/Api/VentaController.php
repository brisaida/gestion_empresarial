<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\StockInsuficienteException;
use App\Http\Requests\Inventory\StoreVentaRequest;
use App\Http\Resources\VentaResource;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\DetalleVenta;
use App\Services\CreditoService;
use App\Services\InventarioService;
use App\Services\NumeracionFacturaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VentaController extends ApiController
{
    public function __construct(
        private readonly InventarioService $inventario,
        private readonly CreditoService $credito,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Venta::with(['cliente', 'bodega'])
            ->where('empresa_id', $request->integer('empresa_id'));

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereLike('numero_factura', "%{$search}%")
                  ->orWhereHas('cliente', fn($c) => $c->whereLike('nombre', "%{$search}%"));
            });
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('condicion')) {
            $query->where('condicion', $request->condicion);
        }

        if ($request->filled('cliente_id')) {
            $query->where('cliente_id', $request->integer('cliente_id'));
        }

        // Estado de pago de ventas al crédito: pendiente (al día), vencida, pagada
        match ($request->input('estado_pago')) {
            'pendiente' => $query->creditoPendiente()->whereDate('fecha_vencimiento', '>=', today()),
            'vencida'   => $query->creditoPendiente()->whereDate('fecha_vencimiento', '<', today()),
            'por_cobrar' => $query->creditoPendiente(),
            'pagada'    => $query->where('condicion', 'credito')->where('estado', '!=', 'cancelada')->where('saldo_pendiente', '<=', 0.004),
            default     => null,
        };

        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha_venta', '>=', $request->fecha_desde);
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha_venta', '<=', $request->fecha_hasta);
        }

        $data = $query->orderByDesc('fecha_venta')->orderByDesc('id')->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data'    => VentaResource::collection($data),
            'meta'    => ['total' => $data->total(), 'last_page' => $data->lastPage(), 'current_page' => $data->currentPage()],
        ]);
    }

    /** Devuelve el siguiente número de factura correlativo para la empresa. */
    public function siguienteNumero(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => NumeracionFacturaService::estado($request->integer('empresa_id')),
        ]);
    }

    public function store(StoreVentaRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $venta = DB::transaction(function () use ($validated, $request) {
                $subtotal    = collect($validated['detalles'])->sum(fn($d) => $d['cantidad'] * $d['precio_unitario']);
                $descuento   = $validated['descuento']   ?? 0;
                $costoEnvio  = $validated['costo_envio'] ?? 0;
                $exonerado   = (bool) ($validated['exonerado'] ?? false);
                // Una venta exonerada no cobra ISV
                $impuesto    = $exonerado ? 0 : ($validated['impuesto'] ?? 0);

                $total = $subtotal - $descuento + $costoEnvio + $impuesto;
                $credito = $this->credito->datosVenta(
                    $validated['empresa_id'], $validated['cliente_id'] ?? null, $total,
                    $validated['fecha_venta'], $validated['condicion'] ?? 'contado', $validated['dias_credito'] ?? null,
                );

                // El número y los datos del CAI siempre los asigna el servidor (rango SAR)
                $fiscal = NumeracionFacturaService::asignar($validated['empresa_id']);

                $venta = Venta::create([
                    'empresa_id'     => $validated['empresa_id'],
                    'cliente_id'     => $validated['cliente_id'] ?? null,
                    'bodega_id'      => $validated['bodega_id'],
                    'usuario_id'     => $request->user()->id,
                    ...$fiscal,
                    'fecha_venta'    => $validated['fecha_venta'],
                    'subtotal'       => $subtotal,
                    'descuento'      => $descuento,
                    'costo_envio'    => $costoEnvio,
                    'impuesto'       => $impuesto,
                    'total'          => $total,
                    'metodo_pago'    => $validated['metodo_pago'] ?? 'efectivo',
                    ...$credito,
                    'exonerado'            => $exonerado,
                    'orden_compra_exenta'  => $exonerado ? ($validated['orden_compra_exenta'] ?? null) : null,
                    'constancia_exonerado' => $exonerado ? ($validated['constancia_exonerado'] ?? null) : null,
                    'registro_sag'         => $exonerado ? ($validated['registro_sag'] ?? null) : null,
                    'estado'         => 'completada',
                ]);

                // Pre-cargar costos de productos regulares
                $productoIds = collect($validated['detalles'])
                    ->whereNotNull('producto_id')->pluck('producto_id')->unique();
                $costos = $productoIds->isNotEmpty()
                    ? Producto::whereIn('id', $productoIds)->pluck('costo', 'id')
                    : collect();

                foreach ($validated['detalles'] as $det) {
                    DetalleVenta::create([
                        'venta_id'        => $venta->id,
                        'producto_id'     => $det['producto_id'],
                        'cantidad'        => $det['cantidad'],
                        'precio_unitario' => $det['precio_unitario'],
                        'costo_unitario'  => $costos[$det['producto_id']] ?? 0,
                        'subtotal'        => $det['cantidad'] * $det['precio_unitario'],
                    ]);
                }

                $venta->load('detalles');
                $this->inventario->procesarVenta($venta, $request->user()->id);
                app(\App\Services\BancoService::class)->registrarVenta($venta, $validated['cuenta_bancaria_id'] ?? null, $request->user()->id);

                return $venta;
            });
        } catch (StockInsuficienteException $e) {
            return response()->json([
                'success'              => false,
                'message'              => $e->getMessage(),
                'faltantes'            => $e->faltantes,
                'bodegas_alternativas' => $e->bodegasAlternativas,
            ], 422);
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $venta->load(['cliente', 'bodega', 'usuario', 'detalles.producto.unidadMedida']);
        return $this->created(new VentaResource($venta));
    }

    public function show(Request $request, Venta $venta): JsonResponse
    {
        abort_unless($request->user()->tienePermiso($venta->empresa_id, 'ventas|finanzas'), 404);
        $venta->load([
            'cliente', 'bodega', 'usuario', 'canceladaPor', 'abonos.usuario',
            'detalles' => fn($q) => $q->withSum('devueltos as cantidad_devuelta', 'cantidad'),
            'detalles.producto.unidadMedida',
            'devoluciones' => fn($q) => $q->orderBy('id'), 'devoluciones.usuario',
        ]);
        return response()->json(['success' => true, 'data' => new VentaResource($venta)]);
    }

    private const METODOS = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'mixto' => 'Mixto'];

    /**
     * Corrige la forma de pago de una venta de contado ya emitida (p. ej. se marcó efectivo y
     * fue transferencia). Rehace el movimiento bancario y deja el cambio y su motivo en la bitácora.
     */
    public function cambiarMetodoPago(Request $request, Venta $venta): JsonResponse
    {
        abort_unless($request->user()->tienePermiso($venta->empresa_id, 'ventas'), 404);

        $validated = $request->validate([
            'metodo_pago'        => ['required', 'string', 'in:' . implode(',', array_keys(self::METODOS))],
            'cuenta_bancaria_id' => ['nullable', 'integer'],
            'motivo'             => ['required', 'string', 'min:3', 'max:500'],
        ], ['motivo.required' => 'Escribe el motivo del cambio.']);

        $banco = app(\App\Services\BancoService::class);
        try {
            $venta = DB::transaction(function () use ($venta, $validated, $request, $banco) {
                $venta = Venta::lockForUpdate()->findOrFail($venta->id);
                if ($venta->estado === 'cancelada') {
                    throw new \DomainException('La venta está cancelada.');
                }
                if ($venta->condicion === 'credito') {
                    throw new \DomainException('Es una venta al crédito: la forma de pago se registra en cada abono.');
                }
                $nuevo = $validated['metodo_pago'];
                $cuentaNueva = $validated['cuenta_bancaria_id'] ?? null;
                if ($nuevo === $venta->metodo_pago && (! $cuentaNueva || $cuentaNueva === $venta->cuenta_bancaria_id)) {
                    throw new \DomainException('La venta ya tiene esa forma de pago.');
                }

                $venta->loadMissing('cuentaBancaria');
                $antes = [
                    'metodo_pago'        => self::METODOS[$venta->metodo_pago] ?? $venta->metodo_pago,
                    'cuenta_bancaria_id' => $venta->cuentaBancaria?->etiqueta(),
                ];
                $metodoAnterior = $antes['metodo_pago'];

                // Una sola fila en la bitácora (con el motivo) en lugar de los eventos automáticos
                \App\Services\BitacoraService::pausar(function () use ($venta, $nuevo, $cuentaNueva, $request, $banco) {
                    $banco->anularPor('venta_id', $venta->id);
                    $venta->update(['metodo_pago' => $nuevo, 'cuenta_bancaria_id' => null]);
                    $banco->registrarVenta($venta, $cuentaNueva, $request->user()->id);
                });

                $venta->refresh()->load('cuentaBancaria');
                app(\App\Services\BitacoraService::class)->registrar(
                    $venta->empresa_id, 'ventas', 'editar',
                    "Venta {$venta->numero_factura}: forma de pago {$metodoAnterior} → " . self::METODOS[$nuevo] . ". Motivo: {$validated['motivo']}",
                    $antes,
                    [
                        'metodo_pago'        => self::METODOS[$nuevo],
                        'cuenta_bancaria_id' => $venta->cuentaBancaria?->etiqueta(),
                        'motivo_cambio'      => $validated['motivo'],
                    ],
                    $venta,
                );
                return $venta;
            });
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $venta->load(['cliente', 'bodega']);
        return $this->success(new VentaResource($venta), 'Forma de pago actualizada.');
    }

    public function cancelar(Request $request, Venta $venta): JsonResponse
    {
        abort_unless($request->user()->tienePermiso($venta->empresa_id, 'ventas'), 404);

        if ($venta->estado === 'cancelada') {
            return $this->error('La venta ya está cancelada.', 409);
        }
        $motivo = $request->validate(
            ['motivo' => ['required', 'string', 'min:3', 'max:500']],
            ['motivo.required' => 'Escribe el motivo de la cancelación.'],
        )['motivo'];

        try {
            DB::transaction(function () use ($venta, $request, $motivo) {
                $venta = Venta::lockForUpdate()->findOrFail($venta->id);
                if ($venta->estado === 'cancelada') {
                    throw new \DomainException('La venta ya está cancelada.');
                }
                $this->credito->alCancelarVenta($venta);
                $venta->estado             = 'cancelada';
                $venta->cancelada_por      = $request->user()->id;
                $venta->cancelada_at       = now();
                $venta->motivo_cancelacion = $motivo;
                $venta->save();

                // Lo vendido vuelve a la bodega de donde salió
                $this->inventario->revertirVenta($venta, $request->user()->id);
                app(\App\Services\BancoService::class)->anularPor('venta_id', $venta->id);
            });
            $venta->refresh();
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return response()->json(['success' => true, 'message' => 'Venta cancelada. El stock volvió a la bodega.', 'data' => new VentaResource($venta)]);
    }
}
