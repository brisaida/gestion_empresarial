/**
 * Precio de venta sugerido cuando cambia el costo: mantiene la misma ganancia que tiene hoy el producto.
 * sugerido = precio actual × (costo nuevo / costo actual), redondeado HACIA ARRIBA al múltiplo de la empresa
 * (5 → 1,643.20 queda en 1,645). Funciona igual si el precio incluye ISV, porque el ISV es proporcional.
 * Devuelve null si el producto no tiene costo o precio para calcularlo.
 */
export function precioSugerido(precioActual: number, costoActual: number, costoNuevo: number, redondeo = 0): number | null {
  if (!(precioActual > 0) || !(costoActual > 0) || !(costoNuevo > 0)) return null
  const base = precioActual * (costoNuevo / costoActual)
  return redondear(base, redondeo)
}

export function redondear(valor: number, multiplo = 0): number {
  if (multiplo > 0) return Math.ceil(valor / multiplo - 1e-9) * multiplo
  return Math.round(valor * 100) / 100
}

/** Ganancia sobre el costo en %, usando el precio sin ISV. */
export function gananciaPct(precio: number, costo: number, incluyeIsv: boolean, tasaIsv: number): number | null {
  if (!(precio > 0) || !(costo > 0)) return null
  const sinIsv = incluyeIsv ? precio / (1 + tasaIsv / 100) : precio
  return (sinIsv / costo - 1) * 100
}

export const OPCIONES_REDONDEO = [
  { value: 0,  label: 'Sin redondeo (centavos exactos)' },
  { value: 1,  label: 'A lempira entero (173, 174, 175…)' },
  { value: 5,  label: 'Terminado en 0 o 5 (175, 180, 185…)' },
  { value: 10, label: 'Terminado en 0 (170, 180, 190…)' },
]
