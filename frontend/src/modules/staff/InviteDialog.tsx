import { useEffect, useId, useRef, useState, type FormEvent } from 'react'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { FormError, TextField } from '../../shared/ui/Form'
import { inviteStaff, type Role, type StaffMember } from './api'

interface InviteDialogProps {
  roles: Role[]
  onClose: () => void
  onInvited: (member: StaffMember) => void
}

/** Modal dialog: invite a store admin (Super Admin only; the server decides). */
export function InviteDialog({ roles, onClose, onInvited }: InviteDialogProps) {
  const titleId = useId()
  const dialogRef = useRef<HTMLDivElement>(null)
  const [email, setEmail] = useState('')
  const [name, setName] = useState('')
  // No preselection: in a new store the only role is Super Admin, which must be a deliberate choice.
  const [role, setRole] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})

  useEffect(() => {
    const previous = document.activeElement instanceof HTMLElement ? document.activeElement : null
    dialogRef.current?.querySelector<HTMLInputElement>('input')?.focus()
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
    }
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('keydown', onKey)
      previous?.focus()
    }
  }, [onClose])

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setBusy(true)
    setError(null)
    setFields({})
    try {
      onInvited(await inviteStaff(email, name, role))
    } catch (e) {
      setFields(fieldErrors(e))
      setError(e instanceof ApiError ? e.message : 'The invitation could not be sent.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <div className="modal-backdrop fade show" />
      <div className="modal d-block" role="dialog" aria-modal="true" aria-labelledby={titleId} ref={dialogRef}>
        <div className="modal-dialog">
          <form className="modal-content" onSubmit={submit} noValidate>
            <div className="modal-header">
              <h2 id={titleId} className="modal-title h5">
                Invite a store admin
              </h2>
              <button type="button" className="btn-close" aria-label="Close" onClick={onClose} />
            </div>
            <div className="modal-body">
              <FormError message={error} fields={fields} />
              <TextField
                label="Email"
                type="email"
                required
                value={email}
                errors={fields.email}
                onChange={(e) => setEmail(e.target.value)}
              />
              <TextField label="Name" required value={name} errors={fields.name} onChange={(e) => setName(e.target.value)} />
              <div className="mb-3">
                <label className="form-label" htmlFor={`${titleId}-role`}>
                  Role
                </label>
                <select
                  id={`${titleId}-role`}
                  className={`form-select${fields.role_code ? ' is-invalid' : ''}`}
                  value={role}
                  onChange={(e) => setRole(e.target.value)}
                >
                  <option value="">Choose a role…</option>
                  {roles.map((r) => (
                    <option key={r.code} value={r.code}>
                      {r.name}
                    </option>
                  ))}
                </select>
                {roles.length <= 1 ? (
                  <div className="form-text">
                    Only the Super Admin role exists. Create roles with limited permissions on the Roles screen first.
                  </div>
                ) : null}
              </div>
              <p className="small text-body-secondary mb-0">
                We email them a single-use link to set their password. It expires in 72 hours.
              </p>
            </div>
            <div className="modal-footer">
              <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
                Cancel
              </button>
              <button type="submit" className="btn btn-primary" disabled={busy}>
                {busy ? 'Sending…' : 'Send invitation'}
              </button>
            </div>
          </form>
        </div>
      </div>
    </>
  )
}
