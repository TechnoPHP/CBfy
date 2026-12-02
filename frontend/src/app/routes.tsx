import { Navigate, type RouteObject } from 'react-router'
import { SystemStatusPage } from '../modules/system/SystemStatusPage'
import { EmptyState } from '../shared/ui/StateViews'
import { AdminLayout } from './AdminLayout'

/** Admin routes (relative to the /admin basename). One entry per module screen. */
export const adminRoutes: RouteObject[] = [
  {
    path: '/',
    element: <AdminLayout />,
    children: [
      { index: true, element: <Navigate to="/system" replace /> },
      { path: 'system', element: <SystemStatusPage /> },
      { path: '*', element: <EmptyState title="Page not found." /> },
    ],
  },
]
