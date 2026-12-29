import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ban, Check, Loader2, X } from 'lucide-react'
import { anulacionesApi } from '@/api/recursos'
import PinInput from '@/components/anulaciones/PinInput'
import Badge from '@/components/ui/Badge'
import Button from '@/components/ui/Button'
import Modal from '@/components/ui/Modal'
import { useToast } from '@/components/ui/Toast'
import { useAnulaciones } from '@/hooks/useAnulaciones'
import { cn, formatDate, getAxiosError } from '@/lib/utils'
import { useAuth } from '@/stores/authStore'
import type { EstadoAnulacion, SolicitudAnulacion } from '@/types'

const fmt = (s: SolicitudAnulacion) => new Intl.NumberFormat('es-HN', { style: 'currency', currency: s.moneda }).format(s.monto)
const ESTADOS: [EstadoAnulacion | '', string][] = [['pendiente', 'Pendientes'], ['aprobada', 'Aprobadas'], ['rechazada', 'Rechazadas'], ['', 'Todas']]
const COLOR = { pendiente: 'yellow', aprobada: 'green', rechazada: 'red' } as const
const TIPO = { pago_tarjeta: 'Pago de tarjeta', cargo_tarjeta: 'Cargo de tarjeta', movimiento_banco: 'Movimiento de banco',
  abono: 'Abono de cliente', pago_proveedor: 'Pago a proveedor', gasto: 'Gasto', venta: 'Venta', compra: 'Compra' }

export default function AnulacionesPage() {
  const { state } = useAuth()
  const empresaId = state.empresaActiva?.id ?? 0
  const { aprueba, activo, cargando } = useAnulaciones()
  const [estado, setEstado] = useState<EstadoAnulacion | ''>('pendiente')
  const [pagina, setPagina] = useState(1)
  const [resolver, setResolver] = useState<{ s: SolicitudAnulacion; aprobar: boolean } | null>(null)
  const qc = useQueryClient()
  const toast = useToast()

  const { data, isLoading } = useQuery({
    queryKey: ['anulaciones', 'lista', empresaId, estado, pagina],
    queryFn:  () => anulacionesApi.list({ empresa_id: empresaId, estado: estado || undefined, page: pagina }).then(r => r.data.data),
    enabled:  empresaId > 0,
  })
  const configurar = useMutation({
    mutationFn: (v: boolean) => anulacionesApi.configurar(empresaId, v),
    onSuccess: (_, v) => { qc.invalidateQueries({ queryKey: ['anulaciones'] }); toast.success(v ? 'Las anulaciones ahora piden aprobación.' : 'Las anulaciones ya no piden aprobación.') },
    onError: err => toast.error(getAxiosError(err)),
  })
  const lista = data?.solicitudes ?? []

  return (
    <div className="space-y-5 max-w-5xl mx-auto">
      <div>
        <h1 className="text-xl font-bold text-[var(--cs)]">Anulaciones</h1>
        <p className="text-sm text-[#5F6B7A]">Solicitudes para anular ventas, compras, abonos, pagos, gastos y movimientos de tarjetas y bancos. Nada cambia hasta que se aprueban.</p>
      </div>

      {aprueba && !cargando && (
        <label className="flex items-start gap-3 bg-white rounded-xl border border-gray-100 shadow-sm px-5 py-4 cursor-pointer">
          <input type="checkbox" checked={activo} disabled={configurar.isPending} onChange={e => configurar.mutate(e.target.checked)} className="mt-1 rounded accent-[var(--cp)]" />
          <span>
            <span className="block text-sm font-semibold text-[var(--cs)]">Pedir aprobación para anular</span>
            <span className="block text-xs text-[#5F6B7A]">Aplica a ventas, compras, abonos, pagos a proveedores, gastos, tarjetas y bancos. Aprueban los roles con acceso total o con el permiso "Aprobar anulaciones". Si está apagado, cada quien anula directo.</span>
          </span>
        </label>
      )}

      <div className="flex flex-wrap gap-1 p-1 bg-[#F4F7FA] rounded-lg w-fit">
        {ESTADOS.map(([k, l]) => (
          <button key={l} type="button" onClick={() => { setEstado(k); setPagina(1) }}
            className={cn('px-3 py-1.5 rounded-md text-sm font-semibold', estado === k ? 'bg-white text-[var(--cp)] shadow-sm' : 'text-[#5F6B7A]')}>{l}</button>
        ))}
      </div>

      {isLoading ? (
        <div className="flex justify-center py-14"><Loader2 className="animate-spin text-[var(--cp)]" /></div>
      ) : lista.length === 0 ? (
        <div className="bg-white rounded-xl border border-gray-100 shadow-sm py-14 text-center">
          <Ban size={30} className="mx-auto text-gray-200 mb-3" />
          <p className="text-sm text-[#5F6B7A]">{estado === 'pendiente' ? 'No hay anulaciones pendientes.' : 'No hay solicitudes.'}</p>
        </div>
      ) : (
        <div className="bg-white rounded-xl border border-gray-100 shadow-sm divide-y divide-gray-100">
          {lista.map(s => (
            <div key={s.id} className="p-5 flex flex-col sm:flex-row sm:items-center gap-4">
              <div className="min-w-0 flex-1 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="text-lg font-bold text-[var(--cs)] tabular-nums">{fmt(s)}</span>
                  <Badge variant={COLOR[s.estado]}>{s.estado[0].toUpperCase() + s.estado.slice(1)}</Badge>
                </div>
                <p className="text-sm text-[var(--cs)]">{s.descripcion}</p>
                <p className="text-sm text-[#5F6B7A]">Motivo: <strong className="font-semibold text-[var(--cs)]">{s.motivo}</strong></p>
                <p className="text-xs text-[#5F6B7A]">
                  {TIPO[s.tipo]} del {formatDate(s.fecha_registro)} · la pidió {s.solicitante ?? '—'} el {formatDate(s.solicitado_at.slice(0, 10))}
                  {s.resuelto_at && ` · ${s.estado === 'aprobada' ? 'aprobó' : 'rechazó'} ${s.aprobador ?? '—'} el ${formatDate(s.resuelto_at.slice(0, 10))}`}
                </p>
                {s.nota && <p className="text-xs text-red-700">Rechazada: {s.nota}</p>}
              </div>
              {s.estado === 'pendiente' && aprueba && (
                <div className="flex gap-2 shrink-0">
                  <Button size="sm" variant="secondary" icon={<X size={14} />} onClick={() => setResolver({ s, aprobar: false })}>Rechazar</Button>
                  <Button size="sm" icon={<Check size={14} />} onClick={() => setResolver({ s, aprobar: true })}>Aprobar</Button>
                </div>
              )}
            </div>
          ))}
        </div>
      )}

      {(data?.paginas ?? 1) > 1 && (
        <div className="flex items-center justify-center gap-3 text-sm text-[#5F6B7A]">
          <Button size="sm" variant="secondary" disabled={pagina <= 1} onClick={() => setPagina(pagina - 1)}>Anterior</Button>
          Página {pagina} de {data!.paginas}
          <Button size="sm" variant="secondary" disabled={pagina >= data!.paginas} onClick={() => setPagina(pagina + 1)}>Siguiente</Button>
        </div>
      )}

      {resolver && <Resolver key={resolver.s.id} {...resolver} onClose={() => setResolver(null)} />}
    </div>
  )
}

function Resolver({ s, aprobar, onClose }: { s: SolicitudAnulacion; aprobar: boolean; onClose: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [pin, setPin]     = useState('')
  const [nota, setNota]   = useState('')
  const [error, setError] = useState('')
  const enviar = useMutation({
    mutationFn: () => aprobar ? anulacionesApi.aprobar(s.id, pin) : anulacionesApi.rechazar(s.id, nota.trim()),
    onSuccess: () => {
      qc.invalidateQueries() // puede cambiar saldos, stock, caja y bancos
      toast.success(aprobar ? 'Anulación aprobada.' : 'Solicitud rechazada.')
      onClose()
    },
    onError: err => { setError(getAxiosError(err)); setPin('') },
  })
  const listo = aprobar ? pin.length >= 4 : nota.trim().length >= 3

  return (
    <Modal open onClose={onClose} title={aprobar ? 'Aprobar anulación' : 'Rechazar solicitud'} size="sm">
      <form onSubmit={e => { e.preventDefault(); setError(''); if (listo) enviar.mutate() }} className="space-y-4">
        <div className="px-3 py-2.5 rounded-lg bg-[#F4F7FA] text-sm text-[var(--cs)]">
          <p className="font-semibold">{fmt(s)}</p>
          <p>{s.descripcion}</p>
          <p className="text-xs text-[#5F6B7A] mt-1">Motivo: {s.motivo}</p>
        </div>
        {aprobar ? <PinInput value={pin} onChange={setPin} autoFocus /> : (
          <div>
            <label htmlFor="nota-rechazo" className="block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5">Por qué se rechaza *</label>
            <textarea id="nota-rechazo" value={nota} onChange={e => setNota(e.target.value)} rows={3} maxLength={500} autoFocus
              className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]" />
          </div>
        )}
        {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg">{error}</p>}
        <div className="flex justify-end gap-2 pt-3 border-t border-gray-100">
          <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button type="submit" loading={enviar.isPending} disabled={!listo}>{aprobar ? 'Aprobar y anular' : 'Rechazar'}</Button>
        </div>
      </form>
    </Modal>
  )
}
