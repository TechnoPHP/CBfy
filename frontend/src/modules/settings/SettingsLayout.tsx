import { Navigate, NavLink, Outlet } from 'react-router'
import { ForbiddenState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'

const SECTIONS = [
  { to: 'general', label: 'General', permission: PERMISSIONS.SETTINGS_VIEW },
  { to: 'addresses', label: 'Addresses', permission: PERMISSIONS.SETTINGS_VIEW },
  { to: 'regional', label: 'Regional', permission: PERMISSIONS.SETTINGS_VIEW },
  { to: 'storefront', label: 'Storefront', permission: PERMISSIONS.SETTINGS_VIEW },
  { to: 'integrations', label: 'Integrations', permission: PERMISSIONS.INTEGRATIONS_VIEW },
  { to: 'history', label: 'History', permission: PERMISSIONS.SETTINGS_VIEW },
]

/** Settings area (Phase 04) with its own sub-navigation, filtered by permission. */
export function SettingsLayout() {
  const { can } = useAuth()
  const sections = SECTIONS.filter((s) => can(s.permission))
  if (sections.length === 0) return <ForbiddenState />
  return (
    <section aria-labelledby="settings-title">
      <h1 id="settings-title" className="h3 mb-3">
        Settings
      </h1>
      <nav aria-label="Settings sections" className="mb-4">
        <ul className="nav nav-tabs flex-wrap">
          {sections.map((s) => (
            <li className="nav-item" key={s.to}>
              <NavLink className="nav-link" to={s.to}>
                {s.label}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
      <Outlet />
    </section>
  )
}

/** Index route of /settings: open the first section this user may see. */
export function SettingsIndex() {
  const { can } = useAuth()
  const first = SECTIONS.find((s) => can(s.permission))
  return first === undefined ? <ForbiddenState /> : <Navigate to={first.to} replace />
}
