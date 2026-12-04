import {
  DndContext,
  KeyboardSensor,
  PointerSensor,
  closestCenter,
  useSensor,
  useSensors,
  type DragEndEvent,
} from '@dnd-kit/core'
import { sortableKeyboardCoordinates } from '@dnd-kit/sortable'
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { ErrorState, ForbiddenState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { DEVICES, type Device } from '../design/devices'
import { PreviewFrame } from '../design/PreviewFrame'
import {
  archivePage,
  discardChanges,
  getMedia,
  getPage,
  getWidgetLibrary,
  pagePreviewUrl,
  publishPage,
  restorePage,
  savePage,
  unpublishPage,
  type MediaItem,
  type Page,
  type PageChanges,
  type PageContent,
  type Settings,
  type WidgetDefinition,
  type WidgetLibrary,
} from './api'
import * as b from './builder'
import { BuilderCanvas, LibraryItem, type Selection } from './BuilderCanvas'
import type { FieldEnv } from './FieldInput'
import { when } from './format'
import { ArchiveDialog, PageSettingsDialog, PublishDialog, VersionsDialog } from './PageDialogs'
import { SettingsPanel } from './SettingsPanel'

const AUTOSAVE_MS = 1500

type SaveState = 'saved' | 'pending' | 'saving' | 'error' | 'conflict'

/** Image ids a widget's or section's settings refer to (for thumbnails). */
function imageIds(value: unknown, key = '', out: Set<number> = new Set()): Set<number> {
  if (typeof value === 'number' && ['image', 'photo', 'background_image', 'images'].includes(key)) out.add(value)
  else if (Array.isArray(value)) value.forEach((v) => imageIds(v, key, out))
  else if (value !== null && typeof value === 'object') {
    for (const [k, v] of Object.entries(value)) imageIds(v, k, out)
  }
  return out
}

const STATE_BADGE: Record<string, [string, string]> = {
  draft: ['Draft', 'text-bg-secondary'],
  published: ['Published', 'text-bg-success'],
  changes: ['Changes not published', 'text-bg-warning'],
  scheduled: ['Scheduled', 'text-bg-info'],
  archived: ['Archived', 'text-bg-dark'],
}

/**
 * Online store → Pages → (page): the page builder (Phase 06, plan §13).
 *
 * Left: widget library. Middle: the page structure (sections → columns → widgets), or the live
 * preview at Phone / Tablet / Desktop. Right: settings of what is selected. The draft is saved
 * automatically (revision-locked); Publish / Schedule makes it live; Versions holds the history.
 */
export function PageEditor() {
  const { uuid = '' } = useParams()
  const navigate = useNavigate()
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.PAGES_MANAGE)
  const canPublish = can(PERMISSIONS.PAGES_PUBLISH)
  const canManageMedia = can(PERMISSIONS.MEDIA_MANAGE)

  const [page, setPage] = useState<Page | null>(null)
  const [library, setLibrary] = useState<WidgetLibrary | null>(null)
  const [loadError, setLoadError] = useState<ApiError | null>(null)
  const [history, setHistory] = useState<b.History | null>(null)
  const [selection, setSelection] = useState<Selection | null>(null)
  const [savedJson, setSavedJson] = useState('')
  const [saving, setSaving] = useState(false)
  const [failedJson, setFailedJson] = useState<string | null>(null)
  const [conflict, setConflict] = useState(false)
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [message, setMessage] = useState<{ type: 'success' | 'danger'; text: string } | null>(null)
  const [view, setView] = useState<'build' | 'preview'>('build')
  const [device, setDevice] = useState<Device>('desktop')
  const [dialog, setDialog] = useState<'settings' | 'publish' | 'versions' | 'archive' | null>(null)
  const [busy, setBusy] = useState(false)
  const [media, setMedia] = useState<Record<number, MediaItem>>({})
  const [search, setSearch] = useState('')

  const revision = useRef(0)
  const realUuid = page?.uuid ?? ''
  const readOnly = !canManage || page?.status === 'archived'

  /**
   * Take a page from the server. After an autosave the local content stays as it is (the server's
   * normalised copy would otherwise look like a new change); after loads and actions the server's
   * content replaces the editor's (and its undo history).
   */
  const adopt = useCallback((next: Page, resetHistory: boolean, sentJson?: string) => {
    setPage(next)
    revision.current = next.draft.revision
    if (resetHistory) {
      setHistory(b.startHistory(next.draft.content))
      setSavedJson(JSON.stringify(next.draft.content))
    } else if (sentJson !== undefined) {
      setSavedJson(sentJson)
    }
  }, [])

  useEffect(() => {
    let active = true
    Promise.all([getPage(uuid), getWidgetLibrary()])
      .then(([loaded, widgets]) => {
        if (!active) return
        setLibrary(widgets)
        adopt(loaded, true)
        if (uuid === 'home') navigate(`/pages/${loaded.uuid}`, { replace: true })
      })
      .catch((e: unknown) => {
        if (active) setLoadError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'The page could not be loaded.'))
      })
    return () => {
      active = false
    }
    // uuid "home" is replaced by the real uuid once loaded; don't load twice.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const content = history?.present ?? null

  // Thumbnails of images the page uses.
  useEffect(() => {
    if (content === null) return
    const ids = imageIds(content.sections)
    if (typeof page?.draft.featured_media_id === 'number') ids.add(page.draft.featured_media_id)
    const missing = [...ids].filter((id) => media[id] === undefined)
    if (missing.length === 0) return
    let active = true
    Promise.all(missing.map((id) => getMedia(id).catch(() => null))).then((items) => {
      if (!active) return
      setMedia((current) => {
        const next = { ...current }
        for (const item of items) if (item !== null) next[item.id] = item
        return next
      })
    })
    return () => {
      active = false
    }
  }, [content, media, page?.draft.featured_media_id])

  // Autosave the content (debounced, one save at a time, revision-locked). A version the server
  // refused (422) is not sent again until it changes.
  const json = useMemo(() => (content === null ? '' : JSON.stringify(content)), [content])
  const dirty = content !== null && json !== savedJson
  useEffect(() => {
    if (!dirty || readOnly || conflict || saving || json === failedJson || realUuid === '') return
    const timer = window.setTimeout(() => {
      setSaving(true)
      savePage(realUuid, revision.current, { content: JSON.parse(json) as PageContent })
        .then((next) => {
          adopt(next, false, json)
          setErrors({})
          setFailedJson(null)
        })
        .catch((e: unknown) => {
          if (e instanceof ApiError && e.status === 409) {
            setConflict(true)
            return
          }
          setErrors(fieldErrors(e))
          setFailedJson(json)
        })
        .finally(() => setSaving(false))
    }, AUTOSAVE_MS)
    return () => window.clearTimeout(timer)
  }, [dirty, json, readOnly, conflict, saving, failedJson, realUuid, adopt])
  const saveState: SaveState = conflict
    ? 'conflict'
    : saving
      ? 'saving'
      : json === failedJson
        ? 'error'
        : dirty
          ? 'pending'
          : 'saved'

  const definitions = useMemo(
    () => Object.fromEntries((library?.widgets ?? []).map((w) => [w.type, w])) as Record<string, WidgetDefinition>,
    [library],
  )

  const errorMap = useMemo(() => (content === null ? {} : b.errorsById(content, errors)), [content, errors])
  const errorIds = useMemo(() => new Set(Object.keys(errorMap)), [errorMap])

  const change = useCallback((next: PageContent) => {
    setHistory((h) => (h === null ? h : b.record(h, next)))
  }, [])

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  )

  if (loadError !== null) {
    if (loadError.status === 403) return <ForbiddenState />
    return <ErrorState message={loadError.message} requestId={loadError.requestId} onRetry={() => window.location.reload()} />
  }
  if (page === null || library === null || content === null || history === null) return <LoadingState label="Loading the page builder…" />

  const env: FieldEnv = {
    library,
    media,
    rememberMedia: (items) => setMedia((m) => ({ ...m, ...Object.fromEntries(items.map((i) => [i.id, i])) })),
    canManage: canManageMedia,
    readOnly,
  }

  const addWidget = (definition: WidgetDefinition, target?: { columnId: string; index?: number }) => {
    if (b.widgetCount(content) >= library.limits.widgets) {
      setMessage({ type: 'danger', text: `A page can have at most ${library.limits.widgets} widgets.` })
      return
    }
    let columnId = target?.columnId
    if (columnId === undefined && selection !== null) {
      // Next to the selected widget, or into the selected section's first column.
      if (selection.kind === 'widget') columnId = b.findWidget(content, selection.id)?.column.id
      else columnId = content.sections.find((s) => s.id === selection.id)?.columns[0]?.id
    }
    const index = target?.index ?? (selection?.kind === 'widget' && columnId !== undefined
      ? (b.findWidget(content, selection.id)?.widgetIndex ?? -1) + 1
      : undefined)
    const result = b.addWidget(
      content,
      definition.type,
      b.defaultSettings(definition.fields),
      columnId === undefined ? undefined : { columnId, ...(index === undefined ? {} : { index }) },
    )
    change(result.content)
    setSelection({ kind: 'widget', id: result.id })
  }

  const onDragEnd = (event: DragEndEvent) => {
    const active = String(event.active.id)
    const over = event.over ? String(event.over.id) : null
    if (over === null || active === over) return
    const [activeKind, activeId = ''] = active.split(':')
    const [overKind, overId = ''] = over.split(':')
    if (activeKind === 'section' && overKind === 'section') {
      change(b.moveSection(content, activeId, content.sections.findIndex((s) => s.id === overId)))
      return
    }
    let target: { columnId: string; index: number } | null = null
    if (overKind === 'widget') {
      const found = b.findWidget(content, overId)
      if (found) target = { columnId: found.column.id, index: found.widgetIndex }
    } else if (overKind === 'column') {
      const column = content.sections.flatMap((s) => s.columns).find((c) => c.id === overId)
      if (column) target = { columnId: overId, index: column.widgets.length }
    }
    if (target === null) return
    if (activeKind === 'widget') {
      change(b.moveWidget(content, activeId, target.columnId, target.index))
    } else if (activeKind === 'library') {
      const definition = definitions[activeId]
      if (definition) addWidget(definition, target)
    }
  }

  const run = async (action: () => Promise<Page>, success: string) => {
    setBusy(true)
    setMessage(null)
    try {
      const next = await action()
      adopt(next, true)
      setFailedJson(null)
      setErrors({})
      setMessage({ type: 'success', text: success })
      return true
    } catch (e) {
      setErrors(fieldErrors(e))
      setMessage({ type: 'danger', text: e instanceof ApiError ? e.message : 'That did not work.' })
      return false
    } finally {
      setBusy(false)
    }
  }

  const saveSettings = async (changes: PageChanges): Promise<Record<string, string[]> | null> => {
    try {
      const next = await savePage(page.uuid, revision.current, changes)
      adopt(next, false)
      setMessage({ type: 'success', text: 'Page settings saved to the draft.' })
      return null
    } catch (e) {
      if (e instanceof ApiError && e.status === 409) setConflict(true)
      return fieldErrors(e)
    }
  }

  const [badgeText, badgeClass] = STATE_BADGE[page.state] ?? ['', '']
  const libraryByCategory = Object.entries(library.categories).map(([key, label]) => ({
    key,
    label,
    widgets: library.widgets.filter(
      (w) => w.category === key && (search === '' || `${w.name} ${w.description}`.toLowerCase().includes(search.toLowerCase())),
    ),
  }))
  const saveLabel: Record<SaveState, string> = {
    saved: page.draft.modified ? `Draft saved ${when(page.draft.modified)}` : 'No changes yet',
    pending: 'Unsaved changes…',
    saving: 'Saving…',
    error: 'Not saved: fix the highlighted problems',
    conflict: 'Someone else changed this page',
  }

  return (
    <div>
      <div className="d-flex flex-wrap align-items-center gap-2 mb-3">
        <Link to="/pages" className="btn btn-sm btn-link px-0">
          ← Pages
        </Link>
        <h1 className="h4 mb-0">{page.draft.title}</h1>
        <span className={`badge ${badgeClass}`}>{badgeText}</span>
        {page.scheduled.length > 0 ? (
          <span className="small text-body-secondary">Scheduled for {when(page.scheduled[0]?.go_live_at ?? null)}</span>
        ) : null}
        <span className={`small ms-auto ${saveState === 'error' || saveState === 'conflict' ? 'text-danger' : 'text-body-secondary'}`} role="status" aria-live="polite">
          {saveLabel[saveState]}
        </span>
      </div>

      <div className="d-flex flex-wrap gap-2 mb-3" role="toolbar" aria-label="Page actions">
        <div className="btn-group btn-group-sm" role="group" aria-label="View">
          <button type="button" className={`btn ${view === 'build' ? 'btn-primary' : 'btn-outline-primary'}`} aria-pressed={view === 'build'} onClick={() => setView('build')}>
            Build
          </button>
          <button type="button" className={`btn ${view === 'preview' ? 'btn-primary' : 'btn-outline-primary'}`} aria-pressed={view === 'preview'} onClick={() => setView('preview')}>
            Preview
          </button>
        </div>
        {!readOnly ? (
          <div className="btn-group btn-group-sm" role="group" aria-label="Undo and redo">
            <button type="button" className="btn btn-outline-secondary" disabled={history.past.length === 0} onClick={() => setHistory(b.undo(history))}>
              Undo
            </button>
            <button type="button" className="btn btn-outline-secondary" disabled={history.future.length === 0} onClick={() => setHistory(b.redo(history))}>
              Redo
            </button>
          </div>
        ) : null}
        <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setDialog('settings')}>
          Page settings
        </button>
        <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setDialog('versions')}>
          Versions
        </button>
        <a className="btn btn-sm btn-outline-secondary" href={pagePreviewUrl(page.uuid)} target="_blank" rel="noopener">
          Open preview
        </a>
        {page.live !== null ? (
          <a className="btn btn-sm btn-outline-secondary" href={page.live.url} target="_blank" rel="noopener">
            View live
          </a>
        ) : null}
        <span className="ms-auto" />
        {canManage && page.has_changes && page.status === 'active' ? (
          <button
            type="button"
            className="btn btn-sm btn-outline-danger"
            disabled={busy}
            onClick={() => {
              if (window.confirm('Discard your changes and go back to the published version?')) {
                void run(() => discardChanges(page.uuid), 'Changes discarded.')
              }
            }}
          >
            Discard changes
          </button>
        ) : null}
        {canPublish && page.live !== null && page.status === 'active' ? (
          <button
            type="button"
            className="btn btn-sm btn-outline-secondary"
            disabled={busy}
            onClick={() => {
              const text = page.is_home
                ? 'Unpublish the home page? Your layout\'s built-in home page is shown instead.'
                : 'Take this page off the storefront? Its address shows "page not found" until you publish again.'
              if (window.confirm(text)) void run(() => unpublishPage(page.uuid), 'The page is no longer published.')
            }}
          >
            Unpublish
          </button>
        ) : null}
        {canManage && !page.is_home && page.status === 'active' ? (
          <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setDialog('archive')}>
            Archive
          </button>
        ) : null}
        {canManage && page.status === 'archived' ? (
          <button type="button" className="btn btn-sm btn-primary" disabled={busy} onClick={() => void run(() => restorePage(page.uuid), 'Restored as an unpublished draft.')}>
            Restore
          </button>
        ) : null}
        {canPublish && page.status === 'active' ? (
          <button
            type="button"
            className="btn btn-sm btn-success"
            disabled={busy || saveState === 'pending' || saveState === 'saving' || saveState === 'conflict'}
            onClick={() => setDialog('publish')}
          >
            Publish…
          </button>
        ) : null}
      </div>

      {saveState === 'conflict' ? (
        <div className="alert alert-warning d-flex align-items-center gap-2" role="alert">
          <span className="me-auto">Someone else changed this page. Reload to see their changes (your latest edits are not saved).</span>
          <button type="button" className="btn btn-sm btn-warning" onClick={() => window.location.reload()}>
            Reload
          </button>
        </div>
      ) : null}
      {page.status === 'archived' ? (
        <div className="alert alert-secondary">This page is archived. Restore it to change it.</div>
      ) : null}
      {message !== null ? (
        <div className={`alert alert-${message.type} alert-dismissible`} role={message.type === 'danger' ? 'alert' : 'status'}>
          {message.text}
          <button type="button" className="btn-close" aria-label="Dismiss" onClick={() => setMessage(null)} />
        </div>
      ) : null}

      {view === 'preview' ? (
        <section aria-label="Live preview">
          <div className="btn-group btn-group-sm mb-2" role="group" aria-label="Screen size">
            {(Object.keys(DEVICES) as Device[]).map((d) => (
              <button key={d} type="button" className={`btn ${device === d ? 'btn-primary' : 'btn-outline-primary'}`} aria-pressed={device === d} onClick={() => setDevice(d)}>
                {DEVICES[d].label}
              </button>
            ))}
          </div>
          <p className="small text-body-secondary">The saved draft as customers would see it (refreshes after each save).</p>
          <PreviewFrame src={pagePreviewUrl(page.uuid, undefined, page.draft.revision)} title={`Preview of ${page.draft.title}`} device={device} />
        </section>
      ) : (
        <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
          <div className="row g-3">
            {!readOnly ? (
              <aside className="col-lg-3 col-xl-2" aria-label="Widget library">
                <h2 className="h6">Add widgets</h2>
                <label className="visually-hidden" htmlFor="widget-search">
                  Search widgets
                </label>
                <input id="widget-search" type="search" className="form-control form-control-sm mb-2" placeholder="Search widgets" value={search} onChange={(e) => setSearch(e.target.value)} />
                {libraryByCategory.map((category) =>
                  category.widgets.length === 0 ? null : (
                    <div key={category.key} className="mb-3">
                      <h3 className="small text-uppercase text-body-secondary fw-semibold">{category.label}</h3>
                      <ul className="list-unstyled mb-0">
                        {category.widgets.map((definition) => (
                          <LibraryItem key={definition.type} definition={definition} disabled={readOnly} onAdd={() => addWidget(definition)} />
                        ))}
                      </ul>
                    </div>
                  ),
                )}
              </aside>
            ) : null}
            <div className={readOnly ? 'col-lg-8' : 'col-lg-5 col-xl-6'}>
              {content.sections.length === 0 ? (
                <div className="text-center text-body-secondary border rounded p-4 mb-2">
                  <p className="mb-2">This page is empty.</p>
                  {!readOnly ? <p className="small mb-0">Add a widget from the library, or add a section below.</p> : null}
                </div>
              ) : null}
              <BuilderCanvas
                content={content}
                definitions={definitions}
                selection={selection}
                errorIds={errorIds}
                readOnly={readOnly}
                actions={{
                  select: setSelection,
                  moveSection: (id, direction) =>
                    change(b.moveSection(content, id, content.sections.findIndex((s) => s.id === id) + direction)),
                  duplicateSection: (id) => {
                    const result = b.duplicateSection(content, id)
                    change(result.content)
                    setSelection({ kind: 'section', id: result.id })
                  },
                  removeSection: (id) => {
                    if (window.confirm('Delete this section and its widgets? (Undo brings it back.)')) {
                      change(b.removeSection(content, id))
                      setSelection(null)
                    }
                  },
                  nudgeWidget: (id, direction) => change(b.nudgeWidget(content, id, direction)),
                  duplicateWidget: (id) => {
                    const result = b.duplicateWidget(content, id)
                    change(result.content)
                    setSelection({ kind: 'widget', id: result.id })
                  },
                  removeWidget: (id) => {
                    change(b.removeWidget(content, id))
                    setSelection(null)
                  },
                  addSectionAfter: (index) => {
                    if (content.sections.length >= library.limits.sections) return
                    const result = b.addSection(content, index)
                    change(result.content)
                    setSelection({ kind: 'section', id: result.id })
                  },
                }}
              />
            </div>
            <aside className={readOnly ? 'col-lg-4' : 'col-lg-4 col-xl-4'} aria-label="Settings">
              <div className="card">
                <div className="card-body">
                  <SettingsPanel
                    content={content}
                    selection={selection}
                    definitions={definitions}
                    env={env}
                    errors={selection === null ? {} : (errorMap[selection.id] ?? {})}
                    onWidgetChange={(id, settings: Settings) => change(b.setWidgetSettings(content, id, settings))}
                    onSectionChange={(id, settings: Settings) => change(b.setSectionSettings(content, id, settings))}
                    onColumns={(id, preset) => change(b.setColumns(content, id, preset))}
                    onToggleHidden={(id, d) => change(b.toggleHidden(content, id, d))}
                  />
                </div>
              </div>
            </aside>
          </div>
        </DndContext>
      )}

      {dialog === 'settings' ? (
        <PageSettingsDialog page={page} library={library} env={env} onClose={() => setDialog(null)} onSave={saveSettings} />
      ) : null}
      {dialog === 'publish' ? (
        <PublishDialog
          page={page}
          busy={busy}
          onClose={() => setDialog(null)}
          onPublish={(goLiveAt, note) => {
            void run(
              () => publishPage(page.uuid, revision.current, goLiveAt, note),
              goLiveAt === null ? 'Published. Customers see it now.' : `Scheduled for ${when(goLiveAt)}.`,
            ).then((done) => {
              if (done) setDialog(null)
            })
          }}
        />
      ) : null}
      {dialog === 'versions' ? (
        <VersionsDialog
          page={page}
          canManage={canManage}
          canPublish={canPublish}
          onClose={() => setDialog(null)}
          onChanged={(next) => {
            adopt(next, true)
            setMessage({ type: 'success', text: 'Done.' })
          }}
        />
      ) : null}
      {dialog === 'archive' ? (
        <ArchiveDialog
          busy={busy}
          onClose={() => setDialog(null)}
          onArchive={async (action, to) => {
            const next = await archivePage(page.uuid, action, to)
            adopt(next, true)
            setDialog(null)
            setMessage({ type: 'success', text: 'The page is archived.' })
          }}
        />
      ) : null}
    </div>
  )
}
