import { useAuth } from '@/stores/authStore'

/** PIN personal de quien aprueba. Avisa si todavía no lo ha creado. */
export default function PinInput({ value, onChange, autoFocus }: { value: string; onChange: (v: string) => void; autoFocus?: boolean }) {
  const { state } = useAuth()
  return (
    <div>
      <label htmlFor="pin-anulacion" className="block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5">Tu PIN</label>
      <input id="pin-anulacion" type="password" inputMode="numeric" autoComplete="off" autoFocus={autoFocus} value={value} maxLength={6}
        onChange={e => onChange(e.target.value.replace(/\D/g, ''))}
        className="w-full rounded-lg border border-gray-200 px-3 py-2.5 text-center text-xl tracking-[0.5em] font-bold text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]" />
      {!state.usuario?.tiene_pin && (
        <p className="mt-1.5 text-xs text-amber-700">Aún no tienes PIN. Créalo en el menú de tu usuario (arriba a la derecha) → PIN de autorización.</p>
      )}
    </div>
  )
}
