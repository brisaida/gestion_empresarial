<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Finanzas\StoreGastoRequest;
use App\Http\Requests\Finanzas\UpdateGastoRequest;
use App\Http\Resources\GastoResource;
use App\Models\CategoriaGasto;
use App\Models\Gasto;
use App\Services\GastoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class GastoController extends ApiController
{
    private const RELACIONES = ['categoria:id,nombre', 'proveedor:id,nombre', 'usuario:id,nombre', 'anuladoPor:id,nombre', 'cuentaBancaria', 'tarjeta'];

    public function __construct(private readonly GastoService $gastos) {}

    public function index(Request $request): JsonResponse
    {
        $data = $this->filtrar($request)
            ->with(self::RELACIONES)
            ->when(! $request->boolean('incluir_anulados'), fn($q) => $q->where('anulado', false))
            ->orderByDesc('fecha')->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return response()->json([
            'success' => true,
            'data'    => GastoResource::collection($data),
            'meta'    => ['total' => $data->total(), 'last_page' => $data->lastPage(), 'current_page' => $data->currentPage()],
        ]);
    }

    /** Totales del período (sin anulados) por categoría y por método de pago. */
    public function resumen(Request $request): JsonResponse
    {
        $base = fn() => $this->filtrar($request)->where('anulado', false);

        $porCategoria = $base()->join('categorias_gasto', 'categorias_gasto.id', '=', 'gastos.categoria_gasto_id')
            ->groupBy('categorias_gasto.id', 'categorias_gasto.nombre')
            ->selectRaw('categorias_gasto.id, categorias_gasto.nombre, SUM(gastos.total) as total, COUNT(*) as cantidad')
            ->orderByDesc('total')->get()
            ->map(fn($r) => ['id' => $r->id, 'nombre' => $r->nombre, 'total' => round((float) $r->total, 2), 'cantidad' => (int) $r->cantidad]);

        $porMetodo = $base()->groupBy('metodo_pago')
            ->selectRaw('metodo_pago, SUM(total) as total')->pluck('total', 'metodo_pago')
            ->map(fn($t) => round((float) $t, 2));

        $tot = $base()->selectRaw('COALESCE(SUM(total), 0) as total, COALESCE(SUM(isv), 0) as isv, COUNT(*) as cantidad')->first();

        return $this->success([
            'total'         => round((float) $tot->total, 2),
            'isv'           => round((float) $tot->isv, 2),
            'cantidad'      => (int) $tot->cantidad,
            'por_categoria' => $porCategoria,
            'por_metodo'    => (object) $porMetodo->all(),
        ]);
    }

    public function store(StoreGastoRequest $request): JsonResponse
    {
        try {
            $gasto = DB::transaction(fn() => $this->gastos->registrar($request->validated(), $request->user()->id));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->created(new GastoResource($gasto->load(self::RELACIONES)), "Gasto {$gasto->numero} registrado.");
    }

    public function show(Request $request, Gasto $gasto): JsonResponse
    {
        $this->verificar($request, $gasto);
        return $this->success(new GastoResource($gasto->load(self::RELACIONES)));
    }

    public function update(UpdateGastoRequest $request, Gasto $gasto): JsonResponse
    {
        $this->verificar($request, $gasto);
        try {
            DB::transaction(fn() => $this->gastos->actualizar($gasto, $request->validated()));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success(new GastoResource($gasto->fresh()->load(self::RELACIONES)), 'Gasto actualizado.');
    }

    public function anular(Request $request, Gasto $gasto): JsonResponse
    {
        $this->verificar($request, $gasto);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255']],
            ['motivo.required' => 'Escribe por qué se anula el gasto.']);
        try {
            DB::transaction(fn() => $this->gastos->anular($gasto, $datos['motivo'], $request->user()->id));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success(new GastoResource($gasto->fresh()->load(self::RELACIONES)), "Gasto {$gasto->numero} anulado.");
    }

    /** Foto o PDF de la factura o recibo. */
    public function adjunto(Request $request, Gasto $gasto): JsonResponse
    {
        $this->verificar($request, $gasto);
        $request->validate(['archivo' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:10240']]);

        if ($gasto->adjunto) Storage::disk('public')->delete($gasto->adjunto);
        $gasto->update(['adjunto' => $request->file('archivo')->store("gastos/{$gasto->empresa_id}", 'public')]);

        return $this->success(new GastoResource($gasto->load(self::RELACIONES)), 'Documento adjuntado.');
    }

    /* ── Categorías ──────────────────────────────────────────────── */
    public function categorias(Request $request): JsonResponse
    {
        $empresaId = $request->validate(['empresa_id' => ['required', 'integer', 'exists:empresas,id']])['empresa_id'];
        $this->gastos->categoriasIniciales($empresaId);

        return $this->success(CategoriaGasto::where('empresa_id', $empresaId)
            ->when(! $request->boolean('todas'), fn($q) => $q->where('activo', true))
            ->orderBy('nombre')->get(['id', 'nombre', 'activo']));
    }

    public function guardarCategoria(Request $request, ?CategoriaGasto $categoria = null): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'nombre'     => ['required', 'string', 'max:100'],
            'activo'     => ['boolean'],
        ]);

        $repetida = CategoriaGasto::where('empresa_id', $datos['empresa_id'])
            ->whereRaw('lower(nombre) = ?', [mb_strtolower(trim($datos['nombre']))])
            ->when($categoria?->exists, fn($q) => $q->whereKeyNot($categoria->id))->exists();
        if ($repetida) return $this->error('Ya existe una categoría con ese nombre.', 422);

        if ($categoria?->exists) {
            abort_unless($categoria->empresa_id === (int) $datos['empresa_id'], 404);
            $categoria->update(['nombre' => trim($datos['nombre']), 'activo' => $datos['activo'] ?? $categoria->activo]);
            return $this->success($categoria->only(['id', 'nombre', 'activo']), 'Categoría actualizada.');
        }

        $categoria = CategoriaGasto::create(['empresa_id' => $datos['empresa_id'], 'nombre' => trim($datos['nombre']), 'activo' => $datos['activo'] ?? true]);
        return $this->created($categoria->only(['id', 'nombre', 'activo']), 'Categoría agregada.');
    }

    /* ── Helpers ─────────────────────────────────────────────────── */
    private function filtrar(Request $request): Builder
    {
        $s = trim((string) $request->input('search'));
        return Gasto::query()
            ->where('gastos.empresa_id', $request->integer('empresa_id'))
            ->when($request->filled('fecha_desde'), fn($q) => $q->whereDate('gastos.fecha', '>=', $request->fecha_desde))
            ->when($request->filled('fecha_hasta'), fn($q) => $q->whereDate('gastos.fecha', '<=', $request->fecha_hasta))
            ->when($request->filled('categoria_gasto_id'), fn($q) => $q->where('gastos.categoria_gasto_id', $request->integer('categoria_gasto_id')))
            ->when($request->filled('metodo_pago'), fn($q) => $q->where('gastos.metodo_pago', $request->metodo_pago))
            ->when($request->filled('proveedor_id'), fn($q) => $q->where('gastos.proveedor_id', $request->integer('proveedor_id')))
            ->when($s !== '', function ($q) use ($s) {
                $like = '%' . mb_strtolower($s) . '%';
                $q->where(fn($w) => $w->whereRaw('lower(gastos.numero) like ?', [$like])
                    ->orWhereRaw('lower(gastos.descripcion) like ?', [$like])
                    ->orWhereRaw('lower(gastos.beneficiario) like ?', [$like])
                    ->orWhereRaw('lower(gastos.numero_documento) like ?', [$like])
                    ->orWhereHas('proveedor', fn($p) => $p->whereRaw('lower(nombre) like ?', [$like])));
            });
    }

    private function verificar(Request $request, Gasto $g): void
    {
        abort_unless($request->user()->tienePermiso($g->empresa_id, 'finanzas'), 404);
    }
}
