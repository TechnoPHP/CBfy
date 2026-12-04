import { useEffect, useId, useState } from 'react'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { FormError } from '../../shared/ui/Form'
import { Modal } from '../../shared/ui/Modal'
import { LoadingState } from '../../shared/ui/StateViews'
import {
  cancelSchedule,
  listVersions,
  loadVersion,
  pagePreviewUrl,
  rollbackVersion,
  type Page,
  type PageChanges,
  type PageVersion,
  type WidgetLibrary,
} from './api'
import { FieldInput, type FieldEnv } from './FieldInput'
import { when } from './format'

// ------------------------------------------------------------------ page settings

interface PageSettingsDialogProps {
  page: Page
  library: WidgetLibrary
  env: FieldEnv
  onClose: () => void
  onSave: (changes: PageChanges) => Promise<Record<string, string[]> | null>
}

/** Title, address, template, SEO and featured image (saved to the draft). */
export function PageSettingsDialog({ page, library, env, onClose, onSave }: PageSettingsDialogProps) {
  const id = useId()
  const [values, setValues] = useState({
    title: page.draft.title,
    slug: page.draft.slug ?? '',
    template: page.draft.template,
    seo_title: page.draft.seo_title,
    seo_description: page.draft.seo_description,
    noindex: page.draft.noindex,
    featured_media_id: page.draft.featured_media_id,
  })
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [busy, setBusy] = useState(false)
  const set = (key: keyof typeof values, value: unknown) => setValues((v) => ({ ...v, [key]: value }))

  const save = async () => {
    setBusy(true)
    const changes: PageChanges = { ...values, slug: page.is_home ? null : values.slug }
    const result = await onSave(changes)
    setBusy(false)
    if (result === null) onClose()
    else setErrors(result)
  }

  const input = (key: 'title' | 'slug' | 'seo_title' | 'seo_description', label: string, max: number, hint?: string) => (
    <div className="mb-3">
      <label className="form-label" htmlFor={`${id}-${key}`}>
        {label}
      </label>
      {key === 'slug' ? (
        <div className="input-group">
          <span className="input-group-text">/pages/</span>
          <input
            id={`${id}-${key}`}
            className={`form-control${errors[key] ? ' is-invalid' : ''}`}
            value={values[key]}
            maxLength={max}
            readOnly={env.readOnly}
            onChange={(e) => set(key, e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'))}
          />
        </div>
      ) : (
        <input
          id={`${id}-${key}`}
          className={`form-control${errors[key] ? ' is-invalid' : ''}`}
          value={values[key]}
          maxLength={max}
          readOnly={env.readOnly}
          onChange={(e) => set(key, e.target.value)}
        />
      )}
      {hint ? <div className="form-text">{hint}</div> : null}
      {errors[key] ? <div className="invalid-feedback d-block">{errors[key].join(' ')}</div> : null}
    </div>
  )

  return (
    <Modal
      title="Page settings"
      size="lg"
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
            Cancel
          </button>
          {!env.readOnly ? (
            <button type="button" className="btn btn-primary" disabled={busy} onClick={() => void save()}>
              {busy ? 'Saving…' : 'Save to draft'}
            </button>
          ) : null}
        </>
      }
    >
      <FormError message={Object.keys(errors).length > 0 ? 'Please check the highlighted fields.' : null} fields={errors} />
      {input('title', 'Title', 120)}
      {page.is_home ? (
        <p className="small text-body-secondary">The home page is your store's address (/), so it has no address of its own.</p>
      ) : (
        input('slug', 'Address', 120, 'Changing the address of a published page redirects the old address automatically.')
      )}
      <div className="mb-3">
        <label className="form-label" htmlFor={`${id}-template`}>
          Template
        </label>
        <select
          id={`${id}-template`}
          className="form-select"
          value={values.template}
          disabled={env.readOnly}
          onChange={(e) => set('template', e.target.value)}
        >
          {Object.entries(library.templates).map(([key, label]) => (
            <option key={key} value={key}>
              {label}
            </option>
          ))}
        </select>
      </div>
      <h3 className="h6 mt-4">Search engines and sharing</h3>
      {input('seo_title', 'Title in search results', 70, 'Leave empty to use the page title.')}
      {input('seo_description', 'Description in search results', 320)}
      <div className="form-check form-switch mb-3">
        <input
          id={`${id}-noindex`}
          className="form-check-input"
          type="checkbox"
          role="switch"
          checked={values.noindex}
          disabled={env.readOnly}
          onChange={(e) => set('noindex', e.target.checked)}
        />
        <label className="form-check-label" htmlFor={`${id}-noindex`}>
          Hide this page from search engines
        </label>
      </div>
      <FieldInput
        name="featured_media_id"
        field={{ type: 'media', label: 'Image when shared on social media', default: null }}
        value={values.featured_media_id}
        env={env}
        errors={errors.featured_media_id}
        onChange={(value) => set('featured_media_id', value)}
      />
    </Modal>
  )
}

// ------------------------------------------------------------------ publish

interface PublishDialogProps {
  page: Page
  busy: boolean
  onClose: () => void
  onPublish: (goLiveAt: string | null, note: string) => void
}

/** Publish now or at a chosen time (the storefront switches by itself, P6-D7). */
export function PublishDialog({ page, busy, onClose, onPublish }: PublishDialogProps) {
  const id = useId()
  const [mode, setMode] = useState<'now' | 'later'>('now')
  const [at, setAt] = useState('')
  const [note, setNote] = useState('')
  // A browser datetime-local value is in the admin's local time: send it as an absolute time.
  const goLiveAt = mode === 'later' && at !== '' ? new Date(at).toISOString() : null
  return (
    <Modal
      title={`Publish "${page.draft.title}"`}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
            Cancel
          </button>
          <button
            type="button"
            className="btn btn-primary"
            disabled={busy || (mode === 'later' && at === '')}
            onClick={() => onPublish(goLiveAt, note)}
          >
            {busy ? 'Publishing…' : mode === 'now' ? 'Publish now' : 'Schedule'}
          </button>
        </>
      }
    >
      <fieldset className="mb-3">
        <legend className="form-label fs-6">When</legend>
        <div className="form-check">
          <input className="form-check-input" type="radio" id={`${id}-now`} checked={mode === 'now'} onChange={() => setMode('now')} />
          <label className="form-check-label" htmlFor={`${id}-now`}>
            Now
          </label>
        </div>
        <div className="form-check">
          <input className="form-check-input" type="radio" id={`${id}-later`} checked={mode === 'later'} onChange={() => setMode('later')} />
          <label className="form-check-label" htmlFor={`${id}-later`}>
            At a later time
          </label>
        </div>
      </fieldset>
      {mode === 'later' ? (
        <div className="mb-3">
          <label className="form-label" htmlFor={`${id}-at`}>
            Go live at (your local time)
          </label>
          <input id={`${id}-at`} className="form-control" type="datetime-local" value={at} onChange={(e) => setAt(e.target.value)} />
          <div className="form-text">Until then customers keep seeing the current version.</div>
        </div>
      ) : null}
      <div className="mb-0">
        <label className="form-label" htmlFor={`${id}-note`}>
          Note for the history (optional)
        </label>
        <input id={`${id}-note`} className="form-control" maxLength={255} value={note} onChange={(e) => setNote(e.target.value)} />
      </div>
    </Modal>
  )
}

// ------------------------------------------------------------------ versions

const STATE_LABEL: Record<PageVersion['state'], string> = {
  live: 'Live',
  scheduled: 'Scheduled',
  old: 'Earlier',
  cancelled: 'Cancelled',
}

interface VersionsDialogProps {
  page: Page
  canManage: boolean
  canPublish: boolean
  onClose: () => void
  onChanged: (page: Page) => void
}

/** History: preview, load into the editor, roll back, cancel a scheduled version. */
export function VersionsDialog({ page, canManage, canPublish, onClose, onChanged }: VersionsDialogProps) {
  const [versions, setVersions] = useState<PageVersion[] | null>(null)
  const [message, setMessage] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let active = true
    listVersions(page.uuid)
      .then((list) => {
        if (active) setVersions(list)
      })
      .catch((e: unknown) => {
        if (active) setMessage(e instanceof ApiError ? e.message : 'The history could not be loaded.')
      })
    return () => {
      active = false
    }
  }, [page.uuid, reload])

  const run = async (action: () => Promise<Page>) => {
    setBusy(true)
    setMessage(null)
    try {
      onChanged(await action())
      setReload((n) => n + 1)
    } catch (e) {
      setMessage(e instanceof ApiError ? e.message : 'That did not work.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal title="Versions" size="lg" onClose={onClose}>
      {message !== null ? (
        <div className="alert alert-danger" role="alert">
          {message}
        </div>
      ) : null}
      {versions === null ? (
        <LoadingState label="Loading versions…" />
      ) : versions.length === 0 ? (
        <p className="text-body-secondary">Not published yet.</p>
      ) : (
        <table className="table table-sm align-middle">
          <thead>
            <tr>
              <th scope="col">Version</th>
              <th scope="col">Goes / went live</th>
              <th scope="col">By</th>
              <th scope="col">
                <span className="visually-hidden">Actions</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {versions.map((v) => (
              <tr key={v.version}>
                <td>
                  {v.version} <span className={`badge ${v.state === 'live' ? 'text-bg-success' : v.state === 'scheduled' ? 'text-bg-info' : 'text-bg-light'}`}>{STATE_LABEL[v.state]}</span>
                  {v.source === 'rollback' ? <div className="small text-body-secondary">Copy of version {v.rolled_back_from}</div> : null}
                  {v.source === 'unpublish' ? <div className="small text-body-secondary">Taken off the storefront</div> : null}
                  {v.note ? <div className="small">{v.note}</div> : null}
                </td>
                <td className="small">{when(v.go_live_at)}</td>
                <td className="small">{v.published_by_name ?? ''}</td>
                <td className="text-end">
                  {v.source !== 'unpublish' ? (
                    <div className="btn-group btn-group-sm">
                      <a className="btn btn-outline-secondary" href={pagePreviewUrl(page.uuid, v.version)} target="_blank" rel="noopener">
                        Preview
                      </a>
                      {canManage && page.status === 'active' ? (
                        <button type="button" className="btn btn-outline-secondary" disabled={busy} onClick={() => void run(() => loadVersion(page.uuid, v.version))}>
                          Load into editor
                        </button>
                      ) : null}
                      {canPublish && page.status === 'active' && v.state !== 'live' && v.state !== 'scheduled' ? (
                        <button
                          type="button"
                          className="btn btn-outline-primary"
                          disabled={busy}
                          onClick={() => {
                            if (window.confirm(`Publish a copy of version ${v.version} now?`)) {
                              void run(() => rollbackVersion(page.uuid, v.version, ''))
                            }
                          }}
                        >
                          Roll back
                        </button>
                      ) : null}
                      {canPublish && v.state === 'scheduled' ? (
                        <button type="button" className="btn btn-outline-danger" disabled={busy} onClick={() => void run(() => cancelSchedule(page.uuid, v.version))}>
                          Cancel schedule
                        </button>
                      ) : null}
                    </div>
                  ) : null}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </Modal>
  )
}

// ------------------------------------------------------------------ archive

interface ArchiveDialogProps {
  busy: boolean
  onClose: () => void
  onArchive: (action: 'gone' | 'redirect', to: string) => Promise<unknown>
}

/** Take a page off the storefront: 410 Gone, or redirect visitors elsewhere. */
export function ArchiveDialog({ busy, onClose, onArchive }: ArchiveDialogProps) {
  const id = useId()
  const [action, setAction] = useState<'gone' | 'redirect'>('gone')
  const [to, setTo] = useState('')
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  return (
    <Modal
      title="Archive page"
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
            Cancel
          </button>
          <button
            type="button"
            className="btn btn-danger"
            disabled={busy}
            onClick={() => {
              onArchive(action, to).catch((e: unknown) => setErrors(fieldErrors(e)))
            }}
          >
            Archive
          </button>
        </>
      }
    >
      <p>The page disappears from your storefront. You can restore it later.</p>
      <fieldset className="mb-3">
        <legend className="form-label fs-6">Visitors who open its address</legend>
        <div className="form-check">
          <input className="form-check-input" type="radio" id={`${id}-gone`} checked={action === 'gone'} onChange={() => setAction('gone')} />
          <label className="form-check-label" htmlFor={`${id}-gone`}>
            See "page removed" (tells search engines it is gone)
          </label>
        </div>
        <div className="form-check">
          <input className="form-check-input" type="radio" id={`${id}-redirect`} checked={action === 'redirect'} onChange={() => setAction('redirect')} />
          <label className="form-check-label" htmlFor={`${id}-redirect`}>
            Go to another address
          </label>
        </div>
      </fieldset>
      {action === 'redirect' ? (
        <div>
          <label className="form-label" htmlFor={`${id}-to`}>
            Address
          </label>
          <input
            id={`${id}-to`}
            className={`form-control${errors.to ? ' is-invalid' : ''}`}
            placeholder="/pages/… or https://…"
            value={to}
            onChange={(e) => setTo(e.target.value)}
          />
          {errors.to ? <div className="invalid-feedback">{errors.to.join(' ')}</div> : null}
        </div>
      ) : null}
    </Modal>
  )
}

