import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, HandCoins, Loader2, Printer } from 'lucide-react'
import { useAuth } from '@/stores/authStore'
import { comprasApi, empresaApi, ventasApi } from '@/api/recursos'
import Button from '@/components/ui/Button'
import EstadoPagoBadge from '@/components/credito/EstadoPagoBadge'
import AbonoModal, { type AbonoDestino } from '@/components/credito/AbonoModal'
import PagoProveedorModal, { type PagoDestino } from '@/components/credito/PagoProveedorModal'
import { METODO_COMPRA_LABEL } from '@/lib/metodosPago'
import { formatoNumeroFactura } from '@/lib/printVenta'
import { formatCurrency, formatDate, cn } from '@/lib/utils'
import { EstadoAnulacion } from '@/components/anulaciones/EstadoAnulacion'
import type { AnulacionMovimiento, Compra, Venta } from '@/types'

const METODO_ABONO: Record<string, string> = { efectivo: 'Efectivo', tarjeta: 'Tarjeta', transferencia: 'Transferencia', cheque: 'Cheque' }

/** Línea común de una factura de venta o de compra. */
interface Linea { id: number; codigo?: string | null; nombre: string; cantidad: number; precio: number; subtotal: number; devuelta: number }
interface PagoLinea { id: number; fecha: string; monto: number; metodo: string; referencia?: string | null; usuario?: string | null; anulado: boolean; anulacion?: AnulacionMovimiento | null }

/**
 * Página de una factura de venta (/ventas/:id) o de compra (/compras/:id): líneas, totales,
 * abonos o pagos, y desde ahí abonar/pagar o imprimir. Se llega desde Cuentas por cobrar y por pagar.
 */
export default function FacturaPage({ tipo }: { tipo: 'venta' | 'compra' }) {
  const { id } = useParams()
  const navigate = useNavigate()
  const empresaId = useAuth().state.empresaActiva?.id ?? 0
  const esVenta = tipo === 'venta'
  const [abono, setAbono] = useState<AbonoDestino | null>(null)
  const [pago, setPago]   = useState<PagoDestino | null>(null)

  const { data: doc, isLoading, isError } = useQuery<Venta | Compra>({
    queryKey: [esVenta ? 'ventas' : 'compras', 'detalle', Number(id)],
    queryFn: (): Promise<Venta | Compra> => esVenta
      ? ventasApi.get(Number(id)).then(r => r.data.data)
      : comprasApi.get(Number(id)).then(r => r.data.data),
    enabled: !!id,
  })

  // Volver a donde se estaba (estado de cuenta, lista…); si se entró directo al enlace, a la lista
  const volver = () => window.history.state?.idx > 0 ? navigate(-1) : navigate(esVenta ? '/cuentas-por-cobrar' : '/cuentas-por-pagar')

  const titulo = !doc ? (esVenta ? 'Factura' : 'Factura de compra')
    : 'fecha_venta' in doc ? `Factura ${formatoNumeroFactura(doc.numero_factura)}` : `Factura de compra ${doc.numero_factura ?? `#${doc.id}`}`

  const abonar = (d: Venta | Compra) => {
    if ('fecha_venta' in d) {
      setAbono({ ventaId: d.id, titulo: `Factura ${formatoNumeroFactura(d.numero_factura)}${d.cliente ? ` · ${d.cliente.nombre}` : ''}`, saldo: d.saldo_pendiente ?? 0, vence: d.fecha_vencimiento })
    } else {
      setPago({ compraId: d.id, titulo: `Factura ${d.numero_factura ?? `#${d.id}`}${d.proveedor ? ` · ${d.proveedor.nombre}` : ''}`, saldo: d.saldo_pendiente ?? 0, vence: d.fecha_vencimiento })
    }
  }

  return (
    <div className="space-y-4 max-w-4xl mx-auto">
      <div>
        <button type="button" onClick={volver} className="inline-flex items-center gap-1.5 text-sm font-semibold text-[var(--cp)] hover:underline">
          <ArrowLeft size={15} /> Volver
        </button>
        <h1 className="mt-1 text-xl font-bold text-[var(--cs)]">{titulo}</h1>
      </div>

      <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        {isLoading && <div className="flex justify-center py-10"><Loader2 className="animate-spin text-[var(--cp)]" /></div>}
        {isError && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg">No se pudo cargar la factura. Puede que no exista o que no sea de esta empresa.</p>}
        {doc && <Contenido doc={doc} empresaId={empresaId} onAbonar={abonar} />}
      </div>

      <AbonoModal destino={abono} empresaId={empresaId} onClose={() => setAbono(null)} />
      <PagoProveedorModal destino={pago} onClose={() => setPago(null)} />
    </div>
  )
}

function Contenido({ doc, empresaId, onAbonar }: { doc: Venta | Compra; empresaId: number; onAbonar: (doc: Venta | Compra) => void }) {
  const esVenta = 'fecha_venta' in doc
  const v = esVenta ? doc as Venta : null
  const c = esVenta ? null : doc as Compra

  const tercero = v ? v.cliente?.nombre ?? 'Consumidor final' : c!.proveedor?.nombre ?? '—'
  const rtn     = v ? v.cliente?.rtn : c!.proveedor?.rtn
  const lineas: Linea[] = v
    ? (v.detalles ?? []).map(d => ({ id: d.id, codigo: d.codigo, nombre: d.producto ?? d.descripcion ?? '—', cantidad: d.cantidad, precio: d.precio_unitario, subtotal: d.subtotal, devuelta: d.cantidad_devuelta ?? 0 }))
    : (c!.detalles ?? []).map(d => ({ id: d.id, codigo: d.producto?.codigo, nombre: d.producto?.nombre ?? '—', cantidad: d.cantidad, precio: d.costo_unitario, subtotal: d.subtotal, devuelta: d.cantidad_devuelta ?? 0 }))
  const pagos: PagoLinea[] = v
    ? (v.abonos ?? []).map(a => ({ id: a.id, fecha: a.fecha, monto: a.monto, metodo: METODO_ABONO[a.metodo_pago] ?? a.metodo_pago, referencia: a.referencia, usuario: a.usuario, anulado: a.anulado, anulacion: a.anulacion }))
    : (c!.pagos ?? []).map(p => ({ id: p.id, fecha: p.fecha, monto: p.monto, metodo: METODO_COMPRA_LABEL[p.metodo_pago] ?? p.metodo_pago, referencia: p.referencia, usuario: p.usuario, anulado: p.anulado, anulacion: p.anulacion }))

  const credito = doc.condicion === 'credito'
  const pagado  = v ? v.total_abonado ?? 0 : c!.total_pagado ?? 0
  const saldo   = doc.saldo_pendiente ?? 0
  const devuelto = doc.monto_devuelto ?? 0

  return (
    <div className="space-y-4">
      {/* Encabezado */}
      <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
        <Dato t={esVenta ? 'Cliente' : 'Proveedor'} className="col-span-2">
          <span className="font-semibold text-[var(--cs)]">{tercero}</span>
          {rtn && <span className="block text-[11px] text-[#5F6B7A]">RTN {rtn}</span>}
        </Dato>
        <Dato t="Fecha">{formatDate(v ? v.fecha_venta : c!.fecha_compra)}</Dato>
        <Dato t={credito ? 'Vence' : 'Condición'}>
          {credito ? formatDate(doc.fecha_vencimiento) : 'Contado'}
        </Dato>
      </div>
      <div className="flex flex-wrap items-center gap-2 text-xs">
        {credito && <EstadoPagoBadge venta={doc} pendiente={esVenta ? 'Por cobrar' : 'Por pagar'} />}
        {doc.estado === 'cancelada' && <span className="rounded-full bg-red-50 px-2 py-0.5 font-semibold text-red-700">Cancelada</span>}
        <EstadoAnulacion a={doc.anulacion} anulado={doc.estado === 'cancelada'} corto />
        {v?.vendedor && <span className="text-[#5F6B7A]">Vendedor: {v.vendedor}</span>}
        {c?.requisicion && <span className="text-[#5F6B7A]">Requisición {c.requisicion}</span>}
        {c?.tarjeta && <span className="text-[#5F6B7A]">Tarjeta {c.tarjeta.etiqueta}</span>}
        {doc.bodega && <span className="text-[#5F6B7A]">Bodega: {doc.bodega.nombre}</span>}
      </div>

      {/* Líneas */}
      <div className="rounded-xl border border-gray-100 overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-[#F4F7FA] text-[11px] uppercase tracking-wide text-[#5F6B7A]">
            <tr>
              <th className="text-left font-semibold px-3 py-2">Producto</th>
              <th className="text-right font-semibold px-3 py-2">Cant.</th>
              <th className="text-right font-semibold px-3 py-2">{esVenta ? 'Precio' : 'Costo'}</th>
              <th className="text-right font-semibold px-3 py-2">Subtotal</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-50">
            {lineas.map(l => (
              <tr key={l.id}>
                <td className="px-3 py-1.5">
                  <span className="text-[var(--cs)]">{l.nombre}</span>
                  {l.codigo && <span className="ml-1.5 font-mono text-[11px] text-[#5F6B7A]">{l.codigo}</span>}
                  {l.devuelta > 0 && <span className="ml-1.5 text-[11px] font-semibold text-purple-700">devuelto {l.devuelta}</span>}
                </td>
                <td className="px-3 py-1.5 text-right tabular-nums text-[#5F6B7A]">{l.cantidad}</td>
                <td className="px-3 py-1.5 text-right tabular-nums text-[#5F6B7A]">{formatCurrency(l.precio)}</td>
                <td className="px-3 py-1.5 text-right tabular-nums font-medium text-[var(--cs)]">{formatCurrency(l.subtotal)}</td>
              </tr>
            ))}
            {lineas.length === 0 && <tr><td colSpan={4} className="px-3 py-4 text-center text-[#5F6B7A]">Sin líneas.</td></tr>}
          </tbody>
        </table>
      </div>

      {/* Totales */}
      <div className="ml-auto w-full sm:w-72 text-sm space-y-1">
        <Fila t="Subtotal" v={doc.subtotal} />
        {doc.descuento > 0 && <Fila t="Descuento" v={-doc.descuento} />}
        <Fila t="ISV" v={doc.impuesto} />
        {(doc.costo_envio ?? 0) > 0 && <Fila t="Envío" v={doc.costo_envio!} />}
        <div className="flex justify-between border-t border-gray-100 pt-1 font-bold text-[var(--cs)]"><span>Total</span><span className="tabular-nums">{formatCurrency(doc.total)}</span></div>
        {devuelto > 0 && <Fila t="Devuelto" v={-devuelto} />}
        {credito && doc.estado !== 'cancelada' && <>
          <Fila t={esVenta ? 'Abonado' : 'Pagado'} v={pagado} cls="text-emerald-700" />
          <div className={cn('flex justify-between font-bold', saldo > 0 ? 'text-red-600' : 'text-emerald-700')}><span>Saldo</span><span className="tabular-nums">{formatCurrency(saldo)}</span></div>
        </>}
      </div>

      {doc.motivo_cancelacion && (
        <p className="text-xs text-red-700 bg-red-50 rounded-lg px-3 py-2">Cancelada{doc.cancelada_por ? ` por ${doc.cancelada_por}` : ''}: {doc.motivo_cancelacion}</p>
      )}

      {/* Abonos / pagos */}
      {credito && (
        <div>
          <p className="text-[11px] font-semibold uppercase tracking-wide text-[#5F6B7A] mb-1.5">{esVenta ? 'Abonos' : 'Pagos'}</p>
          {pagos.length === 0
            ? <p className="text-sm text-[#5F6B7A]">{esVenta ? 'Todavía no tiene abonos.' : 'Todavía no tiene pagos.'}</p>
            : <div className="rounded-xl border border-gray-100 divide-y divide-gray-50 text-sm">
                {pagos.map(p => (
                  <div key={p.id} className="flex items-center justify-between gap-2 px-3 py-1.5">
                    <span className={cn('text-[#5F6B7A]', p.anulado && 'line-through')}>
                      {formatDate(p.fecha)} · {p.metodo}{p.referencia ? ` · ${p.referencia}` : ''}{p.usuario ? ` · ${p.usuario}` : ''}
                    </span>
                    <span className={cn('tabular-nums font-semibold', p.anulado ? 'line-through text-gray-400' : 'text-emerald-700')}>
                      {formatCurrency(p.monto)}{p.anulado && <span className="ml-1 no-underline text-[11px] font-normal text-red-600">anulado</span>}
                      <EstadoAnulacion a={p.anulacion} anulado={p.anulado} corto />
                    </span>
                  </div>
                ))}
              </div>}
        </div>
      )}

      {/* Acciones */}
      <div className="flex justify-end gap-2 pt-1">
        {v && <ImprimirVenta id={v.id} empresaId={empresaId} />}
        {credito && saldo > 0 && doc.estado !== 'cancelada' && (
          <Button size="sm" icon={<HandCoins size={14} />} onClick={() => onAbonar(doc)}>{esVenta ? 'Abonar' : 'Pagar'}</Button>
        )}
      </div>
    </div>
  )
}

function Dato({ t, children, className }: { t: string; children: React.ReactNode; className?: string }) {
  return (
    <div className={className}>
      <p className="text-[11px] uppercase tracking-wide text-[#5F6B7A]">{t}</p>
      <div className="text-[var(--cs)]">{children}</div>
    </div>
  )
}

function Fila({ t, v, cls }: { t: string; v: number; cls?: string }) {
  return <div className={cn('flex justify-between text-[#5F6B7A]', cls)}><span>{t}</span><span className="tabular-nums">{formatCurrency(v)}</span></div>
}

/** Imprime la factura de venta igual que el historial de ventas (carta o ticket según la empresa). */
function ImprimirVenta({ id, empresaId }: { id: number; empresaId: number }) {
  const [cargando, setCargando] = useState(false)
  const [error, setError] = useState(false)
  const imprimir = async () => {
    setCargando(true); setError(false)
    try {
      const [ventaRes, empresaRes] = await Promise.all([ventasApi.get(id), empresaApi.get(empresaId)])
      const emp = empresaRes.data.data
      if (emp.tipo_facturacion === 'ticket') {
        const { printTicket } = await import('@/lib/printTicket')
        printTicket(ventaRes.data.data, emp)
      } else {
        const [logoRes, { printVenta }] = await Promise.all([empresaApi.logoBase64(empresaId), import('@/lib/printVenta')])
        printVenta(ventaRes.data.data, emp, logoRes.data.data.logo_base64 ?? undefined)
      }
    } catch {
      setError(true)
    } finally {
      setCargando(false)
    }
  }
  return (
    <>
      {error && <span className="self-center text-xs text-red-600">No se pudo generar la factura.</span>}
      <Button size="sm" variant="secondary" icon={cargando ? <Loader2 size={14} className="animate-spin" /> : <Printer size={14} />} onClick={imprimir} disabled={cargando}>
        Imprimir
      </Button>
    </>
  )
}
