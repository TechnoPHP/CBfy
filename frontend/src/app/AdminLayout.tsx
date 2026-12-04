import { useState } from 'react'
import { NavLink, Outlet, useNavigate } from 'react-router'
import { useAuth } from '../modules/auth/useAuth'
import { visibleNavigation } from './navigation'

/**
 * Store administration shell (signed-in store admins only), Phase 04: sidebar navigation that
 * shows only what the user's permissions allow (a convenience; the server checks every request),
 * top bar with the user menu. On small screens the sidebar collapses behind a menu button.
 */
export function AdminLayout() {
  const { user, can, signOut } = useAuth()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)

  const onSignOut = async () => {
    await signOut()
    navigate('/login', { replace: true })
  }

  return (
    <>
      <a className="visually-hidden-focusable position-absolute p-2" href="#main">
        Skip to main content
      </a>
      <header className="navbar bg-body-tertiary border-bottom px-3">
        <div className="d-flex align-items-center gap-2">
          <button
            type="button"
            className="btn btn-sm btn-outline-secondary d-md-none"
            aria-controls="admin-sidebar"
            aria-expanded={open}
            onClick={() => setOpen((o) => !o)}
          >
            Menu
          </button>
          <span className="navbar-brand mb-0">Store admin</span>
        </div>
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
      </header>
      <div className="d-md-flex">
        <nav
          id="admin-sidebar"
          aria-label="Main"
          className={`border-end bg-body-tertiary p-3 ${open ? 'd-block' : 'd-none'} d-md-block`}
          style={{ minWidth: '14rem' }}
        >
          {visibleNavigation(can).map((section) => (
            <div key={section.title ?? 'main'} className="mb-3">
              {section.title !== null ? (
                <div className="small text-uppercase text-body-secondary fw-semibold mb-1">{section.title}</div>
              ) : null}
              <ul className="nav nav-pills flex-column">
                {section.items.map((item) => (
                  <li className="nav-item" key={item.to}>
                    <NavLink className="nav-link" to={item.to} end={item.to === '/'} onClick={() => setOpen(false)}>
                      {item.label}
                    </NavLink>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </nav>
        <main id="main" className="flex-grow-1 p-4" style={{ minWidth: 0 }}>
          <Outlet />
        </main>
      </div>
    </>
  )
}
