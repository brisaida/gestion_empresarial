import { useState } from 'react'
import { Bell, ChevronDown, LogOut, PanelLeftClose, PanelLeft, ShieldCheck, KeyRound, ArrowLeft, Lock } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '@/stores/authStore'
import { authApi } from '@/api/auth'
import { usePermisos } from '@/lib/permisos'
import PinModal from './PinModal'
import EmpresaSelector from './EmpresaSelector'
import PasswordModal from './PasswordModal'
import LucesNavidad from '@/components/LucesNavidad'
import { useQuery } from '@tanstack/react-query'
import { empresaApi } from '@/api/recursos'

interface Props {
  collapsed: boolean
  onToggle: () => void
}

export default function Navbar({ collapsed, onToggle }: Props) {
  const { state, logout, salirEmpresa } = useAuth()
  const navigate = useNavigate()
  const [userMenu, setUserMenu] = useState(false)
  const [pinOpen, setPinOpen]   = useState(false)
  const [passOpen, setPassOpen] = useState(false)
  const { hasPerm } = usePermisos()
  const esSuperAdmin = state.usuario?.es_super_admin ?? false
  const empresaId = state.empresaActiva?.id ?? 0
  const { data: empresaConfig } = useQuery({
    queryKey: ['empresa', empresaId],
    queryFn:  () => empresaApi.get(empresaId).then(r => r.data.data),
    enabled:  empresaId > 0,
    staleTime: 5 * 60_000,
  })

  const handleLogout = async () => {
    try { await authApi.logout() } catch { /* el token puede haber vencido */ }
    logout()
  }

  return (
    <header className="relative h-14 bg-white border-b border-gray-100 flex items-center justify-between px-4 shrink-0 shadow-sm">
      {empresaConfig && empresaConfig.decoracion_temporada !== false && <LucesNavidad variante="barra" />}
      {/* Left */}
      <div className="flex items-center gap-3 min-w-0">
        <button
          onClick={onToggle}
          className="p-1.5 rounded-lg text-[#5F6B7A] hover:text-[var(--cp)] hover:bg-white/10 transition-colors"
          title={collapsed ? 'Expandir sidebar' : 'Colapsar sidebar'}
        >
          {collapsed ? <PanelLeft size={20} /> : <PanelLeftClose size={20} />}
        </button>

        <EmpresaSelector />
        {esSuperAdmin && state.empresaActiva && (
          <button onClick={() => { salirEmpresa(); navigate('/super-admin/empresas') }}
            title="Estás viendo esta empresa como super admin"
            className="flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-purple-50 text-purple-700 text-xs font-semibold hover:bg-purple-100 transition-colors">
            <ArrowLeft size={13} /> Soporte · volver al panel
          </button>
        )}
      </div>

      {/* Right */}
      <div className="flex items-center gap-1.5">
        <button className="relative p-1.5 rounded-lg text-[#5F6B7A] hover:text-[var(--cp)] hover:bg-white/10 transition-colors">
          <Bell size={18} />
        </button>

        {/* User menu */}
        <div className="relative">
          <button
            onClick={() => setUserMenu((v) => !v)}
            className="flex items-center gap-2 pl-2 pr-3 py-1.5 rounded-lg hover:bg-white/10 transition-colors"
          >
            <div
              className="w-7 h-7 rounded-full flex items-center justify-center text-white text-xs font-bold shrink-0"
              style={{ background: 'linear-gradient(135deg, var(--cs) 0%, var(--cp) 100%)' }}
            >
              {(state.usuario?.nombre?.[0] ?? 'U').toUpperCase()}
            </div>
            <span className="hidden sm:block text-sm font-medium text-[var(--cs)] max-w-32 truncate">
              {state.usuario?.nombre ?? 'Usuario'}
            </span>
            <ChevronDown size={13} className="text-[#5F6B7A]" />
          </button>

          {userMenu && (
            <>
              <div className="fixed inset-0 z-10" onClick={() => setUserMenu(false)} />
              <div className="absolute right-0 top-full mt-1.5 w-52 bg-white border border-gray-100 rounded-xl shadow-xl shadow-black/10 z-20 py-1 overflow-hidden">
                <div className="px-4 py-3 border-b border-gray-100">
                  <p className="text-sm font-semibold text-[var(--cs)] truncate">{state.usuario?.nombre}</p>
                  <p className="text-xs text-[#5F6B7A] truncate">{state.usuario?.correo}</p>
                </div>
                {esSuperAdmin && (
                  <>
                    <button
                      onClick={() => { setUserMenu(false); salirEmpresa(); navigate('/super-admin') }}
                      className="w-full flex items-center gap-2 px-4 py-2.5 text-sm text-purple-600 hover:bg-purple-50 transition-colors font-medium"
                    >
                      <ShieldCheck size={15} />
                      Volver al panel de administración
                    </button>
                    <div className="border-t border-gray-100 my-1" />
                  </>
                )}
                <button
                  onClick={() => { setUserMenu(false); setPassOpen(true) }}
                  className="w-full flex items-center gap-2 px-4 py-2.5 text-sm text-[var(--cs)] hover:bg-gray-50 transition-colors font-medium"
                >
                  <Lock size={15} className="text-[var(--cp)]" />
                  Cambiar contraseña
                </button>
                {hasPerm('firmar|aprobar_anulaciones') && (
                  <button
                    onClick={() => { setUserMenu(false); setPinOpen(true) }}
                    className="w-full flex items-center gap-2 px-4 py-2.5 text-sm text-[var(--cs)] hover:bg-gray-50 transition-colors font-medium"
                  >
                    <KeyRound size={15} className="text-[var(--cp)]" />
                    PIN de autorización
                    {!state.usuario?.tiene_pin && <span className="ml-auto w-2 h-2 rounded-full bg-amber-400" title="Aún no has creado tu PIN" />}
                  </button>
                )}
                <button
                  onClick={handleLogout}
                  className="w-full flex items-center gap-2 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 transition-colors font-medium"
                >
                  <LogOut size={15} />
                  Cerrar sesión
                </button>
              </div>
            </>
          )}
        </div>
      </div>
      <PinModal open={pinOpen} onClose={() => setPinOpen(false)} />
      <PasswordModal open={passOpen} onClose={() => setPassOpen(false)} />
    </header>
  )
}
