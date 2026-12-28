import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import Modal from '@/components/ui/Modal'
import Button from '@/components/ui/Button'
import { useToast } from '@/components/ui/Toast'
import { useAnulaciones } from '@/hooks/useAnulaciones'
import { getAxiosError } from '@/lib/utils'
import type { ResultadoAnular } from '@/types'
import PinInput from './PinInput'

interface Props {
  /** Qué se anula, ej. "Pago al banco · L 10,000.00" */
  titulo: string
  aviso?: string
  onAnular: (datos: { motivo?: string; pin?: string }) => Promise<{ data: { data: ResultadoAnular } }>
  onHecho: () => void
  onClose: () => void
}

/**
 * Anular en tarjetas y bancos. Si la empresa pide aprobación, se escribe el motivo: quien aprueba
 * confirma con su PIN y los demás dejan la solicitud pendiente. Si no, solo se confirma.
 */
export default function AnularModal({ titulo, aviso, onAnular, onHecho, onClose }: Props) {
  const { activo, aprueba, cargando } = useAnulaciones()
  const toast = useToast()
  const qc = useQueryClient()
  const [motivo, setMotivo] = useState('')
  const [pin, setPin]       = useState('')
  const [error, setError]   = useState('')

  const anular = useMutation({
    mutationFn: () => onAnular(activo ? { motivo: motivo.trim(), pin: aprueba ? pin : undefined } : {}),
    onSuccess: r => {
      toast.success(r.data.data.resultado === 'pendiente' ? 'Solicitud enviada. Se anulará cuando la aprueben.' : 'Anulado.')
      qc.invalidateQueries({ queryKey: ['anulaciones'] })
      onHecho()
      onClose()
    },
    onError: err => { setError(getAxiosError(err)); setPin('') },
  })

  const listo = !cargando && (!activo || (motivo.trim().length >= 3 && (!aprueba || pin.length >= 4)))

  return (
    <Modal open onClose={onClose} title={activo && !aprueba ? 'Solicitar anulación' : 'Anular'} size="sm">
      <form onSubmit={e => { e.preventDefault(); setError(''); if (listo) anular.mutate() }} className="space-y-4">
        <div className="px-3 py-2.5 rounded-lg bg-[#F4F7FA] text-sm text-[var(--cs)]">
          <p className="font-semibold">{titulo}</p>
          {aviso && <p className="text-xs text-[#5F6B7A] mt-0.5">{aviso}</p>}
        </div>
        {activo && (
          <div>
            <label htmlFor="motivo-anulacion" className="block text-xs font-semibold text-[#5F6B7A] uppercase tracking-wide mb-1.5">Motivo *</label>
            <textarea id="motivo-anulacion" value={motivo} onChange={e => setMotivo(e.target.value)} rows={3} maxLength={500} autoFocus
              className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-[var(--cs)] focus:outline-none focus:ring-2 focus:ring-[var(--cp)]/30 focus:border-[var(--cp)]" />
          </div>
        )}
        {activo && aprueba && <PinInput value={pin} onChange={setPin} />}
        {activo && !aprueba && <p className="text-xs text-[#5F6B7A]">Queda pendiente y los saldos no cambian hasta que la aprueben.</p>}
        {error && <p className="text-sm text-red-600 bg-red-50 px-3 py-2 rounded-lg">{error}</p>}
        <div className="flex justify-end gap-2 pt-3 border-t border-gray-100">
          <Button type="button" variant="secondary" onClick={onClose}>Cancelar</Button>
          <Button type="submit" loading={anular.isPending} disabled={!listo}>{activo && !aprueba ? 'Enviar solicitud' : 'Anular'}</Button>
        </div>
      </form>
    </Modal>
  )
}
