import { useState, useRef } from 'react'
import { Plus, Trash2, ShoppingCart, ClipboardList, Sparkles, Camera, Loader2, X, AlertCircle, CheckCircle2, FileText, Package } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useAuth } from '@/stores/authStore'
import { comprasApi, proveedoresApi, bodegasApi, productosApi, empresaApi, tarjetasApi } from '@/api/recursos'
import TarjetaSelect from '@/components/tarjetas/TarjetaSelect'
import CuentaSelect from '@/components/tarjetas/CuentaSelect'
import { METODO_COMPRA_LABEL } from '@/lib/metodosPago'
import type { FacturaEscaneada } from '@/api/recursos'
import Button from '@/components/ui/Button'
import Input from '@/components/ui/Input'
import ComboBox from '@/components/ui/ComboBox'
import Modal from '@/components/ui/Modal'
import { formatCurrency, formatDate, getAxiosError, todayISO, addDaysISO } from '@/lib/utils'
import type { Proveedor, Producto, MetodoPagoCompra } from '@/types'
import { useAlCambiar } from '@/lib/useAlCambiar'
import { precioSugerido, gananciaPct } from '@/lib/precios'
import { usePermisos } from '@/lib/permisos'

interface LineaItem {
  producto_id: string
  cantidad: string
  costo_unitario: string
  lote: string
  fecha_vencimiento: string
  hint?: string
  // conversión bulto → unidad
  bulto: boolean
  cant_bultos: string
  unidades_por_bulto: string
  costo_por_bulto: string
  // precio de venta: null = usar el sugerido; texto = lo que escribió el usuario
  precio_manual: string | null
  no_actualizar: boolean
}

const emptyLinea = (): LineaItem => ({
  producto_id: '', cantidad: '', costo_unitario: '', lote: '', fecha_vencimiento: '',
  bulto: false, cant_bultos: '', unidades_por_bulto: '', costo_por_bulto: '',
  precio_manual: null, no_actualizar: false,
})

const inputCls = 'w-full rounded-lg border border-gray-200 px-2 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)] transition-all'

function fileToBase64(file: File): Promise<{ data: string; media_type: string }> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => {
      const result = reader.result as string
      const [header, data] = result.split(',')
      const media_type = header.match(/data:([^;]+)/)?.[1] ?? 'image/jpeg'
      resolve({ data, media_type })
    }
    reader.onerror = reject
    reader.readAsDataURL(file)
  })
}

// ── Modal: Crear proveedor rápido ────────────────────────────────────────────

interface ProveedorHint {
  nombre:    string
  rtn?:      string | null
  telefono?: string | null
  correo?:   string | null
}

interface CrearProveedorProps {
  open: boolean
  onClose: () => void
  empresaId: number
  hint: ProveedorHint | null
  onCreado: (p: Proveedor) => void
}

function CrearProveedorModal({ open, onClose, empresaId, hint, onCreado }: CrearProveedorProps) {
  const qc = useQueryClient()
  const [nombre,   setNombre]   = useState('')
  const [rtn,      setRtn]      = useState('')
  const [telefono, setTelefono] = useState('')
  const [correo,   setCorreo]   = useState('')
  const [error,    setError]    = useState('')

  useAlCambiar(open ? hint ?? null : undefined, () => {
    if (open) {
      setNombre(hint?.nombre ?? '')
      setRtn(hint?.rtn ?? '')
      setTelefono(hint?.telefono ?? '')
      setCorreo(hint?.correo ?? '')
      setError('')
    }
  })

  const crear = useMutation({
    mutationFn: () => proveedoresApi.create({ empresa_id: empresaId, nombre, rtn: rtn || null, telefono: telefono || null, correo: correo || null, activo: true }),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['proveedores-all', empresaId] })
      onCreado(res.data.data)
      onClose()
    },
    onError: (err) => setError(getAxiosError(err)),
  })

  return (
    <Modal open={open} onClose={onClose} title="Nuevo proveedor" size="sm">
      <div className="space-y-4">
        <Input label="Nombre *" value={nombre} onChange={e => setNombre(e.target.value)} placeholder="Distribuidora XYZ" autoFocus />
        <Input label="RTN" value={rtn} onChange={e => setRtn(e.target.value)} placeholder="0801-1990-12345" />
        <Input label="Teléfono" value={telefono} onChange={e => setTelefono(e.target.value)} placeholder="+504 9999-9999" />
        <Input label="Correo" type="email" value={correo} onChange={e => setCorreo(e.target.value)} placeholder="ventas@proveedor.com" />
        {error && <p className="text-sm text-red-600">{error}</p>}
        <div className="flex gap-2 pt-1">
          <Button type="button" variant="secondary" onClick={onClose} className="flex-1">Cancelar</Button>
          <Button type="button" onClick={() => crear.mutate()} loading={crear.isPending} disabled={!nombre.trim()} className="flex-1">
            Crear proveedor
          </Button>
        </div>
      </div>
    </Modal>
  )
}

// ── Modal: Crear producto rápido ─────────────────────────────────────────────

interface CrearProductoProps {
  open: boolean
  onClose: () => void
  empresaId: number
  nombreInicial: string
  costoInicial: string
  productos: Producto[]
  onCreado: (p: Producto) => void
}

const normalizar = (t: string) =>
  t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]/g, '')

function CrearProductoModal({ open, onClose, empresaId, nombreInicial, costoInicial, productos, onCreado }: CrearProductoProps) {
  const qc = useQueryClient()
  const [codigo,       setCodigo]       = useState('')
  const [nombre,       setNombre]       = useState('')
  const [costo,        setCosto]        = useState('')
  const [precioVenta,  setPrecioVenta]  = useState('')
  const [tasaIsv,      setTasaIsv]      = useState('15')
  const [incluyeIsv,   setIncluyeIsv]   = useState(true)
  const [error,        setError]        = useState('')

  useAlCambiar(`${open}|${nombreInicial}|${costoInicial}`, () => {
    if (open) { setCodigo(''); setNombre(nombreInicial); setCosto(costoInicial); setPrecioVenta(''); setTasaIsv('15'); setIncluyeIsv(true); setError('') }
  })

  // Revisión de duplicados contra el catálogo activo
  const codigoNorm = codigo.trim().toLowerCase()
  const dupCodigo  = codigoNorm
    ? productos.find(p => (p.codigo ?? '').trim().toLowerCase() === codigoNorm || (p.codigo_barra ?? '').trim().toLowerCase() === codigoNorm)
    : undefined
  const nombreNorm = normalizar(nombre)
  const dupNombre  = nombreNorm ? productos.find(p => normalizar(p.nombre) === nombreNorm) : undefined

  const crear = useMutation({
    mutationFn: () => productosApi.create({
      empresa_id:        empresaId,
      codigo:            codigo.trim(),
      nombre:            nombre.trim(),
      costo:             Number(costo),
      precio_venta:      Number(precioVenta),
      tasa_isv:          tasaIsv.trim() === '' ? null : Number(tasaIsv),
      precio_incluye_isv: incluyeIsv,
      stock_minimo:      0,
      maneja_lote:       false,
      maneja_vencimiento: false,
      maneja_serie:      false,
      activo:            true,
    }),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['productos-all', empresaId] })
      qc.invalidateQueries({ queryKey: ['productos'] })
      onCreado(res.data.data)
      onClose()
    },
    onError: (err) => setError(getAxiosError(err)),
  })

  const usarExistente = (p: Producto) => { onCreado(p); onClose() }

  return (
    <Modal open={open} onClose={onClose} title="Nuevo producto" size="sm">
      <div className="space-y-4">
        <div>
          <Input label="Código *" value={codigo} onChange={e => setCodigo(e.target.value)} placeholder="Ej. E11183" autoFocus />
          {dupCodigo && (
            <div className="mt-1.5 rounded-lg bg-red-50 border border-red-100 px-3 py-2 text-xs text-red-700">
              Ya existe <strong>{dupCodigo.nombre}</strong> con este código.{' '}
              <button type="button" onClick={() => usarExistente(dupCodigo)} className="font-semibold underline">Usar ese producto</button>
            </div>
          )}
        </div>
        <div>
          <Input label="Nombre *" value={nombre} onChange={e => setNombre(e.target.value)} placeholder="Nombre del producto" />
          {dupNombre && !dupCodigo && (
            <div className="mt-1.5 rounded-lg bg-amber-50 border border-amber-100 px-3 py-2 text-xs text-amber-800">
              Ya existe un producto con este nombre{dupNombre.codigo ? ` (código ${dupNombre.codigo})` : ' (sin código)'}.{' '}
              <button type="button" onClick={() => usarExistente(dupNombre)} className="font-semibold underline">Usar ese producto</button>
              {' '}o cambia el nombre si es otro producto.
            </div>
          )}
        </div>
        <div className="grid grid-cols-2 gap-3">
          <Input label="Costo *" type="number" step="0.01" min="0" value={costo} onChange={e => setCosto(e.target.value)} placeholder="0.00" />
          <Input label="Precio de venta *" type="number" step="0.01" min="0" value={precioVenta} onChange={e => setPrecioVenta(e.target.value)} placeholder="0.00" />
        </div>
        <Input label="Tasa ISV (%)" type="number" step="0.01" min="0" value={tasaIsv} onChange={e => setTasaIsv(e.target.value)} placeholder="15" />
        <label className="flex items-start gap-2.5 cursor-pointer select-none">
          <input type="checkbox" checked={incluyeIsv} onChange={e => setIncluyeIsv(e.target.checked)} className="mt-0.5 w-4 h-4 rounded border-gray-300 accent-[var(--cp)] cursor-pointer shrink-0" />
          <div>
            <span className="text-sm font-medium text-[var(--cs)]">El precio de venta ya incluye ISV</span>
            <p className="text-[11px] text-[#5F6B7A] mt-0.5">Al vender o cotizar, el ISV se extrae del precio en lugar de sumarse encima.</p>
          </div>
        </label>
        <p className="text-xs text-[#5F6B7A]">Puedes completar el resto de los campos (categoría, marca, etc.) desde el catálogo de productos.</p>
        {error && <p className="text-sm text-red-600">{error}</p>}
        <div className="flex gap-2 pt-1">
          <Button type="button" variant="secondary" onClick={onClose} className="flex-1">Cancelar</Button>
          <Button
            type="button"
            onClick={() => crear.mutate()}
            loading={crear.isPending}
            disabled={!codigo.trim() || !nombre.trim() || !costo || !precioVenta || !!dupCodigo || !!dupNombre || crear.isPending}
            className="flex-1"
          >
            Crear producto
          </Button>
        </div>
      </div>
    </Modal>
  )
}

// ── Panel de escaneo con IA ──────────────────────────────────────────────────

interface ScanPanelProps {
  proveedores: Proveedor[]
  onExtracted: (data: FacturaEscaneada, proveedorId: string) => void
}

function ScanPanel({ proveedores, onExtracted }: ScanPanelProps) {
  const [open,      setOpen]      = useState(false)
  const [preview,   setPreview]   = useState<string | null>(null)
  const [file,      setFile]      = useState<File | null>(null)
  const [scanning,  setScanning]  = useState(false)
  const [scanError, setScanError] = useState('')
  const [done,      setDone]      = useState(false)
  const fileRef = useRef<HTMLInputElement>(null)

  function handleFile(f: File) {
    setFile(f)
    setPreview(f.type === 'application/pdf' ? null : URL.createObjectURL(f))
    setScanError(''); setDone(false)
  }
  function handleDrop(e: React.DragEvent) {
    e.preventDefault()
    const f = e.dataTransfer.files[0]
    if (f && (f.type.startsWith('image/') || f.type === 'application/pdf')) handleFile(f)
  }

  async function handleScan() {
    if (!file) return
    setScanning(true); setScanError('')
    try {
      const { data, media_type } = await fileToBase64(file)
      const res = await comprasApi.escanear(data, media_type)
      const extracted = res.data.data
      const rtnExtraido   = (extracted.proveedor_rtn ?? '').replace(/[-\s]/g, '').toLowerCase()
      const nombreExtraido = (extracted.proveedor    ?? '').toLowerCase().trim()

      const match = proveedores.find(p => {
        // RTN es el identificador más confiable
        if (rtnExtraido && p.rtn) {
          if (p.rtn.replace(/[-\s]/g, '').toLowerCase() === rtnExtraido) return true
        }
        // Fallback: nombre
        if (nombreExtraido) {
          const n = p.nombre.toLowerCase()
          return n.includes(nombreExtraido) || nombreExtraido.includes(n)
        }
        return false
      })

      onExtracted(extracted, match ? String(match.id) : '')
      setDone(true)
    } catch (err) {
      setScanError(getAxiosError(err))
    } finally {
      setScanning(false)
    }
  }

  function reset() { setFile(null); setPreview(null); setScanError(''); setDone(false); if (fileRef.current) fileRef.current.value = '' }

  return (
    <div className="bg-gradient-to-r from-gray-50 to-blue-50 border border-blue-200 rounded-xl overflow-hidden">
      <button type="button" onClick={() => setOpen(o => !o)}
        className="w-full flex items-center gap-3 px-5 py-4 text-left hover:bg-white/50 transition-colors">
        <div className="w-8 h-8 rounded-lg bg-[var(--cp)] flex items-center justify-center shrink-0">
          <Sparkles size={15} className="text-white" />
        </div>
        <div className="flex-1">
          <p className="text-sm font-bold text-[var(--cs)]">Escanear factura con IA</p>
          <p className="text-xs text-[#5F6B7A]">Sube una foto y el formulario se llena automáticamente</p>
        </div>
        <span className="text-xs text-[var(--cp)] font-semibold">{open ? 'Cerrar' : 'Abrir'}</span>
      </button>

      {open && (
        <div className="px-5 pb-5 space-y-4 border-t border-blue-100">
          <div className="h-3" />
          {!file ? (
            <div onDragOver={e => e.preventDefault()} onDrop={handleDrop} onClick={() => fileRef.current?.click()}
              className="border-2 border-dashed border-blue-200 rounded-xl p-8 text-center cursor-pointer hover:border-blue-300 hover:bg-blue-50 transition-all">
              <Camera size={32} className="text-[var(--cp)] mx-auto mb-3 opacity-50" />
              <p className="text-sm font-semibold text-[var(--cs)]">Arrastra un archivo o haz clic para seleccionar</p>
              <p className="text-xs text-[#5F6B7A] mt-1">JPG, PNG, WebP o PDF · Máx. 10 MB</p>
              <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" className="hidden"
                onChange={e => e.target.files?.[0] && handleFile(e.target.files[0])} />
            </div>
          ) : (
            <div className="flex gap-4 items-start">
              <div className="relative shrink-0">
                {preview
                  ? <img src={preview} alt="Factura" className="w-36 h-36 object-cover rounded-xl border border-gray-200 shadow-sm" />
                  : <div className="w-36 h-36 rounded-xl border border-gray-200 bg-red-50 flex flex-col items-center justify-center gap-2 shadow-sm">
                      <FileText size={36} className="text-red-500" />
                      <span className="text-xs font-semibold text-red-600 uppercase tracking-wide">PDF</span>
                    </div>
                }
                <button type="button" onClick={reset}
                  className="absolute -top-2 -right-2 w-6 h-6 rounded-full bg-red-500 text-white flex items-center justify-center hover:bg-red-600 shadow">
                  <X size={12} />
                </button>
              </div>
              <div className="flex-1 space-y-3">
                <p className="text-sm font-semibold text-[var(--cs)]">{file?.name}</p>
                <p className="text-xs text-[#5F6B7A]">{file ? (file.size / 1024).toFixed(0) : 0} KB</p>
                {done ? (
                  <div className="flex items-center gap-2 text-sm text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">
                    <CheckCircle2 size={15} /> Datos extraídos. Revisa los campos antes de guardar.
                  </div>
                ) : (
                  <button type="button" onClick={handleScan} disabled={scanning}
                    className={`flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold transition-all ${scanning ? 'bg-gray-100 text-[#5F6B7A] cursor-not-allowed' : 'bg-[var(--cp)] text-white shadow-sm'}`}>
                    {scanning ? <><Loader2 size={15} className="animate-spin" /> Analizando...</> : <><Sparkles size={15} /> Extraer datos</>}
                  </button>
                )}
                {scanError && (
                  <div className="flex items-start gap-2 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2">
                    <AlertCircle size={15} className="shrink-0 mt-0.5" /> {scanError}
                  </div>
                )}
              </div>
            </div>
          )}
          <p className="text-[11px] text-[#5F6B7A]">La imagen se envía a Claude AI. Siempre revisa los datos antes de guardar.</p>
        </div>
      )}
    </div>
  )
}

// ── Página principal ─────────────────────────────────────────────────────────

export default function ComprasPage() {
  const { state } = useAuth()
  const empresaId = state.empresaActiva?.id ?? 0
  const qc = useQueryClient()

  const [form, setForm] = useState({ proveedor_id: '', bodega_id: '', fecha_compra: todayISO(), numero_factura: '', descuento: '', impuesto: '', costo_envio: '' })
  const [lineas, setLineas] = useState<LineaItem[]>([emptyLinea()])
  const { hasPerm } = usePermisos()
  const [error, setError] = useState('')
  const [success, setSuccess] = useState(false)
  const [proveedorHint, setProveedorHint] = useState<ProveedorHint | null>(null)
  const [condicion, setCondicion]   = useState<'contado' | 'credito'>('contado')
  const [metodoPago, setMetodoPago] = useState<MetodoPagoCompra>('efectivo')
  const [diasManual, setDiasManual] = useState<string | null>(null)   // null = plazo del proveedor/empresa
  const [tarjetaId, setTarjetaId]   = useState('')
  const [requisicionId, setRequisicionId] = useState('')
  const [cuentaId, setCuentaId]     = useState('')
  const pagaPorBanco = condicion === 'contado' && ['debito', 'transferencia', 'cheque'].includes(metodoPago)

  // Modales de creación rápida
  const [modalProv, setModalProv] = useState(false)
  const [modalProd, setModalProd] = useState<{ idx: number; nombre: string; costo: string } | null>(null)

  const { data: proveedores = [] } = useQuery({ queryKey: ['proveedores-all', empresaId], queryFn: () => proveedoresApi.list({ empresa_id: empresaId, per_page: 100 }).then(r => r.data.data), enabled: empresaId > 0 })
  const { data: bodegasData } = useQuery({
    queryKey: ['bodegas', empresaId],
    queryFn: () => bodegasApi.list({ empresa_id: empresaId, per_page: 100 }).then(r => r.data.data),
    enabled: empresaId > 0,
  })
  const bodegas = bodegasData ?? []
  // Se compara la respuesta de la consulta (estable), no `bodegas`: un `[]` nuevo en cada render
  // haría que useAlCambiar actualice estado sin parar ("Too many re-renders", pantalla en blanco).
  useAlCambiar(bodegasData, lista => {
    const pred = lista?.find(b => b.predeterminada)
    if (pred) setForm(f => f.bodega_id ? f : { ...f, bodega_id: String(pred.id) })
  })
  const { data: empresaConfig } = useQuery({
    queryKey: ['empresa', empresaId],
    queryFn:  () => empresaApi.get(empresaId).then(r => r.data.data),
    enabled:  empresaId > 0,
    staleTime: 5 * 60_000,
  })
  const pagaConTarjeta = condicion === 'contado' && metodoPago === 'tarjeta'
  const { data: reqsTarjeta = [] } = useQuery({
    queryKey: ['requisiciones-tarjeta', empresaId, form.proveedor_id],
    // Sin proveedor elegido se listan las de todos los proveedores; al elegir una se llena el proveedor
    queryFn:  () => tarjetasApi.requisicionesPendientes(empresaId, form.proveedor_id ? Number(form.proveedor_id) : null).then(r => r.data.data),
    enabled:  empresaId > 0 && pagaConTarjeta,
  })
  const proveedorSel = proveedores.find(p => String(p.id) === form.proveedor_id)
  const diasDefecto  = proveedorSel?.dias_credito ?? empresaConfig?.dias_credito ?? 30
  const diasCredito  = diasManual ?? String(diasDefecto)
  const diasNum      = diasCredito === '' ? diasDefecto : Math.max(0, Math.round(Number(diasCredito) || 0))
  const vence        = addDaysISO(form.fecha_compra || todayISO(), diasNum)
  const { data: productos = [] }   = useQuery({ queryKey: ['productos-all', empresaId],   queryFn: () => productosApi.list({ empresa_id: empresaId, per_page: 500, solo_activos: true }).then(r => r.data.data), enabled: empresaId > 0 })

  const crear = useMutation({
    mutationFn: (payload: unknown) => comprasApi.create(payload),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['compras'] })
      setForm({ proveedor_id: '', bodega_id: '', fecha_compra: todayISO(), numero_factura: '', descuento: '', impuesto: '', costo_envio: '' })
      setCondicion('contado'); setMetodoPago('efectivo'); setDiasManual(null); setTarjetaId(''); setRequisicionId(''); setCuentaId('')
      qc.invalidateQueries({ queryKey: ['tarjetas'] })
      qc.invalidateQueries({ queryKey: ['requisiciones-tarjeta'] })
      qc.invalidateQueries({ queryKey: ['cxp'] })
      setLineas([emptyLinea()])
      setError(''); setProveedorHint(null)
      setSuccess(true)
      setTimeout(() => setSuccess(false), 4000)
    },
    onError: (err) => setError(getAxiosError(err)),
  })

  function handleExtracted(data: FacturaEscaneada, proveedorId: string) {
    setForm(f => ({
      ...f,
      proveedor_id:   proveedorId || f.proveedor_id,
      numero_factura: data.numero_factura ?? f.numero_factura,
      fecha_compra:   data.fecha        ?? f.fecha_compra,
      descuento:      data.descuento != null ? String(data.descuento) : f.descuento,
      impuesto:       data.impuesto  != null ? String(data.impuesto)  : f.impuesto,
    }))
    if (!proveedorId && data.proveedor) {
      setProveedorHint({
        nombre:   data.proveedor,
        rtn:      data.proveedor_rtn      ?? null,
        telefono: data.proveedor_telefono ?? null,
        correo:   data.proveedor_correo   ?? null,
      })
    } else {
      setProveedorHint(null)
    }
    if (data.items?.length) {
      setLineas(data.items.map(item => {
        const codigoItem  = (item.codigo      ?? '').trim().toLowerCase()
        const nombreItem  = (item.descripcion ?? '').trim().toLowerCase()

        const match = productos.find(p => {
          if (codigoItem) {
            if ((p.codigo       ?? '').toLowerCase() === codigoItem) return true
            if ((p.codigo_barra ?? '').toLowerCase() === codigoItem) return true
          }
          if (nombreItem) {
            const n = p.nombre.toLowerCase()
            return n.includes(nombreItem) || nombreItem.includes(n)
          }
          return false
        })

        return {
          producto_id:    match ? String(match.id) : '',
          cantidad:       String(item.cantidad       ?? ''),
          costo_unitario: String(item.precio_unitario ?? ''),
          lote: '', fecha_vencimiento: '',
          hint: match ? '' : item.descripcion,
          bulto: false, cant_bultos: '', unidades_por_bulto: '', costo_por_bulto: '',
          precio_manual: null, no_actualizar: false,
        }
      }))
    }
  }

  function abrirModalProv() {
    setModalProv(true)
  }

  function abrirModalProd(idx: number) {
    const l = lineas[idx]
    setModalProd({ idx, nombre: l.hint ?? '', costo: l.costo_unitario })
  }

  const setLinea = (i: number, field: keyof LineaItem, value: string) =>
    setLineas(prev => prev.map((l, idx) => idx !== i ? l
      : field === 'producto_id' ? { ...l, producto_id: value, precio_manual: null, no_actualizar: false }
      : { ...l, [field]: value }))

  const setPrecioLinea = (i: number, cambios: Partial<Pick<LineaItem, 'precio_manual' | 'no_actualizar'>>) =>
    setLineas(prev => prev.map((l, idx) => idx === i ? { ...l, ...cambios } : l))

  // ── Precio de venta sugerido (mantiene la ganancia actual del producto) ──
  const puedePrecios = hasPerm('catalogos')
  const redondeo     = empresaConfig?.redondeo_precio ?? 0
  const infoPrecio = (l: LineaItem) => {
    const p = productos.find(x => String(x.id) === l.producto_id)
    const costoNuevo = Number(l.costo_unitario)
    if (!p || !(costoNuevo > 0)) return null
    const sube     = p.costo > 0 && costoNuevo > p.costo + 0.004
    const sugerido = sube ? precioSugerido(p.precio_venta, p.costo, costoNuevo, redondeo) : null
    const editando = l.precio_manual !== null
    const valor    = editando ? Number(l.precio_manual) : sugerido
    const aplicar  = puedePrecios && !l.no_actualizar && (sube || editando) && valor != null && valor > 0
      && Math.abs(valor - p.precio_venta) >= 0.005
    const tasa = p.tasa_isv ?? empresaConfig?.isv_rate ?? 15
    return {
      p, costoNuevo, sube, sugerido, editando, valor, aplicar,
      gananciaHoy:   gananciaPct(p.precio_venta, costoNuevo, p.precio_incluye_isv, tasa),
      gananciaNueva: valor ? gananciaPct(valor, costoNuevo, p.precio_incluye_isv, tasa) : null,
    }
  }

  function toggleBulto(i: number) {
    setLineas(prev => prev.map((l, idx) => {
      if (idx !== i) return l
      if (l.bulto) return { ...l, bulto: false, cant_bultos: '', unidades_por_bulto: '', costo_por_bulto: '' }
      return { ...l, bulto: true, cantidad: '', costo_unitario: '' }
    }))
  }

  function setBultoLinea(i: number, field: 'cant_bultos' | 'unidades_por_bulto' | 'costo_por_bulto', value: string) {
    setLineas(prev => prev.map((l, idx) => {
      if (idx !== i) return l
      const next = { ...l, [field]: value }
      const bultos    = Number(field === 'cant_bultos'         ? value : l.cant_bultos)       || 0
      const unidades  = Number(field === 'unidades_por_bulto'  ? value : l.unidades_por_bulto) || 0
      const costoCaja = Number(field === 'costo_por_bulto'     ? value : l.costo_por_bulto)   || 0
      return {
        ...next,
        cantidad:       bultos && unidades  ? String(bultos * unidades)              : next.cantidad,
        costo_unitario: costoCaja && unidades ? String((costoCaja / unidades).toFixed(4)) : next.costo_unitario,
      }
    }))
  }

  const subtotal = lineas.reduce((s, l) => s + (Number(l.cantidad) * Number(l.costo_unitario) || 0), 0)
  const envio    = Number(form.costo_envio) || 0
  const total    = subtotal - (Number(form.descuento) || 0) + (Number(form.impuesto) || 0) + envio

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault(); setError('')
    if (!form.proveedor_id || !form.bodega_id || !form.fecha_compra) { setError('Completa los campos requeridos.'); return }
    if (lineas.some(l => !l.producto_id || !l.cantidad || !l.costo_unitario)) { setError('Cada línea necesita producto, cantidad y costo unitario.'); return }
    if (pagaConTarjeta && !tarjetaId) { setError('Selecciona con qué tarjeta de crédito se pagó.'); return }
    try {
      await crear.mutateAsync({
        empresa_id: empresaId, proveedor_id: Number(form.proveedor_id), bodega_id: Number(form.bodega_id),
        fecha_compra: form.fecha_compra, numero_factura: form.numero_factura || null,
        descuento: form.descuento ? Number(form.descuento) : 0, impuesto: form.impuesto ? Number(form.impuesto) : 0,
        costo_envio: envio,
        condicion,
        metodo_pago:  condicion === 'contado' ? metodoPago : null,
        tarjeta_credito_id: pagaConTarjeta ? Number(tarjetaId) : null,
        requisicion_id:     pagaConTarjeta && requisicionId ? Number(requisicionId) : null,
        cuenta_bancaria_id: pagaPorBanco && cuentaId ? Number(cuentaId) : null,
        dias_credito: condicion === 'credito' ? diasNum : null,
        detalles: lineas.map(l => ({
          producto_id: Number(l.producto_id), cantidad: Number(l.cantidad), costo_unitario: Number(l.costo_unitario),
          precio_venta_nuevo: infoPrecio(l)?.aplicar ? infoPrecio(l)!.valor : null,
          lote: l.lote || null, fecha_vencimiento: l.fecha_vencimiento || null,
        })),
      })
    } catch { /* onError handles it */ }
  }

  return (
    <div className="space-y-5 max-w-4xl mx-auto">
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-xl font-bold text-[var(--cs)]">Nueva orden de compra</h1>
          <p className="text-sm text-[#5F6B7A]">Registra una compra a proveedor — queda como pendiente hasta que la recibas</p>
        </div>
        <Link to="/compras/historial">
          <Button variant="secondary" icon={<ClipboardList size={15} />}>Historial</Button>
        </Link>
      </div>

      <ScanPanel proveedores={proveedores} onExtracted={handleExtracted} />

      <form onSubmit={handleSubmit} className="space-y-5">
        {/* Encabezado */}
        <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
          <p className="text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-4">Información general</p>
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            {/* Proveedor con botón crear */}
            <div className="flex flex-col gap-1">
              <ComboBox
                label="Proveedor *"
                options={proveedores.map(p => ({ value: p.id, label: p.nombre }))}
                placeholder="Seleccionar"
                value={form.proveedor_id}
                onChange={v => { setForm(f => ({ ...f, proveedor_id: v })); setDiasManual(null); setRequisicionId('') }}
              />
              <div className="flex items-center justify-between">
                {proveedorHint && !form.proveedor_id && (
                  <p className="text-[11px] text-amber-700 truncate max-w-[160px]" title={proveedorHint.nombre}>
                    IA: "{proveedorHint.nombre}"
                  </p>
                )}
                {!form.proveedor_id && (
                  <button type="button" onClick={abrirModalProv}
                    className="ml-auto text-[11px] text-[var(--cp)] hover:underline font-semibold whitespace-nowrap">
                    + Crear proveedor
                  </button>
                )}
              </div>
            </div>

            <ComboBox
              label="Bodega destino *"
              options={bodegas.map(b => ({ value: b.id, label: b.nombre }))}
              placeholder="Seleccionar"
              value={form.bodega_id}
              onChange={v => setForm(f => ({ ...f, bodega_id: v }))}
            />
            <Input label="Fecha *" type="date" value={form.fecha_compra} onChange={e => setForm(f => ({ ...f, fecha_compra: e.target.value }))} required />
            <Input label="N° Factura proveedor" value={form.numero_factura} onChange={e => setForm(f => ({ ...f, numero_factura: e.target.value }))} placeholder="FAC-001" />
            <Input label="Descuento" type="number" step="0.01" min="0" value={form.descuento} onChange={e => setForm(f => ({ ...f, descuento: e.target.value }))} placeholder="0.00" />
            <Input label="Impuesto / ISV" type="number" step="0.01" min="0" value={form.impuesto} onChange={e => setForm(f => ({ ...f, impuesto: e.target.value }))} placeholder="0.00" />
            <Input label="Envío / flete" type="number" step="0.01" min="0" value={form.costo_envio} onChange={e => setForm(f => ({ ...f, costo_envio: e.target.value }))} placeholder="0.00" />
          </div>

          {/* Condición de pago */}
          <div className="mt-4 pt-4 border-t border-gray-100 grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
            <div>
              <label className="block text-xs font-medium text-gray-600 mb-1">Condición de pago</label>
              <div className="grid grid-cols-2 gap-1 p-1 bg-[#F4F7FA] border border-gray-200 rounded-lg">
                {(['contado', 'credito'] as const).map(c => (
                  <button key={c} type="button" onClick={() => setCondicion(c)}
                    className={`py-1.5 rounded-md text-sm font-semibold transition-all ${
                      condicion === c ? 'bg-white text-[var(--cp)] shadow-sm' : 'text-[#5F6B7A] hover:text-[var(--cs)]'}`}>
                    {c === 'contado' ? 'Contado' : 'Crédito'}
                  </button>
                ))}
              </div>
            </div>
            {condicion === 'contado' ? (
              <div>
                <label className="block text-xs font-medium text-gray-600 mb-1">Se paga con</label>
                <select value={metodoPago} onChange={e => setMetodoPago(e.target.value as MetodoPagoCompra)}
                  className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-[var(--cs)] bg-white focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]">
                  {(Object.keys(METODO_COMPRA_LABEL) as MetodoPagoCompra[]).map(m => <option key={m} value={m}>{METODO_COMPRA_LABEL[m]}</option>)}
                </select>
              </div>
            ) : (
              <>
                <Input label="Días de crédito" type="number" min="0" max="365" step="1"
                  value={diasCredito} onChange={e => setDiasManual(e.target.value)} />
                <div>
                  <label className="block text-xs font-medium text-gray-600 mb-1">Vence el</label>
                  <div className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold text-[var(--cs)] bg-[#F4F7FA]">
                    {formatDate(vence)}
                  </div>
                </div>
              </>
            )}
          </div>
          {condicion === 'credito' && (
            <p className="mt-2 text-xs text-[#5F6B7A]">Quedará en <strong>Cuentas por pagar</strong> hasta que registres el pago al proveedor.</p>
          )}
          {pagaPorBanco && (
            <div className="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
              <CuentaSelect empresaId={empresaId} value={cuentaId} onChange={setCuentaId} uso="cuenta_pagos_id" label="Cuenta de donde sale el pago" />
            </div>
          )}
          {pagaConTarjeta && (
            <div className="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4 items-start">
              <TarjetaSelect empresaId={empresaId} value={tarjetaId} onChange={setTarjetaId} />
              <div className="sm:col-span-2">
                <label className="block text-xs font-medium text-gray-600 mb-1">¿Ya se cargó a la tarjeta en una requisición?</label>
                <select value={requisicionId}
                  onChange={e => {
                    setRequisicionId(e.target.value)
                    const r = reqsTarjeta.find(x => String(x.id) === e.target.value)
                    if (r) setTarjetaId(String(r.tarjeta_credito_id))
                    if (r?.proveedor_id && !form.proveedor_id) {
                      setForm(f => ({ ...f, proveedor_id: String(r.proveedor_id) }))
                      setDiasManual(null)
                    }
                  }}
                  className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-[var(--cs)] bg-white focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)] disabled:bg-gray-50">
                  <option value="">No — cargar esta compra a la tarjeta</option>
                  {reqsTarjeta.map(r => (
                    <option key={r.id} value={r.id}>
                      Sí, en {r.numero_requisicion}{!form.proveedor_id && r.proveedor ? ` · ${r.proveedor}` : ''} ({formatDate(r.fecha)} · {formatCurrency(r.total)}{r.tarjeta ? ` · ••${r.tarjeta.ultimos4}` : ''})
                    </option>
                  ))}
                </select>
                <p className="text-[11px] text-[#5F6B7A] mt-1">
                  {requisicionId
                    ? 'No se vuelve a cargar: la compra se enlaza al cargo de esa requisición.'
                    : reqsTarjeta.length === 0
                      ? (form.proveedor_id ? 'Este proveedor no tiene requisiciones pagadas con tarjeta pendientes.' : 'No hay requisiciones pagadas con tarjeta pendientes.')
                      : form.proveedor_id ? 'Evita cargar dos veces lo mismo a la tarjeta.' : 'Al elegir una requisición se llena el proveedor.'}
                </p>
              </div>
            </div>
          )}
        </div>

        {/* Líneas de productos */}
        <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
          <div className="flex items-center justify-between mb-4">
            <p className="text-xs font-semibold text-[var(--cs)] uppercase tracking-wide">Productos</p>
            <button type="button" onClick={() => setLineas(p => [...p, emptyLinea()])}
              className="text-xs text-[var(--cp)] hover:text-[var(--cs)] font-semibold flex items-center gap-1 transition-colors">
              <Plus size={13} /> Agregar línea
            </button>
          </div>

          <div className="space-y-2 overflow-x-auto">
            {lineas.map((l, i) => {
              const prod = productos.find(p => String(p.id) === l.producto_id)
              return (
                <div key={i} className="bg-[#F4F7FA] rounded-lg min-w-[500px]">
                  <div className="grid grid-cols-12 gap-2 items-end p-3">
                    <div className="col-span-4">
                      {i === 0 && <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Producto *</p>}
                      <ComboBox
                        value={l.producto_id}
                        onChange={v => setLinea(i, 'producto_id', v)}
                        placeholder={l.hint ? `— ${l.hint}` : 'Seleccionar'}
                        options={productos.map(p => ({
                          value: p.id,
                          label: p.nombre,
                          sublabel: p.codigo ?? undefined,
                          searchText: p.codigo ?? undefined,
                        }))}
                      />
                      <div className="flex items-center justify-between mt-0.5">
                        {l.hint && !l.producto_id && (
                          <p className="text-[10px] text-[var(--cp)] truncate max-w-[120px]" title={l.hint}>IA: {l.hint}</p>
                        )}
                        {!l.producto_id && (
                          <button type="button" onClick={() => abrirModalProd(i)}
                            className="ml-auto text-[10px] text-[var(--cp)] hover:underline font-semibold whitespace-nowrap">
                            + Crear producto
                          </button>
                        )}
                      </div>
                    </div>
                    <div className="col-span-2">
                      {i === 0 && <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Cantidad *</p>}
                      <input type="number" step="any" min="0.0001" value={l.cantidad} onChange={e => setLinea(i, 'cantidad', e.target.value)} required placeholder="0"
                        readOnly={l.bulto}
                        className={`${inputCls} ${l.bulto ? 'bg-gray-50 text-[#5F6B7A]' : ''}`} />
                      <button type="button" onClick={() => toggleBulto(i)}
                        className={`mt-0.5 flex items-center gap-1 text-[10px] font-semibold transition-colors ${l.bulto ? 'text-amber-600 hover:text-amber-800' : 'text-[var(--cp)] hover:text-[var(--cs)]'}`}>
                        <Package size={10} />
                        {l.bulto ? 'Desactivar modo caja' : 'Comprado en caja'}
                      </button>
                    </div>
                    <div className="col-span-2">
                      {i === 0 && <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Costo unit. *</p>}
                      <input type="number" step="0.01" min="0" value={l.costo_unitario} onChange={e => setLinea(i, 'costo_unitario', e.target.value)} required placeholder="0.00"
                        readOnly={l.bulto}
                        className={`${inputCls} ${l.bulto ? 'bg-gray-50 text-[#5F6B7A]' : ''}`} />
                    </div>
                    <div className="col-span-2">
                      {i === 0 && <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Subtotal</p>}
                      <div className="px-2 py-2 text-sm font-semibold text-[var(--cs)] bg-white border border-gray-100 rounded-lg">
                        {formatCurrency(Number(l.cantidad) * Number(l.costo_unitario) || 0)}
                      </div>
                    </div>
                    <div className="col-span-1 flex items-end justify-center">
                      <button type="button"
                        onClick={() => setLineas(p => p.length > 1 ? p.filter((_, idx) => idx !== i) : [emptyLinea()])}
                        className="p-1.5 rounded text-gray-400 hover:text-red-600 hover:bg-red-50 transition-colors">
                        <Trash2 size={15} />
                      </button>
                    </div>
                  </div>

                  {puedePrecios && (() => {
                    const info = infoPrecio(l)
                    if (!info) return null
                    const pct = (n: number | null) => n == null ? '—' : `${n.toFixed(1)}%`
                    const cambioCosto = info.p.costo > 0 ? ((info.costoNuevo / info.p.costo - 1) * 100) : null
                    return (
                      <div className="px-3 pb-3 -mt-1">
                        <div className={`rounded-lg border px-3 py-2.5 text-xs flex flex-wrap items-center gap-x-5 gap-y-2 ${info.sube ? 'bg-amber-50 border-amber-200' : 'bg-white border-gray-100'}`}>
                          <span className="text-[#5F6B7A]">
                            Costo {formatCurrency(info.p.costo)} → <b className="text-[var(--cs)]">{formatCurrency(info.costoNuevo)}</b>
                            {cambioCosto != null && Math.abs(cambioCosto) >= 0.05 && (
                              <span className={cambioCosto > 0 ? 'text-amber-700 font-semibold' : 'text-emerald-700 font-semibold'}> ({cambioCosto > 0 ? '+' : ''}{cambioCosto.toFixed(1)}%)</span>
                            )}
                          </span>
                          <span className="text-[#5F6B7A]">
                            Precio actual <b className="text-[var(--cs)]">{formatCurrency(info.p.precio_venta)}</b>
                            {' '}· ganancia <b className={info.sube ? 'text-amber-700' : 'text-[var(--cs)]'}>{pct(info.gananciaHoy)}</b>
                          </span>
                          {(info.sube || info.editando) ? (
                            <span className="flex items-center gap-2 flex-wrap">
                              <label className="inline-flex items-center gap-1.5 font-semibold text-[var(--cs)] cursor-pointer select-none">
                                <input type="checkbox" checked={!l.no_actualizar} onChange={e => setPrecioLinea(i, { no_actualizar: !e.target.checked })}
                                  className="rounded accent-[var(--cp)]" />
                                Nuevo precio
                              </label>
                              <span className="relative w-28">
                                <span className="absolute left-2 top-1/2 -translate-y-1/2 text-[#5F6B7A] font-bold pointer-events-none">L</span>
                                <input type="number" step="0.01" min="0" disabled={l.no_actualizar}
                                  value={l.precio_manual ?? (info.sugerido != null ? String(info.sugerido) : '')}
                                  onChange={e => setPrecioLinea(i, { precio_manual: e.target.value })}
                                  className="w-full pl-5 pr-2 py-1 rounded-md border border-gray-200 bg-white text-right font-semibold text-[var(--cs)] disabled:opacity-50 focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30" />
                              </span>
                              {!l.no_actualizar && <span className="text-[#5F6B7A]">ganancia {pct(info.gananciaNueva)}</span>}
                              {info.editando && info.sugerido != null && Number(l.precio_manual) !== info.sugerido && (
                                <button type="button" onClick={() => setPrecioLinea(i, { precio_manual: null })}
                                  className="text-[var(--cp)] font-semibold hover:underline">Usar sugerido ({formatCurrency(info.sugerido)})</button>
                              )}
                            </span>
                          ) : (
                            <button type="button" onClick={() => setPrecioLinea(i, { precio_manual: String(info.p.precio_venta), no_actualizar: false })}
                              className="text-[var(--cp)] font-semibold hover:underline">Cambiar precio de venta</button>
                          )}
                        </div>
                      </div>
                    )
                  })()}

                  {prod && (prod.maneja_lote || prod.maneja_vencimiento) && (
                    <div className="flex gap-3 px-3 pb-3 -mt-1">
                      {prod.maneja_lote && (
                        <div className="w-40">
                          <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Lote</p>
                          <input value={l.lote} onChange={e => setLinea(i, 'lote', e.target.value)} placeholder="LOT-001" className={inputCls} />
                        </div>
                      )}
                      {prod.maneja_vencimiento && (
                        <div className="w-44">
                          <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Fecha vencimiento</p>
                          <input type="date" value={l.fecha_vencimiento} onChange={e => setLinea(i, 'fecha_vencimiento', e.target.value)} className={inputCls} />
                        </div>
                      )}
                    </div>
                  )}

                  {l.bulto && (
                    <div className="px-3 pb-3 -mt-1">
                      <div className="bg-amber-50 border border-amber-200 rounded-lg p-3">
                        <p className="text-[10px] font-bold text-amber-700 uppercase tracking-wide mb-2 flex items-center gap-1">
                          <Package size={10} /> Conversión caja → unidad
                        </p>
                        <div className="grid grid-cols-3 gap-2">
                          <div>
                            <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Cajas / bultos</p>
                            <input type="number" step="any" min="0.0001" value={l.cant_bultos}
                              onChange={e => setBultoLinea(i, 'cant_bultos', e.target.value)}
                              placeholder="1" className={inputCls} />
                          </div>
                          <div>
                            <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Unidades por caja</p>
                            <input type="number" step="any" min="1" value={l.unidades_por_bulto}
                              onChange={e => setBultoLinea(i, 'unidades_por_bulto', e.target.value)}
                              placeholder="12" className={inputCls} />
                          </div>
                          <div>
                            <p className="text-[10px] font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1">Costo por caja</p>
                            <input type="number" step="0.01" min="0" value={l.costo_por_bulto}
                              onChange={e => setBultoLinea(i, 'costo_por_bulto', e.target.value)}
                              placeholder="0.00" className={inputCls} />
                          </div>
                        </div>
                        {l.cantidad && l.costo_unitario && (
                          <p className="text-[10px] text-amber-700 font-semibold mt-2">
                            → {l.cantidad} unidades · {formatCurrency(Number(l.costo_unitario))} c/u
                          </p>
                        )}
                      </div>
                    </div>
                  )}
                </div>
              )
            })}
          </div>

          <div className="mt-4 flex justify-end">
            <div className="bg-[#F4F7FA] rounded-xl p-4 min-w-56 space-y-1.5">
              <div className="flex justify-between text-sm text-[#5F6B7A]"><span>Subtotal</span><span className="font-medium">{formatCurrency(subtotal)}</span></div>
              <div className="flex justify-between text-sm text-[#5F6B7A]"><span>Descuento</span><span className="font-medium text-red-500">− {formatCurrency(Number(form.descuento) || 0)}</span></div>
              <div className="flex justify-between text-sm text-[#5F6B7A]"><span>Impuesto</span><span className="font-medium">{formatCurrency(Number(form.impuesto) || 0)}</span></div>
              {envio > 0 && <div className="flex justify-between text-sm text-[#5F6B7A]"><span>Envío</span><span className="font-medium">+ {formatCurrency(envio)}</span></div>}
              <div className="flex justify-between text-base font-bold text-[var(--cs)] pt-1.5 border-t border-gray-200"><span>Total</span><span>{formatCurrency(total)}</span></div>
            </div>
          </div>
        </div>

        <div className="space-y-3">
          {success && (
            <div className="px-4 py-3 bg-emerald-50 border border-emerald-200 rounded-xl text-sm text-emerald-700 font-medium">
              ✓ Orden registrada. Puedes recibirla desde el historial cuando llegue la mercancía.
            </div>
          )}
          {error && <div className="px-4 py-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">{error}</div>}
          <div className="flex justify-end">
            <Button type="submit" loading={crear.isPending} icon={<ShoppingCart size={15} />}>Registrar orden de compra</Button>
          </div>
        </div>
      </form>

      {/* Modales */}
      <CrearProveedorModal
        open={modalProv}
        onClose={() => setModalProv(false)}
        empresaId={empresaId}
        hint={proveedorHint}
        onCreado={p => {
          setForm(f => ({ ...f, proveedor_id: String(p.id) }))
          setProveedorHint(null)
        }}
      />

      {modalProd && (
        <CrearProductoModal
          open={true}
          onClose={() => setModalProd(null)}
          empresaId={empresaId}
          nombreInicial={modalProd.nombre}
          costoInicial={modalProd.costo}
          productos={productos}
          onCreado={p => {
            setLinea(modalProd.idx, 'producto_id', String(p.id))
            setModalProd(null)
          }}
        />
      )}
    </div>
  )
}
