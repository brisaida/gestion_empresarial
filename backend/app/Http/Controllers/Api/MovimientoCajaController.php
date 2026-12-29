<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\GastoResource;
use App\Models\CategoriaGasto;
use App\Models\Gasto;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use App\Services\AnulacionService;
use App\Services\GastoService;
use App\Services\MovimientoCajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Gastos, retiros y entradas de efectivo desde la pantalla de Caja (permiso ventas o finanzas). */
class MovimientoCajaController extends ApiController
{
    use Concerns\AnulaConAprobacion;

    public function __construct(
        private readonly MovimientoCajaService $caja,
        private readonly AnulacionService $anulaciones,
    ) {}

    public function gasto(Request $request, SesionCaja $sesion): JsonResponse
    {
        $this->verificar($request, $sesion->empresa_id);
        $datos = $request->validate([
            'categoria_gasto_id' => ['required', 'integer'],
            'descripcion'        => ['required', 'string', 'min:3', 'max:255'],
            'total'              => ['required', 'numeric', 'min:0.01'],
            'isv'                => ['nullable', 'numeric', 'min:0'],
            'proveedor_id'       => ['nullable', 'integer'],
            'beneficiario'       => ['nullable', 'string', 'max:150'],
            'tipo_documento'     => ['nullable', Rule::in(GastoService::DOCUMENTOS)],
            'numero_documento'   => ['nullable', 'string', 'max:50'],
            'cai'                => ['nullable', 'string', 'max:60'],
            'rtn'                => ['nullable', 'string', 'max:20'],
            'observaciones'      => ['nullable', 'string', 'max:1000'],
        ], ['categoria_gasto_id.required' => 'Elige la categoría del gasto.', 'descripcion.required' => 'Describe el gasto.']);

        try {
            $g = DB::transaction(fn() => $this->caja->registrarGasto($sesion, $datos, $request->user()->id));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->created(new GastoResource($g->load('categoria:id,nombre')), "Gasto {$g->numero} registrado.");
    }

    public function movimiento(Request $request, SesionCaja $sesion): JsonResponse
    {
        $this->verificar($request, $sesion->empresa_id);
        $datos = $request->validate([
            'concepto'    => ['required', Rule::in(array_keys(MovimientoCajaService::CONCEPTOS))],
            'tipo'        => ['nullable', 'in:entrada,salida'],
            'monto'       => ['required', 'numeric', 'min:0.01'],
            'descripcion' => ['required', 'string', 'min:3', 'max:255'],
        ], ['descripcion.required' => 'Escribe el motivo del movimiento.']);

        try {
            $m = DB::transaction(fn() => $this->caja->registrar($sesion, $datos, $request->user()->id));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->created($m->only(['id', 'tipo', 'concepto', 'monto', 'descripcion']),
            $m->tipo === 'salida' ? 'Retiro registrado.' : 'Entrada registrada.');
    }

    public function anularMovimiento(Request $request, MovimientoCaja $movimiento): JsonResponse
    {
        $this->verificar($request, $movimiento->empresa_id);
        $motivo = $this->motivo($request);
        try {
            DB::transaction(fn() => $this->caja->anular($movimiento, $motivo, $request->user()->id));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success(null, 'Movimiento anulado.');
    }

    public function anularGasto(Request $request, Gasto $gasto): JsonResponse
    {
        $this->verificar($request, $gasto->empresa_id);
        try {
            $this->caja->validarAnularGasto($gasto);
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->anularCon($request, $this->anulaciones, 'gasto', $gasto, "Gasto {$gasto->numero} anulado.", true);
    }

    /** Categorías activas para el selector (siembra las iniciales). */
    public function categorias(Request $request, GastoService $gastos): JsonResponse
    {
        $empresaId = $request->validate(['empresa_id' => ['required', 'integer', 'exists:empresas,id']])['empresa_id'];
        $gastos->categoriasIniciales($empresaId);
        return $this->success(CategoriaGasto::where('empresa_id', $empresaId)->where('activo', true)
            ->orderBy('nombre')->get(['id', 'nombre']));
    }

    private function motivo(Request $request): string
    {
        return $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255']],
            ['motivo.required' => 'Escribe por qué se anula.'])['motivo'];
    }

    private function verificar(Request $request, int $empresaId): void
    {
        abort_unless($request->user()->tienePermiso($empresaId, 'ventas|finanzas'), 404);
    }
}
