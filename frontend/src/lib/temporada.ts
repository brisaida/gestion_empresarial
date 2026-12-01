/** Temporada navideña: del 1 de diciembre al 6 de enero (Día de Reyes). */
export function esTemporadaNavidena(hoy = new Date()): boolean {
  const mes = hoy.getMonth()       // 0 = enero, 11 = diciembre
  return mes === 11 || (mes === 0 && hoy.getDate() <= 6)
}

/** Identificador de la temporada actual (para recordar, por ejemplo, que el usuario cerró el saludo). */
export function claveTemporada(hoy = new Date()): string {
  const anio = hoy.getMonth() === 0 ? hoy.getFullYear() - 1 : hoy.getFullYear()
  return `navidad-${anio}`
}
