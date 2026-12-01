import { esTemporadaNavidena } from '@/lib/temporada'

/**
 * Guirnalda de foquitos navideños. Solo se dibuja en temporada (1 de diciembre al 6 de enero).
 * - variante "logo": guirnalda grande que se ajusta al ancho (login).
 * - variante "barra": guirnalda delgada de tamaño fijo, repetida a lo ancho y recortada (barra superior del sistema).
 * Los foquitos titilan suave; con "reducir movimiento" activado quedan encendidos sin parpadear.
 */

const COLORES = ['#E53935', '#FFC233', '#2E9E57', '#38D6D4', '#0E78D8']   // rojo, dorado, verde y los dos de Vilena

const VARIANTES = {
  logo:  { tramos: 4,  anchoTramo: 112, alto: 46, arriba: 6, panza: 34, focosPorTramo: 3, escala: 1 },
  barra: { tramos: 22, anchoTramo: 96,  alto: 20, arriba: 0, panza: 12, focosPorTramo: 3, escala: 0.6 },
} as const

/** Punto de una curva cuadrática (inicio, control, fin) en t ∈ [0, 1]. */
function punto(t: number, x0: number, y0: number, cx: number, cy: number, x1: number, y1: number) {
  const u = 1 - t
  return { x: u * u * x0 + 2 * u * t * cx + t * t * x1, y: u * u * y0 + 2 * u * t * cy + t * t * y1 }
}

export default function LucesNavidad({ variante = 'logo' }: { variante?: keyof typeof VARIANTES }) {
  if (!esTemporadaNavidena()) return null

  const v = VARIANTES[variante]
  const ancho = v.tramos * v.anchoTramo
  let cable = `M0,${v.arriba}`
  const focos: { x: number; y: number; color: string; retraso: number }[] = []

  for (let i = 0; i < v.tramos; i++) {
    const x0 = i * v.anchoTramo, x1 = x0 + v.anchoTramo, cx = x0 + v.anchoTramo / 2
    cable += ` Q${cx},${v.panza} ${x1},${v.arriba}`
    for (let k = 1; k <= v.focosPorTramo; k++) {
      const p = punto(k / (v.focosPorTramo + 1), x0, v.arriba, cx, v.panza, x1, v.arriba)
      const n = focos.length
      focos.push({ ...p, color: COLORES[n % COLORES.length], retraso: (n * 0.37) % 2.2 })
    }
  }

  const fija = variante === 'barra'
  const id = `brillo-foco-${variante}`

  return (
    // La barra cuelga del borde inferior de la barra superior (como luces en un alero), sin tapar sus botones
    <div className={`absolute inset-x-0 pointer-events-none select-none ${fija ? 'top-full z-10 overflow-hidden' : 'top-0'}`} aria-hidden="true">
      <style>{`
        @keyframes foquito-titila { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }
        .foquito { animation: foquito-titila 2.2s ease-in-out infinite; }
        @media (prefers-reduced-motion: reduce) { .foquito { animation: none; } }
      `}</style>
      <svg viewBox={`0 0 ${ancho} ${v.alto}`} role="presentation"
        className={fija ? 'block max-w-none' : 'w-full h-auto block'}
        style={fija ? { width: ancho, height: v.alto } : undefined}>
        <defs>
          <filter id={id} x="-150%" y="-150%" width="400%" height="400%">
            <feGaussianBlur stdDeviation={2.4 * v.escala} result="b" />
            <feMerge><feMergeNode in="b" /><feMergeNode in="SourceGraphic" /></feMerge>
          </filter>
        </defs>
        <path d={cable} fill="none" stroke="#3B4A5E" strokeWidth={1.4 * v.escala + 0.2} strokeLinecap="round" />
        {focos.map((f, i) => (
          <g key={i} transform={`translate(${f.x.toFixed(1)} ${f.y.toFixed(1)}) scale(${v.escala})`}>
            <rect x="-2.2" y="-1" width="4.4" height="4" rx="0.8" fill="#55657A" />
            <ellipse className="foquito" cx="0" cy="8" rx="3.6" ry="5.4" fill={f.color}
              filter={`url(#${id})`} style={{ animationDelay: `${f.retraso}s` }} />
            <ellipse cx="-1.1" cy="6.2" rx="1" ry="1.8" fill="#ffffff" opacity=".55" />
          </g>
        ))}
      </svg>
    </div>
  )
}
