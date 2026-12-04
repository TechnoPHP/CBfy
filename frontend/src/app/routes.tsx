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
import { DashboardPage } from '../modules/dashboard/DashboardPage'
import { MessagesPage, SubscribersPage } from '../modules/cms/FormsPages'
import { LazyPageEditor } from '../modules/cms/LazyPageEditor'
import { MediaPage } from '../modules/cms/MediaPage'
import { MenusPage } from '../modules/cms/MenusPage'
import { PagesPage } from '../modules/cms/PagesPage'
import { RedirectsPage } from '../modules/cms/RedirectsPage'
import { DesignPage } from '../modules/design/DesignPage'
import { RolesPage } from '../modules/roles/RolesPage'
import { HistoryPage } from '../modules/settings/HistoryPage'
import { IntegrationPage } from '../modules/settings/IntegrationPage'
import { IntegrationsPage } from '../modules/settings/IntegrationsPage'
import { LocationsPage } from '../modules/settings/LocationsPage'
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
                path: 'design',
                element: (
                  <RequirePermission permission={PERMISSIONS.DESIGN_VIEW}>
                    <DesignPage />
                  </RequirePermission>
                ),
              },
              {
                path: 'pages',
                element: (
                  <RequirePermission permission={PERMISSIONS.PAGES_VIEW}>
                    <PagesPage />
                  </RequirePermission>
                ),
              },
              {
                path: 'pages/:uuid',
                element: (
                  <RequirePermission permission={PERMISSIONS.PAGES_VIEW}>
                    <LazyPageEditor />
                  </RequirePermission>
                ),
              },
              { path: 'redirects', element: <RequirePermission permission={PERMISSIONS.PAGES_VIEW}><RedirectsPage /></RequirePermission> },
              { path: 'menus', element: <RequirePermission permission={PERMISSIONS.PAGES_VIEW}><MenusPage /></RequirePermission> },
              { path: 'media', element: <RequirePermission permission={PERMISSIONS.MEDIA_VIEW}><MediaPage /></RequirePermission> },
              { path: 'forms/messages', element: <RequirePermission permission={PERMISSIONS.FORMS_VIEW}><MessagesPage /></RequirePermission> },
              { path: 'forms/subscribers', element: <RequirePermission permission={PERMISSIONS.FORMS_VIEW}><SubscribersPage /></RequirePermission> },
              {
                path: 'settings',
                element: <SettingsLayout />,
                children: [
                  { index: true, element: <SettingsIndex /> },
                  { path: 'general', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><SettingsGroupPage group="general" title="General" /></RequirePermission> },
                  { path: 'regional', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><SettingsGroupPage group="regional" title="Regional" /></RequirePermission> },
                  { path: 'storefront', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><SettingsGroupPage group="storefront" title="Storefront" /></RequirePermission> },
                  { path: 'locations', element: <RequirePermission permission={PERMISSIONS.SETTINGS_VIEW}><LocationsPage /></RequirePermission> },
                  { path: 'addresses', element: <Navigate to="../locations" replace /> },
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
