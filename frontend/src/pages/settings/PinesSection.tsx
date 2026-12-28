import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { KeyRound, Loader2 } from 'lucide-react'
import { pinesApi } from '@/api/recursos'
import Badge from '@/components/ui/Badge'
import Button from '@/components/ui/Button'
import Modal from '@/components/ui/Modal'
import { useToast } from '@/components/ui/Toast'
import { usePermisos } from '@/lib/permisos'
import { getAxiosError } from '@/lib/utils'
import type { UsuarioPin } from '@/types'

const labelCls = 'block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5'
const inputCls = 'w-full rounded-lg border border-gray-200 px-3 py-2.5 text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]'

/** PIN de quienes autorizan documentos o aprueban anulaciones. Solo lo ve quien tiene acceso total. */
export default function PinesSection({ empresaId }: { empresaId: number }) {
  const { accesoTotal } = usePermisos()
  const [editar, setEditar] = useState<UsuarioPin | null>(null)
  const { data: usuarios = [], isLoading } = useQuery({
    queryKey: ['pines', empresaId],
    queryFn:  () => pinesApi.list(empresaId).then(r => r.data.data),
    enabled:  empresaId > 0 && accesoTotal,
  })
  if (!accesoTotal) return null

  return (
    <div className="bg-white rounded-xl border border-gray-100 shadow-sm p-6">
      <h2 className="text-sm font-bold text-[var(--cs)] mb-1 flex items-center gap-2">
        <KeyRound size={16} className="text-[var(--cp)]" /> PIN de autorización
      </h2>
      <p className="text-xs text-[#5F6B7A] mb-4">
        Usuarios que autorizan documentos o aprueban anulaciones. Solo quien tiene acceso total asigna o cambia los PIN.
      </p>

      {isLoading ? (
        <div className="flex justify-center py-6"><Loader2 className="animate-spin text-[var(--cp)]" /></div>
      ) : (
        <ul className="divide-y divide-gray-100 border border-gray-100 rounded-lg">
          {usuarios.map(u => (
            <li key={u.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
              <div className="min-w-0 flex-1">
                <p className="text-sm font-semibold text-[var(--cs)] truncate">{u.nombre}</p>
                <p className="text-xs text-[#5F6B7A] truncate">{u.correo}{u.acceso_total && ' · acceso total'}</p>
                {!u.editable && <p className="text-xs text-amber-700">También trabaja en otra empresa: su PIN lo cambia el administrador del sistema.</p>}
              </div>
              <Badge variant={u.tiene_pin ? 'green' : 'yellow'}>{u.tiene_pin ? 'Con PIN' : 'Sin PIN'}</Badge>
              {u.editable && <Button type="button" size="sm" variant="secondary" onClick={() => setEditar(u)}>{u.tiene_pin ? 'Cambiar PIN' : 'Asignar PIN'}</Button>}
            </li>
          ))}
        </ul>
      )}
      {editar && <FormPin key={editar.id} usuario={editar} empresaId={empresaId} onClose={() => setEditar(null)} />}
    </div>
  )
}

function FormPin({ usuario, empresaId, onClose }: { usuario: UsuarioPin; empresaId: number; onClose: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [pin, setPin]             = useState('')
  const [confirma, setConfirma]   = useState('')
  const [password, setPassword]   = useState('')
  const [error, setError]         = useState('')
  const digitos = (v: string) => v.replace(/\D/g, '').slice(0, 6)

  const guardar = useMutation({
    mutationFn: () => pinesApi.guardar(usuario.id, { empresa_id: empresaId, password, pin, pin_confirmation: confirma }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['pines'] })
      qc.invalidateQueries({ queryKey: ['anulaciones', 'resumen'] })
      toast.success(`PIN de ${usuario.nombre} guardado.`)
      onClose()
    },
    onError: err => setError(getAxiosError(err)),
  })

  return (
    <Modal open onClose={onClose} title={`${usuario.tiene_pin ? 'Cambiar' : 'Asignar'} PIN · ${usuario.nombre}`} size="sm">
      <form className="space-y-4" onSubmit={e => {
        e.preventDefault()
        if (pin !== confirma) { setError('Los PIN no coinciden.'); return }
        setError('')
        guardar.mutate()
      }}>
        <div className="grid grid-cols-2 gap-3">
          <div>
            <label htmlFor="pin-nuevo" className={labelCls}>PIN nuevo</label>
            <input id="pin-nuevo" type="password" inputMode="numeric" autoComplete="off" autoFocus value={pin} onChange={e => setPin(digitos(e.target.value))} className={`${inputCls} text-center text-lg tracking-[0.4em] font-bold`} />
          </div>
          <div>
            <label htmlFor="pin-confirmar" className={labelCls}>Repetir</label>
            <input id="pin-confirmar" type="password" inputMode="numeric" autoComplete="off" value={confirma} onChange={e => setConfirma(digitos(e.target.value))} className={`${inputCls} text-center text-lg tracking-[0.4em] font-bold`} />
          </div>
        </div>
        <p className="text-xs text-[#5F6B7A] -mt-2">De 4 a 6 dígitos.</p>
        <div>
          <label htmlFor="pin-password" className={labelCls}>Tu contraseña</label>
          <input id="pin-password" type="password" autoComplete="current-password" value={password} onChange={e => setPassword(e.target.value)} className={`${inputCls} text-sm`} />
        </div>
        {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg">{error}</p>}
        <div className="flex justify-end gap-2 pt-3 border-t border-gray-100">
          <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button type="submit" loading={guardar.isPending} disabled={pin.length < 4 || confirma.length < 4 || !password}>Guardar PIN</Button>
        </div>
      </form>
    </Modal>
  )
}
