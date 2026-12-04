import { apiDelete, apiGet, apiPatch, apiPost, apiRequest, type Pagination } from '../../shared/api/client'

/**
 * Storefront design (Phase 05): layouts (page structures), themes (color combinations), the
 * store's draft design, publishing, history and logo/favicon images.
 */

export type TokenValue = string | number
export type Tokens = Record<string, TokenValue>

export interface TokenDefinition {
  group: 'colors' | 'fonts'
  type: 'color' | 'font' | 'integer' | 'weight'
  label: string
  fallback?: string
  min?: number
  max?: number
  default?: TokenValue
}

export interface ContrastWarning {
  text: string
  background: string
  label: string
  ratio: number
}

export type SettingValue = string | number | boolean | null | Record<string, string>

export interface LayoutField {
  type: 'select' | 'boolean' | 'integer' | 'text' | 'url' | 'asset' | 'social_links'
  label: string
  default: SettingValue
  options?: Record<string, string>
  min?: number
  max?: number
  multiline?: boolean
  kind?: 'logo' | 'favicon'
}

export interface LayoutGroup {
  label: string
  fields: Record<string, LayoutField>
}

export type LayoutSettings = Record<string, Record<string, SettingValue>>

export interface Layout {
  code: string
  name: string
  version: string
  description: string
  features: string[]
  themes: 'all' | string[]
  settings: Record<string, LayoutGroup>
  /** Platform themes this layout offers (its allow list plus its own themes). */
  theme_codes: string[]
}

export interface ThemeRef {
  source: 'platform' | 'store'
  ref: string
}

export interface Theme extends ThemeRef {
  name: string
  description?: string
  tokens: Tokens
  contrast_warnings: ContrastWarning[]
  /** Store themes: the platform theme they were based on. */
  base_theme?: string
  uuid?: string
  layout?: string | null
}

export interface LiveSummary {
  version: number | null
  layout_code: string
  layout_name: string | null
  theme: ThemeRef & { name: string }
  published_at: string | null
}

export interface Library {
  layouts: Layout[]
  themes: Theme[]
  store_themes: Theme[]
  fonts: Record<string, string>
  tokens: Record<string, TokenDefinition>
  social_networks: Record<string, string>
  live: LiveSummary
  draft: { revision: number; layout_code: string; theme: DraftTheme; has_changes: boolean }
}

export interface DraftTheme extends ThemeRef {
  name: string
  base: string | null
  customised: boolean
  exists: boolean
}

export interface Draft {
  revision: number
  layout_code: string
  layout_settings: LayoutSettings
  theme: DraftTheme
  tokens: Tokens
  contrast_warnings: ContrastWarning[]
  modified: string | null
  has_changes: boolean
  problems: string[]
}

export interface DraftChanges {
  layout_code?: string
  layout_settings?: LayoutSettings
  theme?: ThemeRef
  tokens?: Tokens
}

export interface Publication {
  version: number
  layout_code: string
  layout_name: string
  layout_available: boolean
  theme: ThemeRef & { name: string }
  tokens: Tokens
  source: 'publish' | 'rollback'
  rolled_back_from: number | null
  note: string | null
  published_by: number | null
  published_by_name?: string | null
  published_at: string | null
  live: boolean
}

export interface Asset {
  id: number
  kind: 'logo' | 'favicon'
  url: string | null
  content_type: string
  bytes: number
  width: number
  height: number
  original_name: string
  in_use: boolean
  created: string | null
}

export async function getLibrary(): Promise<Library> {
  return (await apiGet<Library>('/admin/design')).data
}

export async function getDraft(): Promise<Draft> {
  return (await apiGet<Draft>('/admin/design/draft')).data
}

export async function saveDraft(revision: number, changes: DraftChanges): Promise<Draft> {
  return (
    await apiRequest<Draft>('/admin/design/draft', {
      method: 'PUT',
      body: JSON.stringify({ revision, ...changes }),
    })
  ).data
}

export async function discardDraft(): Promise<Draft> {
  return (await apiDelete<Draft>('/admin/design/draft')).data
}

export async function publishDraft(revision: number, note: string): Promise<Publication> {
  return (await apiPost<Publication>('/admin/design/publish', { revision, note: note === '' ? null : note })).data
}

export async function getHistory(page = 1): Promise<{ items: Publication[]; pagination: Pagination | null }> {
  const res = await apiGet<Publication[]>(`/admin/design/history?page=${page}&per_page=20`)
  return { items: res.data, pagination: (res.meta.pagination as Pagination | undefined) ?? null }
}

export async function rollback(version: number, note: string): Promise<Publication> {
  return (await apiPost<Publication>(`/admin/design/history/${version}/rollback`, { note: note === '' ? null : note })).data
}

export async function createStoreTheme(name: string, baseTheme: string, tokens: Tokens): Promise<Theme> {
  return (await apiPost<Theme>('/admin/design/themes', { name, base_theme: baseTheme, tokens })).data
}

export async function updateStoreTheme(uuid: string, changes: { name?: string; tokens?: Tokens }): Promise<Theme> {
  return (await apiPatch<Theme>(`/admin/design/themes/${encodeURIComponent(uuid)}`, changes)).data
}

export async function deleteStoreTheme(uuid: string): Promise<void> {
  await apiDelete(`/admin/design/themes/${encodeURIComponent(uuid)}`)
}

/** Images, and whether uploads are possible (the store's own media storage is set up, Addendum A). */
export async function listAssets(): Promise<{ assets: Asset[]; storageReady: boolean }> {
  const res = await apiGet<Asset[]>('/admin/design/assets')
  return { assets: res.data, storageReady: res.meta.storage_ready === true }
}

export async function uploadAsset(kind: 'logo' | 'favicon', file: File): Promise<Asset> {
  const form = new FormData()
  form.append('kind', kind)
  form.append('file', file)
  return (await apiRequest<Asset>('/admin/design/assets', { method: 'POST', body: form })).data
}

export async function deleteAsset(id: number): Promise<void> {
  await apiDelete(`/admin/design/assets/${id}`)
}

/** "platform:<code>" / "store:<uuid>" as the preview route expects. */
export function themeKey(theme: ThemeRef): string {
  return `${theme.source}:${theme.ref}`
}

/** Staff-only try-on preview of a layout + theme (never changes the draft). */
export function previewUrl(layout: string, theme: ThemeRef | 'draft', tokens?: Tokens): string {
  const params = new URLSearchParams({ layout, theme: theme === 'draft' ? 'draft' : themeKey(theme) })
  if (tokens !== undefined && Object.keys(tokens).length > 0) {
    params.set('tokens', JSON.stringify(tokens))
  }
  return `/__design/preview?${params.toString()}`
}

/** WCAG 2.x contrast ratio of two #rrggbb colors (same formula as the server). */
export function contrastRatio(a: string, b: string): number {
  const channel = (hex: string, i: number) => {
    const s = parseInt(hex.slice(i, i + 2), 16) / 255
    return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4
  }
  const lum = (hex: string) => 0.2126 * channel(hex, 1) + 0.7152 * channel(hex, 3) + 0.0722 * channel(hex, 5)
  const [x, y] = [lum(a), lum(b)]
  return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05)
}

export const CONTRAST_PAIRS: [string, string, string][] = [
  ['text', 'background', 'Text on page background'],
  ['text', 'surface', 'Text on cards'],
  ['muted_text', 'background', 'Secondary text on page background'],
  ['link', 'background', 'Links on page background'],
  ['on_primary', 'primary', 'Button text on primary color'],
  ['on_secondary', 'secondary', 'Text on secondary color'],
  ['header_text', 'header_bg', 'Header text'],
  ['footer_text', 'footer_bg', 'Footer text'],
  ['announcement_text', 'announcement_bg', 'Announcement bar text'],
]

const HEX = /^#[0-9a-fA-F]{6}$/

/** Contrast problems below WCAG AA (4.5:1), computed in the browser while editing. */
export function contrastWarnings(tokens: Tokens): ContrastWarning[] {
  const out: ContrastWarning[] = []
  for (const [text, background, label] of CONTRAST_PAIRS) {
    const a = tokens[text]
    const b = tokens[background]
    if (typeof a !== 'string' || typeof b !== 'string' || !HEX.test(a) || !HEX.test(b)) continue
    const ratio = contrastRatio(a, b)
    if (ratio < 4.5) out.push({ text, background, label, ratio: Math.round(ratio * 100) / 100 })
  }
  return out
}
