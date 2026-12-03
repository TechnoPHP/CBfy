import { apiGet, apiPatch, apiPost } from '../../shared/api/client'

export type StaffStatus = 'invited' | 'active' | 'disabled'

export interface StaffMember {
  uuid: string
  email: string
  name: string
  status: StaffStatus
  role: { code: string; name: string } | null
  last_login_at: string | null
  created: string | null
}

export interface Role {
  code: string
  name: string
  description: string | null
  is_system: boolean
  permissions: string[]
}

export interface Pagination {
  page: number
  per_page: number
  total: number
  total_pages: number
}

export interface StaffFilters {
  status?: string
  role?: string
  q?: string
  page?: number
}

export async function listStaff(filters: StaffFilters): Promise<{ items: StaffMember[]; pagination: Pagination }> {
  const params = new URLSearchParams()
  for (const [key, value] of Object.entries(filters)) {
    if (value !== undefined && value !== '') params.set(key, String(value))
  }
  const query = params.toString()
  const res = await apiGet<StaffMember[]>(`/admin/staff${query === '' ? '' : `?${query}`}`)
  return { items: res.data, pagination: res.meta.pagination as Pagination }
}

export async function listRoles(): Promise<Role[]> {
  return (await apiGet<Role[]>('/admin/roles')).data
}

export async function inviteStaff(email: string, name: string, roleCode: string): Promise<StaffMember> {
  return (await apiPost<StaffMember>('/admin/staff', { email, name, role_code: roleCode })).data
}

export async function updateStaff(
  uuid: string,
  changes: { role_code?: string; status?: 'active' | 'disabled' },
): Promise<StaffMember> {
  return (await apiPatch<StaffMember>(`/admin/staff/${uuid}`, changes)).data
}

export async function resendInvitation(uuid: string): Promise<StaffMember> {
  return (await apiPost<StaffMember>(`/admin/staff/${uuid}/resend-invitation`)).data
}
