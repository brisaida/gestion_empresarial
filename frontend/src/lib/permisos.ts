import { useAuth } from '@/stores/authStore'

export function usePermisos() {
  const { state } = useAuth()
  const esSuperAdmin = state.usuario?.es_super_admin ?? false
  const modulos = state.empresaActiva?.modulos ?? null

  // true si:
  //   - es super admin
  //   - el rol no tiene restricciones (modulos === null)
  //   - el módulo está en la lista ("ventas|finanzas" = basta con uno)
  const hasPerm = (modulo: string): boolean => {
    if (esSuperAdmin) return true
    if (modulos === null) return true
    return modulo.split('|').some(m => modulos.includes(m))
  }

  // Rol sin restricciones en la empresa activa
  const accesoTotal = esSuperAdmin || modulos === null

  return { hasPerm, esSuperAdmin, accesoTotal }
}
