<?php

namespace App\Http\Controllers\Api;

use App\Models\GastoFijo;
use App\Services\GastoFijoService;
use App\Services\GastoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GastoFijoController extends ApiController
{
    public function __construct(private readonly GastoFijoService $fijos) {}

    /** Estado del mes (?periodo=2026-12, por defecto el actual) y, con ?todos=1, también los desactivados. */
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'periodo'    => ['nullable', 'date_format:Y-m'],
        ]);
        $periodo = $datos['periodo'] ?? today()->format('Y-m');

        $inactivos = $request->boolean('todos')
            ? GastoFijo::with('categoria:id,nombre')->where('empresa_id', $datos['empresa_id'])->where('activo', false)->orderBy('nombre')->get()
                ->map(fn($f) => ['id' => $f->id, 'nombre' => $f->nombre, 'categoria' => $f->categoria?->nombre, 'monto' => $f->monto !== null ? (float) $f->monto : null,
                    'monto_variable' => $f->monto_variable, 'dia_mes' => $f->dia_mes, 'activo' => false] + $f->only(['categoria_gasto_id', 'proveedor_id', 'beneficiario', 'metodo_pago', 'cuenta_bancaria_id', 'tarjeta_credito_id', 'tipo_documento']))
            : [];

        return $this->success([
            'periodo'   => $periodo,
            'fijos'     => $this->fijos->estadoDelMes($datos['empresa_id'], $periodo),
            'inactivos' => $inactivos,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request) + $request->validate(['empresa_id' => ['required', 'integer', 'exists:empresas,id']]);
        try {
            $f = DB::transaction(fn() => $this->fijos->guardar($datos));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->created(['id' => $f->id], "Gasto fijo {$f->nombre} agregado.");
    }

    public function update(Request $request, GastoFijo $gastoFijo): JsonResponse
    {
        abort_unless($request->user()->tienePermiso($gastoFijo->empresa_id, 'finanzas'), 404);
        try {
            DB::transaction(fn() => $this->fijos->guardar($this->validar($request), $gastoFijo));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success(['id' => $gastoFijo->id], 'Gasto fijo actualizado.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'nombre'             => ['required', 'string', 'min:2', 'max:100'],
            'categoria_gasto_id' => ['required', 'integer'],
            'proveedor_id'       => ['nullable', 'integer'],
            'beneficiario'       => ['nullable', 'string', 'max:150'],
            'monto'              => ['nullable', 'numeric', 'min:0'],
            'monto_variable'     => ['boolean'],
            'dia_mes'            => ['required', 'integer', 'min:1', 'max:31'],
            'metodo_pago'        => ['required', Rule::in(GastoService::METODOS)],
            'cuenta_bancaria_id' => ['nullable', 'integer'],
            'tarjeta_credito_id' => ['nullable', 'integer'],
            'tipo_documento'     => ['nullable', Rule::in(GastoService::DOCUMENTOS)],
            'activo'             => ['boolean'],
        ], ['dia_mes.required' => 'Indica qué día del mes se paga.', 'categoria_gasto_id.required' => 'Elige la categoría.']);
    }
}
