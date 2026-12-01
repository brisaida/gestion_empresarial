import { useState } from 'react'
import { X } from 'lucide-react'
import { esTemporadaNavidena, claveTemporada } from '@/lib/temporada'
import { formatCurrency } from '@/lib/utils'

/**
 * Saludo navideño arriba del Dashboard (1 de diciembre al 6 de enero).
 * Cada usuario lo puede cerrar; no vuelve a salir hasta la próxima temporada.
 */
export default function SaludoTemporada({ empresaId, empresa, ventasMes, activo }: {
  empresaId: number; empresa: string; ventasMes?: number; activo: boolean
}) {
  const clave = `saludo-${claveTemporada()}-${empresaId}`
  const [cerrado, setCerrado] = useState(() => {
    try { return localStorage.getItem(clave) === '1' } catch { return false }
  })
  if (!activo || cerrado || !esTemporadaNavidena()) return null

  const hoy = new Date()
  const enero = hoy.getMonth() === 0
  const cerrar = () => {
    setCerrado(true)
    try { localStorage.setItem(clave, '1') } catch { /* sin almacenamiento: vuelve a salir la próxima vez */ }
  }

  return (
    <div className="relative overflow-hidden rounded-xl border border-gray-100 shadow-sm px-5 py-4 pr-12 text-white"
      style={{ background: 'linear-gradient(120deg, var(--cs) 0%, var(--cp) 100%)' }}>
      <p className="text-base font-bold">
        {enero ? `🎆 ¡Feliz año ${hoy.getFullYear()}, equipo de ${empresa}!` : `🎄 ¡Felices fiestas, equipo de ${empresa}!`}
      </p>
      <p className="text-sm text-white/85 mt-0.5">
        {enero
          ? 'Gracias por un gran año. Que este venga con muchas ventas.'
          : ventasMes && ventasMes > 0
            ? `En diciembre llevan ${formatCurrency(ventasMes)} en ventas. ¡Gracias por su trabajo este año!`
            : 'Gracias por su trabajo este año. ¡Que diciembre venga con muchas ventas!'}
      </p>
      <button onClick={cerrar} title="Cerrar saludo"
        className="absolute top-3 right-3 p-1.5 rounded-lg text-white/70 hover:text-white hover:bg-white/15 transition-colors">
        <X size={16} />
      </button>
    </div>
  )
}
