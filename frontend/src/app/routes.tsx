import { Navigate, Outlet, type RouteObject } from 'react-router'
import { AuthProvider, RequireAuth, RequirePermission } from '../modules/auth/AuthContext'
import { PERMISSIONS } from '../modules/auth/api'
import { LoginPage } from '../modules/auth/LoginPage'
import {
  AcceptInvitationPage,
  ChangePasswordPage,
  ForgotPasswordPage,
  ResetPasswordPage,
} from '../modules/auth/PasswordPages'
import { RolesPage } from '../modules/roles/RolesPage'
import { StaffPage } from '../modules/staff/StaffPage'
import { SystemStatusPage } from '../modules/system/SystemStatusPage'
import { EmptyState } from '../shared/ui/StateViews'
import { AdminLayout } from './AdminLayout'

/**
 * Admin routes (relative to the /admin basename).
 * - Sign-in screens are public (the API decides what they may do).
 * - Everything else needs a signed-in store admin (RequireAuth); screens that need a
 *   permission show a "not allowed" state otherwise (the API refuses with 403 anyway).
 */
export const adminRoutes: RouteObject[] = [
  {
    element: (
      <AuthProvider>
        <Outlet />
      </AuthProvider>
    ),
    children: [
      { path: 'login', element: <LoginPage /> },
      { path: 'forgot-password', element: <ForgotPasswordPage /> },
      { path: 'reset-password', element: <ResetPasswordPage /> },
      { path: 'accept-invitation', element: <AcceptInvitationPage /> },
      {
        element: <RequireAuth />,
        children: [
          {
            path: '/',
            element: <AdminLayout />,
            children: [
              { index: true, element: <Navigate to="/system" replace /> },
              { path: 'system', element: <SystemStatusPage /> },
              { path: 'account/password', element: <ChangePasswordPage /> },
              {
                path: 'staff',
                element: (
                  <RequirePermission permission={PERMISSIONS.STAFF_VIEW}>
                    <StaffPage />
                  </RequirePermission>
                ),
              },
              {
                path: 'roles',
                element: (
                  <RequirePermission permission={PERMISSIONS.ROLES_VIEW}>
                    <RolesPage />
                  </RequirePermission>
                ),
              },
              { path: '*', element: <EmptyState title="Page not found." /> },
            ],
          },
        ],
      },
    ],
  },
]
