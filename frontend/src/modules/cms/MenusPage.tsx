import { DndContext, KeyboardSensor, PointerSensor, closestCenter, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core'
import { SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import { useEffect, useId, useState } from 'react'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { Modal } from '../../shared/ui/Modal'
import { ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { getMenus, resetMenu, saveMenu, type MenuData, type MenuItem, type MenuLink } from './api'
import * as t from './menuTree'

type Location = 'header' | 'footer'

/**
 * Online store → Menus (Phase 06, CR-03). The main menu follows your product categories at every
 * level ("Product categories" item) plus your own links at any depth; the footer menu has two
 * levels. Saving changes the live menu (no draft, P6-D9).
 */
export function MenusPage() {
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.PAGES_MANAGE)
  const [data, setData] = useState<MenuData | null>(null)
  const [error, setError] = useState<ApiError | null>(null)
  const [location, setLocation] = useState<Location>('header')
  const [flat, setFlat] = useState<t.FlatItem[]>([])
  const [dirty, setDirty] = useState(false)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState<{ type: 'success' | 'danger'; text: string } | null>(null)
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [editing, setEditing] = useState<number | 'new' | null>(null)
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let active = true
    getMenus()
      .then((result) => {
        if (!active) return
        setData(result)
        setFlat(t.flatten(result.menus[location].items))
        setDirty(false)
        setError(null)
      })
      .catch((e: unknown) => {
        if (active) setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'The menus could not be loaded.'))
      })
    return () => {
      active = false
    }
  }, [location, reload])

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  )

  if (error !== null) return <ErrorState message={error.message} requestId={error.requestId} onRetry={() => setReload((n) => n + 1)} />
  if (data === null) return <LoadingState label="Loading menus…" />

  const menu = data.menus[location]
  const maxDepth = menu.max_depth
  const update = (next: t.FlatItem[]) => {
    setFlat(next)
    setDirty(true)
    setMessage(null)
  }
  const hasSource = flat.some((e) => e.item.link.kind === 'source')
  const categories = data.sources.find((s) => s.code === 'categories')

  const save = async () => {
    setBusy(true)
    setErrors({})
    try {
      const saved = await saveMenu(location, t.build(flat))
      setFlat(t.flatten(saved.items))
      setDirty(false)
      setData({ ...data, menus: { ...data.menus, [location]: saved } })
      setMessage({ type: 'success', text: 'Menu saved. Your storefront shows it now.' })
    } catch (e) {
      setErrors(fieldErrors(e))
      setMessage({ type: 'danger', text: e instanceof ApiError ? e.message : 'The menu could not be saved.' })
    } finally {
      setBusy(false)
    }
  }

  const reset = async () => {
    if (!window.confirm('Go back to the automatic menu (Home and Our stores)? Your items are removed.')) return
    setBusy(true)
    try {
      await resetMenu(location)
      setReload((n) => n + 1)
      setMessage({ type: 'success', text: 'The automatic menu is shown again.' })
    } finally {
      setBusy(false)
    }
  }

  const onDragEnd = (event: DragEndEvent) => {
    if (event.over === null) return
    const from = flat.findIndex((e) => e.key === event.active.id)
    const to = flat.findIndex((e) => e.key === event.over?.id)
    if (from >= 0 && to >= 0) update(t.dropBlock(flat, from, to, maxDepth))
  }

  return (
    <div>
      <h1 className="h3">Menus</h1>
      <ul className="nav nav-tabs mb-3" role="tablist">
        {(['header', 'footer'] as Location[]).map((loc) => (
          <li className="nav-item" key={loc} role="presentation">
            <button
              type="button"
              role="tab"
              className={`nav-link ${location === loc ? 'active' : ''}`}
              aria-selected={location === loc}
              onClick={() => {
                if (dirty && !window.confirm('Leave without saving your changes?')) return
                setLocation(loc)
                setMessage(null)
              }}
            >
              {data.menus[loc].name}
            </button>
          </li>
        ))}
      </ul>
      <p className="text-body-secondary">
        {location === 'header'
          ? 'Shown in your store header: a mega menu on computers and a menu you tap through level by level on phones. Any number of levels.'
          : 'Shown in your store footer. Top items with sub-items become columns (two levels).'}
      </p>
      {!menu.saved ? (
        <div className="alert alert-info">
          This menu isn't set up yet, so your storefront shows the automatic menu (Home{data.has_locations ? ' and Our stores' : ''}).
        </div>
      ) : null}
      {message !== null ? (
        <div className={`alert alert-${message.type}`} role={message.type === 'danger' ? 'alert' : 'status'}>
          {message.text}
        </div>
      ) : null}

      {flat.length === 0 ? (
        <p className="text-body-secondary">No items yet.</p>
      ) : (
        <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
          <SortableContext items={flat.map((e) => e.key)} strategy={verticalListSortingStrategy}>
            <ul className="list-unstyled mb-3" aria-label={menu.name}>
              {flat.map((entry, index) => (
                <MenuRow
                  key={entry.key}
                  entry={entry}
                  readOnly={!canManage}
                  errors={Object.entries(errors).filter(([path]) => path.startsWith(pathOf(flat, index))).flatMap(([, m]) => m)}
                  sourceAvailable={categories?.available ?? false}
                  canIndent={t.canIndent(flat, index, maxDepth)}
                  onEdit={() => setEditing(index)}
                  onUp={() => update(t.moveBlock(flat, index, -1))}
                  onDown={() => update(t.moveBlock(flat, index, 1))}
                  onIndent={() => update(t.indent(flat, index, maxDepth))}
                  onOutdent={() => update(t.outdent(flat, index))}
                  onRemove={() => update(t.removeBlock(flat, index))}
                />
              ))}
            </ul>
          </SortableContext>
        </DndContext>
      )}

      {canManage ? (
        <div className="d-flex flex-wrap gap-2">
          <button type="button" className="btn btn-outline-primary" onClick={() => setEditing('new')}>
            Add item
          </button>
          {location === 'header' && !hasSource ? (
            <button
              type="button"
              className="btn btn-outline-primary"
              onClick={() => update([t.newItem({ label: 'Product categories', link: { kind: 'source', source: 'categories' }, new_tab: false }), ...flat])}
            >
              Add product categories
            </button>
          ) : null}
          <span className="ms-auto" />
          {menu.saved ? (
            <button type="button" className="btn btn-outline-secondary" disabled={busy} onClick={() => void reset()}>
              Use the automatic menu
            </button>
          ) : null}
          <button type="button" className="btn btn-primary" disabled={busy || !dirty} onClick={() => void save()}>
            {busy ? 'Saving…' : 'Save menu'}
          </button>
        </div>
      ) : null}

      {editing !== null ? (
        <MenuItemDialog
          item={editing === 'new' ? null : (flat[editing]?.item ?? null)}
          data={data}
          onClose={() => setEditing(null)}
          onSave={(item) => {
            if (editing === 'new') update([...flat, t.newItem(item)])
            else update(flat.map((e, i) => (i === editing ? { ...e, item } : e)))
            setEditing(null)
          }}
        />
      ) : null}
    </div>
  )
}

/** Server error path prefix for the item at a flat index (items.0.children.2 …). */
function pathOf(flat: t.FlatItem[], index: number): string {
  const parts: number[] = []
  let depth = flat[index]?.depth ?? 0
  let i = index
  while (i >= 0) {
    const entry = flat[i]!
    if (entry.depth === depth) {
      let position = 0
      for (let j = i - 1; j >= 0 && flat[j]!.depth >= depth; j--) if (flat[j]!.depth === depth) position++
      parts.unshift(position)
      depth--
      if (depth < 0) break
    }
    i--
  }
  return `items.${parts.join('.children.')}`
}

interface MenuRowProps {
  entry: t.FlatItem
  readOnly: boolean
  errors: string[]
  sourceAvailable: boolean
  canIndent: boolean
  onEdit: () => void
  onUp: () => void
  onDown: () => void
  onIndent: () => void
  onOutdent: () => void
  onRemove: () => void
}

function describe(link: MenuLink): string {
  switch (link.kind) {
    case 'home':
      return 'Home page'
    case 'stores':
      return 'Our stores'
    case 'page':
      return 'Page'
    case 'url':
      return link.url
    case 'source':
      return 'All your product categories, at every level'
    default:
      return ''
  }
}

function MenuRow({ entry, readOnly, errors, sourceAvailable, canIndent, onEdit, onUp, onDown, onIndent, onOutdent, onRemove }: MenuRowProps) {
  const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition } = useSortable({ id: entry.key, disabled: readOnly })
  const source = entry.item.link.kind === 'source'
  const label = source ? 'Product categories' : entry.item.label
  return (
    <li
      ref={setNodeRef}
      style={{ transform: CSS.Transform.toString(transform), transition, marginLeft: `${entry.depth * 1.75}rem` }}
      className={`card mb-1 ${errors.length > 0 ? 'border-danger' : ''} ${source ? 'border-primary' : ''}`}
    >
      <div className="d-flex align-items-center gap-1 p-2">
        {!readOnly ? (
          <button type="button" ref={setActivatorNodeRef} className="btn btn-sm btn-light" aria-label={`Drag ${label}`} {...attributes} {...listeners}>
            ⠿
          </button>
        ) : null}
        <div className="me-auto">
          <div className="fw-semibold">
            {label} {entry.depth > 0 ? <span className="badge text-bg-light">Level {entry.depth + 1}</span> : null}
            {source && !sourceAvailable ? <span className="badge text-bg-warning ms-1">Appears once you have categories</span> : null}
            {entry.item.new_tab ? <span className="badge text-bg-light ms-1">New tab</span> : null}
          </div>
          <div className="small text-body-secondary">{describe(entry.item.link)}</div>
          {errors.length > 0 ? <div className="small text-danger">{errors.join(' ')}</div> : null}
        </div>
        {!readOnly ? (
          <div className="btn-group btn-group-sm" role="group" aria-label={`${label}: arrange`}>
            <button type="button" className="btn btn-outline-secondary" onClick={onUp} aria-label={`Move ${label} up`}>
              ↑
            </button>
            <button type="button" className="btn btn-outline-secondary" onClick={onDown} aria-label={`Move ${label} down`}>
              ↓
            </button>
            <button type="button" className="btn btn-outline-secondary" onClick={onOutdent} disabled={entry.depth === 0} aria-label={`Move ${label} one level out`}>
              ←
            </button>
            <button type="button" className="btn btn-outline-secondary" onClick={onIndent} disabled={!canIndent} aria-label={`Make ${label} a sub-item`}>
              →
            </button>
            {!source ? (
              <button type="button" className="btn btn-outline-secondary" onClick={onEdit}>
                Edit
              </button>
            ) : null}
            <button type="button" className="btn btn-outline-danger" onClick={onRemove} aria-label={`Remove ${label} and its sub-items`}>
              ×
            </button>
          </div>
        ) : null}
      </div>
    </li>
  )
}

interface MenuItemDialogProps {
  item: Omit<MenuItem, 'children'> | null
  data: MenuData
  onClose: () => void
  onSave: (item: Omit<MenuItem, 'children'>) => void
}

function MenuItemDialog({ item, data, onClose, onSave }: MenuItemDialogProps) {
  const id = useId()
  const [label, setLabel] = useState(item?.label ?? '')
  const [link, setLink] = useState<MenuLink>(item?.link ?? { kind: 'url', url: '' })
  const [newTab, setNewTab] = useState(item?.new_tab ?? false)
  const ok = label.trim() !== '' && (link.kind !== 'url' || link.url.trim() !== '') && (link.kind !== 'page' || link.page !== '')
  return (
    <Modal
      title={item === null ? 'Add menu item' : 'Edit menu item'}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
            Cancel
          </button>
          <button type="button" className="btn btn-primary" disabled={!ok} onClick={() => onSave({ label: label.trim(), link, new_tab: newTab })}>
            Done
          </button>
        </>
      }
    >
      <div className="mb-3">
        <label className="form-label" htmlFor={`${id}-label`}>
          Label
        </label>
        <input id={`${id}-label`} className="form-control" maxLength={80} value={label} onChange={(e) => setLabel(e.target.value)} />
      </div>
      <div className="mb-3">
        <label className="form-label" htmlFor={`${id}-kind`}>
          Goes to
        </label>
        <select
          id={`${id}-kind`}
          className="form-select"
          value={link.kind}
          onChange={(e) => {
            const kind = e.target.value
            if (kind === 'page') setLink({ kind, page: data.pages[0]?.uuid ?? '' })
            else if (kind === 'url') setLink({ kind, url: '' })
            else setLink({ kind: kind as 'home' | 'stores' })
          }}
        >
          <option value="page">One of my pages</option>
          <option value="home">Home page</option>
          {data.has_locations ? <option value="stores">Our stores</option> : null}
          <option value="url">Web address</option>
        </select>
      </div>
      {link.kind === 'page' ? (
        <div className="mb-3">
          <label className="form-label" htmlFor={`${id}-page`}>
            Page
          </label>
          <select id={`${id}-page`} className="form-select" value={link.page} onChange={(e) => setLink({ kind: 'page', page: e.target.value })}>
            {data.pages.map((p) => (
              <option key={p.uuid} value={p.uuid}>
                {p.title}
                {p.live ? '' : ' (not published: hidden until it is)'}
              </option>
            ))}
          </select>
        </div>
      ) : null}
      {link.kind === 'url' ? (
        <div className="mb-3">
          <label className="form-label" htmlFor={`${id}-url`}>
            Web address
          </label>
          <input id={`${id}-url`} className="form-control" placeholder="https://…, /pages/…, mailto: or tel:" value={link.url} onChange={(e) => setLink({ kind: 'url', url: e.target.value })} />
        </div>
      ) : null}
      <div className="form-check">
        <input id={`${id}-tab`} className="form-check-input" type="checkbox" checked={newTab} onChange={(e) => setNewTab(e.target.checked)} />
        <label className="form-check-label" htmlFor={`${id}-tab`}>
          Open in a new tab
        </label>
      </div>
    </Modal>
  )
}
