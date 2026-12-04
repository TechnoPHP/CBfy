import { apiDelete, apiGet, apiPatch, apiPost, apiRequest, type Pagination } from '../../shared/api/client'

/** Store settings and integrations (Phase 04). Secrets are write-only: never received back. */

export type SettingValue = string
export type SettingsGroup = 'general' | 'regional' | 'storefront'

export interface FieldInfo {
  type: string
  label: string
  max?: number
  required?: boolean
  options?: string | Record<string, string>
  min?: number
}

export interface SettingsPayload {
  values: Record<SettingsGroup, Record<string, SettingValue>>
  fields: Record<SettingsGroup, Record<string, FieldInfo>>
  options: {
    locales: Record<string, string>
    timezones: string[]
    currencies: Record<string, string>
    countries: Record<string, string>
    storefront_statuses: Record<string, string>
  }
}

export interface OpeningHours {
  days: Record<'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun', { open: string; close: string } | null>
  note: string
}

/** A store location (Phase 04 address, extended in Phase 05 Addendum A). */
export interface Address {
  id: number
  label: string
  type: 'registered' | 'store' | 'warehouse' | 'pickup' | 'other'
  line1: string
  line2: string | null
  city: string
  region: string | null
  postal_code: string | null
  country_code: string
  phone: string | null
  email: string | null
  latitude: number | null
  longitude: number | null
  opening_hours: OpeningHours | null
  is_primary: boolean
  show_in_footer: boolean
  show_in_locator: boolean
  pickup_available: boolean
  is_active: boolean
}

export interface HistoryEvent {
  id: number
  occurred_at: string | null
  actor_type: string
  actor_ref: string | null
  action: string
  target_type: string | null
  target_id: string | null
  metadata: Record<string, unknown> | null
}

export type IntegrationValue = string | number | boolean | string[]

export interface Integration {
  code: string
  label: string
  description: string
  testable: boolean
  enabled: boolean
  status: 'not_configured' | 'configured' | 'error'
  environment: string
  settings: Record<string, IntegrationValue>
  fields: Record<string, FieldInfo>
  secrets: Record<string, { label: string; configured: boolean }>
  read_only: Record<string, string | boolean | null>
  missing: string[]
  last_test: { at: string | null; status: 'ok' | 'failed' | null; message: string | null } | null
}

export interface IntegrationInput {
  enabled?: boolean
  settings?: Record<string, IntegrationValue>
  secrets?: Record<string, string>
}

export async function getSettings(): Promise<SettingsPayload> {
  return (await apiGet<SettingsPayload>('/admin/settings')).data
}

export async function updateSettings(changes: Partial<Record<SettingsGroup, Record<string, string>>>): Promise<SettingsPayload> {
  return (await apiPatch<SettingsPayload>('/admin/settings', changes)).data
}

export async function listAddresses(): Promise<Address[]> {
  return (await apiGet<Address[]>('/admin/settings/addresses')).data
}

export async function createAddress(input: Record<string, unknown>): Promise<Address> {
  return (await apiPost<Address>('/admin/settings/addresses', input)).data
}

export async function updateAddress(id: number, input: Record<string, unknown>): Promise<Address> {
  return (await apiPatch<Address>(`/admin/settings/addresses/${id}`, input)).data
}

export async function deleteAddress(id: number): Promise<void> {
  await apiDelete(`/admin/settings/addresses/${id}`)
}

export async function listHistory(page: number): Promise<{ items: HistoryEvent[]; pagination: Pagination }> {
  const res = await apiGet<HistoryEvent[]>(`/admin/settings/history?page=${page}`)
  return { items: res.data, pagination: res.meta.pagination as Pagination }
}

export async function listIntegrations(): Promise<{ items: Integration[]; upcoming: Array<{ label: string; phase: string }> }> {
  const res = await apiGet<Integration[]>('/admin/integrations')
  return { items: res.data, upcoming: (res.meta.upcoming ?? []) as Array<{ label: string; phase: string }> }
}

export async function getIntegration(code: string): Promise<Integration> {
  return (await apiGet<Integration>(`/admin/integrations/${code}`)).data
}

export async function saveIntegration(code: string, input: IntegrationInput): Promise<Integration> {
  return (await apiRequest<Integration>(`/admin/integrations/${code}`, { method: 'PUT', body: JSON.stringify(input) })).data
}

export async function testIntegration(
  code: string,
  recipient?: string,
): Promise<{ result: { ok: boolean; message: string }; integration: Integration }> {
  const body = recipient ? { recipient } : {}
  return (await apiPost<{ result: { ok: boolean; message: string }; integration: Integration }>(`/admin/integrations/${code}/test`, body)).data
}

export async function removeCredential(code: string): Promise<Integration> {
  return (await apiDelete<Integration>(`/admin/integrations/${code}/credential`)).data
}

export interface DashboardData {
  store: { name: string; host: string | null; storefront_status: string; currency: string; timezone: string }
  checklist: Array<{ key: string; label: string; done: boolean; link: string }>
}

export async function getDashboard(): Promise<DashboardData> {
  return (await apiGet<DashboardData>('/admin/dashboard')).data
}
