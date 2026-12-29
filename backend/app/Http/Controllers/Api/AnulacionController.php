<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\SolicitudAnulacionResource;
use App\Models\Empresa;
use App\Models\SolicitudAnulacion;
use App\Services\AnulacionService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Solicitudes de anulación: finanzas y quien aprueba ven todas; quien vende o compra, solo las suyas. */
class AnulacionController extends ApiController
{
    public function __construct(private readonly AnulacionService $anulaciones) {}

    /** ¿La empresa pide aprobación? y cuántas hay pendientes (menú y botones). */
    public function resumen(Request $request): JsonResponse
    {
        $empresaId = $this->empresa($request);
        return $this->success([
            'activo'     => (bool) Empresa::findOrFail($empresaId)->aprobar_anulaciones,
            'tiene_pin'  => (bool) $request->user()->pin_firma,
            'pendientes' => $this->visibles($request, $empresaId)->where('estado', 'pendiente')->count(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $empresaId = $this->empresa($request);
        $request->validate(['estado' => ['nullable', 'in:pendiente,aprobada,rechazada']]);

        $lista = $this->visibles($request, $empresaId)->with(['solicitante:id,nombre', 'aprobador:id,nombre'])
            ->when($request->filled('estado'), fn($q) => $q->where('estado', $request->input('estado')))
            ->orderByDesc('id')->paginate(25);

        return $this->success([
            'solicitudes' => SolicitudAnulacionResource::collection($lista->items()),
            'pagina'      => $lista->currentPage(),
            'paginas'     => $lista->lastPage(),
        ]);
    }

    public function configurar(Request $request): JsonResponse
    {
        $empresaId = $this->empresa($request);
        if (! $request->user()->tienePermiso($empresaId, AnulacionService::PERMISO)) {
            return $this->error('Solo quien aprueba anulaciones puede cambiar esta opción.', 403);
        }
        $activo = $request->validate(['activo' => ['required', 'boolean']])['activo'];
        Empresa::findOrFail($empresaId)->update(['aprobar_anulaciones' => $activo]);
        return $this->success(['activo' => (bool) $activo], $activo ? 'Las anulaciones ahora piden aprobación.' : 'Las anulaciones ya no piden aprobación.');
    }

    public function aprobar(Request $request, SolicitudAnulacion $solicitud): JsonResponse
    {
        $this->verificar($request, $solicitud->empresa_id);
        $pin = $request->validate(['pin' => ['required', 'string', 'max:10']])['pin'];
        return $this->resolver(fn() => $this->anulaciones->aprobar($solicitud, $request->user(), $pin), 'Anulación aprobada.');
    }

    public function rechazar(Request $request, SolicitudAnulacion $solicitud): JsonResponse
    {
        $this->verificar($request, $solicitud->empresa_id);
        $nota = $request->validate(['nota' => ['required', 'string', 'min:3', 'max:500']], ['nota.*' => 'Escribe por qué se rechaza.'])['nota'];
        return $this->resolver(fn() => $this->anulaciones->rechazar($solicitud, $request->user(), $nota), 'Solicitud rechazada.');
    }

    private function resolver(callable $fn, string $mensaje): JsonResponse
    {
        try {
            $fn();
        } catch (DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success(null, $mensaje);
    }

    private function empresa(Request $request): int
    {
        $id = (int) $request->validate(['empresa_id' => ['required', 'integer']])['empresa_id'];
        $this->verificar($request, $id);
        return $id;
    }

    private function visibles(Request $request, int $empresaId)
    {
        $todas = $request->user()->tienePermiso($empresaId, 'finanzas|' . AnulacionService::PERMISO);
        return SolicitudAnulacion::where('empresa_id', $empresaId)
            ->when(! $todas, fn($q) => $q->where('solicitado_por', $request->user()->id));
    }

    private function verificar(Request $request, int $empresaId): void
    {
        abort_unless($request->user()->tienePermiso($empresaId, 'ventas|compras|finanzas|' . AnulacionService::PERMISO), 404);
    }
}
