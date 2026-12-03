<?php

namespace App\Services;

use App\Models\CategoriaGasto;
use App\Models\Gasto;
use App\Models\GastoFijo;
use App\Models\Proveedor;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;

/**
 * Gastos fijos: recordatorios mensuales. No generan gastos solos; dicen cuáles faltan
 * registrar en el mes (pendiente · vence pronto · vencido) y cuáles ya se registraron.
 */
class GastoFijoService
{
    /** Días antes del vencimiento en que se avisa "vence pronto". */
    public const AVISO_DIAS = 5;

    public function __construct(
        private readonly BancoService $bancos,
        private readonly TarjetaService $tarjetas,
    ) {}

    public function guardar(array $d, ?GastoFijo $fijo = null): GastoFijo
    {
        $empresaId = $fijo?->empresa_id ?? (int) $d['empresa_id'];

        if (! CategoriaGasto::where('empresa_id', $empresaId)->whereKey($d['categoria_gasto_id'])->exists()) {
            throw new DomainException('La categoría no pertenece a esta empresa.');
        }
        if (! empty($d['proveedor_id']) && ! Proveedor::where('empresa_id', $empresaId)->whereKey($d['proveedor_id'])->exists()) {
            throw new DomainException('El proveedor no pertenece a esta empresa.');
        }

        $metodo   = $d['metodo_pago'];
        $variable = (bool) ($d['monto_variable'] ?? false);
        if (! $variable && ! ((float) ($d['monto'] ?? 0) > 0)) {
            throw new DomainException('Escribe el monto o marca que es variable (cambia cada mes).');
        }
        $tarjetaId = $metodo === TarjetaService::METODO ? ($d['tarjeta_credito_id'] ?? null) : null;
        $cuentaId  = in_array($metodo, ['debito', 'transferencia', 'cheque'], true) ? ($d['cuenta_bancaria_id'] ?? null) : null;
        if ($metodo === TarjetaService::METODO) $this->tarjetas->validar($empresaId, $tarjetaId);
        if ($cuentaId) $this->bancos->validar($empresaId, (int) $cuentaId);

        $datos = [
            'nombre'             => trim($d['nombre']),
            'categoria_gasto_id' => $d['categoria_gasto_id'],
            'proveedor_id'       => $d['proveedor_id'] ?? null,
            'beneficiario'       => empty($d['proveedor_id']) ? ($d['beneficiario'] ?? null) : null,
            'monto'              => $variable ? (isset($d['monto']) && $d['monto'] !== '' ? $d['monto'] : null) : $d['monto'],
            'monto_variable'     => $variable,
            'dia_mes'            => $d['dia_mes'],
            'metodo_pago'        => $metodo,
            'cuenta_bancaria_id' => $cuentaId,
            'tarjeta_credito_id' => $tarjetaId,
            'tipo_documento'     => $d['tipo_documento'] ?? 'factura',
            'activo'             => $d['activo'] ?? $fijo?->activo ?? true,
        ];

        if ($fijo) {
            $fijo->update($datos);
            return $fijo;
        }
        return GastoFijo::create($datos + ['empresa_id' => $empresaId]);
    }

    /**
     * Gastos fijos activos con su estado en el mes (YYYY-MM).
     * estado: registrado · vencido · vence_pronto · pendiente
     */
    public function estadoDelMes(int $empresaId, string $periodo, ?Carbon $hoy = null): Collection
    {
        $hoy = ($hoy ?? today())->copy()->startOfDay();
        $mes = Carbon::createFromFormat('Y-m-d', "{$periodo}-01")->startOfDay();

        $fijos = GastoFijo::with(['categoria:id,nombre', 'proveedor:id,nombre,rtn', 'cuentaBancaria', 'tarjeta'])
            ->where('empresa_id', $empresaId)->where('activo', true)
            ->orderBy('dia_mes')->orderBy('nombre')->get();

        $registrados = Gasto::where('empresa_id', $empresaId)->where('periodo', $periodo)->where('anulado', false)
            ->whereIn('gasto_fijo_id', $fijos->pluck('id'))->get()->keyBy('gasto_fijo_id');

        return $fijos->map(function (GastoFijo $f) use ($mes, $hoy, $registrados) {
            $vence = $mes->copy()->day(min($f->dia_mes, $mes->daysInMonth));
            $g     = $registrados->get($f->id);
            $dias  = (int) $hoy->diffInDays($vence, false);

            $estado = $g ? 'registrado'
                : ($dias < 0 ? 'vencido' : ($dias <= self::AVISO_DIAS ? 'vence_pronto' : 'pendiente'));

            return [
                'id'                 => $f->id,
                'nombre'             => $f->nombre,
                'categoria_gasto_id' => $f->categoria_gasto_id,
                'categoria'          => $f->categoria?->nombre,
                'proveedor_id'       => $f->proveedor_id,
                'proveedor'          => $f->proveedor?->nombre,
                'rtn'                => $f->proveedor?->rtn,
                'beneficiario'       => $f->beneficiario,
                'monto'              => $f->monto !== null ? (float) $f->monto : null,
                'monto_variable'     => $f->monto_variable,
                'dia_mes'            => $f->dia_mes,
                'metodo_pago'        => $f->metodo_pago,
                'cuenta_bancaria_id' => $f->cuenta_bancaria_id,
                'cuenta_bancaria'    => $f->cuentaBancaria?->etiqueta(),
                'tarjeta_credito_id' => $f->tarjeta_credito_id,
                'tarjeta'            => $f->tarjeta?->etiqueta(),
                'tipo_documento'     => $f->tipo_documento,
                'activo'             => $f->activo,
                'vence'              => $vence->toDateString(),
                'dias'               => $dias,
                'estado'             => $estado,
                'gasto'              => $g ? ['id' => $g->id, 'numero' => $g->numero, 'total' => (float) $g->total, 'fecha' => $g->fecha->toDateString()] : null,
            ];
        })->values();
    }
}
