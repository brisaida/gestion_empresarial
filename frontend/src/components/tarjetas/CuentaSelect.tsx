import { useQuery } from '@tanstack/react-query'
import { AlertTriangle } from 'lucide-react'
import { bancosApi } from '@/api/recursos'
import type { DefectosBanco } from '@/types'

function useOpcionesCuentas(empresaId: number) {
  return useQuery({
    queryKey: ['cuentas-banco', 'opciones', empresaId],
    queryFn:  () => bancosApi.opciones(empresaId).then(r => r.data.data),
    enabled:  empresaId > 0,
    staleTime: 60_000,
  })
}

/**
 * Cuenta bancaria donde cae o de donde sale un pago. Vacío = la cuenta por defecto de la empresa
 * (si tiene). Si la empresa no tiene cuentas registradas no se muestra nada: el módulo es opcional.
 * Si no hay cuenta elegida ni cuenta por defecto, avisa que el pago no quedará en ningún banco.
 */
export default function CuentaSelect({ empresaId, value, onChange, uso, label = 'Cuenta bancaria', className }: {
  empresaId: number
  value: string
  onChange: (v: string) => void
  uso: keyof DefectosBanco
  label?: string
  className?: string
}) {
  const { data } = useOpcionesCuentas(empresaId)

  if (!data || data.cuentas.length === 0) return null
  const defecto = data.cuentas.find(c => c.id === data.defectos?.[uso])
  const sinBanco = !value && !defecto

  return (
    <div className={className}>
      <label className="block text-xs font-medium text-gray-600 mb-1">{label}</label>
      <select value={value} onChange={e => onChange(e.target.value)}
        className={`w-full rounded-lg border px-3 py-2 text-sm text-[var(--cs)] bg-white focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)] ${sinBanco ? 'border-amber-400' : 'border-gray-200'}`}>
        <option value="">{defecto ? `Por defecto: ${defecto.etiqueta}` : '— No registrar en bancos —'}</option>
        {data.cuentas.map(c => <option key={c.id} value={c.id}>{c.etiqueta}</option>)}
      </select>
      {sinBanco && <AvisoTexto>No quedará registrado en ningún banco. Elige la cuenta (o configura una por defecto en Bancos → Configuración).</AvisoTexto>}
    </div>
  )
}

/** Aviso para pagos "mixto": no se registran en bancos porque no se sabe cuánto fue por banco. */
export function AvisoMixtoSinBanco({ empresaId, className }: { empresaId: number; className?: string }) {
  const { data } = useOpcionesCuentas(empresaId)
  if (!data || data.cuentas.length === 0) return null
  return (
    <div className={className}>
      <AvisoTexto>Los pagos mixtos no se registran en bancos. Registra la parte con tarjeta o transferencia con un movimiento manual en Bancos.</AvisoTexto>
    </div>
  )
}

function AvisoTexto({ children }: { children: React.ReactNode }) {
  return (
    <p className="mt-1.5 flex items-start gap-1.5 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5">
      <AlertTriangle size={13} className="shrink-0 mt-px" /> <span>{children}</span>
    </p>
  )
}
