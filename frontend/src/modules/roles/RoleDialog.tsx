import { useEffect, useId, useRef, useState, type FormEvent } from 'react'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { FormError, TextField } from '../../shared/ui/Form'
import { createRole, updateRole, type PermissionInfo, type RoleDetail } from './api'

interface RoleDialogProps {
  /** null = create a custom role. */
  role: RoleDetail | null
  permissions: PermissionInfo[]
  onClose: () => void
  onSaved: (role: RoleDetail) => void
}

/**
 * Create or edit a store role: name, description and permissions. Reserved permissions are shown
 * locked as "Super Admin only" (decision P3-D10); the server refuses them anyway.
 */
export function RoleDialog({ role, permissions, onClose, onSaved }: RoleDialogProps) {
  const titleId = useId()
  const dialogRef = useRef<HTMLDivElement>(null)
  const [name, setName] = useState(role?.name ?? '')
  const [description, setDescription] = useState(role?.description ?? '')
  const [selected, setSelected] = useState<Set<string>>(new Set(role?.permissions ?? ['account.self']))
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})

  useEffect(() => {
    const previous = document.activeElement instanceof HTMLElement ? document.activeElement : null
    dialogRef.current?.querySelector<HTMLInputElement>('input:not([disabled])')?.focus()
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
    }
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('keydown', onKey)
      previous?.focus()
    }
  }, [onClose])

  const groups = new Map<string, PermissionInfo[]>()
  for (const p of permissions) {
    groups.set(p.group, [...(groups.get(p.group) ?? []), p])
  }

  const toggle = (code: string) => {
    setSelected((current) => {
      const next = new Set(current)
      if (next.has(code)) next.delete(code)
      else next.add(code)
      return next
    })
  }

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setBusy(true)
    setError(null)
    setFields({})
    const chosen = [...selected].filter((code) => !permissions.find((p) => p.code === code)?.reserved).sort()
    try {
      const saved =
        role === null
          ? await createRole({ name, description, permissions: chosen })
          : await updateRole(role.code, { name, description, permissions: chosen })
      onSaved(saved)
    } catch (e) {
      setFields(fieldErrors(e))
      setError(e instanceof ApiError ? e.message : 'The role could not be saved.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <div className="modal-backdrop fade show" />
      <div className="modal d-block" role="dialog" aria-modal="true" aria-labelledby={titleId} ref={dialogRef}>
        <div className="modal-dialog modal-lg modal-dialog-scrollable">
          <form className="modal-content" onSubmit={submit} noValidate>
            <div className="modal-header">
              <h2 id={titleId} className="modal-title h5">
                {role === null ? 'Create a role' : `Edit role: ${role.name}`}
              </h2>
              <button type="button" className="btn-close" aria-label="Close" onClick={onClose} />
            </div>
            <div className="modal-body">
              <FormError message={error} fields={fields} />
              <TextField label="Role name" required maxLength={100} value={name} errors={fields.name} onChange={(e) => setName(e.target.value)} />
              <TextField
                label="Description (optional)"
                maxLength={255}
                value={description}
                errors={fields.description}
                onChange={(e) => setDescription(e.target.value)}
              />
              {[...groups.entries()].map(([group, list]) => (
                <fieldset key={group} className="mb-3">
                  <legend className="h6">{group}</legend>
                  {list.map((p) => {
                    const id = `${titleId}-${p.code}`
                    return (
                      <div className="form-check" key={p.code}>
                        <input
                          id={id}
                          type="checkbox"
                          className="form-check-input"
                          checked={!p.reserved && selected.has(p.code)}
                          disabled={p.reserved}
                          onChange={() => toggle(p.code)}
                          aria-describedby={`${id}-help`}
                        />
                        <label className="form-check-label" htmlFor={id}>
                          {p.label}
                          {p.reserved ? <span className="badge text-bg-secondary ms-2">Super Admin only</span> : null}
                        </label>
                        <div id={`${id}-help`} className="form-text mt-0">
                          {p.description}
                        </div>
                      </div>
                    )
                  })}
                </fieldset>
              ))}
            </div>
            <div className="modal-footer">
              <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
                Cancel
              </button>
              <button type="submit" className="btn btn-primary" disabled={busy}>
                {busy ? 'Saving…' : 'Save role'}
              </button>
            </div>
          </form>
        </div>
      </div>
    </>
  )
}
