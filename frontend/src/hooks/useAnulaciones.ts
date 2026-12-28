import { useQuery } from '@tanstack/react-query'
import { anulacionesApi } from '@/api/recursos'
import { usePermisos } from '@/lib/permisos'
import { useAuth } from '@/stores/authStore'

/** ¿La empresa pide aprobación para anular en tarjetas y bancos? ¿Este usuario aprueba? */
export function useAnulaciones() {
  const { state } = useAuth()
  const { hasPerm } = usePermisos()
  const empresaId = state.empresaActiva?.id ?? 0
  const { data, isLoading } = useQuery({
    queryKey: ['anulaciones', 'resumen', empresaId],
    queryFn:  () => anulacionesApi.resumen(empresaId).then(r => r.data.data),
    enabled:  empresaId > 0 && hasPerm('finanzas|aprobar_anulaciones'),
    refetchInterval: 60_000,
  })
  return {
    cargando:   isLoading,
    activo:     data?.activo ?? false,
    tienePin:   data?.tiene_pin ?? true,
    pendientes: data?.pendientes ?? 0,
    aprueba:    hasPerm('aprobar_anulaciones'),
  }
}
