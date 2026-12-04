import { useEffect, useId, useState } from 'react'
import { Link } from 'react-router'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { FormError, SelectField, TextField } from '../../shared/ui/Form'
import { Modal } from '../../shared/ui/Modal'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { createRedirect, deleteRedirect, listRedirects, updateRedirect, type Redirect } from './api'

const CODES = [
  { value: '301', label: '301: moved permanently (search engines move to the new address)' },
  { value: '302', label: '302: moved temporarily' },
]

/** Pages → Redirects (Phase 06, P6-D8): automatic and manual redirects. */
export function RedirectsPage() {
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.PAGES_MANAGE)
  const [items, setItems] = useState<Redirect[] | null>(null)
  const [error, setError] = useState<ApiError | null>(null)
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [reload, setReload] = useState(0)
  const [editing, setEditing] = useState<Redirect | 'new' | null>(null)
  const searchId = useId()

  useEffect(() => {
    let active = true
    listRedirects(query)
      .then((result) => {
        if (active) {
          setItems(result.items)
          setError(null)
        }
      })
      .catch((e: unknown) => {
        if (active) setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'The redirects could not be loaded.'))
      })
    return () => {
      active = false
    }
  }, [query, reload])

  return (
    <div>
      <div className="d-flex flex-wrap align-items-center gap-2 mb-2">
        <Link to="/pages" className="btn btn-sm btn-link px-0">
          ← Pages
        </Link>
        <h1 className="h3 mb-0 me-auto">Redirects</h1>
        {canManage ? (
          <button type="button" className="btn btn-primary" onClick={() => setEditing('new')}>
            Add redirect
          </button>
        ) : null}
      </div>
      <p className="text-body-secondary">
        Send visitors from an old address to a new one. Changing a published page's address adds one automatically.
      </p>
      <form
        className="d-flex gap-2 mb-3"
        role="search"
        onSubmit={(e) => {
          e.preventDefault()
          setQuery(search)
        }}
      >
        <label className="visually-hidden" htmlFor={searchId}>
          Search redirects
        </label>
        <input id={searchId} type="search" className="form-control form-control-sm w-auto" placeholder="Search addresses" value={search} onChange={(e) => setSearch(e.target.value)} />
        <button type="submit" className="btn btn-sm btn-outline-secondary">
          Search
        </button>
      </form>
      {error !== null ? (
        <ErrorState message={error.message} requestId={error.requestId} onRetry={() => setReload((n) => n + 1)} />
      ) : items === null ? (
        <LoadingState />
      ) : items.length === 0 ? (
        <EmptyState title="No redirects." />
      ) : (
        <table className="table align-middle">
          <thead>
            <tr>
              <th scope="col">From</th>
              <th scope="col">To</th>
              <th scope="col">Type</th>
              <th scope="col">
                <span className="visually-hidden">Actions</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {items.map((r) => (
              <tr key={r.id}>
                <td>
                  <code>{r.from_path}</code>
                </td>
                <td>
                  <code>{r.to_path}</code>
                </td>
                <td className="small">
                  {r.status_code} {r.source === 'auto' ? <span className="badge text-bg-light">Automatic</span> : null}
                </td>
                <td className="text-end">
                  {canManage ? (
                    <>
                      <button type="button" className="btn btn-sm btn-link" onClick={() => setEditing(r)}>
                        Edit
                      </button>
                      <button
                        type="button"
                        className="btn btn-sm btn-link text-danger"
                        onClick={() => {
                          if (window.confirm(`Delete the redirect from ${r.from_path}?`)) {
                            void deleteRedirect(r.id).then(() => setReload((n) => n + 1))
                          }
                        }}
                      >
                        Delete
                      </button>
                    </>
                  ) : null}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {editing !== null ? (
        <RedirectDialog
          redirect={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={() => {
            setEditing(null)
            setReload((n) => n + 1)
          }}
        />
      ) : null}
    </div>
  )
}

function RedirectDialog({ redirect, onClose, onSaved }: { redirect: Redirect | null; onClose: () => void; onSaved: () => void }) {
  const [from, setFrom] = useState(redirect?.from_path ?? '')
  const [to, setTo] = useState(redirect?.to_path ?? '')
  const [code, setCode] = useState(String(redirect?.status_code ?? 301))
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})

  const save = async () => {
    setBusy(true)
    setError(null)
    const body = { from_path: from, to_path: to, status_code: Number(code) as 301 | 302 }
    try {
      if (redirect === null) await createRedirect(body)
      else await updateRedirect(redirect.id, body)
      onSaved()
    } catch (e) {
      setFields(fieldErrors(e))
      setError(e instanceof ApiError ? e.message : 'The redirect could not be saved.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      title={redirect === null ? 'Add redirect' : 'Edit redirect'}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
            Cancel
          </button>
          <button type="button" className="btn btn-primary" disabled={busy} onClick={() => void save()}>
            {busy ? 'Saving…' : 'Save'}
          </button>
        </>
      }
    >
      <FormError message={error} fields={fields} />
      <TextField label="From (an address on this store)" placeholder="/old-page" value={from} errors={fields.from_path} onChange={(e) => setFrom(e.target.value)} />
      <TextField label="To" placeholder="/pages/new-page or https://…" value={to} errors={fields.to_path} onChange={(e) => setTo(e.target.value)} />
      <SelectField label="Type" options={CODES} value={code} errors={fields.status_code} onChange={(e) => setCode(e.target.value)} />
    </Modal>
  )
}
