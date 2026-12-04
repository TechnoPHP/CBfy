import { apiGet, apiPost } from '../../shared/api/client'

/** Signed-in store admin as returned by /api/v1/admin/auth/me (never contains secrets). */
export interface StaffUser {
  uuid: string
  email: string
  name: string
  realm: 'staff'
  role: { code: string; name: string }
  permissions: string[]
}

/** Permission codes used by the admin UI (the backend is authoritative). */
export const PERMISSIONS = {
  STAFF_VIEW: 'staff.view',
  STAFF_MANAGE: 'staff.manage',
  ROLES_VIEW: 'roles.view',
  ROLES_MANAGE: 'roles.manage',
  AUDIT_VIEW: 'audit.view',
  SETTINGS_VIEW: 'settings.view',
  SETTINGS_MANAGE: 'settings.manage',
  INTEGRATIONS_VIEW: 'integrations.view',
  INTEGRATIONS_MANAGE: 'integrations.manage',
  DESIGN_VIEW: 'design.view',
  DESIGN_MANAGE: 'design.manage',
  DESIGN_PUBLISH: 'design.publish',
  PAGES_VIEW: 'pages.view',
  PAGES_MANAGE: 'pages.manage',
  PAGES_PUBLISH: 'pages.publish',
  MEDIA_VIEW: 'media.view',
  MEDIA_MANAGE: 'media.manage',
  FORMS_VIEW: 'forms.view',
  FORMS_MANAGE: 'forms.manage',
} as const

const BASE = '/admin/auth'

export async function fetchMe(): Promise<StaffUser> {
  return (await apiGet<{ user: StaffUser }>(`${BASE}/me`)).data.user
}

export async function login(email: string, password: string): Promise<StaffUser> {
  return (await apiPost<{ user: StaffUser }>(`${BASE}/login`, { email, password })).data.user
}

export async function logout(): Promise<void> {
  await apiPost(`${BASE}/logout`)
}

export async function forgotPassword(email: string): Promise<string> {
  return (await apiPost<{ message: string }>(`${BASE}/password/forgot`, { email })).data.message
}

export async function resetPassword(token: string, password: string): Promise<string> {
  return (await apiPost<{ message: string }>(`${BASE}/password/reset`, { token, password })).data.message
}

export async function acceptInvitation(token: string, password: string, name: string): Promise<string> {
  const body = name.trim() === '' ? { token, password } : { token, password, name }
  return (await apiPost<{ message: string }>(`${BASE}/invitation/accept`, body)).data.message
}

export async function changePassword(currentPassword: string, password: string): Promise<string> {
  return (
    await apiPost<{ message: string }>(`${BASE}/password/change`, { current_password: currentPassword, password })
  ).data.message
}
