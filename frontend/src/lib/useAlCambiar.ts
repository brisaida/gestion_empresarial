import { useState } from 'react'

const SIN_VALOR = Symbol('sin-valor')

/**
 * Ejecuta `alCambiar` durante el render cuando `valor` cambia (y la primera vez).
 * Es el patrón que recomienda React para "ajustar estado cuando cambia un valor"
 * en lugar de un useEffect que llama a setState (que provoca un render extra).
 * `alCambiar` solo debe actualizar estado de ESTE componente.
 * https://react.dev/learn/you-might-not-need-an-effect#adjusting-some-state-when-a-prop-changes
 */
export function useAlCambiar<T>(valor: T, alCambiar: (valor: T) => void): void {
  const [anterior, setAnterior] = useState<T | typeof SIN_VALOR>(SIN_VALOR)
  if (!Object.is(anterior, valor)) {
    setAnterior(valor)
    alCambiar(valor)
  }
}
