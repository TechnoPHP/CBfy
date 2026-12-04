import { apiDelete, apiGet, apiPatch, apiPost, apiRequest, type Pagination } from '../../shared/api/client'

/**
 * CMS & page builder (Phase 06): pages, widgets, menus, redirects, media library and form
 * submissions. Every value is validated again by the server; this module only moves data.
 */

// ------------------------------------------------------------------ fields and widgets

export type LinkValue =
  | { kind: 'none' }
  | { kind: 'home' }
  | { kind: 'stores' }
  | { kind: 'page'; page: string }
  | { kind: 'url'; url: string }

export interface ProductSourceValue {
  source: string
  count: number
  category: string | null
}

export type FieldValue =
  | string
  | number
  | boolean
  | null
  | number[]
  | LinkValue
  | ProductSourceValue
  | Record<string, unknown>[]

export interface FieldDefinition {
  type:
    | 'text' | 'richtext' | 'select' | 'boolean' | 'integer' | 'link' | 'media' | 'media_list'
    | 'theme_color' | 'video' | 'datetime' | 'email' | 'items' | 'product_source'
  label: string
  default: FieldValue
  max?: number
  min?: number
  multiline?: boolean
  required?: boolean
  options?: Record<string, string>
  allow?: string[]
  item_label?: string
  fields?: Record<string, FieldDefinition>
}

export type Fields = Record<string, FieldDefinition>
export type Settings = Record<string, unknown>

export interface WidgetDefinition {
  type: string
  name: string
  category: string
  icon: string
  description: string
  requires: string | null
  available: boolean
  fields: Fields
}

export interface LinkTarget {
  uuid: string
  title: string
  slug: string | null
  is_home: boolean
  live: boolean
}

export interface WidgetLibrary {
  widgets: WidgetDefinition[]
  categories: Record<string, string>
  section_fields: Fields
  templates: Record<string, string>
  colors: { name: string; label: string }[]
  pages: LinkTarget[]
  product_sources: Record<string, string>
  limits: { sections: number; columns: number; widgets_per_column: number; widgets: number }
}

// ------------------------------------------------------------------ content

export type DeviceName = 'phone' | 'tablet' | 'desktop'

export interface Widget {
  id: string
  type: string
  settings: Settings
  hidden_on: DeviceName[]
}

export interface Column {
  id: string
  width: Record<DeviceName, number>
  widgets: Widget[]
}

export interface Section {
  id: string
  settings: Settings
  hidden_on: DeviceName[]
  columns: Column[]
}

export interface PageContent {
  schema: 1
  sections: Section[]
}

// ------------------------------------------------------------------ pages

export type PageState = 'draft' | 'published' | 'changes' | 'scheduled' | 'archived'

export interface PageSummary {
  uuid: string
  is_home: boolean
  title: string
  slug: string | null
  status: 'active' | 'archived'
  state: PageState
  archive_action: 'gone' | 'redirect' | null
  archive_redirect: string | null
  url: string | null
  live: { version: number; title: string; slug: string | null; url: string; go_live_at: string | null } | null
  scheduled: { version: number; go_live_at: string | null }[]
  has_changes: boolean
  modified: string | null
}

export interface PageDraft {
  revision: number
  title: string
  slug: string | null
  template: string
  seo_title: string
  seo_description: string
  noindex: boolean
  featured_media_id: number | null
  content: PageContent
  modified: string | null
  updated_by_name: string | null
}

export interface Page extends PageSummary {
  draft: PageDraft
}

export interface PageVersion {
  version: number
  state: 'live' | 'scheduled' | 'old' | 'cancelled'
  source: 'publish' | 'rollback' | 'unpublish'
  title: string
  slug: string | null
  note: string | null
  rolled_back_from: number | null
  go_live_at: string | null
  published_at: string | null
  published_by_name: string | null
}

export type PageChanges = Partial<Omit<PageDraft, 'revision' | 'modified' | 'updated_by_name'>>

const PAGES = '/admin/pages'

export async function listPages(query: { state?: string; search?: string; page?: number } = {}) {
  const params = new URLSearchParams()
  if (query.state) params.set('state', query.state)
  if (query.search) params.set('search', query.search)
  params.set('page', String(query.page ?? 1))
  params.set('per_page', '50')
  const response = await apiGet<PageSummary[]>(`${PAGES}?${params.toString()}`)
  return { items: response.data, pagination: response.meta.pagination as Pagination }
}

export async function createPage(body: { title: string; slug?: string; template?: string }): Promise<Page> {
  return (await apiPost<Page>(PAGES, body)).data
}

/** A page by uuid, or the home page with `home` (created and seeded on first use). */
export async function getPage(uuid: string): Promise<Page> {
  return (await apiGet<Page>(`${PAGES}/${uuid}`)).data
}

export async function savePage(uuid: string, revision: number, changes: PageChanges): Promise<Page> {
  return (await apiRequest<Page>(`${PAGES}/${uuid}`, { method: 'PUT', body: JSON.stringify({ revision, ...changes }) })).data
}

export async function discardChanges(uuid: string): Promise<Page> {
  return (await apiDelete<Page>(`${PAGES}/${uuid}/draft`)).data
}

export async function duplicatePage(uuid: string): Promise<Page> {
  return (await apiPost<Page>(`${PAGES}/${uuid}/duplicate`)).data
}

export async function publishPage(uuid: string, revision: number, goLiveAt: string | null, note: string): Promise<Page> {
  return (await apiPost<Page>(`${PAGES}/${uuid}/publish`, { revision, go_live_at: goLiveAt, note })).data
}

export async function unpublishPage(uuid: string): Promise<Page> {
  return (await apiPost<Page>(`${PAGES}/${uuid}/unpublish`)).data
}

export async function archivePage(uuid: string, action: 'gone' | 'redirect', to: string): Promise<Page> {
  return (await apiPost<Page>(`${PAGES}/${uuid}/archive`, action === 'redirect' ? { action, to } : { action })).data
}

export async function restorePage(uuid: string): Promise<Page> {
  return (await apiPost<Page>(`${PAGES}/${uuid}/restore`)).data
}

export async function listVersions(uuid: string) {
  const response = await apiGet<PageVersion[]>(`${PAGES}/${uuid}/versions?per_page=50`)
  return response.data
}

export async function loadVersion(uuid: string, version: number): Promise<Page> {
  return (await apiPost<Page>(`${PAGES}/${uuid}/versions/${version}/load`)).data
}

export async function rollbackVersion(uuid: string, version: number, note: string): Promise<Page> {
  return (await apiPost<Page>(`${PAGES}/${uuid}/versions/${version}/rollback`, { note })).data
}

export async function cancelSchedule(uuid: string, version: number): Promise<Page> {
  return (await apiPost<Page>(`${PAGES}/${uuid}/versions/${version}/cancel`)).data
}

export async function getWidgetLibrary(): Promise<WidgetLibrary> {
  return (await apiGet<WidgetLibrary>('/admin/widgets')).data
}

/** Staff-only storefront preview of a draft (no version) or a version; `bust` forces a reload. */
export function pagePreviewUrl(uuid: string, version?: number, bust?: number | string): string {
  const params = new URLSearchParams()
  if (version !== undefined) params.set('version', String(version))
  if (bust !== undefined) params.set('r', String(bust))
  const query = params.toString()
  return `/__pages/preview/${uuid}${query === '' ? '' : `?${query}`}`
}

// ------------------------------------------------------------------ menus

export type MenuLink = LinkValue | { kind: 'source'; source: string }

export interface MenuItem {
  label: string
  link: MenuLink
  new_tab: boolean
  children: MenuItem[]
}

export interface Menu {
  location: 'header' | 'footer'
  name: string
  max_depth: number | null
  saved: boolean
  modified: string | null
  items: MenuItem[]
}

export interface MenuData {
  menus: Record<'header' | 'footer', Menu>
  sources: { code: string; label: string; description: string; requires: string; available: boolean }[]
  pages: LinkTarget[]
  has_locations: boolean
}

export async function getMenus(): Promise<MenuData> {
  return (await apiGet<MenuData>('/admin/menus')).data
}

export async function saveMenu(location: string, items: MenuItem[]): Promise<Menu> {
  return (await apiRequest<Menu>(`/admin/menus/${location}`, { method: 'PUT', body: JSON.stringify({ items }) })).data
}

export async function resetMenu(location: string): Promise<Menu> {
  return (await apiDelete<Menu>(`/admin/menus/${location}`)).data
}

// ------------------------------------------------------------------ redirects

export interface Redirect {
  id: number
  from_path: string
  to_path: string
  status_code: 301 | 302
  source: 'auto' | 'manual'
  modified: string | null
}

export async function listRedirects(search = '') {
  const response = await apiGet<Redirect[]>(`/admin/redirects?per_page=100&search=${encodeURIComponent(search)}`)
  return { items: response.data, pagination: response.meta.pagination as Pagination }
}

export async function createRedirect(body: Omit<Redirect, 'id' | 'source' | 'modified'>): Promise<Redirect> {
  return (await apiPost<Redirect>('/admin/redirects', body)).data
}

export async function updateRedirect(id: number, body: Partial<Omit<Redirect, 'id' | 'source' | 'modified'>>): Promise<Redirect> {
  return (await apiPatch<Redirect>(`/admin/redirects/${id}`, body)).data
}

export async function deleteRedirect(id: number): Promise<void> {
  await apiDelete(`/admin/redirects/${id}`)
}

// ------------------------------------------------------------------ media

export interface MediaUse {
  type: 'design' | 'page'
  label: string
  page?: string
  where: 'design' | 'draft' | 'live' | 'scheduled' | 'old'
  version?: number | null
}

export interface MediaItem {
  id: number
  kind: 'image' | 'logo' | 'favicon'
  url: string | null
  content_type: string
  bytes: number
  width: number
  height: number
  original_name: string
  alt_text: string
  title: string
  in_use: boolean
  used_in?: MediaUse[]
  created: string | null
}

export async function listMedia(query: { search?: string; kind?: string; page?: number } = {}) {
  const params = new URLSearchParams({ page: String(query.page ?? 1), per_page: '48' })
  if (query.search) params.set('search', query.search)
  if (query.kind) params.set('kind', query.kind)
  const response = await apiGet<MediaItem[]>(`/admin/media?${params.toString()}`)
  return {
    items: response.data,
    pagination: response.meta.pagination as Pagination,
    storageReady: response.meta.storage_ready === true,
  }
}

export async function getMedia(id: number): Promise<MediaItem> {
  return (await apiGet<MediaItem>(`/admin/media/${id}`)).data
}

export async function uploadMedia(file: File, altText = ''): Promise<MediaItem> {
  const body = new FormData()
  body.append('file', file)
  if (altText !== '') body.append('alt_text', altText)
  return (await apiRequest<MediaItem>('/admin/media', { method: 'POST', body })).data
}

export async function updateMedia(id: number, body: { alt_text?: string; title?: string }): Promise<MediaItem> {
  return (await apiPatch<MediaItem>(`/admin/media/${id}`, body)).data
}

export async function deleteMedia(id: number, confirmOldVersions = false): Promise<void> {
  await apiDelete(`/admin/media/${id}${confirmOldVersions ? '?confirm=old_versions' : ''}`)
}

// ------------------------------------------------------------------ forms

export interface ContactMessage {
  uuid: string
  name: string
  email: string
  phone: string | null
  message: string
  status: 'new' | 'read' | 'archived'
  page_title: string | null
  created: string | null
}

export interface Subscriber {
  uuid: string
  email: string
  name: string | null
  status: 'subscribed' | 'unsubscribed'
  consent_text: string
  consented_at: string | null
  unsubscribed_at: string | null
  source_page_title: string | null
  created: string | null
}

export async function listMessages(query: { status?: string; search?: string; page?: number } = {}) {
  const params = new URLSearchParams({ page: String(query.page ?? 1), per_page: '50' })
  if (query.status) params.set('status', query.status)
  if (query.search) params.set('search', query.search)
  const response = await apiGet<ContactMessage[]>(`/admin/forms/messages?${params.toString()}`)
  return {
    items: response.data,
    pagination: response.meta.pagination as Pagination,
    unread: typeof response.meta.unread === 'number' ? response.meta.unread : 0,
  }
}

export async function getMessage(uuid: string): Promise<ContactMessage> {
  return (await apiGet<ContactMessage>(`/admin/forms/messages/${uuid}`)).data
}

export async function setMessageStatus(uuid: string, status: ContactMessage['status']): Promise<ContactMessage> {
  return (await apiPatch<ContactMessage>(`/admin/forms/messages/${uuid}`, { status })).data
}

export async function deleteMessage(uuid: string): Promise<void> {
  await apiDelete(`/admin/forms/messages/${uuid}`)
}

export async function listSubscribers(query: { status?: string; search?: string; page?: number } = {}) {
  const params = new URLSearchParams({ page: String(query.page ?? 1), per_page: '50' })
  if (query.status) params.set('status', query.status)
  if (query.search) params.set('search', query.search)
  const response = await apiGet<Subscriber[]>(`/admin/forms/subscribers?${params.toString()}`)
  return { items: response.data, pagination: response.meta.pagination as Pagination }
}

export async function unsubscribe(uuid: string): Promise<Subscriber> {
  return (await apiPatch<Subscriber>(`/admin/forms/subscribers/${uuid}`, { status: 'unsubscribed' })).data
}

export async function deleteSubscriber(uuid: string): Promise<void> {
  await apiDelete(`/admin/forms/subscribers/${uuid}`)
}

/** Download URL of the subscriber CSV (a plain GET: the browser saves the file). */
export function subscribersExportUrl(status = ''): string {
  return `/api/v1/admin/forms/subscribers/export${status === '' ? '' : `?status=${encodeURIComponent(status)}`}`
}
