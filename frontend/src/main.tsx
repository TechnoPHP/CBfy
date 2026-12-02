import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { createBrowserRouter, RouterProvider } from 'react-router'
import { adminRoutes } from './app/routes'
import './styles/app.scss'

const container = document.getElementById('admin-root')
if (container) {
  const router = createBrowserRouter(adminRoutes, { basename: '/admin' })
  createRoot(container).render(
    <StrictMode>
      <RouterProvider router={router} />
    </StrictMode>,
  )
}
