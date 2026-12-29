import { Link } from 'react-router-dom'
import { usePermisos } from '@/lib/permisos'
import type { AnulacionMovimiento, DocumentoOrigen } from '@/types'

/** Debajo de un movimiento: si su anulación está pendiente, fue rechazada o por qué se anuló. */
export function EstadoAnulacion({ a, anulado, corto }: { a?: AnulacionMovimiento | null; anulado: boolean; corto?: boolean }) {
  if (!a) return null
  // En tablas: solo una etiqueta; el detalle queda al pasar el cursor
  if (corto) {
    if (anulado || a.estado === 'aprobada') return null
    const pendiente = a.estado === 'pendiente'
    return (
      <Link to="/anulaciones" title={pendiente ? `Motivo: ${a.motivo}${a.solicitante ? ` · la pidió ${a.solicitante}` : ''}` : `${a.aprobador ? `Rechazó ${a.aprobador}: ` : ''}${a.nota ?? ''}`}
        className={`block text-[10px] font-semibold hover:underline ${pendiente ? 'text-amber-700' : 'text-[#5F6B7A]'}`}>
        {pendiente ? 'Anulación pendiente' : 'Anulación rechazada'}
      </Link>
    )
  }
  if (a.estado === 'pendiente') {
    return (
      <p className="text-[10px] font-semibold text-amber-700">
        <Link to="/anulaciones" className="hover:underline">Anulación pendiente de aprobar</Link>
        <span className="font-normal"> · {a.motivo}{a.solicitante ? ` · la pidió ${a.solicitante}` : ''}</span>
      </p>
    )
  }
  if (a.estado === 'aprobada' && anulado) {
    return <p className="text-[10px] text-[#5F6B7A]">Motivo: {a.motivo}{a.aprobador ? ` · aprobó ${a.aprobador}` : ''}</p>
  }
  if (a.estado === 'rechazada' && !anulado) {
    return <p className="text-[10px] text-[#5F6B7A]">Anulación rechazada{a.aprobador ? ` por ${a.aprobador}` : ''}{a.nota ? `: ${a.nota}` : ''}</p>
  }
  return null
}

const DESTINO: Record<DocumentoOrigen['tipo'], { perm: string; ruta: (id: number) => string; texto: string }> = {
  venta:       { perm: 'ventas|finanzas',  ruta: id => `/ventas/${id}`,           texto: 'Ver factura' },
  compra:      { perm: 'compras|finanzas', ruta: id => `/compras/${id}`,          texto: 'Ver compra' },
  tarjeta:     { perm: 'finanzas',         ruta: id => `/tarjetas-credito/${id}`, texto: 'Ver tarjeta' },
  gasto:       { perm: 'finanzas',         ruta: () => '/gastos',                 texto: 'Ir a Gastos' },
  requisicion: { perm: 'compras',          ruta: () => '/requisiciones/historial', texto: 'Ir a Requisiciones' },
}

/** Los movimientos que vienen de un documento se anulan desde ese documento. */
export function EnlaceDocumento({ d }: { d?: DocumentoOrigen | null }) {
  const { hasPerm } = usePermisos()
  if (!d || !hasPerm(DESTINO[d.tipo].perm)) return null
  const { ruta, texto } = DESTINO[d.tipo]
  return <Link to={ruta(d.id)} title="Se anula desde su documento de origen" className="text-[11px] font-semibold text-[var(--cp)] hover:underline whitespace-nowrap">{texto}</Link>
}
