import { useEffect, useId, useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { FormError, SelectField, TextField } from '../../shared/ui/Form'
import { Modal } from '../../shared/ui/Modal'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { createPage, duplicatePage, listPages, type PageState, type PageSummary } from './api'
import { when } from './format'

const STATES: { key: '' | PageState; label: string }[] = [
  { key: '', label: 'All' },
  { key: 'published', label: 'Published' },
  { key: 'changes', label: 'Changes not published' },
  { key: 'scheduled', label: 'Scheduled' },
  { key: 'draft', label: 'Draft' },
  { key: 'archived', label: 'Archived' },
]

const BADGE: Record<PageState, string> = {
  draft: 'text-bg-secondary',
  published: 'text-bg-success',
  changes: 'text-bg-warning',
  scheduled: 'text-bg-info',
  archived: 'text-bg-dark',
}

const TEMPLATES = [
  { value: 'default', label: 'Standard: page title above the content' },
  { value: 'full_width', label: 'Full width: no page title' },
  { value: 'landing', label: 'Landing page: no menus' },
]

/** Online store → Pages (Phase 06): the store's pages, the home page first. */
export function PagesPage() {
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.PAGES_MANAGE)
  const navigate = useNavigate()
  const [items, setItems] = useState<PageSummary[] | null>(null)
  const [error, setError] = useState<ApiError | null>(null)
  const [state, setState] = useState<'' | PageState>('')
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [reload, setReload] = useState(0)
  const [creating, setCreating] = useState(false)
  const filterId = useId()

  useEffect(() => {
    let active = true
    listPages({ state, search: query })
      .then((result) => {
        if (active) {
          setItems(result.items)
          setError(null)
        }
      })
      .catch((e: unknown) => {
        if (active) setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'The pages could not be loaded.'))
      })
    return () => {
      active = false
    }
  }, [state, query, reload])

  const hasHome = items?.some((p) => p.is_home) ?? false

  return (
    <div>
      <div className="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 className="h3 mb-0 me-auto">Pages</h1>
        <Link className="btn btn-outline-secondary" to="/redirects">
          Redirects
        </Link>
        {canManage ? (
          <button type="button" className="btn btn-primary" onClick={() => setCreating(true)}>
            New page
          </button>
        ) : null}
      </div>
      <div className="d-flex flex-wrap gap-2 mb-3">
        <label className="visually-hidden" htmlFor={`${filterId}-state`}>
          Show
        </label>
        <select id={`${filterId}-state`} className="form-select form-select-sm w-auto" value={state} onChange={(e) => setState(e.target.value as '' | PageState)}>
          {STATES.map((s) => (
            <option key={s.key} value={s.key}>
              {s.label}
            </option>
          ))}
        </select>
        <form
          className="d-flex gap-2"
          role="search"
          onSubmit={(e) => {
            e.preventDefault()
            setQuery(search)
          }}
        >
          <label className="visually-hidden" htmlFor={`${filterId}-search`}>
            Search pages
          </label>
          <input id={`${filterId}-search`} type="search" className="form-control form-control-sm" placeholder="Title or address" value={search} onChange={(e) => setSearch(e.target.value)} />
          <button type="submit" className="btn btn-sm btn-outline-secondary">
            Search
          </button>
        </form>
      </div>
      {error !== null ? (
        <ErrorState message={error.message} requestId={error.requestId} onRetry={() => setReload((n) => n + 1)} />
      ) : items === null ? (
        <LoadingState label="Loading pages…" />
      ) : (
        <>
          {!hasHome && state === '' && query === '' ? (
            <div className="alert alert-info d-flex align-items-center gap-2">
              <span className="me-auto">Build your home page with the page builder. Until you publish it, your layout's home page is shown.</span>
              <Link className="btn btn-sm btn-primary" to="/pages/home">
                Build the home page
              </Link>
            </div>
          ) : null}
          {items.length === 0 ? (
            <EmptyState title={query === '' && state === '' ? 'No pages yet.' : 'No pages match.'} />
          ) : (
            <div className="table-responsive">
              <table className="table align-middle">
                <thead>
                  <tr>
                    <th scope="col">Page</th>
                    <th scope="col">Status</th>
                    <th scope="col">Last edited</th>
                    <th scope="col">
                      <span className="visually-hidden">Actions</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((page) => (
                    <tr key={page.uuid}>
                      <td>
                        <Link to={`/pages/${page.uuid}`} className="fw-semibold">
                          {page.is_home ? 'Home page' : page.title}
                        </Link>
                        <div className="small text-body-secondary">{page.url ?? ''}</div>
                      </td>
                      <td>
                        <span className={`badge ${BADGE[page.state]}`}>{STATES.find((s) => s.key === page.state)?.label}</span>
                        {page.scheduled[0] ? <div className="small text-body-secondary">Goes live {when(page.scheduled[0].go_live_at)}</div> : null}
                      </td>
                      <td className="small">{when(page.modified)}</td>
                      <td className="text-end">
                        {page.live !== null && page.status === 'active' ? (
                          <a className="btn btn-sm btn-link" href={page.live.url} target="_blank" rel="noopener">
                            View
                          </a>
                        ) : null}
                        {canManage && !page.is_home ? (
                          <button
                            type="button"
                            className="btn btn-sm btn-link"
                            onClick={() => {
                              void duplicatePage(page.uuid).then((copy) => navigate(`/pages/${copy.uuid}`))
                            }}
                          >
                            Duplicate
                          </button>
                        ) : null}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </>
      )}
      {creating ? (
        <NewPageDialog
          onClose={() => setCreating(false)}
          onCreated={(uuid) => navigate(`/pages/${uuid}`)}
        />
      ) : null}
    </div>
  )
}

function NewPageDialog({ onClose, onCreated }: { onClose: () => void; onCreated: (uuid: string) => void }) {
  const [title, setTitle] = useState('')
  const [slug, setSlug] = useState('')
  const [template, setTemplate] = useState('default')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})
  const suggested = title.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')

  const submit = async (event?: FormEvent) => {
    event?.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const page = await createPage({ title, ...(slug !== '' ? { slug } : {}), template })
      onCreated(page.uuid)
    } catch (e) {
      setFields(fieldErrors(e))
      setError(e instanceof ApiError ? e.message : 'The page could not be created.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      title="New page"
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
            Cancel
          </button>
          <button type="button" className="btn btn-primary" disabled={busy || title.trim() === ''} onClick={() => void submit()}>
            {busy ? 'Creating…' : 'Create and edit'}
          </button>
        </>
      }
    >
      <form onSubmit={(e) => void submit(e)} noValidate>
        <FormError message={error} fields={fields} />
        <TextField label="Title" required maxLength={120} value={title} errors={fields.title} onChange={(e) => setTitle(e.target.value)} />
        <TextField
          label="Address"
          maxLength={120}
          value={slug}
          placeholder={suggested}
          hint={`The page will be at /pages/${slug !== '' ? slug : suggested || '…'}`}
          errors={fields.slug}
          onChange={(e) => setSlug(e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'))}
        />
        <SelectField label="Template" options={TEMPLATES} value={template} errors={fields.template} onChange={(e) => setTemplate(e.target.value)} />
      </form>
    </Modal>
  )
}
