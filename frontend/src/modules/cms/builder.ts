import type { Column, DeviceName, Fields, PageContent, Section, Settings, Widget } from './api'

/**
 * Page-builder state (Phase 06): pure functions over the page content (sections → columns →
 * widgets) plus an undo/redo history. Nothing here talks to the server; the server validates
 * every saved value again.
 */

export const DEVICE_NAMES: DeviceName[] = ['phone', 'tablet', 'desktop']

export interface ColumnPreset {
  key: string
  label: string
  widths: Record<DeviceName, number>[]
}

const w = (phone: number, tablet: number, desktop: number): Record<DeviceName, number> => ({ phone, tablet, desktop })

/** Column layouts offered for a section (Bootstrap 12-column grid; phones stack by default). */
export const COLUMN_PRESETS: ColumnPreset[] = [
  { key: '1', label: 'One column', widths: [w(12, 12, 12)] },
  { key: '2', label: 'Two columns (50 / 50)', widths: [w(12, 6, 6), w(12, 6, 6)] },
  { key: '2-left', label: 'Two columns (67 / 33)', widths: [w(12, 7, 8), w(12, 5, 4)] },
  { key: '2-right', label: 'Two columns (33 / 67)', widths: [w(12, 5, 4), w(12, 7, 8)] },
  { key: '3', label: 'Three columns', widths: [w(12, 6, 4), w(12, 6, 4), w(12, 12, 4)] },
  { key: '4', label: 'Four columns', widths: [w(6, 6, 3), w(6, 6, 3), w(6, 6, 3), w(6, 6, 3)] },
]

let counter = 0

/** A short id, unique within the page (the server checks uniqueness too). */
export function newId(prefix: 's' | 'c' | 'w'): string {
  counter = (counter + 1) % 1296
  const random = Math.floor(Math.random() * 36 ** 6).toString(36).padStart(6, '0')
  return `${prefix}_${random}${counter.toString(36)}`
}

/** A deep copy of the fields' defaults. */
export function defaultSettings(fields: Fields): Settings {
  const out: Settings = {}
  for (const [name, field] of Object.entries(fields)) {
    out[name] = structuredClone(field.default)
  }
  return out
}

export function presetKey(section: Section): string | null {
  const match = COLUMN_PRESETS.find(
    (preset) =>
      preset.widths.length === section.columns.length &&
      preset.widths.every((width, i) => DEVICE_NAMES.every((d) => section.columns[i]?.width[d] === width[d])),
  )
  return match?.key ?? null
}

export function newSection(preset = '1'): Section {
  const widths = (COLUMN_PRESETS.find((p) => p.key === preset) ?? COLUMN_PRESETS[0]!).widths
  return {
    id: newId('s'),
    settings: {},
    hidden_on: [],
    columns: widths.map((width) => ({ id: newId('c'), width: { ...width }, widgets: [] })),
  }
}

function mapSections(content: PageContent, fn: (section: Section) => Section): PageContent {
  return { ...content, sections: content.sections.map(fn) }
}

function move<T>(list: T[], from: number, to: number): T[] {
  const copy = [...list]
  const [item] = copy.splice(from, 1)
  if (item === undefined) return list
  copy.splice(Math.max(0, Math.min(to, copy.length)), 0, item)
  return copy
}

export interface WidgetLocation {
  sectionIndex: number
  columnIndex: number
  widgetIndex: number
  section: Section
  column: Column
  widget: Widget
}

export function findWidget(content: PageContent, id: string): WidgetLocation | null {
  for (const [sectionIndex, section] of content.sections.entries()) {
    for (const [columnIndex, column] of section.columns.entries()) {
      const widgetIndex = column.widgets.findIndex((widget) => widget.id === id)
      const widget = column.widgets[widgetIndex]
      if (widget !== undefined) {
        return { sectionIndex, columnIndex, widgetIndex, section, column, widget }
      }
    }
  }
  return null
}

export function widgetCount(content: PageContent): number {
  return content.sections.reduce((n, s) => n + s.columns.reduce((m, c) => m + c.widgets.length, 0), 0)
}

// ------------------------------------------------------------------ sections

export function addSection(content: PageContent, index: number, preset = '1'): { content: PageContent; id: string } {
  const section = newSection(preset)
  const sections = [...content.sections]
  sections.splice(Math.max(0, Math.min(index, sections.length)), 0, section)
  return { content: { ...content, sections }, id: section.id }
}

export function removeSection(content: PageContent, id: string): PageContent {
  return { ...content, sections: content.sections.filter((s) => s.id !== id) }
}

export function moveSection(content: PageContent, id: string, to: number): PageContent {
  const from = content.sections.findIndex((s) => s.id === id)
  return from < 0 ? content : { ...content, sections: move(content.sections, from, to) }
}

export function duplicateSection(content: PageContent, id: string): { content: PageContent; id: string } {
  const index = content.sections.findIndex((s) => s.id === id)
  const original = content.sections[index]
  if (original === undefined) return { content, id }
  const copy: Section = {
    ...structuredClone(original),
    id: newId('s'),
    columns: original.columns.map((column) => ({
      ...structuredClone(column),
      id: newId('c'),
      widgets: column.widgets.map((widget) => ({ ...structuredClone(widget), id: newId('w') })),
    })),
  }
  const sections = [...content.sections]
  sections.splice(index + 1, 0, copy)
  return { content: { ...content, sections }, id: copy.id }
}

export function setSectionSettings(content: PageContent, id: string, settings: Settings): PageContent {
  return mapSections(content, (s) => (s.id === id ? { ...s, settings: { ...s.settings, ...settings } } : s))
}

/**
 * Change a section's column layout. Widgets are kept: when there are fewer columns, the widgets
 * of the removed columns move to the last remaining one.
 */
export function setColumns(content: PageContent, id: string, preset: string): PageContent {
  const widths = COLUMN_PRESETS.find((p) => p.key === preset)?.widths
  if (widths === undefined) return content
  return mapSections(content, (section) => {
    if (section.id !== id) return section
    const columns: Column[] = widths.map((width, i) => {
      const existing = section.columns[i]
      return existing ? { ...existing, width: { ...width } } : { id: newId('c'), width: { ...width }, widgets: [] }
    })
    const overflow = section.columns.slice(widths.length).flatMap((c) => c.widgets)
    const last = columns[columns.length - 1]
    if (overflow.length > 0 && last !== undefined) {
      columns[columns.length - 1] = { ...last, widgets: [...last.widgets, ...overflow] }
    }
    return { ...section, columns }
  })
}

// ------------------------------------------------------------------ widgets

/** Add a widget. Without a target column, it goes into a new one-column section at the end. */
export function addWidget(
  content: PageContent,
  type: string,
  settings: Settings,
  target?: { columnId: string; index?: number },
): { content: PageContent; id: string } {
  const widget: Widget = { id: newId('w'), type, settings, hidden_on: [] }
  if (target === undefined) {
    const section = newSection('1')
    section.columns[0]!.widgets.push(widget)
    return { content: { ...content, sections: [...content.sections, section] }, id: widget.id }
  }
  return {
    id: widget.id,
    content: mapSections(content, (section) => ({
      ...section,
      columns: section.columns.map((column) => {
        if (column.id !== target.columnId) return column
        const widgets = [...column.widgets]
        widgets.splice(target.index ?? widgets.length, 0, widget)
        return { ...column, widgets }
      }),
    })),
  }
}

export function removeWidget(content: PageContent, id: string): PageContent {
  return mapSections(content, (section) => ({
    ...section,
    columns: section.columns.map((column) => ({ ...column, widgets: column.widgets.filter((w) => w.id !== id) })),
  }))
}

export function duplicateWidget(content: PageContent, id: string): { content: PageContent; id: string } {
  const found = findWidget(content, id)
  if (found === null) return { content, id }
  const copy: Widget = { ...structuredClone(found.widget), id: newId('w') }
  return {
    id: copy.id,
    content: mapSections(content, (section) => ({
      ...section,
      columns: section.columns.map((column) => {
        if (column.id !== found.column.id) return column
        const widgets = [...column.widgets]
        widgets.splice(found.widgetIndex + 1, 0, copy)
        return { ...column, widgets }
      }),
    })),
  }
}

/** Move a widget to a column (any section) at a position. */
export function moveWidget(content: PageContent, id: string, columnId: string, index: number): PageContent {
  const found = findWidget(content, id)
  if (found === null) return content
  const without = removeWidget(content, id)
  return mapSections(without, (section) => ({
    ...section,
    columns: section.columns.map((column) => {
      if (column.id !== columnId) return column
      const widgets = [...column.widgets]
      widgets.splice(Math.max(0, Math.min(index, widgets.length)), 0, found.widget)
      return { ...column, widgets }
    }),
  }))
}

/** Move a widget one step up or down, crossing into the neighbouring column or section. */
export function nudgeWidget(content: PageContent, id: string, direction: -1 | 1): PageContent {
  const found = findWidget(content, id)
  if (found === null) return content
  const target = found.widgetIndex + direction
  if (target >= 0 && target < found.column.widgets.length) {
    return moveWidget(content, id, found.column.id, target)
  }
  // Into the previous / next column that exists (flattened order).
  const columns = content.sections.flatMap((s) => s.columns)
  const flatIndex = columns.findIndex((c) => c.id === found.column.id)
  const next = columns[flatIndex + direction]
  if (next === undefined) return content
  return moveWidget(content, id, next.id, direction === -1 ? next.widgets.length : 0)
}

export function setWidgetSettings(content: PageContent, id: string, settings: Settings): PageContent {
  return mapSections(content, (section) => ({
    ...section,
    columns: section.columns.map((column) => ({
      ...column,
      widgets: column.widgets.map((w) => (w.id === id ? { ...w, settings: { ...w.settings, ...settings } } : w)),
    })),
  }))
}

/** Show / hide a section or widget on one device. */
export function toggleHidden(content: PageContent, id: string, device: DeviceName): PageContent {
  const flip = (hidden: DeviceName[]) =>
    hidden.includes(device) ? hidden.filter((d) => d !== device) : [...hidden, device]
  return mapSections(content, (section) => {
    if (section.id === id) return { ...section, hidden_on: flip(section.hidden_on) }
    return {
      ...section,
      columns: section.columns.map((column) => ({
        ...column,
        widgets: column.widgets.map((w) => (w.id === id ? { ...w, hidden_on: flip(w.hidden_on) } : w)),
      })),
    }
  })
}

// ------------------------------------------------------------------ server errors

/**
 * Server validation errors (paths like content.sections.0.columns.1.widgets.2.settings.url)
 * grouped by the id of the section or widget they belong to, with the field path inside it.
 */
export function errorsById(content: PageContent, fields: Record<string, string[]>): Record<string, Record<string, string[]>> {
  const out: Record<string, Record<string, string[]>> = {}
  for (const [path, messages] of Object.entries(fields)) {
    const match = /^content\.sections\.(\d+)(?:\.columns\.(\d+)\.widgets\.(\d+))?(?:\.(.*))?$/.exec(path)
    if (match === null) continue
    const section = content.sections[Number(match[1])]
    if (section === undefined) continue
    let id = section.id
    if (match[2] !== undefined && match[3] !== undefined) {
      const widget = section.columns[Number(match[2])]?.widgets[Number(match[3])]
      if (widget === undefined) continue
      id = widget.id
    }
    const field = (match[4] ?? '').replace(/^settings\./, '')
    out[id] = { ...out[id], [field]: [...(out[id]?.[field] ?? []), ...messages] }
  }
  return out
}

// ------------------------------------------------------------------ undo / redo

export interface History {
  past: PageContent[]
  present: PageContent
  future: PageContent[]
}

export const HISTORY_LIMIT = 50

export function startHistory(content: PageContent): History {
  return { past: [], present: content, future: [] }
}

export function record(history: History, next: PageContent): History {
  if (next === history.present) return history
  return {
    past: [...history.past, history.present].slice(-HISTORY_LIMIT),
    present: next,
    future: [],
  }
}

export function undo(history: History): History {
  const previous = history.past[history.past.length - 1]
  if (previous === undefined) return history
  return { past: history.past.slice(0, -1), present: previous, future: [history.present, ...history.future] }
}

export function redo(history: History): History {
  const [next, ...rest] = history.future
  if (next === undefined) return history
  return { past: [...history.past, history.present], present: next, future: rest }
}
