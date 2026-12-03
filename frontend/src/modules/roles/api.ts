import { apiDelete, apiGet, apiPatch, apiPost } from '../../shared/api/client'

/** A role of this store (Phase 03 Addenda A/B: only Super Admin is built in). */
export interface RoleDetail {
  code: string
  name: string
  description: string | null
  is_system: boolean
  /** Super Admin (Owner): always every permission, never editable. */
  is_locked: boolean
  staff_count: number
  permissions: string[]
}

/** One entry of the permission catalog (defined in code on the server). */
export interface PermissionInfo {
  code: string
  label: string
  group: string
  description: string
  /** Super Admin only: never offered for other roles. */
  reserved: boolean
}

export interface RoleInput {
  name?: string
  description?: string
  permissions?: string[]
}

export async function listRoles(): Promise<RoleDetail[]> {
  return (await apiGet<RoleDetail[]>('/admin/roles')).data
}

export async function listPermissions(): Promise<PermissionInfo[]> {
  return (await apiGet<PermissionInfo[]>('/admin/permissions')).data
}

export async function createRole(input: RoleInput): Promise<RoleDetail> {
  return (await apiPost<RoleDetail>('/admin/roles', input)).data
}

export async function updateRole(code: string, input: RoleInput): Promise<RoleDetail> {
  return (await apiPatch<RoleDetail>(`/admin/roles/${code}`, input)).data
}

export async function deleteRole(code: string): Promise<void> {
  await apiDelete(`/admin/roles/${code}`)
}
