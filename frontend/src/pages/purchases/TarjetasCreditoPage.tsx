import { useState } from 'react'
import { NavLink, useNavigate, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CreditCard, Plus, Pencil, Banknote, ListOrdered, ReceiptText, Ban, Loader2, CalendarClock, HandCoins, ArrowLeft, CheckCircle2, Hourglass } from 'lucide-react'
import { useAuth } from '@/stores/authStore'
import { tarjetasApi } from '@/api/recursos'
import Button from '@/components/ui/Button'
import Modal from '@/components/ui/Modal'
import Input from '@/components/ui/Input'
import Badge from '@/components/ui/Badge'
import { useToast } from '@/components/ui/Toast'
import { formatCurrency, formatDate, getAxiosError, todayISO, cn } from '@/lib/utils'
import CuentaSelect from '@/components/tarjetas/CuentaSelect'
import AnularModal from '@/components/anulaciones/AnularModal'
import { EnlaceDocumento, EstadoAnulacion } from '@/components/anulaciones/EstadoAnulacion'
import type { CargoPendienteTarjeta, MovimientoTarjeta, TarjetaCredito } from '@/types'

const ORIGEN: Record<string, string> = {
  requisicion: 'Requisición', compra: 'Compra', pago_proveedor: 'Pago a proveedor', devolucion: 'Devolución', gasto: 'Gasto', manual: 'Manual',
}

export default function TarjetasCreditoPage({ vista = 'movimientos' }: { vista?: 'movimientos' | 'pendientes' }) {
  const { state } = useAuth()
  const empresaId = state.empresaActiva?.id ?? 0
  const [todas, setTodas]       = useState(false)
  const [editar, setEditar]     = useState<TarjetaCredito | 'nueva' | null>(null)
  const [pagar, setPagar]       = useState<{ tarjeta: TarjetaCredito; cargos?: number[] } | null>(null)
  const [cargo, setCargo]       = useState<TarjetaCredito | null>(null)
  // Cada tarjeta tiene dos páginas: /tarjetas-credito/:id (movimientos) y /tarjetas-credito/:id/pendientes
  const navigate = useNavigate()
  const { id } = useParams()
  const tarjetaId = id ? Number(id) : null
  const conDesactivadas = todas || tarjetaId !== null

  const { data: tarjetas = [], isLoading } = useQuery({
    queryKey: ['tarjetas', empresaId, 'pantalla', conDesactivadas],
    queryFn:  () => tarjetasApi.list(empresaId, conDesactivadas).then(r => r.data.data),
    enabled:  empresaId > 0,
  })

  const modales = (
    <>
      <Modal open={!!editar} onClose={() => setEditar(null)} title={editar === 'nueva' ? 'Nueva tarjeta de crédito' : 'Editar tarjeta'} size="md">
        {editar && <FormTarjeta key={editar === 'nueva' ? 'n' : editar.id} tarjeta={editar === 'nueva' ? null : editar} empresaId={empresaId} onClose={() => setEditar(null)} />}
      </Modal>
      <Modal open={!!cargo} onClose={() => setCargo(null)} title="Otro cargo a la tarjeta" size="sm">
        {cargo && <FormCargo key={cargo.id} tarjeta={cargo} onClose={() => setCargo(null)} />}
      </Modal>
      <Modal open={!!pagar} onClose={() => setPagar(null)} title="Pago de tarjeta al banco" size="lg">
        {pagar && <FormPago key={`${pagar.tarjeta.id}-${pagar.cargos?.join() ?? ''}`} tarjeta={pagar.tarjeta} cargosIniciales={pagar.cargos} onClose={() => setPagar(null)} />}
      </Modal>
    </>
  )

  /* ── Página: movimientos o pendientes de una tarjeta ─────────────────────────── */
  if (tarjetaId !== null) {
    const t = tarjetas.find(x => x.id === tarjetaId)
    return (
      <div className="space-y-4 max-w-6xl mx-auto">
        <button type="button" onClick={() => navigate('/tarjetas-credito')} className="inline-flex items-center gap-1.5 text-sm font-semibold text-[var(--cp)] hover:underline">
          <ArrowLeft size={15} /> Tarjetas de crédito
        </button>
        {isLoading ? (
          <div className="flex justify-center py-14"><Loader2 className="animate-spin text-[var(--cp)]" /></div>
        ) : !t ? (
          <div className="bg-white rounded-xl border border-gray-100 shadow-sm py-14 text-center text-sm text-[#5F6B7A]">No se encontró la tarjeta en esta empresa.</div>
        ) : (
          <>
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div className="flex items-center gap-3 min-w-0">
                <div className="w-11 h-11 rounded-xl flex items-center justify-center text-white shrink-0"
                  style={{ background: 'linear-gradient(135deg, var(--cs) 0%, var(--cp) 100%)' }}>
                  <CreditCard size={20} />
                </div>
                <div className="min-w-0">
                  <h1 className="text-xl font-bold text-[var(--cs)] truncate">{t.banco} · {t.nombre} <span className="font-mono text-base font-normal text-[#5F6B7A]">•••• {t.ultimos4}</span></h1>
                  <p className="text-sm text-[#5F6B7A]">Se debe <strong className="text-[var(--cs)]">{formatCurrency(t.saldo)}</strong>{!t.activo && ' · Desactivada'}</p>
                </div>
              </div>
              <div className="flex flex-wrap gap-2">
                <Button size="sm" icon={<Banknote size={14} />} onClick={() => setPagar({ tarjeta: t })} disabled={!t.activo}>Pagar al banco</Button>
                <Button size="sm" variant="secondary" icon={<ReceiptText size={14} />} onClick={() => setCargo(t)} disabled={!t.activo}>Otro cargo</Button>
              </div>
            </div>
            <div className="flex gap-1 border-b border-gray-200">
              {([['', 'Movimientos'], ['/pendientes', 'Pendiente de pago']] as const).map(([ruta, l]) => (
                <NavLink key={l} end replace to={`/tarjetas-credito/${t.id}${ruta}`}
                  className={({ isActive }) => cn('px-4 py-2 -mb-px text-sm font-semibold border-b-2', isActive ? 'border-[var(--cp)] text-[var(--cp)]' : 'border-transparent text-[#5F6B7A] hover:text-[var(--cs)]')}>
                  {l}
                </NavLink>
              ))}
            </div>
            <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
              {vista === 'pendientes'
                ? <Pendientes key={t.id} tarjeta={t} onPagar={cargos => setPagar({ tarjeta: t, cargos })} />
                : <Movimientos key={t.id} tarjeta={t} onAbonar={cargoId => setPagar({ tarjeta: t, cargos: [cargoId] })} />}
            </div>
          </>
        )}
        {modales}
      </div>
    )
  }

  const total = tarjetas.filter(t => t.activo).reduce((s, t) => s + t.saldo, 0)

  return (
    <div className="space-y-5 max-w-7xl mx-auto">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold text-[var(--cs)]">Tarjetas de crédito</h1>
          <p className="text-sm text-[#5F6B7A]">Lo cargado a cada tarjeta desde requisiciones, compras y pagos a proveedores, y los pagos al banco.</p>
        </div>
        <div className="flex items-center gap-3">
          <label className="inline-flex items-center gap-2 text-sm text-[#5F6B7A] cursor-pointer select-none">
            <input type="checkbox" checked={todas} onChange={e => setTodas(e.target.checked)} className="rounded accent-[var(--cp)]" />
            Ver desactivadas
          </label>
          <Button icon={<Plus size={15} />} onClick={() => setEditar('nueva')}>Nueva tarjeta</Button>
        </div>
      </div>

      {tarjetas.length > 0 && (
        <div className="bg-white rounded-xl border border-gray-100 shadow-sm px-5 py-4 flex items-center justify-between">
          <span className="text-sm font-semibold text-[#5F6B7A]">Total que se debe en tarjetas</span>
          <span className="text-2xl font-bold text-[var(--cs)]">{formatCurrency(total)}</span>
        </div>
      )}

      {isLoading ? (
        <div className="flex justify-center py-14"><Loader2 className="animate-spin text-[var(--cp)]" /></div>
      ) : tarjetas.length === 0 ? (
        <div className="bg-white rounded-xl border border-gray-100 shadow-sm py-14 text-center">
          <CreditCard size={32} className="mx-auto text-gray-200 mb-3" />
          <p className="text-sm text-[#5F6B7A]">No hay tarjetas registradas.</p>
          <Button className="mt-4" icon={<Plus size={15} />} onClick={() => setEditar('nueva')}>Agregar la primera</Button>
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
          {tarjetas.map(t => {
            const uso = t.limite ? Math.min(100, Math.max(0, (t.saldo / t.limite) * 100)) : null
            return (
              <div key={t.id} className={cn('bg-white rounded-xl border border-gray-100 shadow-sm p-5 flex flex-col gap-4', !t.activo && 'opacity-60')}>
                <div className="flex items-start justify-between gap-3">
                  <div className="flex items-center gap-3 min-w-0">
                    <div className="w-11 h-11 rounded-xl flex items-center justify-center text-white shrink-0"
                      style={{ background: 'linear-gradient(135deg, var(--cs) 0%, var(--cp) 100%)' }}>
                      <CreditCard size={20} />
                    </div>
                    <div className="min-w-0">
                      <p className="font-bold text-[var(--cs)] truncate">{t.banco} · {t.nombre}</p>
                      <p className="text-sm font-mono text-[#5F6B7A]">•••• {t.ultimos4}</p>
                    </div>
                  </div>
                  <div className="flex items-center gap-1">
                    {!t.activo && <Badge variant="gray">Desactivada</Badge>}
                    <button onClick={() => setEditar(t)} title="Editar tarjeta" className="p-1.5 rounded text-gray-400 hover:text-[var(--cp)] hover:bg-gray-100"><Pencil size={14} /></button>
                  </div>
                </div>

                <div>
                  <p className="text-[11px] font-semibold text-[#5F6B7A] uppercase tracking-wide">Se debe</p>
                  <p className={cn('text-2xl font-bold', t.saldo > 0 ? 'text-[var(--cs)]' : 'text-emerald-600')}>{formatCurrency(t.saldo)}</p>
                  {uso !== null && (
                    <>
                      <div className="mt-2 h-2 rounded-full bg-gray-100 overflow-hidden">
                        <div className={cn('h-full rounded-full', uso > 90 ? 'bg-red-500' : uso > 70 ? 'bg-amber-500' : 'bg-[var(--cp)]')} style={{ width: `${uso}%` }} />
                      </div>
                      <p className="text-xs text-[#5F6B7A] mt-1">
                        Límite {formatCurrency(t.limite!)} · disponible <strong className={(t.disponible ?? 0) < 0 ? 'text-red-600' : ''}>{formatCurrency(t.disponible ?? 0)}</strong>
                      </p>
                    </>
                  )}
                </div>

                {t.dia_corte && (
                  <div className="grid grid-cols-2 gap-2 text-xs">
                    <div className="px-3 py-2 rounded-lg bg-[#F4F7FA]">
                      <p className="text-[#5F6B7A]">Cargado desde el corte</p>
                      <p className="font-bold text-[var(--cs)]">{formatCurrency(t.cargado_periodo ?? 0)}</p>
                      <p className="text-[10px] text-[#5F6B7A]">Corte {formatDate(t.ultimo_corte)} · próximo {formatDate(t.proximo_corte)}</p>
                    </div>
                    <div className="px-3 py-2 rounded-lg bg-[#F4F7FA]">
                      <p className="text-[#5F6B7A] flex items-center gap-1"><CalendarClock size={11} /> Fecha de pago</p>
                      <p className="font-bold text-[var(--cs)]">{t.fecha_pago ? formatDate(t.fecha_pago) : '—'}</p>
                    </div>
                  </div>
                )}

                <div className="flex flex-wrap gap-2 pt-2 border-t border-gray-100 mt-auto">
                  <Button size="sm" variant="secondary" icon={<Hourglass size={14} />} onClick={() => navigate(`/tarjetas-credito/${t.id}/pendientes`)}>Pendiente</Button>
                  <Button size="sm" variant="secondary" icon={<ListOrdered size={14} />} onClick={() => navigate(`/tarjetas-credito/${t.id}`)}>Movimientos</Button>
                  <Button size="sm" icon={<Banknote size={14} />} onClick={() => setPagar({ tarjeta: t })} disabled={!t.activo}>Pagar al banco</Button>
                  <Button size="sm" variant="secondary" icon={<ReceiptText size={14} />} onClick={() => setCargo(t)} disabled={!t.activo}>Otro cargo</Button>
                </div>
              </div>
            )
          })}
        </div>
      )}

      {modales}
    </div>
  )
}

function useRefrescar() {
  const qc = useQueryClient()
  return () => {
    qc.invalidateQueries({ queryKey: ['tarjetas'] })
    qc.invalidateQueries({ queryKey: ['tarjeta-movs'] })
    qc.invalidateQueries({ queryKey: ['tarjeta-pendientes'] })
    qc.invalidateQueries({ queryKey: ['caja-actual'] })
    qc.invalidateQueries({ queryKey: ['cuentas-banco'] })
  }
}

function FormTarjeta({ tarjeta, empresaId, onClose }: { tarjeta: TarjetaCredito | null; empresaId: number; onClose: () => void }) {
  const refrescar = useRefrescar()
  const toast = useToast()
  const [f, setF] = useState({
    nombre: tarjeta?.nombre ?? '', banco: tarjeta?.banco ?? '', ultimos4: tarjeta?.ultimos4 ?? '',
    dia_corte: tarjeta?.dia_corte ? String(tarjeta.dia_corte) : '', dia_pago: tarjeta?.dia_pago ? String(tarjeta.dia_pago) : '',
    limite: tarjeta?.limite != null ? String(tarjeta.limite) : '', activo: tarjeta?.activo ?? true,
  })
  const [error, setError] = useState('')

  const guardar = useMutation({
    mutationFn: () => {
      const data = {
        empresa_id: empresaId, nombre: f.nombre.trim(), banco: f.banco.trim(), ultimos4: f.ultimos4.trim(), activo: f.activo,
        dia_corte: f.dia_corte ? Number(f.dia_corte) : null, dia_pago: f.dia_pago ? Number(f.dia_pago) : null,
        limite: f.limite ? Number(f.limite) : null,
      }
      return tarjeta ? tarjetasApi.update(tarjeta.id, data) : tarjetasApi.create(data)
    },
    onSuccess: () => { refrescar(); toast.success(tarjeta ? 'Tarjeta actualizada.' : 'Tarjeta agregada.'); onClose() },
    onError: err => setError(getAxiosError(err)),
  })

  return (
    <form onSubmit={e => { e.preventDefault(); guardar.mutate() }} className="space-y-4">
      <div className="grid grid-cols-2 gap-4">
        <Input label="Banco *" value={f.banco} placeholder="BAC, Ficohsa, Atlántida…" onChange={e => setF({ ...f, banco: e.target.value })} />
        <Input label="Nombre de la tarjeta *" value={f.nombre} placeholder="Visa Empresarial" onChange={e => setF({ ...f, nombre: e.target.value })} />
        <Input label="Últimos 4 dígitos *" value={f.ultimos4} maxLength={4} inputMode="numeric" placeholder="4521"
          onChange={e => setF({ ...f, ultimos4: e.target.value.replace(/\D/g, '').slice(0, 4) })} />
        <Input label="Límite de crédito (L)" type="number" min="0" step="0.01" value={f.limite} placeholder="Opcional" onChange={e => setF({ ...f, limite: e.target.value })} />
        <Input label="Día de corte" type="number" min="1" max="31" value={f.dia_corte} placeholder="Ej. 15" onChange={e => setF({ ...f, dia_corte: e.target.value })} />
        <Input label="Día de pago" type="number" min="1" max="31" value={f.dia_pago} placeholder="Ej. 5" onChange={e => setF({ ...f, dia_pago: e.target.value })} />
      </div>
      <label className="inline-flex items-center gap-2 text-sm text-[#5F6B7A] cursor-pointer">
        <input type="checkbox" checked={f.activo} onChange={e => setF({ ...f, activo: e.target.checked })} className="rounded accent-[var(--cp)]" />
        Activa (aparece al elegir tarjeta en requisiciones y compras)
      </label>
      <p className="text-[11px] text-[#5F6B7A]">Solo se guardan los últimos 4 dígitos, nunca el número completo.</p>
      {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg whitespace-pre-line">{error}</p>}
      <div className="flex justify-end gap-2 pt-3 border-t border-gray-100">
        <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
        <Button type="submit" loading={guardar.isPending}>Guardar</Button>
      </div>
    </form>
  )
}

function FormPago({ tarjeta, cargosIniciales, onClose }: { tarjeta: TarjetaCredito; cargosIniciales?: number[]; onClose: () => void }) {
  const refrescar = useRefrescar()
  const toast = useToast()
  const [monto, setMonto]   = useState(!cargosIniciales && tarjeta.saldo > 0 ? tarjeta.saldo.toFixed(2) : '')
  // Aplicar el pago a cargos concretos: id de cargo → monto (texto del input)
  const [aplicar, setAplicar] = useState(!!cargosIniciales)
  const [sel, setSel]         = useState<Record<number, string>>({})
  const { data: pendientes = [], isLoading: cargandoPend } = useQuery({
    queryKey: ['tarjeta-pendientes', tarjeta.id],
    queryFn: () => tarjetasApi.cargosPendientes(tarjeta.id).then(r => r.data.data),
  })
  const [iniciado, setIniciado] = useState(false)
  if (cargosIniciales && !iniciado && pendientes.length > 0) {
    const elegidos = pendientes.filter(x => cargosIniciales.includes(x.id))
    if (elegidos.length > 0) {
      setSel(Object.fromEntries(elegidos.map(c => [c.id, c.pendiente.toFixed(2)])))
      setMonto(elegidos.reduce((s, c) => s + c.pendiente, 0).toFixed(2))
    }
    setIniciado(true)
  }
  const totalAplicado = Object.values(sel).reduce((t, v) => t + (Number(v) || 0), 0)
  const cargosAplicados = Object.values(sel).filter(v => Number(v) > 0).length
  const cambiarSel = (nuevo: Record<number, string>) => {
    setSel(nuevo)
    setError('')
    setMonto(Object.values(nuevo).reduce((t, v) => t + (Number(v) || 0), 0).toFixed(2))
  }
  // Al escribir el monto pagado se reparte entre los cargos marcados, en el orden de la lista.
  // El que no alcanza queda vacío (no se envía).
  const cambiarMonto = (valor: string) => {
    setMonto(valor)
    setError('')
    if (!aplicar) return
    let resto = Number(valor) || 0
    const nuevo: Record<number, string> = {}
    for (const c of pendientes) {
      if (!(c.id in sel)) continue
      const parte = Math.max(0, Math.min(c.pendiente, resto))
      resto = Math.round((resto - parte) * 100) / 100
      nuevo[c.id] = parte > 0 ? parte.toFixed(2) : ''
    }
    setSel(nuevo)
  }
  const marcar = (c: CargoPendienteTarjeta) => {
    const nuevo = { ...sel }
    if (c.id in nuevo) delete nuevo[c.id]; else nuevo[c.id] = c.pendiente.toFixed(2)
    cambiarSel(nuevo)
  }
  const [fecha, setFecha]   = useState(todayISO())
  const [metodo, setMetodo] = useState<'transferencia' | 'efectivo' | 'debito' | 'cheque'>('transferencia')
  const [caja, setCaja]     = useState(false)
  const [ref, setRef]       = useState('')
  const [obs, setObs]       = useState('')
  const [error, setError]   = useState('')
  const [cuentaId, setCuentaId] = useState('')
  const empresaId = useAuth().state.empresaActiva?.id ?? 0

  const guardar = useMutation({
    mutationFn: () => tarjetasApi.pagar(tarjeta.id, {
      cuenta_bancaria_id: metodo !== 'efectivo' && cuentaId ? Number(cuentaId) : null,
      monto: Number(monto), fecha, metodo_pago: metodo, desde_caja: metodo === 'efectivo' && caja,
      referencia: ref.trim() || null, observaciones: obs.trim() || null,
      aplicaciones: aplicar ? Object.entries(sel).map(([id, m]) => ({ cargo_tarjeta_id: Number(id), monto: Number(m) || 0 })).filter(a => a.monto > 0) : [],
    }),
    onSuccess: () => { refrescar(); toast.success(`Pago de ${formatCurrency(Number(monto))} registrado.`); onClose() },
    onError: err => setError(getAxiosError(err)),
  })

  return (
    <form onSubmit={e => {
      e.preventDefault()
      if (!(Number(monto) > 0)) { setError('Escribe el monto.'); return }
      if (aplicar && totalAplicado > Number(monto) + 0.001) { setError('Lo aplicado a los cargos es más que el monto del pago.'); return }
      guardar.mutate()
    }} className="space-y-4">
      <div className="flex justify-between px-4 py-3 rounded-xl bg-[#F4F7FA] text-sm">
        <span className="font-semibold text-[var(--cs)]">{tarjeta.etiqueta}</span>
        <span>Se debe <strong>{formatCurrency(tarjeta.saldo)}</strong></span>
      </div>

      <div className="rounded-xl border border-gray-200">
        <div className="grid grid-cols-2 gap-1 p-1 bg-[#F4F7FA] rounded-t-xl border-b border-gray-200">
          {([[false, 'Pago general'], [true, 'Aplicar a cargos']] as const).map(([k, l]) => (
            <button key={l} type="button" onClick={() => { setAplicar(k); if (!k) setSel({}) }}
              className={cn('py-1.5 rounded-md text-sm font-semibold transition-all', aplicar === k ? 'bg-white text-[var(--cp)] shadow-sm' : 'text-[#5F6B7A]')}>
              {l}
            </button>
          ))}
        </div>
        {!aplicar ? (
          <p className="px-3 py-2.5 text-xs text-[#5F6B7A]">El pago cubre los cargos <strong>más antiguos primero</strong>.</p>
        ) : cargandoPend ? (
          <div className="flex justify-center py-4"><Loader2 size={16} className="animate-spin text-[var(--cp)]" /></div>
        ) : pendientes.length === 0 ? (
          <p className="px-3 py-2.5 text-xs text-[#5F6B7A]">No hay cargos pendientes en esta tarjeta.</p>
        ) : (
          <div className="max-h-60 overflow-y-auto divide-y divide-gray-50">
            {pendientes.map(c => {
              const activo = c.id in sel
              return (
                <div key={c.id} className={cn('flex items-center gap-3 px-3 py-2 text-sm', activo && 'bg-[var(--cp)]/5')}>
                  <input type="checkbox" checked={activo} onChange={() => marcar(c)} className="rounded accent-[var(--cp)] shrink-0" aria-label={`Aplicar a ${c.descripcion}`} />
                  <button type="button" onClick={() => marcar(c)} className="min-w-0 flex-1 text-left">
                    <p className="text-[var(--cs)] truncate">{c.descripcion}</p>
                    <p className="text-[11px] text-[#5F6B7A]">
                      {formatDate(c.fecha)} · {ORIGEN[c.origen] ?? c.origen} · falta <strong>{formatCurrency(c.pendiente)}</strong>
                      {c.aplicado > 0 && ` de ${formatCurrency(c.monto)}`}
                    </p>
                  </button>
                  {activo && (
                    <input type="number" step="0.01" min="0.01" max={c.pendiente} value={sel[c.id]} aria-label="Monto a aplicar"
                      onChange={e => cambiarSel({ ...sel, [c.id]: e.target.value })}
                      className={cn('w-28 rounded-lg border px-2 py-1 text-right text-sm tabular-nums', Number(sel[c.id]) > c.pendiente + 0.001 ? 'border-red-400 bg-red-50' : 'border-gray-200')} />
                  )}
                </div>
              )
            })}
          </div>
        )}
        {aplicar && totalAplicado > 0 && (
          <div className="flex justify-between px-3 py-2 text-xs border-t border-gray-100 text-[#5F6B7A]">
            <span>Aplicado a {cargosAplicados} cargo{cargosAplicados === 1 ? '' : 's'}</span>
            <span className="tabular-nums font-semibold text-[var(--cs)]">{formatCurrency(totalAplicado)}</span>
          </div>
        )}
        {aplicar && Number(monto) > totalAplicado + 0.001 && totalAplicado > 0 && (
          <p className="px-3 pb-2 text-[11px] text-[#5F6B7A]">Los {formatCurrency(Number(monto) - totalAplicado)} restantes cubren los cargos más antiguos.</p>
        )}
      </div>
      <div className="grid grid-cols-2 gap-4">
        <Input label="Monto pagado (L) *" type="number" step="0.01" min="0.01" value={monto} autoFocus onChange={e => cambiarMonto(e.target.value)} />
        <Input label="Fecha" type="date" value={fecha} max={todayISO()} onChange={e => setFecha(e.target.value)} />
      </div>
      <div>
        <label className="block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5">Cómo se pagó</label>
        <div className="grid grid-cols-4 gap-1 p-1 bg-[#F4F7FA] border border-gray-200 rounded-lg">
          {([['transferencia', 'Transferencia'], ['debito', 'Débito'], ['cheque', 'Cheque'], ['efectivo', 'Efectivo']] as const).map(([k, l]) => (
            <button key={k} type="button" onClick={() => setMetodo(k)}
              className={cn('py-1.5 rounded-md text-xs sm:text-sm font-semibold transition-all', metodo === k ? 'bg-white text-[var(--cp)] shadow-sm' : 'text-[#5F6B7A]')}>
              {l}
            </button>
          ))}
        </div>
        {metodo === 'efectivo' && (
          <label className="mt-2 inline-flex items-center gap-2 text-sm text-[#5F6B7A] cursor-pointer select-none">
            <input type="checkbox" checked={caja} onChange={e => setCaja(e.target.checked)} className="rounded accent-[var(--cp)]" />
            Sale del efectivo de la caja (se resta en el cierre)
          </label>
        )}
        {metodo !== 'efectivo' && (
          <CuentaSelect empresaId={empresaId} value={cuentaId} onChange={setCuentaId} uso="cuenta_pagos_id" label="Cuenta de donde sale el pago" className="mt-3" />
        )}
      </div>
      <div className="grid grid-cols-2 gap-4">
        <Input label="N° de referencia" value={ref} onChange={e => setRef(e.target.value)} />
        <Input label="Observaciones" value={obs} onChange={e => setObs(e.target.value)} />
      </div>
      {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg whitespace-pre-line">{error}</p>}
      <div className="flex justify-end gap-2 pt-3 border-t border-gray-100">
        <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
        <Button type="submit" loading={guardar.isPending}>Registrar pago</Button>
      </div>
    </form>
  )
}

function FormCargo({ tarjeta, onClose }: { tarjeta: TarjetaCredito; onClose: () => void }) {
  const refrescar = useRefrescar()
  const toast = useToast()
  const [monto, setMonto] = useState('')
  const [fecha, setFecha] = useState(todayISO())
  const [desc, setDesc]   = useState('')
  const [error, setError] = useState('')

  const guardar = useMutation({
    mutationFn: () => tarjetasApi.cargo(tarjeta.id, { monto: Number(monto), fecha, descripcion: desc.trim() }),
    onSuccess: () => { refrescar(); toast.success('Cargo registrado.'); onClose() },
    onError: err => setError(getAxiosError(err)),
  })

  return (
    <form onSubmit={e => { e.preventDefault(); guardar.mutate() }} className="space-y-4">
      <p className="text-sm text-[#5F6B7A]">Para gastos que no son compras de inventario: gasolina, servicios, intereses o comisiones del banco. Un monto negativo es un crédito a la tarjeta.</p>
      <Input label="Descripción *" value={desc} onChange={e => setDesc(e.target.value)} placeholder="Comisión anual, gasolina…" />
      <div className="grid grid-cols-2 gap-4">
        <Input label="Monto (L) *" type="number" step="0.01" value={monto} onChange={e => setMonto(e.target.value)} />
        <Input label="Fecha" type="date" value={fecha} max={todayISO()} onChange={e => setFecha(e.target.value)} />
      </div>
      {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg whitespace-pre-line">{error}</p>}
      <div className="flex justify-end gap-2 pt-3 border-t border-gray-100">
        <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
        <Button type="submit" loading={guardar.isPending}>Registrar cargo</Button>
      </div>
    </form>
  )
}

function Movimientos({ tarjeta, onAbonar }: { tarjeta: TarjetaCredito; onAbonar: (cargoId: number) => void }) {
  const refrescar = useRefrescar()
  const [anular, setAnular] = useState<MovimientoTarjeta | null>(null)
  const [desde, setDesde] = useState(tarjeta.ultimo_corte ?? '')
  const [hasta, setHasta] = useState('')

  const { data, isLoading } = useQuery({
    queryKey: ['tarjeta-movs', tarjeta.id, desde, hasta],
    queryFn:  () => tarjetasApi.movimientos(tarjeta.id, { fecha_desde: desde || undefined, fecha_hasta: hasta || undefined }).then(r => r.data.data),
  })

  const cargos = (data?.movimientos ?? []).filter(m => m.tipo === 'cargo' && !m.anulado).reduce((s, m) => s + m.monto, 0)
  const pagos  = (data?.movimientos ?? []).filter(m => m.tipo === 'pago' && !m.anulado).reduce((s, m) => s + m.monto, 0)

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <span className="text-[#5F6B7A]">Del</span>
        <input type="date" value={desde} onChange={e => setDesde(e.target.value)} className="rounded-lg border border-gray-200 px-2 py-1.5" />
        <span className="text-[#5F6B7A]">al</span>
        <input type="date" value={hasta} onChange={e => setHasta(e.target.value)} className="rounded-lg border border-gray-200 px-2 py-1.5" />
        {tarjeta.ultimo_corte && (
          <button onClick={() => { setDesde(tarjeta.ultimo_corte!); setHasta('') }} className="text-xs font-semibold text-[var(--cp)] hover:underline">Desde el último corte</button>
        )}
        <button onClick={() => { setDesde(''); setHasta('') }} className="text-xs font-semibold text-[var(--cp)] hover:underline">Todo</button>
      </div>

      <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 text-sm">
        <Dato l="Saldo anterior" v={data?.saldo_inicial ?? 0} />
        <Dato l="Cargos" v={cargos} />
        <Dato l="Pagos" v={pagos} verde />
        <Dato l="Se debe hoy" v={data?.tarjeta.saldo ?? tarjeta.saldo} fuerte />
      </div>

      {isLoading ? (
        <div className="flex justify-center py-8"><Loader2 className="animate-spin text-[var(--cp)]" /></div>
      ) : (data?.movimientos.length ?? 0) === 0 ? (
        <p className="text-sm text-center text-[#5F6B7A] py-8">Sin movimientos en este período.</p>
      ) : (
        <div className="border border-gray-100 rounded-lg overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-[#F4F7FA] text-[10px] uppercase tracking-wider text-[#5F6B7A]">
              <tr><th className="px-3 py-2 text-left">Fecha</th><th className="px-3 py-2 text-left">Detalle</th><th className="px-3 py-2 text-right">Cargo</th><th className="px-3 py-2 text-right">Pago</th><th className="px-3 py-2 text-right">Saldo</th><th /></tr>
            </thead>
            <tbody className="divide-y divide-gray-50">
              {data!.movimientos.map(m => (
                <tr key={`${m.tipo}${m.id}`} className={m.anulado ? 'opacity-50' : ''}>
                  <td className="px-3 py-2 text-[#5F6B7A] whitespace-nowrap">{formatDate(m.fecha)}</td>
                  <td className="px-3 py-2">
                    <p className={cn('text-[var(--cs)]', m.anulado && 'line-through')}>{m.descripcion}</p>
                    <p className="text-[10px] text-[#5F6B7A]">{m.tipo === 'cargo' ? (ORIGEN[m.origen] ?? m.origen) : m.origen}{m.usuario ? ` · ${m.usuario}` : ''}{m.anulado ? ' · ANULADO' : ''}</p>
                    {m.tipo === 'cargo' && !m.anulado && m.pendiente != null && <EstadoCargo m={m} />}
                    {m.tipo === 'pago' && (m.aplicado_a?.length ?? 0) > 0 && (
                      <p className="text-[10px] text-[var(--cp)]">Aplicado a: {m.aplicado_a!.map(a => `${a.descripcion ?? 'cargo'} (${formatCurrency(a.monto)})`).join(' · ')}</p>
                    )}
                    <EstadoAnulacion a={m.anulacion} anulado={m.anulado} />
                  </td>
                  <td className="px-3 py-2 text-right font-medium text-[var(--cs)]">{m.tipo === 'cargo' ? formatCurrency(m.monto) : ''}</td>
                  <td className="px-3 py-2 text-right font-medium text-emerald-600">{m.tipo === 'pago' ? formatCurrency(m.monto) : ''}</td>
                  <td className="px-3 py-2 text-right font-semibold text-[var(--cs)]">{formatCurrency(m.saldo)}</td>
                  <td className="px-2 py-2 text-right whitespace-nowrap">
                    {m.tipo === 'cargo' && !m.anulado && (m.pendiente ?? 0) > 0 && tarjeta.activo && (
                      <button onClick={() => onAbonar(m.id)} title="Abonar a este cargo"
                        className="p-1 rounded text-[var(--cp)] hover:bg-[var(--cp)]/10"><HandCoins size={13} /></button>
                    )}
                    {!m.anulado && m.tipo === 'cargo' && m.origen !== 'manual' && <EnlaceDocumento d={m.documento} />}
                    {!m.anulado && m.anulacion?.estado !== 'pendiente' && (m.tipo === 'pago' || m.origen === 'manual') && (
                      <button onClick={() => setAnular(m)} title="Anular"
                        className="p-1 rounded text-gray-400 hover:text-red-600 hover:bg-red-50"><Ban size={13} /></button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <p className="text-[11px] text-[#5F6B7A]">Los cargos de requisiciones y compras se corrigen desde el documento: al cancelarlo o cambiar su forma de pago, el cargo se anula solo.</p>
      {anular && (
        <AnularModal key={`${anular.tipo}${anular.id}`} titulo={`${anular.descripcion} · ${formatCurrency(anular.monto)}`}
          aviso={anular.tipo === 'pago' ? 'Los cargos que cubría vuelven a quedar pendientes y el dinero regresa a la cuenta de donde salió.' : undefined}
          onAnular={d => anular.tipo === 'pago' ? tarjetasApi.anularPago(anular.id, d) : tarjetasApi.anularCargo(anular.id, d)}
          onHecho={refrescar} onClose={() => setAnular(null)} />
      )}
    </div>
  )
}

/** Solo los cargos que todavía se le deben al banco, para pagar uno o varios. */
function Pendientes({ tarjeta, onPagar }: { tarjeta: TarjetaCredito; onPagar: (cargos: number[]) => void }) {
  const [marcados, setMarcados] = useState<number[]>([])
  const { data: cargos = [], isLoading, isError } = useQuery({
    queryKey: ['tarjeta-pendientes', tarjeta.id],
    queryFn: () => tarjetasApi.cargosPendientes(tarjeta.id).then(r => r.data.data),
  })
  // Los que ya se pagaron salen de la lista y dejan de contar
  const elegidos = cargos.filter(c => marcados.includes(c.id))
  const total    = (lista: CargoPendienteTarjeta[]) => lista.reduce((s, c) => s + c.pendiente, 0)
  const todos    = cargos.length > 0 && elegidos.length === cargos.length
  const marcar   = (id: number) => setMarcados(m => m.includes(id) ? m.filter(x => x !== id) : [...m, id])

  if (isLoading) return <div className="flex justify-center py-8"><Loader2 className="animate-spin text-[var(--cp)]" /></div>
  if (isError) return <p className="text-sm text-center text-red-600 py-8">No se pudo cargar lo pendiente. Recarga la página.</p>
  if (cargos.length === 0) {
    return (
      <div className="py-10 text-center">
        <CheckCircle2 size={32} className="mx-auto text-emerald-500 mb-2" />
        <p className="text-sm font-semibold text-[var(--cs)]">No hay nada pendiente en esta tarjeta.</p>
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-[#5F6B7A]">
          {cargos.length} cargo{cargos.length === 1 ? '' : 's'} por pagar · <strong className="text-base text-[var(--cs)]">{formatCurrency(total(cargos))}</strong>
        </p>
        {tarjeta.activo && (
          <Button size="sm" icon={<HandCoins size={14} />} disabled={elegidos.length === 0} onClick={() => onPagar(elegidos.map(c => c.id))}>
            {elegidos.length === 0 ? 'Marca los que vas a pagar' : `Pagar ${elegidos.length} · ${formatCurrency(total(elegidos))}`}
          </Button>
        )}
      </div>
      <div className="border border-gray-100 rounded-lg overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-[#F4F7FA] text-[10px] uppercase tracking-wider text-[#5F6B7A]">
            <tr>
              {tarjeta.activo && <th className="pl-3 py-2 w-8"><input type="checkbox" checked={todos} onChange={() => setMarcados(todos ? [] : cargos.map(c => c.id))} aria-label="Marcar todos" className="rounded accent-[var(--cp)]" /></th>}
              <th className="hidden sm:table-cell px-3 py-2 text-left">Fecha</th><th className="px-3 py-2 text-left">Detalle</th>
              <th className="hidden sm:table-cell px-3 py-2 text-right">Cargo</th><th className="hidden sm:table-cell px-3 py-2 text-right">Abonado</th><th className="px-3 py-2 text-right">Falta</th><th />
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-50">
            {cargos.map(c => (
              <tr key={c.id} className={marcados.includes(c.id) ? 'bg-[var(--cp)]/5' : ''}>
                {tarjeta.activo && <td className="pl-3 py-2.5"><input type="checkbox" checked={marcados.includes(c.id)} onChange={() => marcar(c.id)} aria-label={`Marcar ${c.descripcion}`} className="rounded accent-[var(--cp)]" /></td>}
                <td className="hidden sm:table-cell px-3 py-2.5 text-[#5F6B7A] whitespace-nowrap">{formatDate(c.fecha)}</td>
                <td className="px-3 py-2.5">
                  <p className="text-[var(--cs)]">{c.descripcion}</p>
                  <p className="text-[10px] text-[#5F6B7A]"><span className="sm:hidden">{formatDate(c.fecha)} · </span>{ORIGEN[c.origen] ?? c.origen}{c.usuario ? ` · ${c.usuario}` : ''}</p>
                </td>
                <td className="hidden sm:table-cell px-3 py-2.5 text-right tabular-nums text-[#5F6B7A]">{formatCurrency(c.monto)}</td>
                <td className="hidden sm:table-cell px-3 py-2.5 text-right tabular-nums text-emerald-600">{c.aplicado > 0 ? formatCurrency(c.aplicado) : '—'}</td>
                <td className="px-3 py-2.5 text-right tabular-nums font-bold text-[var(--cs)]">
                  {formatCurrency(c.pendiente)}
                  {c.aplicado > 0 && <span className="block sm:hidden text-[10px] font-normal text-[#5F6B7A]">de {formatCurrency(c.monto)}</span>}
                </td>
                <td className="px-3 py-2.5 text-right">
                  <div className="flex flex-col sm:flex-row items-end sm:items-center justify-end gap-1 sm:gap-3 whitespace-nowrap">
                  <EnlaceDocumento d={c.documento} />
                  {tarjeta.activo && <button type="button" onClick={() => onPagar([c.id])} className="text-xs font-semibold text-[var(--cp)] hover:underline">Abonar</button>}
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="text-[11px] text-[#5F6B7A]">Los pagos generales, sin cargo elegido, cubren primero lo más antiguo.</p>
    </div>
  )
}

function EstadoCargo({ m }: { m: { monto: number; pendiente?: number | null; aplicado?: number | null } }) {
  const pendiente = m.pendiente ?? 0
  if (pendiente <= 0) return <span className="mt-0.5 inline-block rounded-full bg-emerald-50 px-1.5 text-[10px] font-semibold text-emerald-700">Pagado</span>
  if ((m.aplicado ?? 0) > 0) return <span className="mt-0.5 inline-block rounded-full bg-amber-50 px-1.5 text-[10px] font-semibold text-amber-700">Abonado · falta {formatCurrency(pendiente)}</span>
  return <span className="mt-0.5 inline-block rounded-full bg-gray-100 px-1.5 text-[10px] font-semibold text-[#5F6B7A]">Pendiente</span>
}

function Dato({ l, v, verde, fuerte }: { l: string; v: number; verde?: boolean; fuerte?: boolean }) {
  return (
    <div className="px-3 py-2 rounded-lg bg-[#F4F7FA]">
      <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide">{l}</p>
      <p className={cn('font-bold', verde ? 'text-emerald-600' : 'text-[var(--cs)]', fuerte && 'text-base')}>{formatCurrency(v)}</p>
    </div>
  )
}
