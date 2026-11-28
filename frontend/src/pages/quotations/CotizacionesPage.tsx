import { useState, useRef, useEffect } from 'react'
import ComboBox from '@/components/ui/ComboBox'
import { Plus, XCircle, Search, Minus, Trash2, FileText,
         CalendarDays, Hash, CheckCircle2, Lock, AlignLeft, PenLine } from 'lucide-react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { useAuth } from '@/stores/authStore'
import { cotizacionesApi, clientesApi, productosApi, empresaApi } from '@/api/recursos'
import Button from '@/components/ui/Button'
import CantidadInput from '@/components/ui/CantidadInput'
import { formatCurrency, getAxiosError, todayISO, imgUrl } from '@/lib/utils'
import type { Cotizacion, Producto } from '@/types'
import { printCotizacion } from '@/lib/printCotizacion'
import { useAlCambiar } from '@/lib/useAlCambiar'

// producto = null → artículo libre (no está en el catálogo, no mueve inventario)
interface LineaCot {
  key: string
  producto: Producto | null
  descripcion: string
  cantidad: number
  precio_unitario: number
}

let lineaSeq = 0
const nuevaKey = () => `l${++lineaSeq}`

export default function CotizacionesPage() {
  const { state } = useAuth()
  const empresaId = state.empresaActiva?.id ?? 0
  const qc = useQueryClient()

  const [error, setError]             = useState('')
  const [success, setSuccess]         = useState('')
  const [clienteId, setClienteId]     = useState('')
  const [fecha, setFecha]             = useState(todayISO())
  const [vencimiento, setVencimiento] = useState('')
  const [observaciones, setObservaciones] = useState('')
  const [nCot, setNCot]               = useState('')
  const [descuento, setDescuento]     = useState(0)
  const [aplicarISV, setAplicarISV]   = useState(true)
  const [lineas, setLineas]           = useState<LineaCot[]>([])

  const [search, setSearch]     = useState('')
  const [showDrop, setShowDrop] = useState(false)
  const searchRef = useRef<HTMLDivElement>(null)

  const { data: empresaConfig } = useQuery({
    queryKey: ['empresa', empresaId],
    queryFn:  () => empresaApi.get(empresaId).then(r => r.data.data),
    enabled:  empresaId > 0,
    staleTime: 5 * 60_000,
  })
  const { data: clientes }  = useQuery({ queryKey: ['clientes-all', empresaId],  queryFn: () => clientesApi.list({ empresa_id: empresaId, per_page: 200 }).then(r => r.data.data), enabled: empresaId > 0 })
  const { data: productos } = useQuery({ queryKey: ['productos-all', empresaId], queryFn: () => productosApi.list({ empresa_id: empresaId, per_page: 500, solo_activos: true }).then(r => r.data.data), enabled: empresaId > 0 })

  const { data: numData, refetch: refetchNum } = useQuery({
    queryKey: ['cot-siguiente-num', empresaId],
    queryFn:  () => cotizacionesApi.siguienteNumero(empresaId).then(r => r.data.data.numero_cotizacion),
    enabled:  empresaId > 0,
  })
  useAlCambiar(numData, n => { if (n) setNCot(n) })

  const crear = useMutation({
    mutationFn: (payload: unknown) => cotizacionesApi.create(payload),
    onSuccess: async (res) => {
      qc.invalidateQueries({ queryKey: ['cotizaciones'] })
      const cotizacion = (res.data as { data: Cotizacion }).data
      resetForm(); refetchNum()
      setSuccess(`Cotización ${cotizacion.numero_cotizacion} guardada correctamente.`)
      setTimeout(() => setSuccess(''), 6000)
      try {
        const [empresaRes, logoRes] = await Promise.all([
          empresaApi.get(empresaId),
          empresaApi.logoBase64(empresaId),
        ])
        await printCotizacion(cotizacion, empresaRes.data.data, logoRes.data.data.logo_base64 ?? undefined, empresaRes.data.data.config_cotizacion)
      } catch { /* PDF es opcional */ }
    },
    onError: (err) => setError(getAxiosError(err)),
  })

  useEffect(() => {
    const h = (e: MouseEvent) => {
      if (searchRef.current && !searchRef.current.contains(e.target as Node)) setShowDrop(false)
    }
    document.addEventListener('mousedown', h)
    return () => document.removeEventListener('mousedown', h)
  }, [])

  const filteredProducts = (productos ?? []).filter(p =>
    search.length > 0 &&
    (p.nombre.toLowerCase().includes(search.toLowerCase()) ||
     (p.codigo ?? '').toLowerCase().includes(search.toLowerCase()))
  ).slice(0, 8)

  const subtotal = lineas.reduce((s, l) => s + l.cantidad * l.precio_unitario, 0)
  const isv = aplicarISV && subtotal > 0
    ? lineas.reduce((sum, l) => {
        const rate = (l.producto?.tasa_isv != null ? l.producto.tasa_isv : (empresaConfig?.isv_rate ?? 15)) / 100
        const lineaBase = l.cantidad * l.precio_unitario
        const lineaDescontada = descuento > 0 ? lineaBase * (1 - descuento / subtotal) : lineaBase
        return sum + lineaDescontada * rate
      }, 0)
    : 0
  const total    = subtotal - descuento + isv

  const resetForm = () => {
    setClienteId(''); setFecha(todayISO()); setVencimiento('')
    setObservaciones(''); setDescuento(0); setAplicarISV(true); setLineas([])
    setSearch(''); setError('')
  }

  const addProduct = (p: Producto) => {
    setLineas(prev => {
      const idx = prev.findIndex(l => l.producto?.id === p.id)
      if (idx >= 0) return prev.map((l, i) => i === idx ? { ...l, cantidad: l.cantidad + 1 } : l)
      const rate = (p.tasa_isv ?? (empresaConfig?.isv_rate ?? 15)) / 100
      const precioBase = p.precio_incluye_isv ? Number(p.precio_venta) / (1 + rate) : Number(p.precio_venta)
      return [...prev, { key: nuevaKey(), producto: p, descripcion: '', cantidad: 1, precio_unitario: precioBase }]
    })
    setSearch(''); setShowDrop(false)
  }

  const addArticuloLibre = (descripcion = '') => {
    setLineas(prev => [...prev, { key: nuevaKey(), producto: null, descripcion, cantidad: 1, precio_unitario: 0 }])
    setSearch(''); setShowDrop(false)
  }

  const updateDescripcion = (idx: number, value: string) =>
    setLineas(prev => prev.map((l, i) => i === idx ? { ...l, descripcion: value } : l))

  const updateCantidad = (idx: number, delta: number) =>
    setLineas(prev => prev
      .map((l, i) => i !== idx ? l : { ...l, cantidad: l.cantidad + delta })
      .filter(l => l.cantidad > 0))

  const updatePrecio = (idx: number, value: string) =>
    setLineas(prev => prev.map((l, i) => i === idx ? { ...l, precio_unitario: Number(value) || 0 } : l))

  const removeLinea = (idx: number) => setLineas(prev => prev.filter((_, i) => i !== idx))

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    setError('')
    if (lineas.length === 0) { setError('Agrega al menos un producto.'); return }
    if (lineas.some(l => !l.producto && !l.descripcion.trim())) { setError('Escribe la descripción de los artículos libres.'); return }
    await crear.mutateAsync({
      empresa_id:        empresaId,
      cliente_id:        clienteId ? Number(clienteId) : null,
      fecha_cotizacion:  fecha,
      fecha_vencimiento: vencimiento || null,
      observaciones:     observaciones || null,
      descuento,
      impuesto:          Math.round(isv * 10000) / 10000,
      detalles: lineas.map(l => ({
        producto_id:     l.producto?.id ?? null,
        descripcion:     l.producto ? null : l.descripcion.trim(),
        cantidad:        l.cantidad,
        precio_unitario: l.precio_unitario,
      })),
    })
  }

  const selectCls = "w-full rounded-lg border border-gray-200 px-3 py-2.5 text-sm text-[var(--cs)] bg-white focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)] transition-all"
  const labelCls  = "block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5"

  return (
    <div className="space-y-4 max-w-7xl mx-auto">

      <div>
        <h1 className="text-xl font-bold text-[var(--cs)]">Nueva Cotización</h1>
        <p className="text-sm text-[#5F6B7A]">Crea una propuesta de precios sin afectar el inventario</p>
      </div>

      {success && (
        <div className="flex items-center gap-3 px-4 py-3 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-700 text-sm font-medium">
          <CheckCircle2 size={18} className="shrink-0" />{success}
        </div>
      )}

      <form onSubmit={handleSubmit} className="space-y-4">

        {/* ── Cabecera ─────────────────────────────────────────────── */}
        <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4">

            {/* N° Cotización */}
            <div>
              <label className={labelCls}><span className="flex items-center gap-1.5"><Hash size={11} /> N° Cotización</span></label>
              <div className="relative">
                <input readOnly value={nCot}
                  className="w-full rounded-lg border border-gray-200 px-3 py-2.5 pr-8 text-sm font-bold text-[var(--cp)] bg-[#F4F7FA] cursor-default select-none tracking-wide" />
                <Lock size={12} className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-300" />
              </div>
            </div>

            {/* Cliente */}
            <div>
              <ComboBox
                label="Cliente"
                placeholder="— Sin cliente —"
                value={clienteId}
                onChange={v => setClienteId(v)}
                options={clientes?.map(c => ({ value: c.id, label: c.nombre })) ?? []}
              />
            </div>

            {/* Fecha */}
            <div>
              <label className={labelCls}><span className="flex items-center gap-1.5"><CalendarDays size={11} /> Fecha *</span></label>
              <input type="date" value={fecha} onChange={e => setFecha(e.target.value)} required className={selectCls} />
            </div>

            {/* Vencimiento */}
            <div>
              <label className={labelCls}><span className="flex items-center gap-1.5"><CalendarDays size={11} /> Vence</span></label>
              <input type="date" value={vencimiento} onChange={e => setVencimiento(e.target.value)} min={fecha} className={selectCls} />
            </div>
          </div>
        </div>

        {/* ── Detalle + Resumen ─────────────────────────────────────── */}
        <div className="flex flex-col sm:flex-row gap-4 items-start">

          {/* Tabla */}
          <div className="flex-1 min-w-0 bg-white rounded-xl border border-gray-100 shadow-sm overflow-visible">

            {/* Buscador */}
            <div className="p-4 border-b border-gray-100 flex gap-2" ref={searchRef}>
              <div className="relative flex-1 min-w-0">
                <div className="flex items-center gap-2 px-3 py-2.5 bg-[#F4F7FA] border border-gray-200 rounded-xl focus-within:border-[var(--cp)] focus-within:ring-2 focus-within:ring-[var(--cp)]/20 transition-all">
                  <Search size={16} className="text-[#5F6B7A] shrink-0" />
                  <input type="text" placeholder="Buscar producto por nombre o código..."
                    value={search}
                    onChange={e => { setSearch(e.target.value); setShowDrop(true) }}
                    onFocus={() => search && setShowDrop(true)}
                    className="flex-1 bg-transparent text-sm text-[var(--cs)] placeholder-gray-400 focus:outline-none" />
                  {search && (
                    <button type="button" onClick={() => { setSearch(''); setShowDrop(false) }} className="text-gray-400 hover:text-gray-600">
                      <XCircle size={15} />
                    </button>
                  )}
                </div>

                {showDrop && filteredProducts.length > 0 && (
                  <div className="absolute top-full left-0 right-0 z-30 mt-1 bg-white rounded-xl border border-gray-200 shadow-xl overflow-hidden">
                    {filteredProducts.map(p => (
                      <button key={p.id} type="button" onClick={() => addProduct(p)}
                        className="w-full flex items-center justify-between px-4 py-2.5 hover:bg-[#F4F7FA] transition-colors text-left group">
                        <div className="flex items-center gap-3">
                          {imgUrl(p.imagen_url)
                            ? <img src={imgUrl(p.imagen_url)!} className="w-8 h-8 rounded-lg object-cover border border-gray-100 shrink-0" />
                            : <div className="w-8 h-8 rounded-lg bg-[#F4F7FA] border border-gray-100 shrink-0" />
                          }
                          <div>
                            <p className="text-sm font-semibold text-[var(--cs)] group-hover:text-[var(--cp)] transition-colors">{p.nombre}</p>
                            {p.codigo && <p className="text-xs text-gray-400 font-mono">{p.codigo}</p>}
                          </div>
                        </div>
                        <div className="flex items-center gap-3 shrink-0">
                          <span className="text-sm font-bold text-[var(--cp)]">{formatCurrency(p.precio_venta)}</span>
                          <span className="w-6 h-6 bg-[var(--cp)] text-white rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                            <Plus size={13} />
                          </span>
                        </div>
                      </button>
                    ))}
                  </div>
                )}

                {showDrop && search.length > 0 && filteredProducts.length === 0 && (
                  <div className="absolute top-full left-0 right-0 z-30 mt-1 bg-white rounded-xl border border-gray-200 shadow-xl overflow-hidden text-sm">
                    <p className="px-4 pt-3 pb-2 text-[#5F6B7A]">No se encontraron productos con "<strong>{search}</strong>"</p>
                    <button type="button" onClick={() => addArticuloLibre(search.trim())}
                      className="w-full flex items-center gap-2 px-4 py-2.5 border-t border-gray-100 text-[var(--cp)] font-semibold hover:bg-[#F4F7FA] transition-colors text-left">
                      <PenLine size={14} /> Agregar "{search.trim()}" como artículo libre
                    </button>
                  </div>
                )}
              </div>
              <button type="button" onClick={() => addArticuloLibre()}
                title="Agregar un artículo que no está en productos"
                className="shrink-0 flex items-center gap-1.5 px-3 rounded-xl border border-gray-200 text-sm font-semibold text-[var(--cp)] hover:bg-[#F4F7FA] hover:border-[var(--cp)] transition-all">
                <PenLine size={14} /> <span className="hidden sm:inline">Artículo libre</span>
              </button>
            </div>

            {/* Header tabla */}
            <div className="overflow-x-auto">
            {lineas.length > 0 && (
              <div className="grid grid-cols-12 gap-2 px-5 py-2 bg-[#F4F7FA]/70 text-[10px] font-bold text-[#5F6B7A] uppercase tracking-wider border-b border-gray-100 min-w-[420px]">
                <div className="col-span-4">Producto</div>
                <div className="col-span-3 text-center">Cantidad</div>
                <div className="col-span-2 text-right">Precio unit.</div>
                <div className="col-span-2 text-right">Subtotal</div>
                <div className="col-span-1" />
              </div>
            )}

            {lineas.length === 0 && (
              <div className="flex flex-col items-center justify-center py-14 text-center px-8">
                <div className="w-14 h-14 rounded-2xl bg-[#F4F7FA] border border-gray-100 flex items-center justify-center mb-3">
                  <FileText size={24} className="text-gray-300" />
                </div>
                <p className="text-sm font-medium text-[#5F6B7A]">Sin productos aún</p>
                <p className="text-xs text-gray-400 mt-1">Usa el buscador para agregar productos, o "Artículo libre" para cotizar algo que no está en tu catálogo</p>
              </div>
            )}

            {lineas.map((l, i) => (
              <div key={l.key}
                className={`grid grid-cols-12 gap-2 px-5 py-3 items-center border-b border-gray-50 last:border-0 min-w-[420px] ${i % 2 === 0 ? 'bg-white' : 'bg-[#F4F7FA]/25'} hover:bg-[#F4F7FA]/60 transition-colors`}>

                {l.producto ? (
                  <div className="col-span-4 flex items-center gap-2.5">
                    {imgUrl(l.producto.imagen_url)
                      ? <img src={imgUrl(l.producto.imagen_url)!} className="w-9 h-9 rounded-lg object-cover border border-gray-100 shrink-0" />
                      : <div className="w-9 h-9 rounded-lg bg-[#F4F7FA] border border-gray-100 shrink-0" />
                    }
                    <div className="min-w-0">
                      <p className="text-sm font-semibold text-[var(--cs)] leading-tight truncate">{l.producto.nombre}</p>
                      {l.producto.codigo && <p className="text-xs text-gray-400 font-mono">{l.producto.codigo}</p>}
                    </div>
                  </div>
                ) : (
                  <div className="col-span-4 min-w-0">
                    <input type="text" value={l.descripcion} maxLength={255} autoFocus={!l.descripcion}
                      onChange={e => updateDescripcion(i, e.target.value)}
                      placeholder="Descripción del artículo"
                      className="w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm font-semibold text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]" />
                    <p className="text-[10px] text-gray-400 mt-0.5 flex items-center gap-1"><PenLine size={9} /> Artículo libre · no afecta inventario</p>
                  </div>
                )}

                <div className="col-span-3 flex items-center justify-center gap-1.5">
                  <button type="button" onClick={() => updateCantidad(i, -1)}
                    className="w-7 h-7 rounded-full border border-gray-200 flex items-center justify-center text-[#5F6B7A] hover:border-[var(--cp)] hover:text-[var(--cp)] transition-all">
                    <Minus size={12} />
                  </button>
                  <CantidadInput value={l.cantidad}
                    onChange={n => setLineas(prev => prev.map((ln, idx) => idx === i ? { ...ln, cantidad: n } : ln))}
                    onRemove={() => removeLinea(i)}
                    className="w-14 text-center rounded-lg border border-gray-200 py-1.5 text-sm font-bold text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]" />
                  <button type="button" onClick={() => updateCantidad(i, +1)}
                    className="w-7 h-7 rounded-full border border-gray-200 flex items-center justify-center text-[#5F6B7A] hover:border-[var(--cp)] hover:text-[var(--cp)] transition-all">
                    <Plus size={12} />
                  </button>
                </div>

                <div className="col-span-2">
                  <input type="number" min="0" step="0.01" value={l.precio_unitario}
                    onChange={e => updatePrecio(i, e.target.value)}
                    className="w-full text-right rounded-lg border border-gray-200 px-2 py-1.5 text-sm text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]" />
                </div>

                <div className="col-span-2 text-right">
                  <span className="text-sm font-bold text-[var(--cs)]">{formatCurrency(l.cantidad * l.precio_unitario)}</span>
                </div>

                <div className="col-span-1 flex justify-center">
                  <button type="button" onClick={() => removeLinea(i)}
                    className="p-1.5 rounded text-gray-300 hover:text-red-500 hover:bg-red-50 transition-colors">
                    <Trash2 size={14} />
                  </button>
                </div>
              </div>
            ))}
            </div>{/* /overflow-x-auto */}
          </div>

          {/* Panel resumen */}
          <div className="w-full sm:w-64 shrink-0 space-y-4">

            {/* Totales */}
            <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
              <p className="text-xs font-bold text-[var(--cs)] uppercase tracking-wider">Resumen</p>

              <div>
                <label className="text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5 block">Descuento</label>
                <div className="relative">
                  <span className="absolute left-3 top-1/2 -translate-y-1/2 text-xs text-[#5F6B7A] font-bold pointer-events-none">L</span>
                  <input type="number" min="0" step="0.01"
                    value={descuento || ''} onChange={e => setDescuento(Number(e.target.value) || 0)}
                    placeholder="0.00"
                    className="w-full pl-7 pr-3 py-2 rounded-lg border border-gray-200 text-sm text-right text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)] transition-all" />
                </div>
              </div>

              <div className="flex items-center justify-between">
                <span className="text-sm font-medium text-[#5F6B7A]">ISV ({empresaConfig?.isv_rate ?? 15}%)</span>
                <button type="button" onClick={() => setAplicarISV(v => !v)}
                  style={{ height: '22px', width: '40px' }}
                  className={`rounded-full transition-all flex items-center px-0.5 ${aplicarISV ? 'bg-[var(--cp)]' : 'bg-gray-200'}`}>
                  <div className={`w-4 h-4 bg-white rounded-full shadow transition-transform ${aplicarISV ? 'translate-x-[18px]' : 'translate-x-0'}`} />
                </button>
              </div>

              <div className="border-t border-gray-100 pt-3 space-y-2">
                <div className="flex justify-between text-sm text-[#5F6B7A]">
                  <span>Subtotal</span><span className="font-medium">{formatCurrency(subtotal)}</span>
                </div>
                {descuento > 0 && (
                  <div className="flex justify-between text-sm text-[#5F6B7A]">
                    <span>Descuento</span><span className="font-medium text-red-500">− {formatCurrency(descuento)}</span>
                  </div>
                )}
                {aplicarISV && (
                  <div className="flex justify-between text-sm text-[#5F6B7A]">
                    <span>ISV ({empresaConfig?.isv_rate ?? 15}%)</span><span className="font-medium">{formatCurrency(isv)}</span>
                  </div>
                )}
              </div>

              <div className="flex justify-between items-center px-4 py-3.5 rounded-xl text-white font-bold"
                style={{ background: 'linear-gradient(135deg, var(--cs) 0%, var(--cp) 100%)' }}>
                <span className="text-sm">TOTAL</span>
                <span className="text-lg tracking-tight">{formatCurrency(total)}</span>
              </div>
            </div>

            {/* Observaciones */}
            <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
              <label className="text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5 flex items-center gap-1.5">
                <AlignLeft size={11} /> Observaciones
              </label>
              <textarea
                rows={4}
                value={observaciones}
                onChange={e => setObservaciones(e.target.value)}
                placeholder="Condiciones de pago, tiempo de entrega, notas..."
                className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-[var(--cs)] resize-none focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)] transition-all placeholder-gray-400"
              />
            </div>

            {error && <p className="text-xs text-red-600 bg-red-50 border border-red-200 px-3 py-2 rounded-lg">{error}</p>}

            <div className="space-y-2">
              <Button type="submit" loading={crear.isPending} icon={<FileText size={15} />}
                disabled={lineas.length === 0} className="w-full justify-center">
                Guardar cotización
              </Button>
              <button type="button" onClick={resetForm}
                className="w-full py-1.5 rounded-lg text-xs text-[#5F6B7A] hover:text-red-500 hover:bg-red-50 transition-colors font-medium text-center">
                Limpiar formulario
              </button>
            </div>
          </div>
        </div>
      </form>
    </div>
  )
}
