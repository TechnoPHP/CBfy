import { NavLink, Outlet } from 'react-router'

/**
 * Store administration shell. Navigation entries are added per module/phase.
 * Showing or hiding links is NOT authorization; the backend enforces access (Phase 03).
 */
export function AdminLayout() {
  return (
    <>
      <a className="visually-hidden-focusable position-absolute p-2" href="#main">
        Skip to main content
      </a>
      <nav className="navbar navbar-expand bg-body-tertiary border-bottom" aria-label="Main">
        <div className="container-fluid">
          <span className="navbar-brand">Store admin</span>
          <ul className="navbar-nav">
            <li className="nav-item">
              <NavLink className="nav-link" to="/system">
                System status
              </NavLink>
            </li>
          </ul>
        </div>
      </nav>
      <main id="main" className="container py-4">
        <Outlet />
      </main>
    </>
  )
}
