import { useEffect, useId, useState } from 'react'
import { ApiError } from '../../shared/api/client'
import { Modal } from '../../shared/ui/Modal'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import {
  deleteMessage,
  deleteSubscriber,
  getMessage,
  listMessages,
  listSubscribers,
  setMessageStatus,
  subscribersExportUrl,
  unsubscribe,
  type ContactMessage,
  type Subscriber,
} from './api'
import { when } from './format'

/** Forms → Messages (Phase 06, P6-D2): what visitors sent with the contact form. */
export function MessagesPage() {
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.FORMS_MANAGE)
  const [items, setItems] = useState<ContactMessage[] | null>(null)
  const [unread, setUnread] = useState(0)
  const [error, setError] = useState<ApiError | null>(null)
  const [status, setStatus] = useState('')
  const [reload, setReload] = useState(0)
  const [open, setOpen] = useState<ContactMessage | null>(null)
  const filterId = useId()

  useEffect(() => {
    let active = true
    listMessages({ status })
      .then((result) => {
        if (!active) return
        setItems(result.items)
        setUnread(result.unread)
        setError(null)
      })
      .catch((e: unknown) => {
        if (active) setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'The messages could not be loaded.'))
      })
    return () => {
      active = false
    }
  }, [status, reload])

  const openMessage = async (message: ContactMessage) => {
    const full = await getMessage(message.uuid)
    setOpen(full)
    if (canManage && full.status === 'new') {
      await setMessageStatus(full.uuid, 'read')
      setReload((n) => n + 1)
    }
  }

  return (
    <div>
      <h1 className="h3">
        Messages {unread > 0 ? <span className="badge text-bg-primary align-middle">{unread} new</span> : null}
      </h1>
      <p className="text-body-secondary">Messages from the contact form on your pages. They are also emailed to your store.</p>
      <label className="visually-hidden" htmlFor={filterId}>
        Show
      </label>
      <select id={filterId} className="form-select form-select-sm w-auto mb-3" value={status} onChange={(e) => setStatus(e.target.value)}>
        <option value="">Inbox (new and read)</option>
        <option value="new">New</option>
        <option value="read">Read</option>
        <option value="archived">Archived</option>
      </select>
      {error !== null ? (
        <ErrorState message={error.message} requestId={error.requestId} onRetry={() => setReload((n) => n + 1)} />
      ) : items === null ? (
        <LoadingState />
      ) : items.length === 0 ? (
        <EmptyState title="No messages." />
      ) : (
        <ul className="list-group">
          {items.map((m) => (
            <li key={m.uuid} className="list-group-item">
              <button type="button" className="btn btn-link text-start text-decoration-none text-body w-100 p-0" onClick={() => void openMessage(m)}>
                <span className="d-flex gap-2 align-items-center">
                  <span className={m.status === 'new' ? 'fw-bold' : ''}>{m.name}</span>
                  <span className="small text-body-secondary">{m.email}</span>
                  {m.status === 'new' ? <span className="badge text-bg-primary">New</span> : null}
                  <span className="small text-body-secondary ms-auto">{when(m.created)}</span>
                </span>
                <span className="d-block small text-truncate">{m.message}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
      {open !== null ? (
        <Modal
          title={`Message from ${open.name}`}
          size="lg"
          onClose={() => setOpen(null)}
          footer={
            canManage ? (
              <>
                <button
                  type="button"
                  className="btn btn-outline-danger me-auto"
                  onClick={() => {
                    if (window.confirm('Delete this message?')) {
                      void deleteMessage(open.uuid).then(() => {
                        setOpen(null)
                        setReload((n) => n + 1)
                      })
                    }
                  }}
                >
                  Delete
                </button>
                {open.status !== 'archived' ? (
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    onClick={() => void setMessageStatus(open.uuid, 'archived').then(() => {
                      setOpen(null)
                      setReload((n) => n + 1)
                    })}
                  >
                    Archive
                  </button>
                ) : null}
                <a className="btn btn-primary" href={`mailto:${open.email}`}>
                  Reply by email
                </a>
              </>
            ) : undefined
          }
        >
          <dl className="row small">
            <dt className="col-sm-3">Email</dt>
            <dd className="col-sm-9">{open.email}</dd>
            {open.phone ? (
              <>
                <dt className="col-sm-3">Phone</dt>
                <dd className="col-sm-9">{open.phone}</dd>
              </>
            ) : null}
            <dt className="col-sm-3">Sent</dt>
            <dd className="col-sm-9">{when(open.created)}</dd>
            {open.page_title ? (
              <>
                <dt className="col-sm-3">From page</dt>
                <dd className="col-sm-9">{open.page_title}</dd>
              </>
            ) : null}
          </dl>
          <p style={{ whiteSpace: 'pre-wrap' }}>{open.message}</p>
        </Modal>
      ) : null}
    </div>
  )
}

/** Forms → Subscribers (Phase 06, P6-D2, P6-D13): newsletter sign-ups with their consent. */
export function SubscribersPage() {
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.FORMS_MANAGE)
  const [items, setItems] = useState<Subscriber[] | null>(null)
  const [total, setTotal] = useState(0)
  const [error, setError] = useState<ApiError | null>(null)
  const [status, setStatus] = useState('subscribed')
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [reload, setReload] = useState(0)
  const filterId = useId()

  useEffect(() => {
    let active = true
    listSubscribers({ status, search: query })
      .then((result) => {
        if (!active) return
        setItems(result.items)
        setTotal(result.pagination.total)
        setError(null)
      })
      .catch((e: unknown) => {
        if (active) setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'The subscribers could not be loaded.'))
      })
    return () => {
      active = false
    }
  }, [status, query, reload])

  return (
    <div>
      <div className="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h1 className="h3 mb-0 me-auto">Subscribers</h1>
        {canManage ? (
          <a className="btn btn-outline-primary" href={subscribersExportUrl(status)}>
            Export CSV
          </a>
        ) : null}
      </div>
      <p className="text-body-secondary">
        People who signed up with the newsletter form, with the consent they gave. Sending newsletters comes in a later update.
      </p>
      <div className="d-flex flex-wrap gap-2 mb-3">
        <label className="visually-hidden" htmlFor={`${filterId}-status`}>
          Show
        </label>
        <select id={`${filterId}-status`} className="form-select form-select-sm w-auto" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="subscribed">Subscribed</option>
          <option value="unsubscribed">Unsubscribed</option>
          <option value="">All</option>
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
            Search subscribers
          </label>
          <input id={`${filterId}-search`} type="search" className="form-control form-control-sm" placeholder="Email or name" value={search} onChange={(e) => setSearch(e.target.value)} />
          <button type="submit" className="btn btn-sm btn-outline-secondary">
            Search
          </button>
        </form>
        <span className="small text-body-secondary align-self-center">{total} total</span>
      </div>
      {error !== null ? (
        <ErrorState message={error.message} requestId={error.requestId} onRetry={() => setReload((n) => n + 1)} />
      ) : items === null ? (
        <LoadingState />
      ) : items.length === 0 ? (
        <EmptyState title="No subscribers." />
      ) : (
        <table className="table align-middle">
          <thead>
            <tr>
              <th scope="col">Email</th>
              <th scope="col">Name</th>
              <th scope="col">Signed up</th>
              <th scope="col">Status</th>
              <th scope="col">
                <span className="visually-hidden">Actions</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {items.map((s) => (
              <tr key={s.uuid}>
                <td>{s.email}</td>
                <td>{s.name ?? ''}</td>
                <td className="small" title={s.consent_text}>
                  {when(s.consented_at)}
                  {s.source_page_title ? <div className="text-body-secondary">on {s.source_page_title}</div> : null}
                </td>
                <td>
                  <span className={`badge ${s.status === 'subscribed' ? 'text-bg-success' : 'text-bg-secondary'}`}>{s.status === 'subscribed' ? 'Subscribed' : 'Unsubscribed'}</span>
                </td>
                <td className="text-end">
                  {canManage ? (
                    <>
                      {s.status === 'subscribed' ? (
                        <button type="button" className="btn btn-sm btn-link" onClick={() => void unsubscribe(s.uuid).then(() => setReload((n) => n + 1))}>
                          Unsubscribe
                        </button>
                      ) : null}
                      <button
                        type="button"
                        className="btn btn-sm btn-link text-danger"
                        onClick={() => {
                          if (window.confirm(`Delete ${s.email} and their consent record?`)) {
                            void deleteSubscriber(s.uuid).then(() => setReload((n) => n + 1))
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
    </div>
  )
}
