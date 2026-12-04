import { Outlet, type RouteObject } from 'react-router'
import { AuthProvider, RequireAuth, RequirePermission } from '../modules/auth/AuthContext'
import { PERMISSIONS } from '../modules/auth/api'
import { LoginPage } from '../modules/auth/LoginPage'
import {
  AcceptInvitationPage,
  ChangePasswordPage,
  ForgotPasswordPage,
  ResetPasswordPage,
} from '../modules/auth/PasswordPages'
import { DashboardPage } from '../modules/dashboard/DashboardPage'
import { RolesPage } from '../modules/roles/RolesPage'
import { AddressesPage } from '../modules/settings/AddressesPage'
import { HistoryPage } from '../modules/settings/HistoryPage'
import { IntegrationPage } from '../modules/settings/IntegrationPage'
import { IntegrationsPage } from '../modules/settings/IntegrationsPage'
import { SettingsGroupPage } from '../modules/settings/SettingsGroupPage'
import { SettingsIndex, SettingsLayout } from '../modules/settings/SettingsLayout'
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
              { index: true, element: <DashboardPage /> },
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
              {
                path: 'settings',
                element: <SettingsLayout />,
                children: [
                  { index: true, element: <SettingsIndex /> },
                  { path: 'general', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><SettingsGroupPage group="general" title="General" /></RequirePermission> },
                  { path: 'regional', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><SettingsGroupPage group="regional" title="Regional" /></RequirePermission> },
                  { path: 'storefront', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><SettingsGroupPage group="storefront" title="Storefront" /></RequirePermission> },
                  { path: 'addresses', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><AddressesPage /></RequirePermission> },
                  { path: 'history', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><HistoryPage /></RequirePermission> },
                  { path: 'integrations', element: <RequirePermission permission={PERMISSIONS.INTEGRATIONS_VIEW}><IntegrationsPage /></RequirePermission> },
                  { path: 'integrations/:code', element: <RequirePermission permission={PERMISSIONS.INTEGRATIONS_VIEW}><IntegrationPage /></RequirePermission> },
                ],
              },
              { path: '*', element: <EmptyState title="Page not found." /> },
            ],
          },
        ],
      },
    ],
  },
]
