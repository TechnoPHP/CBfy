import { useCallback, useEffect, useState } from 'react'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { FormError } from '../../shared/ui/Form'
import { ErrorState, ForbiddenState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { discardDraft, getDraft, getLibrary, previewUrl, publishDraft, saveDraft, type Draft, type DraftChanges, type Library } from './api'
import { HistoryTab } from './HistoryTab'
import { LayoutSettingsTab } from './LayoutSettingsTab'
import { LayoutsTab } from './LayoutsTab'
import { ThemesTab } from './ThemesTab'
import { TryOnDialog } from './TryOnDialog'

type Tab = 'layouts' | 'themes' | 'settings' | 'history'

const TABS: { key: Tab; label: string }[] = [
  { key: 'layouts', label: 'Layout' },
  { key: 'themes', label: 'Theme (colors)' },
  { key: 'settings', label: 'Layout settings' },
  { key: 'history', label: 'History' },
]

export interface TryOn {
  title: string
  src: string
  /** Resolves false when saving failed (the dialog then stays open). */
  onUse?: () => Promise<boolean>
  useLabel?: string
}

/** What every tab gets. */
export interface DesignContext {
  library: Library
  draft: Draft
  canManage: boolean
  canPublish: boolean
  busy: boolean
  liveSrc: string
  /** Save draft changes (with the current revision); refreshes everything; errors are shown. */
  change: (changes: DraftChanges, success?: string) => Promise<boolean>
  /** Run any other action with the shared busy/error handling, then refresh. */
  run: (action: () => Promise<void>, success?: string) => Promise<boolean>
  tryOn: (preview: TryOn) => void
  fields: Record<string, string[]>
}

/**
 * Online store → Design (Phase 05). A layout is the page structure; a theme is a color
 * combination; together with the layout's settings they form the store's DESIGN. Every change
 * goes into the draft; Publish makes it live as a new version (history + rollback).
 */
export function DesignPage() {
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.DESIGN_MANAGE)
  const canPublish = can(PERMISSIONS.DESIGN_PUBLISH)
  const [library, setLibrary] = useState<Library | null>(null)
  const [draft, setDraft] = useState<Draft | null>(null)
  const [loadError, setLoadError] = useState<ApiError | null>(null)
  const [tab, setTab] = useState<Tab>('layouts')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})
  const [notice, setNotice] = useState<string | null>(null)
  const [preview, setPreview] = useState<TryOn | null>(null)
  const [publishing, setPublishing] = useState(false)
  const [note, setNote] = useState('')

  const reload = useCallback(async () => {
    const [lib, current] = await Promise.all([getLibrary(), getDraft()])
    setLibrary(lib)
    setDraft(current)
  }, [])

  useEffect(() => {
    let active = true
    Promise.all([getLibrary(), getDraft()])
      .then(([lib, current]) => {
        if (!active) return
        setLibrary(lib)
        setDraft(current)
      })
      .catch((e: unknown) => {
        if (active) setLoadError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'Could not load the design.'))
      })
    return () => {
      active = false
    }
  }, [])

  const run = useCallback(
    async (action: () => Promise<void>, success?: string): Promise<boolean> => {
      setBusy(true)
      setError(null)
      setFields({})
      setNotice(null)
      try {
        await action()
        await reload()
        if (success !== undefined) setNotice(success)
        return true
      } catch (e) {
        setFields(fieldErrors(e))
        if (e instanceof ApiError && e.status === 409) {
          setError('Someone else changed the draft design. The latest version is shown below; check it and try again.')
          await reload().catch(() => undefined)
        } else {
          setError(e instanceof ApiError ? e.message : 'The request failed.')
        }
        return false
      } finally {
        setBusy(false)
      }
    },
    [reload],
  )

  if (loadError?.status === 403) return <ForbiddenState />
  if (loadError !== null) return <ErrorState message={loadError.message} requestId={loadError.requestId} />
  if (library === null || draft === null) return <LoadingState label="Loading your store design…" />

  const change = (changes: DraftChanges, success = 'Saved to the draft. Preview it, then publish when ready.') =>
    run(async () => {
      await saveDraft(draft.revision, changes)
    }, success)

  const live = library.live
  const liveSrc = live.version !== null ? `/?preview_version=${live.version}` : previewUrl(live.layout_code, live.theme)
  const layoutName = (code: string) => library.layouts.find((l) => l.code === code)?.name ?? code
  const context: DesignContext = {
    library,
    draft,
    canManage,
    canPublish,
    busy,
    liveSrc,
    change,
    run,
    tryOn: setPreview,
    fields,
  }

  const publish = () =>
    run(async () => {
      await publishDraft(draft.revision, note.trim())
      setPublishing(false)
      setNote('')
    }, 'Published. Your storefront now shows this design.')

  return (
    <div>
      <h1 className="h4 mb-3">Store design</h1>

      <div className="row g-3 mb-3">
        <div className="col-md-6">
          <div className="card h-100">
            <div className="card-body">
              <h2 className="h6 text-body-secondary mb-2">Live on your storefront</h2>
              <p className="mb-1">
                <strong>{live.layout_name ?? layoutName(live.layout_code)}</strong> layout ·{' '}
                <strong>{live.theme.name}</strong> theme
              </p>
              <p className="small text-body-secondary mb-0">
                {live.version !== null
                  ? `Version ${live.version}, published ${live.published_at !== null ? new Date(live.published_at).toLocaleString() : ''}`
                  : 'Default design: nothing has been published yet.'}
              </p>
            </div>
          </div>
        </div>
        <div className="col-md-6">
          <div className="card h-100">
            <div className="card-body">
              <h2 className="h6 text-body-secondary mb-2">Draft</h2>
              <p className="mb-1">
                <strong>{layoutName(draft.layout_code)}</strong> layout · <strong>{draft.theme.name}</strong> theme{' '}
                {draft.has_changes ? (
                  <span className="badge text-bg-warning ms-1">Unpublished changes</span>
                ) : (
                  <span className="badge text-bg-success ms-1">Same as live</span>
                )}
              </p>
              {draft.problems.map((p) => (
                <p key={p} className="small text-danger mb-1">
                  {p}
                </p>
              ))}
              <div className="d-flex flex-wrap gap-2 mt-2">
                <a className="btn btn-sm btn-outline-primary" href="/?preview=draft" target="_blank" rel="noopener">
                  Preview draft in a new tab
                </a>
                {canManage && draft.has_changes ? (
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    disabled={busy}
                    onClick={() => {
                      if (window.confirm('Discard all unpublished changes and go back to the live design?')) {
                        void run(async () => {
                          await discardDraft()
                        }, 'Draft discarded.')
                      }
                    }}
                  >
                    Discard draft
                  </button>
                ) : null}
                {canPublish ? (
                  <button
                    type="button"
                    className="btn btn-sm btn-primary"
                    disabled={busy || draft.problems.length > 0 || (!draft.has_changes && live.version !== null)}
                    onClick={() => setPublishing(true)}
                  >
                    Publish…
                  </button>
                ) : null}
              </div>
            </div>
          </div>
        </div>
      </div>

      {publishing ? (
        <div className="alert alert-primary" role="dialog" aria-labelledby="publish-title">
          <h2 className="h6" id="publish-title">
            Publish the {layoutName(draft.layout_code)} layout with the {draft.theme.name} theme?
          </h2>
          <p className="small mb-2">Customers will see it straight away. You can roll back to the current version from History.</p>
          <label className="form-label small" htmlFor="publish-note">
            Note (optional)
          </label>
          <input id="publish-note" className="form-control form-control-sm mb-2" maxLength={255} value={note} onChange={(e) => setNote(e.target.value)} />
          <div className="d-flex gap-2">
            <button type="button" className="btn btn-sm btn-primary" disabled={busy} onClick={() => void publish()}>
              {busy ? 'Publishing…' : 'Publish now'}
            </button>
            <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setPublishing(false)}>
              Cancel
            </button>
          </div>
        </div>
      ) : null}

      {notice !== null ? (
        <div className="alert alert-success" role="status">
          {notice}
        </div>
      ) : null}
      <FormError message={error} fields={fields} />
      {!canManage ? <p className="small text-body-secondary">You can look at the design but not change it.</p> : null}

      <ul className="nav nav-tabs mb-3" role="tablist">
        {TABS.map((t) => (
          <li className="nav-item" key={t.key} role="presentation">
            <button
              type="button"
              role="tab"
              id={`design-tab-${t.key}`}
              aria-selected={tab === t.key}
              aria-controls={`design-panel-${t.key}`}
              className={`nav-link ${tab === t.key ? 'active' : ''}`}
              onClick={() => setTab(t.key)}
            >
              {t.label}
            </button>
          </li>
        ))}
      </ul>
      <div role="tabpanel" id={`design-panel-${tab}`} aria-labelledby={`design-tab-${tab}`}>
        {tab === 'layouts' ? <LayoutsTab {...context} /> : null}
        {tab === 'themes' ? <ThemesTab {...context} /> : null}
        {tab === 'settings' ? <LayoutSettingsTab key={`${draft.layout_code}-${draft.revision}`} {...context} /> : null}
        {tab === 'history' ? <HistoryTab {...context} /> : null}
      </div>

      {preview !== null ? (
        <TryOnDialog
          title={preview.title}
          src={preview.src}
          liveSrc={liveSrc}
          busy={busy}
          useLabel={preview.useLabel}
          onUse={
            preview.onUse !== undefined
              ? () => {
                  void preview.onUse?.().then((ok) => {
                    if (ok) setPreview(null)
                  })
                }
              : undefined
          }
          onClose={() => setPreview(null)}
        />
      ) : null}
    </div>
  )
}
