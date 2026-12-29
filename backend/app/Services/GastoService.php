<?php

namespace App\Services;

use App\Models\CategoriaGasto;
use App\Models\Empresa;
use App\Models\Gasto;
use App\Models\GastoFijo;
use App\Models\Proveedor;
use App\Models\SesionCaja;
use DomainException;

/**
 * Gastos operativos (alquiler, luz, combustible, honorarios…).
 *
 * El pago se refleja solo según el método: efectivo de caja → resta del efectivo esperado
 * de la caja abierta; débito/transferencia/cheque → movimiento en bancos (cuenta elegida o la
 * de pagos por defecto); tarjeta → cargo en la tarjeta de la empresa. Un gasto no se edita
 * en lo que mueve dinero: se anula (con motivo) y se registra de nuevo.
 * Llamar dentro de DB::transaction().
 */
class GastoService
{
    public const METODOS    = ['efectivo', 'debito', 'transferencia', 'cheque', 'tarjeta'];
    public const DOCUMENTOS = ['factura', 'recibo', 'sin_documento'];

    public const CATEGORIAS_INICIALES = [
        'Alquiler', 'Energía eléctrica', 'Agua', 'Teléfono e internet', 'Planilla', 'Combustible',
        'Fletes y transporte', 'Mantenimiento y reparaciones', 'Papelería y útiles', 'Publicidad',
        'Honorarios profesionales', 'Impuestos y tasas municipales', 'Comisiones bancarias', 'Otros',
    ];

    public function __construct(
        private readonly BancoService $bancos,
        private readonly TarjetaService $tarjetas,
    ) {}

    /** Siembra las categorías la primera vez que la empresa entra a gastos. */
    public function categoriasIniciales(int $empresaId): void
    {
        if (CategoriaGasto::where('empresa_id', $empresaId)->exists()) return;
        foreach (self::CATEGORIAS_INICIALES as $nombre) {
            CategoriaGasto::create(['empresa_id' => $empresaId, 'nombre' => $nombre]);
        }
    }

    /**
     * @param array $d empresa_id, fecha, categoria_gasto_id, proveedor_id|beneficiario, descripcion,
     *                 tipo_documento, numero_documento?, cai?, rtn?, total, isv?, metodo_pago,
     *                 desde_caja?, cuenta_bancaria_id?, tarjeta_credito_id?, referencia?, observaciones?
     */
    public function registrar(array $d, int $usuarioId): Gasto
    {
        $empresaId = (int) $d['empresa_id'];
        $metodo    = $d['metodo_pago'];

        $categoria = CategoriaGasto::where('empresa_id', $empresaId)->find($d['categoria_gasto_id']);
        if (! $categoria) throw new DomainException('La categoría no pertenece a esta empresa.');
        if (! $categoria->activo) throw new DomainException("La categoría {$categoria->nombre} está desactivada.");

        $proveedor = null;
        if (! empty($d['proveedor_id'])) {
            $proveedor = Proveedor::where('empresa_id', $empresaId)->find($d['proveedor_id']);
            if (! $proveedor) throw new DomainException('El proveedor no pertenece a esta empresa.');
        }

        $total = round((float) $d['total'], 2);
        $isv   = round((float) ($d['isv'] ?? 0), 2);
        if ($total <= 0) throw new DomainException('El total debe ser mayor que cero.');
        if ($isv < 0 || $isv >= $total) throw new DomainException('El ISV debe ser menor que el total.');

        $tipoDoc   = $d['tipo_documento'] ?? 'sin_documento';
        $esFactura = $tipoDoc === 'factura';

        $sesionId = null;
        if ($metodo === 'efectivo' && ($d['desde_caja'] ?? false)) {
            $sesionId = SesionCaja::where('empresa_id', $empresaId)->where('estado', 'abierta')->value('id');
            if (! $sesionId) throw new DomainException('No hay una caja abierta. Abre la caja o desmarca "Sale de la caja".');
        }

        // Gasto fijo: una sola vez por mes
        $fijoId = $periodo = null;
        if (! empty($d['gasto_fijo_id'])) {
            $fijo = GastoFijo::where('empresa_id', $empresaId)->find($d['gasto_fijo_id']);
            if (! $fijo) throw new DomainException('El gasto fijo no pertenece a esta empresa.');
            $periodo = $d['periodo'] ?? substr((string) ($d['fecha'] ?? today()->toDateString()), 0, 7);
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodo)) throw new DomainException('El mes del gasto fijo no es válido.');
            $ya = Gasto::where('gasto_fijo_id', $fijo->id)->where('periodo', $periodo)->where('anulado', false)->value('numero');
            if ($ya) throw new DomainException("{$fijo->nombre} ya está registrado para ese mes ({$ya}).");
            $fijoId = $fijo->id;
        }

        // Valida antes de crear para que el error salga sin dejar nada a medias
        if ($metodo === TarjetaService::METODO) {
            $this->tarjetas->validar($empresaId, $d['tarjeta_credito_id'] ?? null);
        } elseif (! empty($d['cuenta_bancaria_id'])) {
            $this->bancos->validar($empresaId, (int) $d['cuenta_bancaria_id']);
        }

        $gasto = Gasto::create([
            'empresa_id'         => $empresaId,
            'usuario_id'         => $usuarioId,
            'numero'             => $this->siguienteNumero($empresaId),
            'fecha'              => $d['fecha'] ?? today()->toDateString(),
            'categoria_gasto_id' => $categoria->id,
            'proveedor_id'       => $proveedor?->id,
            'beneficiario'       => $proveedor ? null : ($d['beneficiario'] ?? null),
            'descripcion'        => $d['descripcion'],
            'tipo_documento'     => $tipoDoc,
            'numero_documento'   => $tipoDoc === 'sin_documento' ? null : ($d['numero_documento'] ?? null),
            'cai'                => $esFactura ? ($d['cai'] ?? null) : null,
            'rtn'                => $esFactura ? ($d['rtn'] ?? $proveedor?->rtn) : null,
            'subtotal'           => round($total - $isv, 2),
            'isv'                => $isv,
            'total'              => $total,
            'metodo_pago'        => $metodo,
            'sesion_caja_id'     => $sesionId,
            'tarjeta_credito_id' => $metodo === TarjetaService::METODO ? $d['tarjeta_credito_id'] : null,
            'referencia'         => $d['referencia'] ?? null,
            'observaciones'      => $d['observaciones'] ?? null,
            'gasto_fijo_id'      => $fijoId,
            'periodo'            => $periodo,
        ]);

        $this->bancos->registrarGasto($gasto, $d['cuenta_bancaria_id'] ?? null, $usuarioId);
        $this->tarjetas->cargarGasto($gasto, $usuarioId);

        return $gasto;
    }

    /** Datos que no mueven dinero: se pueden corregir sin anular. */
    public function actualizar(Gasto $g, array $d): Gasto
    {
        if ($g->anulado) throw new DomainException('El gasto está anulado.');

        if (isset($d['categoria_gasto_id'])) {
            $cat = CategoriaGasto::where('empresa_id', $g->empresa_id)->find($d['categoria_gasto_id']);
            if (! $cat) throw new DomainException('La categoría no pertenece a esta empresa.');
        }
        if (! empty($d['proveedor_id'])) {
            if (! Proveedor::where('empresa_id', $g->empresa_id)->whereKey($d['proveedor_id'])->exists()) {
                throw new DomainException('El proveedor no pertenece a esta empresa.');
            }
            $d['beneficiario'] = null;
        }

        $tipo = $d['tipo_documento'] ?? $g->tipo_documento;
        if ($tipo !== 'factura') { $d['cai'] = null; $d['rtn'] = null; }
        if ($tipo === 'sin_documento') $d['numero_documento'] = null;

        $g->update($d);
        return $g;
    }

    public function validarAnular(Gasto $g): void
    {
        if ($g->anulado) throw new DomainException('El gasto ya está anulado.');
    }

    public function anular(Gasto $g, string $motivo, int $usuarioId): Gasto
    {
        $this->validarAnular($g);

        $g->update(['anulado' => true, 'anulado_por' => $usuarioId, 'anulado_at' => now(), 'motivo_anulacion' => $motivo]);
        $this->bancos->anularPor('gasto_id', $g->id);
        $this->tarjetas->anularPorGasto($g);
        return $g;
    }

    /** GAS-000001 correlativo por empresa. */
    private function siguienteNumero(int $empresaId): string
    {
        Empresa::whereKey($empresaId)->lockForUpdate()->first();
        $n = Gasto::where('empresa_id', $empresaId)->count() + 1;
        return 'GAS-' . str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }
}
