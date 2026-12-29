import { useState } from 'react'
import { Receipt, ArrowDownToLine, ArrowUpFromLine, Ban, Wallet, AlertTriangle } from 'lucide-react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { sesionCajaApi } from '@/api/recursos'
import Modal from '@/components/ui/Modal'
import Button from '@/components/ui/Button'
import { formatCurrency, getAxiosError } from '@/lib/utils'
import AnularModal from '@/components/anulaciones/AnularModal'
import { EstadoAnulacion } from '@/components/anulaciones/EstadoAnulacion'
import type { MovimientoEfectivoCaja } from '@/types'

const inputCls = 'w-full rounded-lg border border-gray-200 px-3 py-2.5 text-sm text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)] transition-all'
const labelCls = 'block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5'

const conceptoLabel: Record<MovimientoEfectivoCaja['concepto'], string> = {
  gasto: 'Gasto', retiro: 'Retiro', fondo: 'Fondo agregado', otro: 'Otro',
}

function hora(dt: string | null): string {
  return dt ? new Date(dt.replace(' ', 'T')).toLocaleTimeString('es-HN', { hour: '2-digit', minute: '2-digit' }) : ''
}

interface Props {
  empresaId: number
  sesionId: number
  movimientos: MovimientoEfectivoCaja[]
  efectivoEsperado: number
}

/** Gastos en efectivo, retiros y entradas de la sesión de caja abierta. */
export default function EfectivoCajaPanel({ empresaId, sesionId, movimientos, efectivoEsperado }: Props) {
  const qc = useQueryClient()
  const [modal, setModal] = useState<'gasto' | 'movimiento' | null>(null)
  const [anulando, setAnulando] = useState<MovimientoEfectivoCaja | null>(null)
  const [aviso, setAviso] = useState('')

  const listo = (msg: string) => {
    qc.invalidateQueries({ queryKey: ['caja-actual'] })
    setModal(null); setAnulando(null)
    setAviso(msg); setTimeout(() => setAviso(''), 5000)
  }

  const activos = movimientos.filter(m => !m.anulado)
  const salidas  = activos.filter(m => m.tipo === 'salida').reduce((s, m) => s + m.monto, 0)
  const entradas = activos.filter(m => m.tipo === 'entrada').reduce((s, m) => s + m.monto, 0)

  return (
    <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
      <div className="flex flex-wrap items-center gap-2 mb-3">
        <Wallet size={16} className="text-[var(--cp)]" />
        <p className="text-sm font-bold text-[var(--cs)]">Gastos, retiros y entradas de efectivo</p>
        <div className="ml-auto flex gap-2">
          <Button size="sm" variant="secondary" icon={<Receipt size={14} />} onClick={() => setModal('gasto')}>Gasto en efectivo</Button>
          <Button size="sm" variant="secondary" icon={<ArrowUpFromLine size={14} />} onClick={() => setModal('movimiento')}>Retiro / Entrada</Button>
        </div>
      </div>

      {aviso && <p className="mb-2 text-sm text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">{aviso}</p>}

      {movimientos.length === 0 ? (
        <p className="text-sm text-[#5F6B7A] py-3 text-center">
          Sin movimientos de efectivo en este turno. Registra aquí lo que se paga con dinero de la caja (fletes, compras menores) y el efectivo que se retira o se agrega.
        </p>
      ) : (
        <>
          <div className="divide-y divide-gray-50 border border-gray-100 rounded-lg">
            {movimientos.map(m => {
              const sale = m.tipo === 'salida'
              const Icon = m.clase === 'gasto' ? Receipt : sale ? ArrowUpFromLine : ArrowDownToLine
              return (
                <div key={`${m.clase}-${m.id}`} className={`flex items-center gap-3 px-3 py-2 ${m.anulado ? 'opacity-50' : ''}`}>
                  <Icon size={15} className={sale ? 'text-red-500 shrink-0' : 'text-emerald-600 shrink-0'} />
                  <div className="min-w-0 flex-1">
                    <p className={`text-sm text-[var(--cs)] truncate ${m.anulado ? 'line-through' : ''}`}>{m.descripcion}</p>
                    <p className="text-xs text-[#5F6B7A] truncate">
                      {m.clase === 'gasto' ? `${m.numero} · ${m.categoria ?? 'Gasto'}` : conceptoLabel[m.concepto]}
                      {' · '}{hora(m.creado)}{m.usuario ? ` · ${m.usuario}` : ''}
                      {m.anulado && m.motivo_anulacion ? ` · Anulado: ${m.motivo_anulacion}` : ''}
                    </p>
                    <EstadoAnulacion a={m.anulacion} anulado={m.anulado} corto />
                  </div>
                  <span className={`text-sm font-semibold whitespace-nowrap ${sale ? 'text-red-600' : 'text-emerald-600'}`}>
                    {sale ? '−' : '+'} {formatCurrency(m.monto)}
                  </span>
                  {!m.anulado && m.anulacion?.estado !== 'pendiente' && (
                    <button onClick={() => setAnulando(m)} title="Anular"
                      className="p-1.5 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition-colors">
                      <Ban size={14} />
                    </button>
                  )}
                </div>
              )
            })}
          </div>
          <div className="flex justify-end gap-4 mt-2 text-xs text-[#5F6B7A]">
            <span>Salidas: <b className="text-red-600">{formatCurrency(salidas)}</b></span>
            <span>Entradas: <b className="text-emerald-600">{formatCurrency(entradas)}</b></span>
          </div>
        </>
      )}

      {modal === 'gasto' && (
        <GastoCajaModal empresaId={empresaId} sesionId={sesionId} efectivoEsperado={efectivoEsperado}
          onClose={() => setModal(null)} onDone={listo} />
      )}
      {modal === 'movimiento' && (
        <MovimientoCajaModal sesionId={sesionId} efectivoEsperado={efectivoEsperado}
          onClose={() => setModal(null)} onDone={listo} />
      )}
      {anulando?.clase === 'movimiento' && <AnularMovimientoModal mov={anulando} onClose={() => setAnulando(null)} onDone={listo} />}
      {anulando?.clase === 'gasto' && (
        <AnularModal key={anulando.id} accion="Anular gasto" pideMotivo
          titulo={`${anulando.numero} · ${anulando.descripcion} · ${formatCurrency(anulando.monto)}`}
          onAnular={d => sesionCajaApi.anularGasto(anulando.id, d)}
          onHecho={() => { qc.invalidateQueries({ queryKey: ['caja-actual'] }); qc.invalidateQueries({ queryKey: ['gastos'] }) }}
          onClose={() => setAnulando(null)} />
      )}
    </div>
  )
}

function AvisoNegativo({ monto, esperado }: { monto: number; esperado: number }) {
  if (!(monto > esperado)) return null
  return (
    <p className="flex items-center gap-1.5 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
      <AlertTriangle size={13} className="shrink-0" />
      Es más de lo que debería haber en caja ({formatCurrency(esperado)}).
    </p>
  )
}

/* ── Gasto pagado con efectivo de la caja ── */
function GastoCajaModal({ empresaId, sesionId, efectivoEsperado, onClose, onDone }: {
  empresaId: number; sesionId: number; efectivoEsperado: number; onClose: () => void; onDone: (msg: string) => void
}) {
  const [categoria, setCategoria]   = useState('')
  const [descripcion, setDescripcion] = useState('')
  const [total, setTotal]           = useState('')
  const [beneficiario, setBeneficiario] = useState('')
  const [tipoDoc, setTipoDoc]       = useState<'sin_documento' | 'recibo' | 'factura'>('sin_documento')
  const [numeroDoc, setNumeroDoc]   = useState('')
  const [error, setError]           = useState('')

  const { data: categorias = [] } = useQuery({
    queryKey: ['categorias-gasto-opciones', empresaId],
    queryFn:  () => sesionCajaApi.categoriasGasto(empresaId).then(r => r.data.data ?? []),
  })

  const guardar = useMutation({
    mutationFn: () => sesionCajaApi.gasto(sesionId, {
      categoria_gasto_id: Number(categoria),
      descripcion: descripcion.trim(),
      total: Number(total),
      beneficiario: beneficiario.trim() || undefined,
      tipo_documento: tipoDoc,
      numero_documento: tipoDoc !== 'sin_documento' ? numeroDoc.trim() || undefined : undefined,
    }),
    onSuccess: (r) => onDone(r.data.message),
    onError: (e) => setError(getAxiosError(e)),
  })

  return (
    <Modal open onClose={onClose} title="Gasto en efectivo de la caja">
      <div className="space-y-3">
        <div className="grid grid-cols-2 gap-3">
          <div>
            <label className={labelCls}>Categoría *</label>
            <select value={categoria} onChange={e => setCategoria(e.target.value)} className={inputCls}>
              <option value="">Elegir…</option>
              {categorias.map(c => <option key={c.id} value={c.id}>{c.nombre}</option>)}
            </select>
          </div>
          <div>
            <label className={labelCls}>Monto (L) *</label>
            <input type="number" min="0" step="0.01" value={total} onChange={e => setTotal(e.target.value)} placeholder="0.00" className={inputCls} />
          </div>
        </div>
        <div>
          <label className={labelCls}>Descripción *</label>
          <input value={descripcion} onChange={e => setDescripcion(e.target.value)} placeholder="Flete de mercadería, agua para la tienda…" className={inputCls} />
        </div>
        <div>
          <label className={labelCls}>Pagado a</label>
          <input value={beneficiario} onChange={e => setBeneficiario(e.target.value)} placeholder="Nombre de quien recibió el dinero" className={inputCls} />
        </div>
        <div className="grid grid-cols-2 gap-3">
          <div>
            <label className={labelCls}>Documento</label>
            <select value={tipoDoc} onChange={e => setTipoDoc(e.target.value as typeof tipoDoc)} className={inputCls}>
              <option value="sin_documento">Sin documento</option>
              <option value="recibo">Recibo</option>
              <option value="factura">Factura</option>
            </select>
          </div>
          {tipoDoc !== 'sin_documento' && (
            <div>
              <label className={labelCls}>N° de {tipoDoc}</label>
              <input value={numeroDoc} onChange={e => setNumeroDoc(e.target.value)} className={inputCls} />
            </div>
          )}
        </div>
        {tipoDoc === 'factura' && (
          <p className="text-xs text-[#5F6B7A]">El CAI, el RTN y el ISV de la factura se completan después en Finanzas → Gastos.</p>
        )}
        <AvisoNegativo monto={Number(total)} esperado={efectivoEsperado} />
        {error && <p className="text-sm text-red-600">{error}</p>}
        <div className="flex justify-end gap-2 pt-1">
          <Button variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button loading={guardar.isPending} disabled={!categoria || !descripcion.trim() || !(Number(total) > 0)}
            onClick={() => { setError(''); guardar.mutate() }}>
            Registrar gasto
          </Button>
        </div>
      </div>
    </Modal>
  )
}

/* ── Retiro, fondo u otro movimiento de efectivo ── */
function MovimientoCajaModal({ sesionId, efectivoEsperado, onClose, onDone }: {
  sesionId: number; efectivoEsperado: number; onClose: () => void; onDone: (msg: string) => void
}) {
  const [concepto, setConcepto] = useState<'retiro' | 'fondo' | 'otro'>('retiro')
  const [tipoOtro, setTipoOtro] = useState<'salida' | 'entrada'>('salida')
  const [monto, setMonto]       = useState('')
  const [descripcion, setDescripcion] = useState('')
  const [error, setError]       = useState('')

  const sale = concepto === 'retiro' || (concepto === 'otro' && tipoOtro === 'salida')

  const guardar = useMutation({
    mutationFn: () => sesionCajaApi.movimiento(sesionId, {
      concepto, tipo: concepto === 'otro' ? tipoOtro : undefined,
      monto: Number(monto), descripcion: descripcion.trim(),
    }),
    onSuccess: (r) => onDone(r.data.message),
    onError: (e) => setError(getAxiosError(e)),
  })

  const opciones = [
    { k: 'retiro', label: 'Retiro',          hint: 'Sale efectivo: resguardo, se lo lleva el dueño…' },
    { k: 'fondo',  label: 'Agregar fondo',   hint: 'Entra efectivo: monedas o billetes para cambio' },
    { k: 'otro',   label: 'Otro',            hint: 'Préstamo a un empleado, devolución de un vale…' },
  ] as const

  return (
    <Modal open onClose={onClose} title="Retiro o entrada de efectivo">
      <div className="space-y-3">
        <div className="grid grid-cols-3 gap-2">
          {opciones.map(o => (
            <button key={o.k} onClick={() => setConcepto(o.k)}
              className={`rounded-lg border px-3 py-2 text-left transition-all ${
                concepto === o.k ? 'border-[var(--cp)] bg-[var(--cp)]/5 ring-2 ring-[var(--cp)]/20' : 'border-gray-200 hover:border-gray-300'
              }`}>
              <p className="text-sm font-semibold text-[var(--cs)]">{o.label}</p>
              <p className="text-[11px] text-[#5F6B7A] leading-tight mt-0.5">{o.hint}</p>
            </button>
          ))}
        </div>
        {concepto === 'otro' && (
          <div className="flex gap-4 text-sm">
            {(['salida', 'entrada'] as const).map(t => (
              <label key={t} className="flex items-center gap-1.5 cursor-pointer">
                <input type="radio" checked={tipoOtro === t} onChange={() => setTipoOtro(t)} />
                {t === 'salida' ? 'Sale de la caja' : 'Entra a la caja'}
              </label>
            ))}
          </div>
        )}
        <div>
          <label className={labelCls}>Monto (L) *</label>
          <input type="number" min="0" step="0.01" value={monto} onChange={e => setMonto(e.target.value)} placeholder="0.00" className={inputCls} />
        </div>
        <div>
          <label className={labelCls}>Motivo *</label>
          <input value={descripcion} onChange={e => setDescripcion(e.target.value)}
            placeholder={sale ? 'Resguardo en caja fuerte, retiro del dueño…' : 'Cambio traído del banco…'} className={inputCls} />
        </div>
        {sale && <AvisoNegativo monto={Number(monto)} esperado={efectivoEsperado} />}
        <p className="text-xs text-[#5F6B7A]">
          Si el efectivo va al banco, regístralo como <b>depósito de caja</b> en Finanzas → Bancos para que entre a la cuenta.
        </p>
        {error && <p className="text-sm text-red-600">{error}</p>}
        <div className="flex justify-end gap-2 pt-1">
          <Button variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button loading={guardar.isPending} disabled={!(Number(monto) > 0) || descripcion.trim().length < 3}
            onClick={() => { setError(''); guardar.mutate() }}>
            {sale ? 'Registrar salida' : 'Registrar entrada'}
          </Button>
        </div>
      </div>
    </Modal>
  )
}

/* ── Anular con motivo ── */
function AnularMovimientoModal({ mov, onClose, onDone }: { mov: MovimientoEfectivoCaja; onClose: () => void; onDone: (msg: string) => void }) {
  const [motivo, setMotivo] = useState('')
  const [error, setError]   = useState('')
  const anular = useMutation({
    mutationFn: () => sesionCajaApi.anularMovimiento(mov.id, motivo.trim()),
    onSuccess: () => onDone('Movimiento anulado.'),
    onError: (e) => setError(getAxiosError(e)),
  })

  return (
    <Modal open onClose={onClose} title="Anular movimiento de caja" size="sm">
      <div className="space-y-3">
        <p className="text-sm text-[var(--cs)]">
          {mov.descripcion} · <b>{formatCurrency(mov.monto)}</b>
        </p>
        <div>
          <label className={labelCls}>Motivo *</label>
          <input value={motivo} onChange={e => setMotivo(e.target.value)} placeholder="Se registró dos veces, monto equivocado…" className={inputCls} autoFocus />
        </div>
        {error && <p className="text-sm text-red-600">{error}</p>}
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button variant="danger" loading={anular.isPending} disabled={motivo.trim().length < 3}
            onClick={() => { setError(''); anular.mutate() }}>
            Anular
          </Button>
        </div>
      </div>
    </Modal>
  )
}
