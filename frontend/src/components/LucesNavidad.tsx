/**
 * Guirnalda de foquitos navideños para el login.
 * Solo se muestra en temporada (1 de diciembre al 6 de enero); fuera de esas fechas no dibuja nada.
 * Los foquitos titilan suave; con "reducir movimiento" activado quedan encendidos sin parpadear.
 */

const ANCHO = 448
const ALTO = 46
const TRAMOS = 4                   // cuántas "panzas" hace el cable
const FOCOS_POR_TRAMO = 3
const COLORES = ['#E53935', '#FFC233', '#2E9E57', '#38D6D4', '#0E78D8']   // rojo, dorado, verde y los dos de Vilena

function esTemporadaNavidena(hoy = new Date()): boolean {
  const mes = hoy.getMonth()       // 0 = enero, 11 = diciembre
  return mes === 11 || (mes === 0 && hoy.getDate() <= 6)
}

/** Punto de una curva cuadrática (inicio, control, fin) en t ∈ [0, 1]. */
function punto(t: number, x0: number, y0: number, cx: number, cy: number, x1: number, y1: number) {
  const u = 1 - t
  return { x: u * u * x0 + 2 * u * t * cx + t * t * x1, y: u * u * y0 + 2 * u * t * cy + t * t * y1 }
}

export default function LucesNavidad() {
  if (!esTemporadaNavidena()) return null

  const ancho = ANCHO / TRAMOS
  const arriba = 6
  const panza = 34
  let cable = `M0,${arriba}`
  const focos: { x: number; y: number; color: string; retraso: number }[] = []

  for (let i = 0; i < TRAMOS; i++) {
    const x0 = i * ancho, x1 = (i + 1) * ancho, cx = x0 + ancho / 2
    cable += ` Q${cx},${panza} ${x1},${arriba}`
    for (let k = 1; k <= FOCOS_POR_TRAMO; k++) {
      const p = punto(k / (FOCOS_POR_TRAMO + 1), x0, arriba, cx, panza, x1, arriba)
      const n = focos.length
      focos.push({ ...p, color: COLORES[n % COLORES.length], retraso: (n * 0.37) % 2.2 })
    }
  }

  return (
    <div className="absolute inset-x-0 top-0 pointer-events-none select-none" aria-hidden="true">
      <style>{`
        @keyframes foquito-titila {
          0%, 100% { opacity: 1; }
          50%      { opacity: .35; }
        }
        .foquito { animation: foquito-titila 2.2s ease-in-out infinite; }
        @media (prefers-reduced-motion: reduce) { .foquito { animation: none; } }
      `}</style>
      <svg viewBox={`0 0 ${ANCHO} ${ALTO}`} className="w-full h-auto block" role="presentation">
        <defs>
          <filter id="brillo-foco" x="-150%" y="-150%" width="400%" height="400%">
            <feGaussianBlur stdDeviation="2.4" result="b" />
            <feMerge><feMergeNode in="b" /><feMergeNode in="SourceGraphic" /></feMerge>
          </filter>
        </defs>
        <path d={cable} fill="none" stroke="#3B4A5E" strokeWidth="1.4" strokeLinecap="round" />
        {focos.map((f, i) => (
          <g key={i} transform={`translate(${f.x.toFixed(1)} ${f.y.toFixed(1)})`}>
            <rect x="-2.2" y="-1" width="4.4" height="4" rx="0.8" fill="#55657A" />
            <ellipse className="foquito" cx="0" cy="8" rx="3.6" ry="5.4" fill={f.color}
              filter="url(#brillo-foco)" style={{ animationDelay: `${f.retraso}s` }} />
            <ellipse cx="-1.1" cy="6.2" rx="1" ry="1.8" fill="#ffffff" opacity=".55" />
          </g>
        ))}
      </svg>
    </div>
  )
}
