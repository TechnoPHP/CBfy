import { NavLink, Outlet, useNavigate } from 'react-router'
import { useAuth } from '../modules/auth/useAuth'
import { PERMISSIONS } from '../modules/auth/api'

/**
 * Store administration shell (signed-in store admins only).
 * Navigation shows only what the user's permissions allow. That is a convenience, NOT
 * authorization: the backend checks every request (Phase 03).
 */
export function AdminLayout() {
  const { user, can, signOut } = useAuth()
  const navigate = useNavigate()

  const onSignOut = async () => {
    await signOut()
    navigate('/login', { replace: true })
  }

  return (
    <>
      <a className="visually-hidden-focusable position-absolute p-2" href="#main">
        Skip to main content
      </a>
      <nav className="navbar navbar-expand bg-body-tertiary border-bottom" aria-label="Main">
        <div className="container-fluid">
          <span className="navbar-brand">Store admin</span>
          <ul className="navbar-nav me-auto">
            <li className="nav-item">
              <NavLink className="nav-link" to="/system">
                System status
              </NavLink>
            </li>
            {can(PERMISSIONS.STAFF_VIEW) ? (
              <li className="nav-item">
                <NavLink className="nav-link" to="/staff">
                  Store admins
                </NavLink>
              </li>
            ) : null}
            {can(PERMISSIONS.ROLES_VIEW) ? (
              <li className="nav-item">
                <NavLink className="nav-link" to="/roles">
                  Roles
                </NavLink>
              </li>
            ) : null}
          </ul>
          {user !== null ? (
            <div className="d-flex align-items-center gap-2">
              <span className="small text-body-secondary d-none d-md-inline">
                {user.name} · {user.role.name}
              </span>
              <NavLink className="btn btn-sm btn-outline-secondary" to="/account/password">
                Change password
              </NavLink>
              <button type="button" className="btn btn-sm btn-outline-danger" onClick={onSignOut}>
                Sign out
              </button>
            </div>
          ) : null}
        </div>
      </nav>
      <main id="main" className="container py-4">
        <Outlet />
      </main>
    </>
  )
}
