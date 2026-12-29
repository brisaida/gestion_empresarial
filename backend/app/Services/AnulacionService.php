<?php

namespace App\Services;

use App\Models\AbonoVenta;
use App\Models\CargoTarjeta;
use App\Models\Compra;
use App\Models\Empresa;
use App\Models\Gasto;
use App\Models\MovimientoBanco;
use App\Models\PagoCompra;
use App\Models\PagoTarjeta;
use App\Models\SolicitudAnulacion;
use App\Models\User;
use App\Models\Venta;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Anulaciones con aprobación: tarjetas, bancos, abonos, pagos a proveedores, gastos, ventas y compras.
 *
 * Quién aprueba lo decide el permiso PERMISO del rol, no el nombre del rol.
 * - Empresa sin la opción activada: se anula directo.
 * - Con la opción activada: quien tiene el permiso anula con su PIN; los demás dejan una
 *   solicitud pendiente, que no toca ningún saldo hasta que alguien la apruebe.
 */
class AnulacionService
{
    public const PERMISO = 'aprobar_anulaciones';

    public const MODELOS = [
        'pago_tarjeta'     => PagoTarjeta::class,
        'cargo_tarjeta'    => CargoTarjeta::class,
        'movimiento_banco' => MovimientoBanco::class,
        'abono'            => AbonoVenta::class,
        'pago_proveedor'   => PagoCompra::class,
        'gasto'            => Gasto::class,
        'venta'            => Venta::class,
        'compra'           => Compra::class,
    ];

    public function __construct(
        private readonly TarjetaService $tarjetas,
        private readonly BancoService $bancos,
        private readonly CreditoService $credito,
        private readonly CuentasPorPagarService $cxp,
        private readonly GastoService $gastos,
        private readonly CancelacionService $cancelaciones,
        private readonly AutorizacionService $autorizacion,
    ) {}

    /** @return string 'anulado' o 'pendiente' */
    public function anular(string $tipo, Model $registro, User $usuario, ?string $motivo, ?string $pin): string
    {
        $requiere = (bool) Empresa::findOrFail($registro->empresa_id)->aprobar_anulaciones;
        $aprueba  = $usuario->tienePermiso($registro->empresa_id, self::PERMISO);

        if ($requiere) {
            // Primero lo que no se puede anular, para no pedir motivo ni PIN en vano
            $this->validarAnulable($tipo, $registro);
            $motivo = trim((string) $motivo);
            if (mb_strlen($motivo) < 3) throw new DomainException('Escribe el motivo de la anulación.');
            // Fuera de la transacción: los intentos fallidos deben quedar contados
            if ($aprueba) $this->autorizacion->verificarPin($usuario, (string) $pin);
        }

        return DB::transaction(function () use ($tipo, $registro, $usuario, $motivo, $requiere, $aprueba) {
            $registro = $this->bloquear($tipo, $registro->id);
            if ($this->consultaPendiente($tipo, $registro)->exists()) {
                throw new DomainException('Ya hay una solicitud de anulación pendiente para este registro.');
            }
            if (! $requiere) {
                $this->ejecutar($tipo, $registro, $usuario, (string) $motivo);
                return 'anulado';
            }

            $this->validarAnulable($tipo, $registro);
            SolicitudAnulacion::create([
                'empresa_id'     => $registro->empresa_id,
                'tipo'           => $tipo,
                'registro_id'    => $registro->id,
                'descripcion'    => $this->describir($tipo, $registro),
                'monto'          => $registro->monto ?? $registro->total,
                'moneda'         => $registro instanceof MovimientoBanco ? $registro->cuenta->moneda : 'HNL',
                'fecha_registro' => $registro->fecha ?? $registro->fecha_venta ?? $registro->fecha_compra,
                'motivo'         => $motivo,
                'estado'         => $aprueba ? 'aprobada' : 'pendiente',
                'solicitado_por' => $usuario->id,
                'resuelto_por'   => $aprueba ? $usuario->id : null,
                'resuelto_at'    => $aprueba ? now() : null,
            ]);
            if (! $aprueba) return 'pendiente';

            $this->ejecutar($tipo, $registro, $usuario, $motivo);
            return 'anulado';
        });
    }

    public function aprobar(SolicitudAnulacion $s, User $usuario, string $pin): void
    {
        $this->verificarAprobador($s, $usuario);
        $this->autorizacion->verificarPin($usuario, $pin);

        DB::transaction(function () use ($s, $usuario) {
            $s = $this->tomarPendiente($s);
            $this->ejecutar($s->tipo, $this->bloquear($s->tipo, $s->registro_id), $usuario, $s->motivo);
            $s->update(['estado' => 'aprobada', 'resuelto_por' => $usuario->id, 'resuelto_at' => now()]);
        });
    }

    public function rechazar(SolicitudAnulacion $s, User $usuario, string $nota): void
    {
        $this->verificarAprobador($s, $usuario);

        DB::transaction(function () use ($s, $usuario, $nota) {
            $this->tomarPendiente($s)->update([
                'estado' => 'rechazada', 'resuelto_por' => $usuario->id, 'resuelto_at' => now(), 'nota_resolucion' => $nota,
            ]);
        });
    }

    /**
     * Última solicitud de cada registro, para mostrarla en la lista de movimientos.
     *
     * @param  iterable<int>  $ids
     * @return array<int, array{estado: string, motivo: string, solicitante: ?string, aprobador: ?string, nota: ?string}>
     */
    public function ultimas(string $tipo, iterable $ids): array
    {
        return SolicitudAnulacion::with(['solicitante:id,nombre', 'aprobador:id,nombre'])
            ->where('tipo', $tipo)->whereIn('registro_id', $ids)->orderBy('id')->get()
            ->mapWithKeys(fn($s) => [$s->registro_id => $s->resumen()])->all();
    }

    /* ── Internos ────────────────────────────────────────────────── */
    private function verificarAprobador(SolicitudAnulacion $s, User $usuario): void
    {
        if (! $usuario->tienePermiso($s->empresa_id, self::PERMISO)) {
            throw new DomainException('Tu rol no tiene permiso para aprobar anulaciones.');
        }
    }

    private function tomarPendiente(SolicitudAnulacion $s): SolicitudAnulacion
    {
        $s = SolicitudAnulacion::whereKey($s->id)->lockForUpdate()->firstOrFail();
        if ($s->estado !== 'pendiente') throw new DomainException("La solicitud ya fue {$s->estado}.");
        return $s;
    }

    /** Una transferencia son dos movimientos: se bloquea siempre el primero del grupo para no duplicar solicitudes. */
    private function bloquear(string $tipo, int $id): Model
    {
        $modelo = self::MODELOS[$tipo];
        $r = $modelo::whereKey($id)->lockForUpdate()->firstOrFail();
        if ($r instanceof MovimientoBanco && $r->grupo) {
            MovimientoBanco::where('grupo', $r->grupo)->orderBy('id')->lockForUpdate()->get();
        }
        return $r;
    }

    private function consultaPendiente(string $tipo, Model $r)
    {
        $ids = $r instanceof MovimientoBanco && $r->grupo
            ? MovimientoBanco::where('grupo', $r->grupo)->pluck('id')
            : [$r->id];
        return SolicitudAnulacion::where('tipo', $tipo)->whereIn('registro_id', $ids)->where('estado', 'pendiente');
    }

    private function validarAnulable(string $tipo, Model $r): void
    {
        match ($tipo) {
            'pago_tarjeta'     => $this->tarjetas->validarAnularPago($r),
            'cargo_tarjeta'    => $this->tarjetas->validarAnularCargo($r),
            'movimiento_banco' => $this->bancos->validarAnular($r),
            'abono'            => $this->credito->validarAnularAbono($r),
            'pago_proveedor'   => $this->cxp->validarAnularPago($r),
            'gasto'            => $this->gastos->validarAnular($r),
            'venta'            => $this->cancelaciones->validarVenta($r),
            'compra'           => $this->cancelaciones->validarCompra($r),
        };
    }

    private function ejecutar(string $tipo, Model $r, User $usuario, string $motivo): void
    {
        match ($tipo) {
            'pago_tarjeta'     => $this->tarjetas->anularPago($r, $usuario->id),
            'cargo_tarjeta'    => $this->tarjetas->anularCargo($r),
            'movimiento_banco' => $this->bancos->anularMovimiento($r),
            'abono'            => $this->credito->anularAbono($r, $usuario->id),
            'pago_proveedor'   => $this->cxp->anularPago($r, $usuario->id),
            'gasto'            => $this->gastos->anular($r, $motivo, $usuario->id),
            'venta'            => $this->cancelaciones->cancelarVenta($r, $motivo, $usuario->id),
            'compra'           => $this->cancelaciones->cancelarCompra($r, $motivo, $usuario->id),
        };
    }

    private function describir(string $tipo, Model $r): string
    {
        return match ($tipo) {
            'pago_tarjeta'     => "Pago de tarjeta {$r->tarjeta->etiqueta()}" . ($r->referencia ? " · ref. {$r->referencia}" : ''),
            'cargo_tarjeta'    => "Cargo a {$r->tarjeta->etiqueta()} · {$r->descripcion}",
            'movimiento_banco' => "{$r->cuenta->etiqueta()} · {$r->descripcion}",
            'abono'            => 'Abono a la factura ' . ($r->venta?->numero_factura ?? "#{$r->venta_id}") . ($r->cliente ? " · {$r->cliente->nombre}" : ''),
            'pago_proveedor'   => 'Pago a la factura ' . ($r->compra?->numero_factura ?? "#{$r->compra_id}") . ($r->proveedor ? " · {$r->proveedor->nombre}" : ''),
            'gasto'            => "Gasto {$r->numero} · {$r->descripcion}",
            'venta'            => 'Venta ' . ($r->numero_factura ?? "#{$r->id}") . ' · ' . ($r->cliente?->nombre ?? 'Consumidor final'),
            'compra'           => 'Compra ' . ($r->numero_factura ?? "#{$r->id}") . ($r->proveedor ? " · {$r->proveedor->nombre}" : ''),
        };
    }
}
