import { NavLink } from 'react-router-dom'
import type React from 'react'
import {
  LayoutDashboard, Package, Tags, Truck, Warehouse, Bookmark,
  Users, BarChart3, ArrowLeftRight, ShoppingCart, Receipt, ClipboardList, FileText, Settings, MoveRight, AlertTriangle, TrendingUp, Star, FileDown, LockOpen, ClipboardPen, ClipboardCheck, HandCoins, Wallet, Undo2, CreditCard, Landmark, History, ReceiptText, Ban,
} from 'lucide-react'
import { useQuery } from '@tanstack/react-query'
import { useEffect } from 'react'
import { cn } from '@/lib/utils'
import { useAuth } from '@/stores/authStore'
import { usePermisos } from '@/lib/permisos'
import { empresaApi } from '@/api/recursos'
import { useAnulaciones } from '@/hooks/useAnulaciones'
import { applyTheme } from '@/lib/theme'

const nav = [
  { group: 'Principal', items: [
    { to: '/dashboard',              label: 'Dashboard',           icon: LayoutDashboard, end: true,  permiso: 'dashboard'     },
  ]},
  { group: 'Ventas', items: [
    { to: '/ventas',                 label: 'Nueva venta',         icon: Receipt,         end: true,  permiso: 'ventas' },
    { to: '/ventas/historial',       label: 'Historial',           icon: ClipboardList,   end: true,  permiso: 'ventas' },
    { to: '/ventas/devoluciones',    label: 'Devoluciones',        icon: Undo2,           end: true,  permiso: 'ventas' },
    { to: '/caja',                   label: 'Cierre de caja',      icon: LockOpen,        end: true,  permiso: 'ventas' },
  ]},
  { group: 'Cotizaciones', items: [
    { to: '/cotizaciones',           label: 'Nueva cotización',    icon: FileText,        end: true,  permiso: 'cotizaciones'  },
    { to: '/cotizaciones/historial', label: 'Historial',           icon: ClipboardList,   end: true,  permiso: 'cotizaciones'  },
  ]},
  { group: 'Inventario', items: [
    { to: '/existencias',            label: 'Stock',               icon: BarChart3,       end: true,  permiso: 'inventario'    },
    { to: '/existencias/stock-bajo', label: 'Alertas de stock',    icon: AlertTriangle,   end: true,  permiso: 'inventario'    },
    { to: '/movimientos',            label: 'Movimientos',          icon: ArrowLeftRight,  end: false, permiso: 'inventario'    },
    { to: '/traslados',              label: 'Nuevo traslado',      icon: MoveRight,       end: true,  permiso: 'traslados'     },
    { to: '/traslados/historial',    label: 'Historial traslados', icon: ClipboardList,   end: true,  permiso: 'traslados'     },
  ]},
  { group: 'Compras', items: [
    { to: '/compras',                label: 'Nueva compra',        icon: ShoppingCart,    end: true,  permiso: 'compras'       },
    { to: '/compras/historial',      label: 'Historial compras',   icon: ClipboardList,   end: true,  permiso: 'compras'       },
    { to: '/compras/devoluciones',   label: 'Devoluciones',        icon: Undo2,           end: true,  permiso: 'compras'       },
    { to: '/requisiciones',          label: 'Nueva requisición',   icon: ClipboardPen,    end: true,  permiso: 'compras'       },
    { to: '/requisiciones/historial', label: 'Requisiciones',      icon: ClipboardCheck,  end: true,  permiso: 'compras'       },
  ]},
  { group: 'Finanzas', items: [
    { to: '/cuentas-por-cobrar',     label: 'Cuentas por cobrar',  icon: HandCoins,       end: true,  permiso: 'finanzas'      },
    { to: '/cuentas-por-pagar',      label: 'Cuentas por pagar',   icon: Wallet,          end: true,  permiso: 'finanzas'      },
    { to: '/tarjetas-credito',       label: 'Tarjetas de crédito', icon: CreditCard,      end: true,  permiso: 'finanzas'      },
    { to: '/bancos',                 label: 'Bancos',              icon: Landmark,        end: false, permiso: 'finanzas'      },
    { to: '/anulaciones',            label: 'Anulaciones',         icon: Ban,             end: true,  permiso: 'ventas|compras|finanzas|aprobar_anulaciones' },
    { to: '/gastos',                 label: 'Gastos',              icon: ReceiptText,     end: true,  permiso: 'finanzas'      },
  ]},
  { group: 'Catálogos', items: [
    { to: '/productos',              label: 'Productos',           icon: Package,         end: false, permiso: 'catalogos'     },
    { to: '/categorias',             label: 'Categorías',          icon: Tags,            end: false, permiso: 'catalogos'     },
    { to: '/marcas',                 label: 'Marcas',              icon: Bookmark,        end: false, permiso: 'catalogos'     },
    { to: '/proveedores',            label: 'Proveedores',         icon: Truck,           end: false, permiso: 'catalogos'     },
    { to: '/clientes',               label: 'Clientes',            icon: Users,           end: false, permiso: 'catalogos'     },
    { to: '/bodegas',                label: 'Bodegas',             icon: Warehouse,       end: false, permiso: 'catalogos'     },
  ]},
  { group: 'Reportes', items: [
    { to: '/reportes/ingresos',      label: 'Ingresos',            icon: TrendingUp,      end: true,  permiso: 'reportes'      },
    { to: '/reportes/productos',     label: 'Top productos',       icon: Star,            end: true,  permiso: 'reportes'      },
    { to: '/reportes/exportar',      label: 'Exportar Excel',      icon: FileDown,        end: true,  permiso: 'reportes'      },
  ]},
  { group: 'Sistema', items: [
    { to: '/configuracion',          label: 'Configuración',       icon: Settings,        end: true,  permiso: 'configuracion' },
    { to: '/bitacora',               label: 'Bitácora',            icon: History,         end: true,  permiso: 'configuracion' },
  ]},
]

interface NavItem { to: string; label: string; icon: React.ElementType; end: boolean; permiso: string }
interface Props { collapsed: boolean; mobileOpen: boolean }

const API_BASE = import.meta.env.VITE_API_URL ?? 'http://localhost:8000'

export default function Sidebar({ collapsed, mobileOpen }: Props) {
  const { state } = useAuth()
  const { hasPerm } = usePermisos()
  const anulaciones = useAnulaciones()
  // Opcional por empresa: sin la opción activada solo la ve quien puede activarla
  const verAnulaciones = anulaciones.activo || anulaciones.pendientes > 0 || anulaciones.aprueba
  const empresaId = state.empresaActiva?.id ?? 0


  const { data: empresaConfig } = useQuery({
    queryKey: ['empresa', empresaId],
    queryFn:  () => empresaApi.get(empresaId).then(r => r.data.data),
    enabled:  empresaId > 0,
    staleTime: 5 * 60_000,
  })

  useEffect(() => {
    if (empresaConfig) {
      applyTheme(empresaConfig.color_primario ?? '#0E78D8', empresaConfig.color_secundario ?? '#072B5A')
    }
  }, [empresaConfig])

  const nombre  = empresaConfig?.nombre ?? state.empresaActiva?.nombre ?? 'Vilena'
  const rawLogo = empresaConfig?.logo_url
  const logoUrl = rawLogo
    ? (rawLogo.startsWith('http') ? rawLogo : `${API_BASE}${rawLogo}`)
    : null

  return (
    <aside
      className={cn(
        'h-screen flex flex-col transition-all duration-300 shrink-0',
        // Mobile: fixed overlay drawer
        'fixed inset-y-0 left-0 z-50',
        // Desktop: back in document flow
        'md:relative md:inset-y-auto md:left-auto md:z-auto',
        // Mobile: slide in/out; desktop: always visible
        mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
        // Width: mobile drawer fixed, desktop respects collapsed
        'w-64',
        collapsed ? 'md:w-16' : 'md:w-60',
      )}
      style={{ background: 'linear-gradient(180deg, color-mix(in srgb, var(--cs) 60%, #000) 0%, var(--cs) 100%)' }}
    >
      {/* Logo */}
      <NavLink to="/dashboard" className={cn(
        'flex items-center border-b border-white/8 shrink-0 hover:bg-white/5 transition-colors',
        collapsed ? 'justify-center py-4 px-2' : 'gap-3 px-4 py-4',
      )}>
        {/* Logo / inicial */}
        <div className="w-8 h-8 rounded-lg shrink-0 shadow-lg overflow-hidden flex items-center justify-center"
          style={!logoUrl ? { background: 'linear-gradient(135deg, var(--cs) 0%, var(--cp) 100%)' } : undefined}
        >
          {logoUrl
            ? <img src={logoUrl} alt="Logo" className="w-full h-full object-cover" />
            : <span className="text-white text-sm font-bold">
                {nombre[0].toUpperCase()}
              </span>
          }
        </div>
        {!collapsed && (
          <div className="min-w-0">
            <p className="font-bold text-white text-sm leading-tight truncate">{nombre}</p>
            <p className="text-[10px] font-medium tracking-widest uppercase leading-tight" style={{ color: 'var(--cp)' }}>Vilena</p>
          </div>
        )}
      </NavLink>

      {/* Nav */}
      <nav className="flex-1 overflow-y-auto scrollbar-dark py-3 space-y-4 px-2">
        {nav.map((group) => {
          const visibles = (group.items as NavItem[]).filter(i => hasPerm(i.permiso) && (i.to !== '/anulaciones' || verAnulaciones))
          if (visibles.length === 0) return null
          return (
          <div key={group.group}>
            {!collapsed && (
              <p className="px-2 mb-1.5 text-[10px] font-bold uppercase tracking-[0.15em] opacity-60" style={{ color: 'var(--cp)' }}>
                {group.group}
              </p>
            )}
            <ul className="space-y-0.5">
              {visibles.map(({ to, label, icon: Icon, end }) => (
                <li key={to}>
                  <NavLink
                    to={to}
                    end={end}
                    style={({ isActive }) => isActive ? { background: 'var(--cp)', boxShadow: '0 4px 12px var(--cp-30)' } : undefined}
                    className={({ isActive }) => cn(
                      'flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-all duration-150',
                      isActive ? 'text-white' : 'text-white/55 hover:bg-white/8 hover:text-white',
                      collapsed && 'justify-center px-0',
                    )}
                    title={collapsed ? label : undefined}
                  >
                    <Icon size={17} className="shrink-0" />
                    {!collapsed && <span className="truncate">{label}</span>}
                    {!collapsed && to === '/anulaciones' && anulaciones.pendientes > 0 && (
                      <span className="ml-auto rounded-full bg-amber-400 px-1.5 text-[11px] font-bold text-[#072B5A]" title="Pendientes de aprobar">{anulaciones.pendientes}</span>
                    )}
                  </NavLink>
                </li>
              ))}
            </ul>
          </div>
          )
        })}
      </nav>

      {/* Footer */}
      <div className="p-3 border-t border-white/8 shrink-0">
        {!collapsed && (
          <p className="text-[10px] text-white/25 text-center font-medium">v1.0.0</p>
        )}
      </div>
    </aside>
  )
}
