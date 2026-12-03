import { useCallback, useEffect, useState } from 'react'
import { ApiError } from '../../shared/api/client'
import { EmptyState, ErrorState, ForbiddenState, LoadingState } from '../../shared/ui/StateViews'
import { useAuth } from '../auth/useAuth'
import { InviteDialog } from './InviteDialog'
import {
  listRoles,
  listStaff,
  resendInvitation,
  updateStaff,
  type Pagination,
  type Role,
  type StaffMember,
} from './api'

const STATUS_BADGE: Record<string, string> = {
  active: 'text-bg-success',
  invited: 'text-bg-info',
  disabled: 'text-bg-secondary',
}

type Load =
  | { state: 'loading' }
  | { state: 'error'; error: ApiError | null }
  | { state: 'ready'; items: StaffMember[]; pagination: Pagination }

/**
 * Store admins (Super Admin only, decision P3-D5). Every action is checked again by the server,
 * including "you cannot change yourself" and "the store keeps at least one Super Admin".
 */
export function StaffPage() {
  const { user } = useAuth()
  const [filters, setFilters] = useState({ status: '', role: '', q: '' })
  const [page, setPage] = useState(1)
  const [load, setLoad] = useState<Load>({ state: 'loading' })
  const [roles, setRoles] = useState<Role[]>([])
  const [attempt, setAttempt] = useState(0)
  const [inviting, setInviting] = useState(false)
  const [notice, setNotice] = useState<{ kind: 'success' | 'danger'; text: string } | null>(null)
  const [busyUuid, setBusyUuid] = useState<string | null>(null)

  const refresh = useCallback(() => setAttempt((n) => n + 1), [])

  useEffect(() => {
    let active = true
    listStaff({ ...filters, page })
      .then((res) => {
        if (active) setLoad({ state: 'ready', ...res })
      })
      .catch((e: unknown) => {
        if (active) setLoad({ state: 'error', error: e instanceof ApiError ? e : null })
      })
    return () => {
      active = false
    }
  }, [filters, page, attempt])

  useEffect(() => {
    listRoles()
      .then(setRoles)
      .catch(() => setRoles([]))
  }, [])

  const act = async (member: StaffMember, action: () => Promise<StaffMember>, success: string) => {
    setBusyUuid(member.uuid)
    setNotice(null)
    try {
      await action()
      setNotice({ kind: 'success', text: success })
      refresh()
    } catch (e) {
      setNotice({ kind: 'danger', text: e instanceof ApiError ? e.message : 'The change could not be saved.' })
    } finally {
      setBusyUuid(null)
    }
  }

  if (load.state === 'error' && load.error?.status === 403) return <ForbiddenState />

  return (
    <section aria-labelledby="staff-title">
      <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h1 id="staff-title" className="h3 mb-0">
          Store admins
        </h1>
        <button type="button" className="btn btn-primary" onClick={() => setInviting(true)} disabled={roles.length === 0}>
          Invite a store admin
        </button>
      </div>

      {notice !== null ? (
        <div className={`alert alert-${notice.kind}`} role={notice.kind === 'danger' ? 'alert' : 'status'}>
          {notice.text}
        </div>
      ) : null}

      <form className="row g-2 mb-3" role="search" onSubmit={(e) => e.preventDefault()}>
        <div className="col-12 col-md-5">
          <label className="visually-hidden" htmlFor="staff-q">
            Search by name or email
          </label>
          <input
            id="staff-q"
            className="form-control"
            placeholder="Search by name or email"
            value={filters.q}
            onChange={(e) => {
              setPage(1)
              setFilters((f) => ({ ...f, q: e.target.value }))
            }}
          />
        </div>
        <div className="col-6 col-md-3">
          <label className="visually-hidden" htmlFor="staff-status">
            Status
          </label>
          <select
            id="staff-status"
            className="form-select"
            value={filters.status}
            onChange={(e) => {
              setPage(1)
              setFilters((f) => ({ ...f, status: e.target.value }))
            }}
          >
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="invited">Invited</option>
            <option value="disabled">Disabled</option>
          </select>
        </div>
        <div className="col-6 col-md-4">
          <label className="visually-hidden" htmlFor="staff-role">
            Role
          </label>
          <select
            id="staff-role"
            className="form-select"
            value={filters.role}
            onChange={(e) => {
              setPage(1)
              setFilters((f) => ({ ...f, role: e.target.value }))
            }}
          >
            <option value="">All roles</option>
            {roles.map((r) => (
              <option key={r.code} value={r.code}>
                {r.name}
              </option>
            ))}
          </select>
        </div>
      </form>

      {load.state === 'loading' ? <LoadingState label="Loading store admins…" /> : null}
      {load.state === 'error' ? (
        <ErrorState message={load.error?.message ?? 'Could not load store admins.'} requestId={load.error?.requestId} onRetry={refresh} />
      ) : null}
      {load.state === 'ready' && load.items.length === 0 ? <EmptyState title="No store admins match these filters." /> : null}
      {load.state === 'ready' && load.items.length > 0 ? (
        <div className="table-responsive">
          <table className="table align-middle">
            <thead>
              <tr>
                <th scope="col">Name</th>
                <th scope="col">Role</th>
                <th scope="col">Status</th>
                <th scope="col">
                  <span className="visually-hidden">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {load.items.map((m) => {
                const self = m.uuid === user?.uuid
                const busy = busyUuid === m.uuid
                return (
                  <tr key={m.uuid}>
                    <td>
                      <div className="fw-semibold">{m.name}</div>
                      <div className="small text-body-secondary">{m.email}</div>
                    </td>
                    <td>
                      {self ? (
                        m.role?.name
                      ) : (
                        <>
                          <label className="visually-hidden" htmlFor={`role-${m.uuid}`}>
                            Role of {m.name}
                          </label>
                          <select
                            id={`role-${m.uuid}`}
                            className="form-select form-select-sm"
                            value={m.role?.code ?? ''}
                            disabled={busy}
                            onChange={(e) =>
                              act(m, () => updateStaff(m.uuid, { role_code: e.target.value }), `${m.name}'s role was changed.`)
                            }
                          >
                            {roles.map((r) => (
                              <option key={r.code} value={r.code}>
                                {r.name}
                              </option>
                            ))}
                          </select>
                        </>
                      )}
                    </td>
                    <td>
                      <span className={`badge ${STATUS_BADGE[m.status] ?? 'text-bg-light'}`}>{m.status}</span>
                      {self ? <span className="ms-2 small text-body-secondary">(you)</span> : null}
                    </td>
                    <td className="text-end text-nowrap">
                      {!self && m.status === 'invited' ? (
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-secondary me-2"
                          disabled={busy}
                          onClick={() => act(m, () => resendInvitation(m.uuid), `The invitation was sent to ${m.email} again.`)}
                        >
                          Resend invitation
                        </button>
                      ) : null}
                      {!self && m.status !== 'disabled' ? (
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-danger"
                          disabled={busy}
                          onClick={() => act(m, () => updateStaff(m.uuid, { status: 'disabled' }), `${m.name} was disabled and signed out.`)}
                        >
                          Disable
                        </button>
                      ) : null}
                      {!self && m.status === 'disabled' ? (
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-success"
                          disabled={busy}
                          onClick={() => act(m, () => updateStaff(m.uuid, { status: 'active' }), `${m.name} was enabled.`)}
                        >
                          Enable
                        </button>
                      ) : null}
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
          {load.pagination.total_pages > 1 ? (
            <nav aria-label="Store admin pages" className="d-flex align-items-center gap-2">
              <button type="button" className="btn btn-sm btn-outline-secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                Previous
              </button>
              <span className="small">
                Page {load.pagination.page} of {load.pagination.total_pages}
              </span>
              <button
                type="button"
                className="btn btn-sm btn-outline-secondary"
                disabled={page >= load.pagination.total_pages}
                onClick={() => setPage(page + 1)}
              >
                Next
              </button>
            </nav>
          ) : null}
        </div>
      ) : null}

      {inviting ? (
        <InviteDialog
          roles={roles}
          onClose={() => setInviting(false)}
          onInvited={(m) => {
            setInviting(false)
            setNotice({ kind: 'success', text: `Invitation sent to ${m.email}.` })
            refresh()
          }}
        />
      ) : null}
    </section>
  )
}
