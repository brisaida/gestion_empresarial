import { useMemo, useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Receipt, Plus, Tags, FileSpreadsheet, Ban, Copy, Pencil, Paperclip, Percent, Landmark, Wallet } from 'lucide-react'
import { useAuth } from '@/stores/authStore'
import { gastosApi, proveedoresApi, empresaApi } from '@/api/recursos'
import { Table, Pagination, type Column } from '@/components/ui/Table'
import Button from '@/components/ui/Button'
import Modal from '@/components/ui/Modal'
import SearchBar from '@/components/ui/SearchBar'
import Badge from '@/components/ui/Badge'
import ComboBox from '@/components/ui/ComboBox'
import { useToast } from '@/components/ui/Toast'
import TarjetaSelect from '@/components/tarjetas/TarjetaSelect'
import CuentaSelect from '@/components/tarjetas/CuentaSelect'
import { METODO_COMPRA_LABEL } from '@/lib/metodosPago'
import { exportarExcel } from '@/lib/exportExcel'
import { formatCurrency, formatDate, getAxiosError, todayISO, imgUrl, cn } from '@/lib/utils'
import type { Gasto, GastoFijo, MetodoPagoCompra, TipoDocumentoGasto } from '@/types'
import GastosFijosFranja from './GastosFijos'
import { mesTexto } from '@/lib/gastos'

const METODOS: MetodoPagoCompra[] = ['efectivo', 'transferencia', 'debito', 'cheque', 'tarjeta']
const DOC_LABEL: Record<TipoDocumentoGasto, string> = { factura: 'Factura', recibo: 'Recibo', sin_documento: 'Sin documento' }
const inputCls = 'w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-[var(--cs)] bg-white focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)] disabled:bg-gray-50 disabled:text-gray-500'
const labelCls = 'block text-xs font-medium text-gray-600 mb-1'

const inicioMes = () => todayISO().slice(0, 8) + '01'

/** Cómo se abrió el formulario: nuevo, copia de otro gasto o edición de uno existente. */
type FormModo = { modo: 'nuevo' } | { modo: 'duplicar'; base: Gasto } | { modo: 'editar'; gasto: Gasto }
  | { modo: 'fijo'; fijo: GastoFijo; periodo: string }

/** Datos de un gasto fijo con la forma de un gasto, para llenar el formulario. */
function baseDeFijo(f: GastoFijo, periodo: string): Gasto {
  return {
    id: 0, numero: '', fecha: todayISO(), categoria_gasto_id: f.categoria_gasto_id, categoria: f.categoria,
    proveedor_id: f.proveedor_id, proveedor: f.proveedor, beneficiario: f.beneficiario, pagado_a: f.proveedor ?? f.beneficiario,
    descripcion: `${f.nombre} de ${mesTexto(periodo)}`, tipo_documento: f.tipo_documento, numero_documento: null, cai: null,
    rtn: f.rtn ?? null, subtotal: 0, isv: 0, total: f.monto_variable ? 0 : f.monto ?? 0, metodo_pago: f.metodo_pago,
    desde_caja: false, sesion_caja_id: null, cuenta_bancaria_id: f.cuenta_bancaria_id, tarjeta_credito_id: f.tarjeta_credito_id,
    referencia: null, adjunto_url: null, observaciones: null, anulado: false, anulado_at: null, motivo_anulacion: null, created_at: null,
  }
}

function describirPago(g: Gasto): string {
  const m = METODO_COMPRA_LABEL[g.metodo_pago] ?? g.metodo_pago
  if (g.metodo_pago === 'efectivo') return g.desde_caja ? `${m} (caja)` : m
  if (g.metodo_pago === 'tarjeta') return g.tarjeta ? `${m} · ${g.tarjeta}` : m
  return g.cuenta_bancaria ? `${m} · ${g.cuenta_bancaria}` : `${m} · sin banco`
}

export default function GastosPage() {
  const { state } = useAuth()
  const empresaId = state.empresaActiva?.id ?? 0
  const qc = useQueryClient()
  const toast = useToast()

  const [desde, setDesde]       = useState(inicioMes())
  const [hasta, setHasta]       = useState(todayISO())
  const [categoria, setCategoria] = useState('')
  const [metodo, setMetodo]     = useState('')
  const [search, setSearch]     = useState('')
  const [anulados, setAnulados] = useState(false)
  const [page, setPage]         = useState(1)
  const [form, setForm]         = useState<FormModo | null>(null)
  const [anular, setAnular]     = useState<Gasto | null>(null)
  const [verCategorias, setVerCategorias] = useState(false)
  const [exportando, setExportando] = useState(false)

  const filtros = {
    empresa_id: empresaId, fecha_desde: desde || undefined, fecha_hasta: hasta || undefined,
    categoria_gasto_id: categoria || undefined, metodo_pago: metodo || undefined, search: search || undefined,
  }

  const { data: lista, isLoading } = useQuery({
    queryKey: ['gastos', 'lista', filtros, anulados, page],
    queryFn:  () => gastosApi.list({ ...filtros, incluir_anulados: anulados ? 1 : undefined, page, per_page: 20 }).then(r => r.data),
    enabled:  empresaId > 0,
    placeholderData: p => p,
  })

  const { data: resumen } = useQuery({
    queryKey: ['gastos', 'resumen', filtros],
    queryFn:  () => gastosApi.resumen(filtros).then(r => r.data.data),
    enabled:  empresaId > 0,
    placeholderData: p => p,
  })

  const { data: categorias = [] } = useQuery({
    queryKey: ['gastos', 'categorias', empresaId],
    queryFn:  () => gastosApi.categorias(empresaId, true).then(r => r.data.data ?? []),
    enabled:  empresaId > 0,
  })

  const { data: empresaConfig } = useQuery({
    queryKey: ['empresa', empresaId],
    queryFn:  () => empresaApi.get(empresaId).then(r => r.data.data),
    enabled:  empresaId > 0,
    staleTime: 5 * 60_000,
  })

  const cambiaFiltro = <T,>(set: (v: T) => void) => (v: T) => { set(v); setPage(1) }

  const exportar = async () => {
    setExportando(true)
    try {
      const res = await gastosApi.list({ ...filtros, incluir_anulados: anulados ? 1 : undefined, page: 1, per_page: 9999 })
      const rows = (res.data.data as Gasto[]).map(g => ({
        'Número':       g.numero,
        'Fecha':        formatDate(g.fecha),
        'Categoría':    g.categoria ?? '',
        'Descripción':  g.descripcion,
        'Pagado a':     g.pagado_a ?? '',
        'RTN':          g.rtn ?? '',
        'Documento':    DOC_LABEL[g.tipo_documento],
        'N° documento': g.numero_documento ?? '',
        'CAI':          g.cai ?? '',
        'Subtotal':     g.subtotal,
        'ISV':          g.isv,
        'Total':        g.total,
        'Forma de pago': describirPago(g),
        'Referencia':   g.referencia ?? '',
        'Estado':       g.anulado ? `Anulado: ${g.motivo_anulacion ?? ''}` : 'Vigente',
        'Registró':     g.usuario ?? '',
      }))
      if (!rows.length) { toast.error('No hay gastos en el período para exportar.'); return }
      await exportarExcel(rows, {
        hoja: 'Gastos', archivo: `gastos_${desde || 'inicio'}_${hasta || 'hoy'}`,
        titulo: `Gastos del ${desde ? formatDate(desde) : 'inicio'} al ${hasta ? formatDate(hasta) : 'hoy'}`,
        empresa: empresaConfig ?? { nombre: state.empresaActiva?.nombre ?? 'Empresa' },
      })
    } catch (e) {
      toast.error(getAxiosError(e))
    } finally {
      setExportando(false)
    }
  }

  const cols: Column<Gasto>[] = [
    { key: 'numero', header: 'Gasto', width: '120px', cell: g => (
      <div>
        <p className="font-mono text-sm font-bold text-[var(--cp)]">{g.numero}</p>
        <p className="text-xs text-[#5F6B7A]">{formatDate(g.fecha)}</p>
      </div>
    ) },
    { key: 'detalle', header: 'Detalle', cell: g => (
      <button onClick={() => setForm({ modo: 'editar', gasto: g })} className="text-left group max-w-[340px]">
        <p className={cn('font-semibold text-[var(--cs)] group-hover:text-[var(--cp)] truncate', g.anulado && 'line-through')}>{g.descripcion}</p>
        <p className="text-xs text-[#5F6B7A] truncate">{g.categoria}{g.pagado_a ? ` · ${g.pagado_a}` : ''}</p>
      </button>
    ) },
    { key: 'documento', header: 'Documento', cell: g => (
      <div className="text-xs text-[#5F6B7A]">
        <p>{DOC_LABEL[g.tipo_documento]}{g.numero_documento ? ` ${g.numero_documento}` : ''}</p>
        {g.adjunto_url && (
          <a href={imgUrl(g.adjunto_url) ?? '#'} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-[var(--cp)] hover:underline">
            <Paperclip size={11} /> Ver adjunto
          </a>
        )}
      </div>
    ) },
    { key: 'pago', header: 'Forma de pago', cell: g => <span className="text-xs text-[#5F6B7A]">{describirPago(g)}{g.referencia ? ` · ${g.referencia}` : ''}</span> },
    { key: 'total', header: 'Total', align: 'right', cell: g => (
      <div>
        <p className={g.anulado ? 'line-through text-gray-400' : 'font-bold text-[var(--cs)]'}>{formatCurrency(g.total)}</p>
        {g.isv > 0 && <p className="text-[11px] text-[#5F6B7A]">ISV {formatCurrency(g.isv)}</p>}
      </div>
    ) },
    { key: 'acciones', header: '', align: 'right', width: '120px', cell: g => (
      <div className="flex items-center justify-end gap-0.5">
        {g.anulado ? (
          <span title={g.motivo_anulacion ?? ''}><Badge variant="red">Anulado</Badge></span>
        ) : (
          <>
            <button onClick={() => setForm({ modo: 'editar', gasto: g })} title="Ver / corregir datos" className="p-1.5 rounded text-gray-400 hover:text-[var(--cp)] hover:bg-gray-100"><Pencil size={14} /></button>
            <button onClick={() => setForm({ modo: 'duplicar', base: g })} title="Duplicar (registrar otro igual)" className="p-1.5 rounded text-gray-400 hover:text-[var(--cp)] hover:bg-gray-100"><Copy size={14} /></button>
            <button onClick={() => setAnular(g)} title="Anular" className="p-1.5 rounded text-gray-400 hover:text-red-600 hover:bg-red-50"><Ban size={14} /></button>
          </>
        )}
      </div>
    ) },
  ]

  const maxCat = Math.max(1, ...(resumen?.por_categoria.map(c => c.total) ?? [1]))
  const porBanco = (resumen?.por_metodo.transferencia ?? 0) + (resumen?.por_metodo.debito ?? 0) + (resumen?.por_metodo.cheque ?? 0)

  return (
    <div className="space-y-5 max-w-7xl mx-auto">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold text-[var(--cs)]">Gastos</h1>
          <p className="text-sm text-[#5F6B7A]">Alquiler, servicios, combustible, honorarios y demás gastos de operación</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="secondary" icon={<Tags size={15} />} onClick={() => setVerCategorias(true)}>Categorías</Button>
          <Button variant="secondary" icon={<FileSpreadsheet size={15} />} loading={exportando} onClick={exportar}>Exportar Excel</Button>
          <Button icon={<Plus size={15} />} onClick={() => setForm({ modo: 'nuevo' })}>Nuevo gasto</Button>
        </div>
      </div>

      {/* Período */}
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <label className={labelCls}>Desde</label>
          <input type="date" value={desde} max={hasta || undefined} onChange={e => cambiaFiltro(setDesde)(e.target.value)} className={inputCls} />
        </div>
        <div>
          <label className={labelCls}>Hasta</label>
          <input type="date" value={hasta} min={desde || undefined} onChange={e => cambiaFiltro(setHasta)(e.target.value)} className={inputCls} />
        </div>
        <div className="flex gap-1 pb-0.5">
          {[
            { l: 'Este mes', d: inicioMes(), h: todayISO() },
            { l: 'Mes anterior', ...mesAnterior() },
            { l: 'Este año', d: todayISO().slice(0, 4) + '-01-01', h: todayISO() },
          ].map(p => (
            <button key={p.l} onClick={() => { setDesde(p.d); setHasta(p.h); setPage(1) }}
              className={cn('px-2.5 py-1.5 rounded-lg text-xs font-semibold border transition-colors',
                desde === p.d && hasta === p.h ? 'border-[var(--cp)] text-[var(--cp)] bg-[var(--cp)]/5' : 'border-gray-200 text-[#5F6B7A] hover:bg-gray-50')}>
              {p.l}
            </button>
          ))}
        </div>
      </div>

      <GastosFijosFranja empresaId={empresaId} onRegistrar={(fijo, periodo) => setForm({ modo: 'fijo', fijo, periodo })} />

      {/* Resumen */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-3">
        <div className="grid grid-cols-2 lg:grid-cols-1 gap-3">
          <Kpi icon={<Receipt size={18} />} label="Gastado en el período" value={resumen?.total} sub={resumen ? `${resumen.cantidad} gasto${resumen.cantidad !== 1 ? 's' : ''} · ISV ${formatCurrency(resumen.isv)}` : ''} />
          <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-4 space-y-1.5 text-sm">
            <p className="text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Cómo se pagó</p>
            <Linea icon={<Wallet size={13} />} l="Efectivo" v={resumen?.por_metodo.efectivo} />
            <Linea icon={<Landmark size={13} />} l="Banco (transf., débito, cheque)" v={porBanco} />
            <Linea icon={<Receipt size={13} />} l="Tarjeta de crédito" v={resumen?.por_metodo.tarjeta} />
          </div>
        </div>
        <div className="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-4">
          <p className="text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-3">Por categoría</p>
          {!resumen?.por_categoria.length ? (
            <p className="text-sm text-[#5F6B7A] py-6 text-center">Sin gastos en el período.</p>
          ) : (
            <div className="space-y-2">
              {resumen.por_categoria.slice(0, 8).map(c => (
                <button key={c.id} onClick={() => cambiaFiltro(setCategoria)(categoria === String(c.id) ? '' : String(c.id))}
                  className={cn('w-full grid grid-cols-[150px_1fr_110px] items-center gap-3 text-sm rounded px-1 -mx-1 hover:bg-gray-50',
                    categoria === String(c.id) && 'bg-[var(--cp)]/5')}>
                  <span className="text-left text-[var(--cs)] truncate">{c.nombre}</span>
                  <span className="h-2 rounded-full bg-gray-100 overflow-hidden">
                    <span className="block h-full rounded-full bg-[var(--cp)]" style={{ width: `${(c.total / maxCat) * 100}%` }} />
                  </span>
                  <span className="text-right font-semibold text-[var(--cs)]">{formatCurrency(c.total)}</span>
                </button>
              ))}
              {resumen.por_categoria.length > 8 && (
                <p className="text-xs text-[#5F6B7A]">+ {resumen.por_categoria.length - 8} categorías más ({formatCurrency(resumen.por_categoria.slice(8).reduce((s, c) => s + c.total, 0))})</p>
              )}
            </div>
          )}
        </div>
      </div>

      {/* Lista */}
      <div className="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div className="p-4 border-b border-gray-100 flex flex-col md:flex-row md:items-center gap-3">
          <SearchBar value={search} onChange={cambiaFiltro(setSearch)} placeholder="Buscar por número, descripción, proveedor o documento…" />
          <select value={categoria} onChange={e => cambiaFiltro(setCategoria)(e.target.value)} className={cn(inputCls, 'md:w-52')}>
            <option value="">Todas las categorías</option>
            {categorias.map(c => <option key={c.id} value={c.id}>{c.nombre}{c.activo === false ? ' (inactiva)' : ''}</option>)}
          </select>
          <select value={metodo} onChange={e => cambiaFiltro(setMetodo)(e.target.value)} className={cn(inputCls, 'md:w-44')}>
            <option value="">Toda forma de pago</option>
            {METODOS.map(m => <option key={m} value={m}>{METODO_COMPRA_LABEL[m]}</option>)}
          </select>
          <label className="flex items-center gap-2 text-sm text-[#5F6B7A] whitespace-nowrap cursor-pointer">
            <input type="checkbox" checked={anulados} onChange={e => cambiaFiltro(setAnulados)(e.target.checked)} className="rounded accent-[var(--cp)]" />
            Ver anulados
          </label>
        </div>
        <Table columns={cols} data={lista?.data ?? []} loading={isLoading} emptyMessage="No hay gastos con estos filtros." />
        {lista?.meta && <Pagination currentPage={lista.meta.current_page} lastPage={lista.meta.last_page} total={lista.meta.total} onPage={setPage} />}
      </div>

      {form && (
        <GastoFormModal empresaId={empresaId} modo={form} onClose={() => setForm(null)}
          onSaved={(msg) => {
            qc.invalidateQueries({ queryKey: ['gastos'] })
            qc.invalidateQueries({ queryKey: ['caja-actual'] })
            qc.invalidateQueries({ queryKey: ['cuentas-banco'] })
            qc.invalidateQueries({ queryKey: ['tarjetas'] })
            qc.invalidateQueries({ queryKey: ['dashboard'] })
            toast.success(msg)
            setForm(null)
          }} />
      )}
      {anular && (
        <AnularGastoModal gasto={anular} onClose={() => setAnular(null)} onDone={(msg) => {
          qc.invalidateQueries({ queryKey: ['gastos'] })
          qc.invalidateQueries({ queryKey: ['caja-actual'] })
          toast.success(msg)
          setAnular(null)
        }} />
      )}
      {verCategorias && <CategoriasModal empresaId={empresaId} onClose={() => setVerCategorias(false)} />}
    </div>
  )
}

function mesAnterior(): { d: string; h: string } {
  const hoy = new Date()
  const ini = new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1)
  const fin = new Date(hoy.getFullYear(), hoy.getMonth(), 0)
  const iso = (x: Date) => `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`
  return { d: iso(ini), h: iso(fin) }
}

function Kpi({ icon, label, value, sub }: { icon: React.ReactNode; label: string; value?: number; sub?: string }) {
  return (
    <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-start gap-3">
      <div className="w-9 h-9 rounded-lg flex items-center justify-center shrink-0 bg-[var(--cp)]/10 text-[var(--cp)]">{icon}</div>
      <div className="min-w-0">
        <p className="text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide">{label}</p>
        <p className="text-xl font-bold text-[var(--cs)]">{formatCurrency(value ?? 0)}</p>
        {sub && <p className="text-[11px] text-[#5F6B7A] truncate">{sub}</p>}
      </div>
    </div>
  )
}

function Linea({ icon, l, v }: { icon: React.ReactNode; l: string; v?: number }) {
  return (
    <div className="flex items-center gap-2">
      <span className="text-[#5F6B7A]">{icon}</span>
      <span className="text-[#5F6B7A] flex-1">{l}</span>
      <span className={cn('font-semibold', (v ?? 0) > 0 ? 'text-[var(--cs)]' : 'text-gray-300')}>{formatCurrency(v ?? 0)}</span>
    </div>
  )
}

/* ── Formulario: nuevo, duplicar o corregir ─────────────────────── */
function GastoFormModal({ empresaId, modo, onClose, onSaved }: {
  empresaId: number; modo: FormModo; onClose: () => void; onSaved: (msg: string) => void
}) {
  const editando = modo.modo === 'editar'
  const fijo = modo.modo === 'fijo' ? modo : null
  const base = modo.modo === 'editar' ? modo.gasto : modo.modo === 'duplicar' ? modo.base : fijo ? baseDeFijo(fijo.fijo, fijo.periodo) : null

  const [fecha, setFecha]           = useState(editando ? base!.fecha : todayISO())
  const [categoriaId, setCategoriaId] = useState(base ? String(base.categoria_gasto_id) : '')
  const [proveedorId, setProveedorId] = useState(base?.proveedor_id ? String(base.proveedor_id) : '')
  const [beneficiario, setBeneficiario] = useState(base?.beneficiario ?? '')
  const [descripcion, setDescripcion] = useState(base?.descripcion ?? '')
  const [tipoDoc, setTipoDoc]       = useState<TipoDocumentoGasto>(base?.tipo_documento ?? 'factura')
  const [numeroDoc, setNumeroDoc]   = useState(editando ? base!.numero_documento ?? '' : '')
  const [cai, setCai]               = useState(base?.cai ?? '')
  const [rtn, setRtn]               = useState(base?.rtn ?? '')
  const [total, setTotal]           = useState(base && base.total > 0 ? String(base.total) : '')
  const [isv, setIsv]               = useState(base && base.isv > 0 ? String(base.isv) : '')
  const [metodo, setMetodo]         = useState<MetodoPagoCompra>(base?.metodo_pago ?? 'transferencia')
  const [desdeCaja, setDesdeCaja]   = useState(base?.desde_caja ?? false)
  const [cuentaId, setCuentaId]     = useState(base?.cuenta_bancaria_id ? String(base.cuenta_bancaria_id) : '')
  const [tarjetaId, setTarjetaId]   = useState(base?.tarjeta_credito_id ? String(base.tarjeta_credito_id) : '')
  const [referencia, setReferencia] = useState(editando ? base!.referencia ?? '' : '')
  const [observaciones, setObs]     = useState(base?.observaciones ?? '')
  const [archivo, setArchivo]       = useState<File | null>(null)
  const [error, setError]           = useState('')

  const { data: categorias = [] } = useQuery({
    queryKey: ['gastos', 'categorias', empresaId],
    queryFn:  () => gastosApi.categorias(empresaId, true).then(r => r.data.data ?? []),
  })
  const { data: proveedores = [] } = useQuery({
    queryKey: ['proveedores-all', empresaId],
    queryFn:  () => proveedoresApi.list({ empresa_id: empresaId, per_page: 200 }).then(r => r.data.data),
  })

  // Al elegir proveedor se propone su RTN (si la factura aún no tiene uno)
  const elegirProveedor = (v: string) => {
    setProveedorId(v)
    const p = proveedores.find(x => String(x.id) === v)
    if (p?.rtn && !rtn) setRtn(p.rtn)
  }

  const opcionesProv = useMemo(() => [
    { value: '', label: '— Ninguno (escribir nombre) —' },
    ...proveedores.map(p => ({ value: String(p.id), label: p.nombre, sublabel: p.rtn ?? undefined })),
  ], [proveedores])

  const totalNum = Number(total) || 0
  const isvNum   = Number(isv) || 0

  const guardar = useMutation({
    mutationFn: async () => {
      const comunes = {
        categoria_gasto_id: Number(categoriaId),
        proveedor_id: proveedorId ? Number(proveedorId) : null,
        beneficiario: proveedorId ? null : beneficiario.trim() || null,
        descripcion: descripcion.trim(),
        tipo_documento: tipoDoc,
        numero_documento: tipoDoc !== 'sin_documento' ? numeroDoc.trim() || null : null,
        cai: tipoDoc === 'factura' ? cai.trim() || null : null,
        rtn: tipoDoc === 'factura' ? rtn.trim() || null : null,
        referencia: referencia.trim() || null,
        observaciones: observaciones.trim() || null,
      }
      const r = editando
        ? await gastosApi.update(base!.id, comunes)
        : await gastosApi.create({
            ...comunes, empresa_id: empresaId, fecha, total: totalNum, isv: isvNum || 0,
            gasto_fijo_id: fijo?.fijo.id ?? null, periodo: fijo?.periodo ?? null,
            metodo_pago: metodo,
            desde_caja: metodo === 'efectivo' && desdeCaja,
            cuenta_bancaria_id: ['debito', 'transferencia', 'cheque'].includes(metodo) && cuentaId ? Number(cuentaId) : null,
            tarjeta_credito_id: metodo === 'tarjeta' && tarjetaId ? Number(tarjetaId) : null,
          })
      if (archivo) {
        try {
          await gastosApi.adjunto(r.data.data!.id, archivo)
        } catch (e) {
          return `${r.data.message} No se pudo subir el adjunto: ${getAxiosError(e)}`
        }
      }
      return r.data.message
    },
    onSuccess: (msg) => onSaved(msg),
    onError: (e) => setError(getAxiosError(e)),
  })

  const enviar = () => {
    setError('')
    if (!categoriaId) return setError('Elige la categoría del gasto.')
    if (descripcion.trim().length < 3) return setError('Describe el gasto.')
    if (!editando) {
      if (!(totalNum > 0)) return setError('Escribe el total del gasto.')
      if (isvNum >= totalNum) return setError('El ISV debe ser menor que el total.')
      if (metodo === 'tarjeta' && !tarjetaId) return setError('Selecciona con qué tarjeta de crédito se pagó.')
    }
    guardar.mutate()
  }

  const titulo = editando ? `Gasto ${base!.numero}`
    : modo.modo === 'duplicar' ? `Nuevo gasto (copia de ${base!.numero})`
    : fijo ? `Registrar ${fijo.fijo.nombre} · ${mesTexto(fijo.periodo)}` : 'Nuevo gasto'

  return (
    <Modal open onClose={onClose} title={titulo} size="lg">
      <div className="space-y-4">
        {fijo && fijo.fijo.monto_variable && (
          <div className="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-800">
            Este gasto cambia cada mes{fijo.fijo.monto != null ? ` (aprox. ${formatCurrency(fijo.fijo.monto)})` : ''}: escribe el total de la factura de {mesTexto(fijo.periodo)}.
          </div>
        )}
        {editando && (
          <div className="rounded-lg bg-[#F4F7FA] border border-gray-100 px-3 py-2 text-xs text-[#5F6B7A]">
            {formatCurrency(base!.total)} · {describirPago(base!)} · registrado por {base!.usuario ?? '—'} el {formatDate(base!.created_at)}.
            {' '}El monto, la fecha y la forma de pago no se cambian: si están mal, anula el gasto y regístralo de nuevo (puedes usar <b>Duplicar</b>).
          </div>
        )}

        <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
          <div>
            <label className={labelCls}>Fecha *</label>
            <input type="date" value={fecha} max={todayISO()} disabled={editando} onChange={e => setFecha(e.target.value)} className={inputCls} />
          </div>
          <div className="sm:col-span-2">
            <label className={labelCls}>Categoría *</label>
            <select value={categoriaId} onChange={e => setCategoriaId(e.target.value)} className={inputCls}>
              <option value="">Elegir…</option>
              {categorias.filter(c => c.activo !== false || String(c.id) === categoriaId).map(c => <option key={c.id} value={c.id}>{c.nombre}</option>)}
            </select>
          </div>
        </div>

        <div>
          <label className={labelCls}>Descripción *</label>
          <input value={descripcion} onChange={e => setDescripcion(e.target.value)} placeholder="Energía eléctrica de noviembre, alquiler del local…" className={inputCls} />
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <ComboBox label="Proveedor" value={proveedorId} onChange={elegirProveedor} options={opcionesProv} placeholder="— Ninguno —" />
          {!proveedorId && (
            <div>
              <label className={labelCls}>Pagado a</label>
              <input value={beneficiario} onChange={e => setBeneficiario(e.target.value)} placeholder="Si no está en proveedores" className={inputCls} />
            </div>
          )}
        </div>

        {/* Documento */}
        <div className="rounded-xl border border-gray-100 p-3 space-y-3">
          <div className="flex gap-1 p-1 bg-[#F4F7FA] border border-gray-200 rounded-lg w-fit">
            {(Object.keys(DOC_LABEL) as TipoDocumentoGasto[]).map(t => (
              <button key={t} type="button" onClick={() => setTipoDoc(t)}
                className={cn('px-3 py-1 rounded-md text-xs font-semibold transition-all',
                  tipoDoc === t ? 'bg-white text-[var(--cp)] shadow-sm' : 'text-[#5F6B7A] hover:text-[var(--cs)]')}>
                {DOC_LABEL[t]}
              </button>
            ))}
          </div>
          {tipoDoc !== 'sin_documento' && (
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <div>
                <label className={labelCls}>N° de {tipoDoc === 'factura' ? 'factura' : 'recibo'}</label>
                <input value={numeroDoc} onChange={e => setNumeroDoc(e.target.value)} placeholder={tipoDoc === 'factura' ? '000-001-01-00000000' : ''} className={inputCls} />
              </div>
              {tipoDoc === 'factura' && (
                <>
                  <div>
                    <label className={labelCls}>CAI</label>
                    <input value={cai} onChange={e => setCai(e.target.value.toUpperCase())} className={inputCls} />
                  </div>
                  <div>
                    <label className={labelCls}>RTN del proveedor</label>
                    <input value={rtn} onChange={e => setRtn(e.target.value)} className={inputCls} />
                  </div>
                </>
              )}
            </div>
          )}
          {tipoDoc === 'factura' && <p className="text-[11px] text-[#5F6B7A]">El N° de factura, CAI, RTN e ISV servirán para el libro de compras.</p>}
        </div>

        {/* Monto */}
        <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label className={labelCls}>Total pagado (L) *</label>
            <input type="number" min="0" step="0.01" value={total} disabled={editando} onChange={e => setTotal(e.target.value)} placeholder="0.00" className={inputCls} />
          </div>
          <div>
            <label className={labelCls}>ISV incluido (L)</label>
            <input type="number" min="0" step="0.01" value={isv} disabled={editando} onChange={e => setIsv(e.target.value)} placeholder="0.00" className={inputCls} />
          </div>
          {!editando && (
            <button type="button" disabled={!(totalNum > 0)} onClick={() => setIsv((totalNum - totalNum / 1.15).toFixed(2))}
              className="flex items-center gap-1 text-xs font-semibold text-[var(--cp)] hover:underline disabled:opacity-40 pb-2.5">
              <Percent size={12} /> Calcular 15% incluido
            </button>
          )}
        </div>
        {totalNum > 0 && isvNum > 0 && <p className="text-xs text-[#5F6B7A] -mt-2">Subtotal sin ISV: {formatCurrency(totalNum - isvNum)}</p>}

        {/* Forma de pago */}
        {!editando && (
          <div>
            <label className={labelCls}>Forma de pago *</label>
            <div className="flex flex-wrap gap-1 p-1 bg-[#F4F7FA] border border-gray-200 rounded-lg">
              {METODOS.map(m => (
                <button key={m} type="button" onClick={() => setMetodo(m)}
                  className={`flex-1 min-w-[90px] py-1.5 rounded-md text-xs sm:text-sm font-semibold transition-all ${
                    metodo === m ? 'bg-white text-[var(--cp)] shadow-sm' : 'text-[#5F6B7A] hover:text-[var(--cs)]'}`}>
                  {METODO_COMPRA_LABEL[m]}
                </button>
              ))}
            </div>
            {metodo === 'efectivo' && (
              <label className="mt-2 inline-flex items-center gap-2 text-sm text-[#5F6B7A] cursor-pointer select-none">
                <input type="checkbox" checked={desdeCaja} onChange={e => setDesdeCaja(e.target.checked)} className="rounded accent-[var(--cp)]" />
                Sale del efectivo de la caja abierta (se resta en el cierre)
              </label>
            )}
            {metodo === 'tarjeta' && <TarjetaSelect empresaId={empresaId} value={tarjetaId} onChange={setTarjetaId} className="mt-3" />}
            {['debito', 'transferencia', 'cheque'].includes(metodo) && (
              <CuentaSelect empresaId={empresaId} value={cuentaId} onChange={setCuentaId} uso="cuenta_pagos_id" label="Cuenta de donde sale el pago" className="mt-3" />
            )}
          </div>
        )}

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label className={labelCls}>Referencia</label>
            <input value={referencia} onChange={e => setReferencia(e.target.value)}
              placeholder={metodo === 'cheque' ? 'N° de cheque' : metodo === 'transferencia' ? 'N° de transacción' : ''} className={inputCls} />
          </div>
          <div>
            <label className={labelCls}>Foto o PDF del documento</label>
            <input type="file" accept="image/*,application/pdf" onChange={e => setArchivo(e.target.files?.[0] ?? null)}
              className="w-full text-xs text-[#5F6B7A] file:mr-2 file:rounded-md file:border-0 file:bg-[#F4F7FA] file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-[var(--cs)]" />
            {editando && base!.adjunto_url && !archivo && (
              <a href={imgUrl(base!.adjunto_url) ?? '#'} target="_blank" rel="noreferrer" className="text-[11px] text-[var(--cp)] hover:underline">Ver adjunto actual (subir otro lo reemplaza)</a>
            )}
          </div>
        </div>

        <div>
          <label className={labelCls}>Observaciones</label>
          <textarea rows={2} value={observaciones} onChange={e => setObs(e.target.value)} className={cn(inputCls, 'resize-none')} />
        </div>

        {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg">{error}</p>}

        <div className="flex justify-end gap-2 pt-3 border-t border-gray-100">
          <Button variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button loading={guardar.isPending} onClick={enviar}>{editando ? 'Guardar cambios' : 'Registrar gasto'}</Button>
        </div>
      </div>
    </Modal>
  )
}

/* ── Anular con motivo ──────────────────────────────────────────── */
function AnularGastoModal({ gasto, onClose, onDone }: { gasto: Gasto; onClose: () => void; onDone: (msg: string) => void }) {
  const [motivo, setMotivo] = useState('')
  const [error, setError]   = useState('')
  const anular = useMutation({
    mutationFn: () => gastosApi.anular(gasto.id, motivo.trim()),
    onSuccess: (r) => onDone(r.data.message),
    onError: (e) => setError(getAxiosError(e)),
  })
  const efecto = gasto.metodo_pago === 'tarjeta' ? 'Se anula también el cargo en la tarjeta.'
    : gasto.cuenta_bancaria_id ? 'Se anula también el movimiento en bancos.'
    : gasto.desde_caja ? 'Si la caja de ese turno ya cerró, su cierre no cambia.' : ''

  return (
    <Modal open onClose={onClose} title={`Anular gasto ${gasto.numero}`} size="sm">
      <div className="space-y-3">
        <p className="text-sm text-[var(--cs)]">{gasto.descripcion} · <b>{formatCurrency(gasto.total)}</b></p>
        {efecto && <p className="text-xs text-[#5F6B7A]">{efecto}</p>}
        <div>
          <label className={labelCls}>Motivo *</label>
          <input value={motivo} autoFocus onChange={e => setMotivo(e.target.value)} placeholder="Registrado dos veces, monto equivocado…" className={inputCls} />
        </div>
        {error && <p className="text-sm text-red-600">{error}</p>}
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button variant="danger" loading={anular.isPending} disabled={motivo.trim().length < 3} onClick={() => { setError(''); anular.mutate() }}>Anular</Button>
        </div>
      </div>
    </Modal>
  )
}

/* ── Categorías ─────────────────────────────────────────────────── */
function CategoriasModal({ empresaId, onClose }: { empresaId: number; onClose: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [nueva, setNueva]       = useState('')
  const [editId, setEditId]     = useState<number | null>(null)
  const [editNombre, setEditNombre] = useState('')

  const { data: categorias = [] } = useQuery({
    queryKey: ['gastos', 'categorias', empresaId],
    queryFn:  () => gastosApi.categorias(empresaId, true).then(r => r.data.data ?? []),
  })

  const guardar = useMutation({
    mutationFn: (d: { id?: number; nombre: string; activo?: boolean }) =>
      gastosApi.guardarCategoria({ empresa_id: empresaId, nombre: d.nombre, activo: d.activo }, d.id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['gastos', 'categorias'] })
      qc.invalidateQueries({ queryKey: ['categorias-gasto-opciones'] })
      setNueva(''); setEditId(null)
    },
    onError: (e) => toast.error(getAxiosError(e)),
  })

  return (
    <Modal open onClose={onClose} title="Categorías de gasto">
      <div className="space-y-3">
        <div className="flex gap-2">
          <input value={nueva} onChange={e => setNueva(e.target.value)} placeholder="Nueva categoría" className={inputCls}
            onKeyDown={e => { if (e.key === 'Enter' && nueva.trim()) guardar.mutate({ nombre: nueva.trim() }) }} />
          <Button disabled={!nueva.trim()} loading={guardar.isPending && !editId} onClick={() => guardar.mutate({ nombre: nueva.trim() })}>Agregar</Button>
        </div>
        <div className="divide-y divide-gray-50 border border-gray-100 rounded-lg max-h-[50vh] overflow-y-auto">
          {categorias.map(c => (
            <div key={c.id} className="flex items-center gap-2 px-3 py-2">
              {editId === c.id ? (
                <>
                  <input value={editNombre} autoFocus onChange={e => setEditNombre(e.target.value)} className={inputCls}
                    onKeyDown={e => { if (e.key === 'Enter' && editNombre.trim()) guardar.mutate({ id: c.id, nombre: editNombre.trim(), activo: c.activo }) }} />
                  <Button size="sm" onClick={() => guardar.mutate({ id: c.id, nombre: editNombre.trim(), activo: c.activo })} disabled={!editNombre.trim()}>Guardar</Button>
                  <Button size="sm" variant="ghost" onClick={() => setEditId(null)}>Cancelar</Button>
                </>
              ) : (
                <>
                  <span className={cn('flex-1 text-sm', c.activo === false ? 'text-gray-400 line-through' : 'text-[var(--cs)]')}>{c.nombre}</span>
                  <button onClick={() => { setEditId(c.id); setEditNombre(c.nombre) }} className="p-1.5 rounded text-gray-400 hover:text-[var(--cp)] hover:bg-gray-100" title="Renombrar"><Pencil size={13} /></button>
                  <button onClick={() => guardar.mutate({ id: c.id, nombre: c.nombre, activo: c.activo === false })}
                    className="text-xs font-semibold text-[#5F6B7A] hover:text-[var(--cp)] px-1.5">
                    {c.activo === false ? 'Activar' : 'Desactivar'}
                  </button>
                </>
              )}
            </div>
          ))}
        </div>
        <p className="text-xs text-[#5F6B7A]">Una categoría desactivada ya no aparece al registrar gastos, pero sus gastos anteriores la conservan.</p>
      </div>
    </Modal>
  )
}
