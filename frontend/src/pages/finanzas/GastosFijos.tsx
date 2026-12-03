import { useMemo, useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { CalendarClock, ChevronLeft, ChevronRight, Settings2, CheckCircle2, Plus, Pencil } from 'lucide-react'
import { gastosApi, gastosFijosApi, proveedoresApi } from '@/api/recursos'
import Modal from '@/components/ui/Modal'
import Button from '@/components/ui/Button'
import ComboBox from '@/components/ui/ComboBox'
import { useToast } from '@/components/ui/Toast'
import TarjetaSelect from '@/components/tarjetas/TarjetaSelect'
import CuentaSelect from '@/components/tarjetas/CuentaSelect'
import { METODO_COMPRA_LABEL } from '@/lib/metodosPago'
import { formatCurrency, formatDate, getAxiosError, todayISO, cn } from '@/lib/utils'
import { mesTexto, moverMes } from '@/lib/gastos'
import type { GastoFijo, MetodoPagoCompra, TipoDocumentoGasto } from '@/types'

const METODOS: MetodoPagoCompra[] = ['efectivo', 'transferencia', 'debito', 'cheque', 'tarjeta']
const inputCls = 'w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-[var(--cs)] bg-white focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]'
const labelCls = 'block text-xs font-medium text-gray-600 mb-1'

const ESTADO: Record<NonNullable<GastoFijo['estado']>, { cls: string; texto: (f: GastoFijo) => string }> = {
  registrado:   { cls: 'border-emerald-200 bg-emerald-50/60', texto: f => `Registrado · ${f.gasto?.numero}` },
  vencido:      { cls: 'border-red-200 bg-red-50/60',         texto: f => `Vencido hace ${Math.abs(f.dias ?? 0)} día${Math.abs(f.dias ?? 0) !== 1 ? 's' : ''}` },
  vence_pronto: { cls: 'border-amber-200 bg-amber-50/60',     texto: f => (f.dias === 0 ? 'Vence hoy' : `Vence en ${f.dias} día${f.dias !== 1 ? 's' : ''}`) },
  pendiente:    { cls: 'border-gray-200 bg-white',            texto: f => `Vence el ${formatDate(f.vence)}` },
}

/**
 * Franja "Gastos fijos del mes": cada gasto fijo activo con su estado.
 * No se muestra nada si la empresa no tiene gastos fijos, salvo el enlace para crearlos.
 */
export default function GastosFijosFranja({ empresaId, onRegistrar }: {
  empresaId: number
  onRegistrar: (fijo: GastoFijo, periodo: string) => void
}) {
  const [periodo, setPeriodo] = useState(todayISO().slice(0, 7))
  const [administrar, setAdministrar] = useState(false)

  const { data } = useQuery({
    queryKey: ['gastos', 'fijos', empresaId, periodo],
    queryFn:  () => gastosFijosApi.list(empresaId, periodo).then(r => r.data.data!),
    enabled:  empresaId > 0,
    placeholderData: p => p,
  })
  const fijos = data?.fijos ?? []

  const pendientes = fijos.filter(f => f.estado !== 'registrado')
  const porPagar   = pendientes.reduce((s, f) => s + (f.monto ?? 0), 0)

  if (!data) return null
  if (fijos.length === 0) {
    return (
      <>
        <button onClick={() => setAdministrar(true)}
          className="w-full flex items-center gap-2 rounded-xl border border-dashed border-gray-300 px-4 py-3 text-sm text-[#5F6B7A] hover:border-[var(--cp)] hover:text-[var(--cp)] transition-colors">
          <CalendarClock size={16} />
          <span><b>Gastos fijos:</b> define el alquiler, la luz, el internet… y el sistema te recordará cada mes cuáles faltan por registrar.</span>
        </button>
        {administrar && <AdministrarFijosModal empresaId={empresaId} onClose={() => setAdministrar(false)} />}
      </>
    )
  }

  return (
    <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
      <div className="flex flex-wrap items-center gap-2 mb-3">
        <CalendarClock size={16} className="text-[var(--cp)]" />
        <p className="text-sm font-bold text-[var(--cs)]">Gastos fijos</p>
        <div className="flex items-center gap-1 ml-1">
          <button onClick={() => setPeriodo(p => moverMes(p, -1))} className="p-1 rounded hover:bg-gray-100 text-[#5F6B7A]" title="Mes anterior"><ChevronLeft size={15} /></button>
          <span className="text-sm font-semibold text-[var(--cs)] capitalize min-w-[120px] text-center">{mesTexto(periodo)}</span>
          <button onClick={() => setPeriodo(p => moverMes(p, 1))} className="p-1 rounded hover:bg-gray-100 text-[#5F6B7A]" title="Mes siguiente"><ChevronRight size={15} /></button>
        </div>
        <span className="text-xs text-[#5F6B7A]">
          {pendientes.length === 0 ? 'Todos registrados' : `${pendientes.length} por registrar${porPagar > 0 ? ` · ${formatCurrency(porPagar)}${pendientes.some(f => f.monto_variable) ? ' + variables' : ''}` : ''}`}
        </span>
        <Button size="sm" variant="ghost" className="ml-auto" icon={<Settings2 size={14} />} onClick={() => setAdministrar(true)}>Administrar</Button>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
        {fijos.map(f => {
          const e = ESTADO[f.estado ?? 'pendiente']
          return (
            <div key={f.id} className={cn('rounded-lg border px-3 py-2.5 flex flex-col gap-1', e.cls)}>
              <div className="flex items-start justify-between gap-2">
                <p className="text-sm font-semibold text-[var(--cs)] leading-tight">{f.nombre}</p>
                <p className="text-sm font-bold text-[var(--cs)] whitespace-nowrap">
                  {f.estado === 'registrado' ? formatCurrency(f.gasto!.total) : f.monto != null ? formatCurrency(f.monto) : 'Variable'}
                </p>
              </div>
              <p className={cn('text-xs', f.estado === 'vencido' ? 'text-red-600 font-semibold' : f.estado === 'vence_pronto' ? 'text-amber-700 font-semibold' : 'text-[#5F6B7A]')}>
                {f.estado === 'registrado' && <CheckCircle2 size={11} className="inline mr-1 text-emerald-600" />}
                {e.texto(f)}
              </p>
              {f.estado !== 'registrado' && (
                <button onClick={() => onRegistrar(f, periodo)}
                  className="self-start mt-0.5 text-xs font-semibold text-[var(--cp)] hover:underline">
                  Registrar →
                </button>
              )}
            </div>
          )
        })}
      </div>
      {administrar && <AdministrarFijosModal empresaId={empresaId} onClose={() => setAdministrar(false)} />}
    </div>
  )
}

/* ── Lista y formulario de gastos fijos ─────────────────────────── */
function AdministrarFijosModal({ empresaId, onClose }: { empresaId: number; onClose: () => void }) {
  const [editando, setEditando] = useState<GastoFijo | 'nuevo' | null>(null)
  const { data } = useQuery({
    queryKey: ['gastos', 'fijos', empresaId, 'todos'],
    queryFn:  () => gastosFijosApi.list(empresaId, undefined, true).then(r => r.data.data!),
  })
  const todos = [...(data?.fijos ?? []), ...(data?.inactivos ?? [])]

  if (editando) {
    return <FijoFormModal empresaId={empresaId} fijo={editando === 'nuevo' ? null : editando} onClose={() => setEditando(null)} />
  }

  return (
    <Modal open onClose={onClose} title="Gastos fijos" size="lg">
      <div className="space-y-3">
        <p className="text-sm text-[#5F6B7A]">
          Gastos que se pagan cada mes. El sistema no los registra solo: te muestra cuáles faltan y los registras con el formulario ya lleno (confirmas el monto y el número de factura).
        </p>
        <div className="divide-y divide-gray-50 border border-gray-100 rounded-lg">
          {todos.length === 0 && <p className="text-sm text-[#5F6B7A] text-center py-6">Aún no hay gastos fijos.</p>}
          {todos.map(f => (
            <div key={f.id} className={cn('flex items-center gap-3 px-3 py-2', !f.activo && 'opacity-50')}>
              <div className="flex-1 min-w-0">
                <p className="text-sm font-semibold text-[var(--cs)] truncate">{f.nombre}{!f.activo && ' (desactivado)'}</p>
                <p className="text-xs text-[#5F6B7A] truncate">
                  {f.categoria} · día {f.dia_mes} · {METODO_COMPRA_LABEL[f.metodo_pago]}
                </p>
              </div>
              <span className="text-sm font-semibold text-[var(--cs)]">{f.monto != null ? formatCurrency(f.monto) : 'Variable'}{f.monto_variable && f.monto != null ? ' aprox.' : ''}</span>
              <button onClick={() => setEditando(f)} className="p-1.5 rounded text-gray-400 hover:text-[var(--cp)] hover:bg-gray-100" title="Editar"><Pencil size={14} /></button>
            </div>
          ))}
        </div>
        <div className="flex justify-between">
          <Button variant="secondary" onClick={onClose}>Cerrar</Button>
          <Button icon={<Plus size={15} />} onClick={() => setEditando('nuevo')}>Nuevo gasto fijo</Button>
        </div>
      </div>
    </Modal>
  )
}

function FijoFormModal({ empresaId, fijo, onClose }: { empresaId: number; fijo: GastoFijo | null; onClose: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [nombre, setNombre]         = useState(fijo?.nombre ?? '')
  const [categoriaId, setCategoriaId] = useState(fijo ? String(fijo.categoria_gasto_id) : '')
  const [proveedorId, setProveedorId] = useState(fijo?.proveedor_id ? String(fijo.proveedor_id) : '')
  const [beneficiario, setBeneficiario] = useState(fijo?.beneficiario ?? '')
  const [variable, setVariable]     = useState(fijo?.monto_variable ?? false)
  const [monto, setMonto]           = useState(fijo?.monto != null ? String(fijo.monto) : '')
  const [dia, setDia]               = useState(fijo ? String(fijo.dia_mes) : '')
  const [metodo, setMetodo]         = useState<MetodoPagoCompra>(fijo?.metodo_pago ?? 'transferencia')
  const [cuentaId, setCuentaId]     = useState(fijo?.cuenta_bancaria_id ? String(fijo.cuenta_bancaria_id) : '')
  const [tarjetaId, setTarjetaId]   = useState(fijo?.tarjeta_credito_id ? String(fijo.tarjeta_credito_id) : '')
  const [tipoDoc, setTipoDoc]       = useState<TipoDocumentoGasto>(fijo?.tipo_documento ?? 'factura')
  const [activo, setActivo]         = useState(fijo?.activo ?? true)
  const [error, setError]           = useState('')

  const { data: categorias = [] } = useQuery({
    queryKey: ['gastos', 'categorias', empresaId],
    queryFn:  () => gastosApi.categorias(empresaId, true).then(r => r.data.data ?? []),
  })
  const { data: proveedores = [] } = useQuery({
    queryKey: ['proveedores-all', empresaId],
    queryFn:  () => proveedoresApi.list({ empresa_id: empresaId, per_page: 200 }).then(r => r.data.data),
  })
  const opcionesProv = useMemo(() => [
    { value: '', label: '— Ninguno (escribir nombre) —' },
    ...proveedores.map(p => ({ value: String(p.id), label: p.nombre })),
  ], [proveedores])

  const guardar = useMutation({
    mutationFn: () => {
      const d = {
        empresa_id: empresaId, nombre: nombre.trim(), categoria_gasto_id: Number(categoriaId),
        proveedor_id: proveedorId ? Number(proveedorId) : null, beneficiario: proveedorId ? null : beneficiario.trim() || null,
        monto_variable: variable, monto: monto ? Number(monto) : null, dia_mes: Number(dia),
        metodo_pago: metodo,
        cuenta_bancaria_id: ['debito', 'transferencia', 'cheque'].includes(metodo) && cuentaId ? Number(cuentaId) : null,
        tarjeta_credito_id: metodo === 'tarjeta' && tarjetaId ? Number(tarjetaId) : null,
        tipo_documento: tipoDoc, activo,
      }
      return fijo ? gastosFijosApi.update(fijo.id, d) : gastosFijosApi.create(d)
    },
    onSuccess: (r) => {
      qc.invalidateQueries({ queryKey: ['gastos', 'fijos'] })
      qc.invalidateQueries({ queryKey: ['dashboard'] })
      toast.success(r.data.message)
      onClose()
    },
    onError: (e) => setError(getAxiosError(e)),
  })

  const enviar = () => {
    setError('')
    if (nombre.trim().length < 2) return setError('Ponle un nombre (p. ej. "Alquiler del local").')
    if (!categoriaId) return setError('Elige la categoría.')
    const d = Number(dia)
    if (!(d >= 1 && d <= 31)) return setError('El día de pago debe ser entre 1 y 31.')
    if (!variable && !(Number(monto) > 0)) return setError('Escribe el monto o marca que es variable.')
    if (metodo === 'tarjeta' && !tarjetaId) return setError('Selecciona la tarjeta de crédito.')
    guardar.mutate()
  }

  return (
    <Modal open onClose={onClose} title={fijo ? `Gasto fijo: ${fijo.nombre}` : 'Nuevo gasto fijo'} size="lg">
      <div className="space-y-4">
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label className={labelCls}>Nombre *</label>
            <input value={nombre} onChange={e => setNombre(e.target.value)} placeholder="Alquiler del local, Internet, Luz…" className={inputCls} autoFocus />
          </div>
          <div>
            <label className={labelCls}>Categoría *</label>
            <select value={categoriaId} onChange={e => setCategoriaId(e.target.value)} className={inputCls}>
              <option value="">Elegir…</option>
              {categorias.filter(c => c.activo !== false || String(c.id) === categoriaId).map(c => <option key={c.id} value={c.id}>{c.nombre}</option>)}
            </select>
          </div>
          <ComboBox label="Proveedor" value={proveedorId} onChange={setProveedorId} options={opcionesProv} placeholder="— Ninguno —" />
          {!proveedorId && (
            <div>
              <label className={labelCls}>Pagado a</label>
              <input value={beneficiario} onChange={e => setBeneficiario(e.target.value)} className={inputCls} />
            </div>
          )}
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label className={labelCls}>{variable ? 'Monto aproximado (L)' : 'Monto (L) *'}</label>
            <input type="number" min="0" step="0.01" value={monto} onChange={e => setMonto(e.target.value)} placeholder={variable ? 'Opcional' : '0.00'} className={inputCls} />
          </div>
          <div>
            <label className={labelCls}>Día de pago (1–31) *</label>
            <input type="number" min="1" max="31" value={dia} onChange={e => setDia(e.target.value)} className={inputCls} />
          </div>
          <label className="flex items-center gap-2 text-sm text-[#5F6B7A] cursor-pointer pb-2">
            <input type="checkbox" checked={variable} onChange={e => setVariable(e.target.checked)} className="rounded accent-[var(--cp)]" />
            Cambia cada mes (luz, agua…)
          </label>
        </div>
        <p className="text-[11px] text-[#5F6B7A] -mt-2">Si el mes tiene menos días (p. ej. día 31 en febrero), vence el último día del mes.</p>

        <div>
          <label className={labelCls}>Forma de pago habitual</label>
          <div className="flex flex-wrap gap-1 p-1 bg-[#F4F7FA] border border-gray-200 rounded-lg">
            {METODOS.map(m => (
              <button key={m} type="button" onClick={() => setMetodo(m)}
                className={`flex-1 min-w-[90px] py-1.5 rounded-md text-xs sm:text-sm font-semibold transition-all ${
                  metodo === m ? 'bg-white text-[var(--cp)] shadow-sm' : 'text-[#5F6B7A] hover:text-[var(--cs)]'}`}>
                {METODO_COMPRA_LABEL[m]}
              </button>
            ))}
          </div>
          {metodo === 'tarjeta' && <TarjetaSelect empresaId={empresaId} value={tarjetaId} onChange={setTarjetaId} className="mt-3" />}
          {['debito', 'transferencia', 'cheque'].includes(metodo) && (
            <CuentaSelect empresaId={empresaId} value={cuentaId} onChange={setCuentaId} uso="cuenta_pagos_id" label="Cuenta de donde sale el pago" className="mt-3" />
          )}
        </div>

        <div className="flex flex-wrap items-center gap-4">
          <div>
            <label className={labelCls}>Documento que entregan</label>
            <select value={tipoDoc} onChange={e => setTipoDoc(e.target.value as TipoDocumentoGasto)} className={inputCls}>
              <option value="factura">Factura</option>
              <option value="recibo">Recibo</option>
              <option value="sin_documento">Sin documento</option>
            </select>
          </div>
          {fijo && (
            <label className="flex items-center gap-2 text-sm text-[#5F6B7A] cursor-pointer mt-4">
              <input type="checkbox" checked={activo} onChange={e => setActivo(e.target.checked)} className="rounded accent-[var(--cp)]" />
              Activo (desmárcalo si ya no se paga; los gastos anteriores se conservan)
            </label>
          )}
        </div>

        {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg">{error}</p>}
        <div className="flex justify-end gap-2 pt-3 border-t border-gray-100">
          <Button variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button loading={guardar.isPending} onClick={enviar}>{fijo ? 'Guardar cambios' : 'Agregar gasto fijo'}</Button>
        </div>
      </div>
    </Modal>
  )
}
