import { useAnulaciones } from '@/hooks/useAnulaciones'

/** PIN personal de quien aprueba. Avisa si todavía no lo ha creado. */
export default function PinInput({ value, onChange, autoFocus }: { value: string; onChange: (v: string) => void; autoFocus?: boolean }) {
  const { tienePin } = useAnulaciones()
  return (
    <div>
      <label htmlFor="pin-anulacion" className="block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5">Tu PIN</label>
      <input id="pin-anulacion" type="password" inputMode="numeric" autoComplete="off" autoFocus={autoFocus} value={value} maxLength={6}
        onChange={e => onChange(e.target.value.replace(/\D/g, ''))}
        className="w-full rounded-lg border border-gray-200 px-3 py-2.5 text-center text-xl tracking-[0.5em] font-bold text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]" />
      {!tienePin && (
        <p className="mt-1.5 text-xs text-amber-700">Aún no tienes PIN. Lo asigna un usuario con acceso total en Configuración → PIN de autorización.</p>
      )}
    </div>
  )
}
