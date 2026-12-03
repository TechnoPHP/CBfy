import { useCallback, useEffect, useState } from 'react'
import { ApiError } from '../../shared/api/client'
import { ErrorState, ForbiddenState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { RoleDialog } from './RoleDialog'
import { deleteRole, listPermissions, listRoles, type PermissionInfo, type RoleDetail } from './api'

type Load =
  | { state: 'loading' }
  | { state: 'error'; error: ApiError | null }
  | { state: 'ready'; roles: RoleDetail[]; permissions: PermissionInfo[] }

/**
 * Roles of this store (Phase 03 Addenda A/B): only Super Admin (Owner) is built in; the Super Admin
 * creates every other role, chooses its permissions and assigns it to store admins (Store admins
 * screen). Every action is checked again by the server (Super Admin locked, reserved permissions,
 * role in use).
 */
export function RolesPage() {
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.ROLES_MANAGE)
  const [load, setLoad] = useState<Load>({ state: 'loading' })
  const [attempt, setAttempt] = useState(0)
  const [editing, setEditing] = useState<RoleDetail | null | 'new'>(null)
  const [notice, setNotice] = useState<{ kind: 'success' | 'danger'; text: string } | null>(null)
  const [busy, setBusy] = useState<string | null>(null)

  const refresh = useCallback(() => setAttempt((n) => n + 1), [])

  useEffect(() => {
    let active = true
    Promise.all([listRoles(), listPermissions()])
      .then(([roles, permissions]) => {
        if (active) setLoad({ state: 'ready', roles, permissions })
      })
      .catch((e: unknown) => {
        if (active) setLoad({ state: 'error', error: e instanceof ApiError ? e : null })
      })
    return () => {
      active = false
    }
  }, [attempt])

  const run = async (code: string, action: () => Promise<unknown>, success: string) => {
    setBusy(code)
    setNotice(null)
    try {
      await action()
      setNotice({ kind: 'success', text: success })
      refresh()
    } catch (e) {
      setNotice({ kind: 'danger', text: e instanceof ApiError ? e.message : 'The change could not be saved.' })
    } finally {
      setBusy(null)
    }
  }

  if (load.state === 'error' && load.error?.status === 403) return <ForbiddenState />

  const labelOf = (code: string) =>
    load.state === 'ready' ? (load.permissions.find((p) => p.code === code)?.label ?? code) : code

  return (
    <section aria-labelledby="roles-title">
      <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h1 id="roles-title" className="h3 mb-0">
          Roles
        </h1>
        {canManage ? (
          <button type="button" className="btn btn-primary" onClick={() => setEditing('new')} disabled={load.state !== 'ready'}>
            Create a role
          </button>
        ) : null}
      </div>
      <p className="text-body-secondary">
        Create a role for each kind of store admin, choose what it may do, then give it to admins on the Store admins
        screen. Managing store admins and roles always stays with the Super Admin (Owner).
      </p>

      {notice !== null ? (
        <div className={`alert alert-${notice.kind}`} role={notice.kind === 'danger' ? 'alert' : 'status'}>
          {notice.text}
        </div>
      ) : null}

      {load.state === 'loading' ? <LoadingState label="Loading roles…" /> : null}
      {load.state === 'error' ? (
        <ErrorState message={load.error?.message ?? 'Could not load roles.'} requestId={load.error?.requestId} onRetry={refresh} />
      ) : null}
      {load.state === 'ready' && load.roles.length === 1 ? (
        <div className="alert alert-info" role="status">
          Only the Super Admin (Owner) role exists. Create your first role to invite store admins with limited access.
        </div>
      ) : null}
      {load.state === 'ready' ? (
        <div className="table-responsive">
          <table className="table align-middle">
            <thead>
              <tr>
                <th scope="col">Role</th>
                <th scope="col">Permissions</th>
                <th scope="col">Admins</th>
                <th scope="col">
                  <span className="visually-hidden">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {load.roles.map((role) => {
                return (
                  <tr key={role.code}>
                    <td>
                      <div className="fw-semibold">
                        {role.name}
                        {role.is_locked ? <span className="badge text-bg-dark ms-2">Owner</span> : null}
                      </div>
                      {role.description ? <div className="small text-body-secondary">{role.description}</div> : null}
                    </td>
                    <td className="small">
                      {role.is_locked ? 'Everything' : role.permissions.map(labelOf).join(', ') || 'None'}
                    </td>
                    <td>{role.staff_count}</td>
                    <td className="text-end text-nowrap">
                      {canManage && !role.is_locked ? (
                        <>
                          <button
                            type="button"
                            className="btn btn-sm btn-outline-secondary me-2"
                            disabled={busy === role.code}
                            onClick={() => setEditing(role)}
                          >
                            Edit
                          </button>
                          {!role.is_system ? (
                            <button
                              type="button"
                              className="btn btn-sm btn-outline-danger"
                              disabled={busy === role.code}
                              onClick={() => {
                                if (window.confirm(`Delete the role "${role.name}"?`)) {
                                  void run(role.code, () => deleteRole(role.code), `The role ${role.name} was deleted.`)
                                }
                              }}
                            >
                              Delete
                            </button>
                          ) : null}
                        </>
                      ) : null}
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      ) : null}

      {editing !== null && load.state === 'ready' ? (
        <RoleDialog
          role={editing === 'new' ? null : editing}
          permissions={load.permissions}
          onClose={() => setEditing(null)}
          onSaved={(role) => {
            setEditing(null)
            setNotice({ kind: 'success', text: `The role ${role.name} was saved.` })
            refresh()
          }}
        />
      ) : null}
    </section>
  )
}
