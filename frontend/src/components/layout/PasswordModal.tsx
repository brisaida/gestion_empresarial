import { useState } from 'react'
import { Lock } from 'lucide-react'
import Modal from '@/components/ui/Modal'
import Button from '@/components/ui/Button'
import { useToast } from '@/components/ui/Toast'
import { authApi } from '@/api/auth'
import { getAxiosError } from '@/lib/utils'

const inputCls = 'w-full rounded-lg border border-gray-200 px-3 py-2.5 text-sm text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]'
const labelCls = 'block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5'

/** El usuario cambia su propia contraseña; se cierran sus sesiones en otros equipos. */
export default function PasswordModal({ open, onClose }: { open: boolean; onClose: () => void }) {
  return (
    <Modal open={open} onClose={onClose} title="Cambiar contraseña" size="sm">
      {open && <Formulario onClose={onClose} />}
    </Modal>
  )
}

function Formulario({ onClose }: { onClose: () => void }) {
  const toast = useToast()
  const [actual, setActual]   = useState('')
  const [nueva, setNueva]     = useState('')
  const [confirm, setConfirm] = useState('')
  const [error, setError]     = useState('')
  const [loading, setLoading] = useState(false)

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setError('')
    if (nueva.length < 8)  { setError('La nueva contraseña debe tener al menos 8 caracteres.'); return }
    if (nueva !== confirm) { setError('La confirmación no coincide con la nueva contraseña.'); return }
    setLoading(true)
    try {
      const res = await authApi.cambiarPassword(actual, nueva, confirm)
      toast.success(res.data.message ?? 'Contraseña actualizada.')
      onClose()
    } catch (err) {
      setError(getAxiosError(err))
    } finally {
      setLoading(false)
    }
  }

  return (
    <form onSubmit={submit} className="space-y-4">
      <div>
        <label className={labelCls}>Contraseña actual</label>
        <input type="password" autoComplete="current-password" value={actual} onChange={e => setActual(e.target.value)} required autoFocus className={inputCls} />
      </div>
      <div>
        <label className={labelCls}>Nueva contraseña</label>
        <input type="password" autoComplete="new-password" value={nueva} onChange={e => setNueva(e.target.value)} required minLength={8} className={inputCls} />
        <p className="text-xs text-[#5F6B7A] mt-1">Mínimo 8 caracteres.</p>
      </div>
      <div>
        <label className={labelCls}>Repite la nueva contraseña</label>
        <input type="password" autoComplete="new-password" value={confirm} onChange={e => setConfirm(e.target.value)} required className={inputCls} />
      </div>
      <p className="text-xs text-[#5F6B7A]">Por seguridad se cerrará tu sesión en los demás equipos donde la tengas abierta.</p>
      {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg">{error}</p>}
      <div className="flex justify-end gap-2 pt-1">
        <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
        <Button type="submit" loading={loading} icon={<Lock size={15} />}>Cambiar contraseña</Button>
      </div>
    </form>
  )
}
