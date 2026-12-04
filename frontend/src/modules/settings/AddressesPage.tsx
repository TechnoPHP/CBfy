import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { CheckboxField, FormError, SelectField, TextField } from '../../shared/ui/Form'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { createAddress, deleteAddress, getSettings, listAddresses, updateAddress, type Address } from './api'

const TYPES = [
  { value: 'registered', label: 'Registered office' },
  { value: 'warehouse', label: 'Warehouse' },
  { value: 'pickup', label: 'Pick-up point' },
  { value: 'other', label: 'Other' },
]

type Draft = Omit<Address, 'id'>

const EMPTY: Draft = {
  label: '',
  type: 'registered',
  line1: '',
  line2: '',
  city: '',
  region: '',
  postal_code: '',
  country_code: 'IN',
  phone: '',
  is_primary: false,
}

/** Business addresses (Phase 04): one is always primary. */
export function AddressesPage() {
  const { can } = useAuth()
  const canEdit = can(PERMISSIONS.SETTINGS_MANAGE)
  const [items, setItems] = useState<Address[] | null>(null)
  const [countries, setCountries] = useState<Array<{ value: string; label: string }>>([])
  const [loadError, setLoadError] = useState<ApiError | null>(null)
  const [attempt, setAttempt] = useState(0)
  const [editing, setEditing] = useState<Address | 'new' | null>(null)
  const [draft, setDraft] = useState<Draft>(EMPTY)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})
  const [notice, setNotice] = useState<string | null>(null)

  const refresh = useCallback(() => setAttempt((n) => n + 1), [])

  useEffect(() => {
    let active = true
    Promise.all([listAddresses(), getSettings()])
      .then(([list, settings]) => {
        if (!active) return
        setItems(list)
        setCountries(Object.entries(settings.options.countries).map(([value, label]) => ({ value, label })))
      })
      .catch((e: unknown) => active && setLoadError(e instanceof ApiError ? e : null))
    return () => {
      active = false
    }
  }, [attempt])

  if (loadError !== null) return <ErrorState message={loadError.message} requestId={loadError.requestId} onRetry={refresh} />
  if (items === null) return <LoadingState label="Loading addresses…" />

  const startEdit = (target: Address | 'new') => {
    setEditing(target)
    setDraft(target === 'new' ? { ...EMPTY, is_primary: items.length === 0 } : { ...target })
    setError(null)
    setFields({})
  }

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setError(null)
    setFields({})
    const body = { ...draft }
    try {
      if (editing === 'new') await createAddress(body)
      else if (editing !== null) await updateAddress(editing.id, body)
      setNotice('Address saved.')
      setEditing(null)
      refresh()
    } catch (e) {
      setFields(fieldErrors(e))
      setError(e instanceof ApiError ? e.message : 'The address could not be saved.')
    }
  }

  const set = (key: keyof Draft) => (e: { target: { value: string } }) => setDraft((d) => ({ ...d, [key]: e.target.value }))

  return (
    <div style={{ maxWidth: '48rem' }}>
      <div className="d-flex justify-content-between align-items-center mb-2">
        <h2 className="h5 mb-0">Business addresses</h2>
        {canEdit && editing === null ? (
          <button type="button" className="btn btn-primary btn-sm" onClick={() => startEdit('new')}>
            Add an address
          </button>
        ) : null}
      </div>
      {notice !== null ? (
        <div className="alert alert-success" role="status">
          {notice}
        </div>
      ) : null}

      {editing !== null ? (
        <form className="card card-body mb-3" onSubmit={submit} noValidate aria-label={editing === 'new' ? 'New address' : 'Edit address'}>
          <FormError message={error} fields={fields} />
          <div className="row">
            <TextField className="col-md-6 mb-3" label="Name of this address" required value={draft.label} errors={fields.label} onChange={set('label')} />
            <SelectField className="col-md-6 mb-3" label="Type" options={TYPES} value={draft.type} errors={fields.type} onChange={set('type')} />
          </div>
          <TextField label="Address line 1" required value={draft.line1} errors={fields.line1} onChange={set('line1')} />
          <TextField label="Address line 2 (optional)" value={draft.line2 ?? ''} errors={fields.line2} onChange={set('line2')} />
          <div className="row">
            <TextField className="col-md-4 mb-3" label="City" required value={draft.city} errors={fields.city} onChange={set('city')} />
            <TextField className="col-md-4 mb-3" label="State / region" value={draft.region ?? ''} errors={fields.region} onChange={set('region')} />
            <TextField className="col-md-4 mb-3" label="Postal code" value={draft.postal_code ?? ''} errors={fields.postal_code} onChange={set('postal_code')} />
          </div>
          <div className="row">
            <SelectField className="col-md-6 mb-3" label="Country" options={countries} value={draft.country_code} errors={fields.country_code} onChange={set('country_code')} />
            <TextField className="col-md-6 mb-3" label="Phone (optional)" type="tel" value={draft.phone ?? ''} errors={fields.phone} onChange={set('phone')} />
          </div>
          <CheckboxField
            label="Primary address"
            checked={draft.is_primary}
            disabled={editing !== 'new' && editing.is_primary}
            onChange={(e) => setDraft((d) => ({ ...d, is_primary: e.target.checked }))}
          />
          <div className="d-flex gap-2 mt-2">
            <button type="submit" className="btn btn-primary">
              Save address
            </button>
            <button type="button" className="btn btn-outline-secondary" onClick={() => setEditing(null)}>
              Cancel
            </button>
          </div>
        </form>
      ) : null}

      {items.length === 0 ? (
        <EmptyState title="No business address yet." />
      ) : (
        <ul className="list-group">
          {items.map((a) => (
            <li key={a.id} className="list-group-item d-flex justify-content-between align-items-start gap-2">
              <div>
                <div className="fw-semibold">
                  {a.label} {a.is_primary ? <span className="badge text-bg-primary ms-1">Primary</span> : null}
                </div>
                <div className="small text-body-secondary">
                  {[a.line1, a.line2, a.city, a.region, a.postal_code, a.country_code].filter(Boolean).join(', ')}
                </div>
              </div>
              {canEdit ? (
                <div className="d-flex gap-2">
                  <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => startEdit(a)}>
                    Edit
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-danger"
                    onClick={async () => {
                      if (!window.confirm(`Delete the address "${a.label}"?`)) return
                      try {
                        await deleteAddress(a.id)
                        setNotice('Address deleted.')
                        refresh()
                      } catch (e) {
                        setNotice(e instanceof ApiError ? e.message : 'The address could not be deleted.')
                      }
                    }}
                  >
                    Delete
                  </button>
                </div>
              ) : null}
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
