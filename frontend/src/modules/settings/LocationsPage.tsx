import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { CheckboxField, FormError, SelectField, TextField } from '../../shared/ui/Form'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import {
  createAddress,
  deleteAddress,
  getSettings,
  listAddresses,
  updateAddress,
  type Address,
  type OpeningHours,
} from './api'

const TYPES = [
  { value: 'registered', label: 'Registered office' },
  { value: 'store', label: 'Shop / branch' },
  { value: 'warehouse', label: 'Warehouse' },
  { value: 'pickup', label: 'Pick-up point' },
  { value: 'other', label: 'Other' },
]
const TYPE_LABEL = Object.fromEntries(TYPES.map((t) => [t.value, t.label]))

const DAYS: [keyof OpeningHours['days'], string][] = [
  ['mon', 'Monday'],
  ['tue', 'Tuesday'],
  ['wed', 'Wednesday'],
  ['thu', 'Thursday'],
  ['fri', 'Friday'],
  ['sat', 'Saturday'],
  ['sun', 'Sunday'],
]

const DEFAULT_HOURS: OpeningHours = {
  days: {
    mon: { open: '09:00', close: '18:00' },
    tue: { open: '09:00', close: '18:00' },
    wed: { open: '09:00', close: '18:00' },
    thu: { open: '09:00', close: '18:00' },
    fri: { open: '09:00', close: '18:00' },
    sat: { open: '10:00', close: '16:00' },
    sun: null,
  },
  note: '',
}

type Draft = Omit<Address, 'id' | 'latitude' | 'longitude'> & { latitude: string; longitude: string }

const EMPTY: Draft = {
  label: '',
  type: 'store',
  line1: '',
  line2: '',
  city: '',
  region: '',
  postal_code: '',
  country_code: 'IN',
  phone: '',
  email: '',
  latitude: '',
  longitude: '',
  opening_hours: null,
  is_primary: false,
  show_in_footer: false,
  show_in_locator: false,
  pickup_available: false,
  is_active: true,
}

/**
 * Store locations (Phase 04 addresses, extended in Phase 05 Addendum A): offices, shops/branches,
 * warehouses and pick-up points, with map pin and opening hours, and what the storefront shows
 * (footer, "Our stores" page). One location is always primary.
 */
export function LocationsPage() {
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
  if (items === null) return <LoadingState label="Loading locations…" />

  const startEdit = (target: Address | 'new') => {
    setEditing(target)
    setDraft(
      target === 'new'
        ? { ...EMPTY, is_primary: items.length === 0, show_in_footer: items.length === 0 }
        : {
            ...target,
            latitude: target.latitude === null ? '' : String(target.latitude),
            longitude: target.longitude === null ? '' : String(target.longitude),
          },
    )
    setError(null)
    setFields({})
  }

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setError(null)
    setFields({})
    const body = { ...draft, latitude: draft.latitude.trim(), longitude: draft.longitude.trim() }
    try {
      if (editing === 'new') await createAddress(body)
      else if (editing !== null) await updateAddress(editing.id, body)
      setNotice('Location saved.')
      setEditing(null)
      refresh()
    } catch (e) {
      setFields(fieldErrors(e))
      setError(e instanceof ApiError ? e.message : 'The location could not be saved.')
    }
  }

  const set = (key: keyof Draft) => (e: { target: { value: string } }) => setDraft((d) => ({ ...d, [key]: e.target.value }))
  const flag = (key: keyof Draft) => (e: { target: { checked: boolean } }) => setDraft((d) => ({ ...d, [key]: e.target.checked }))
  const hours = draft.opening_hours
  const setDay = (day: keyof OpeningHours['days'], value: { open: string; close: string } | null) =>
    setDraft((d) => (d.opening_hours === null ? d : { ...d, opening_hours: { ...d.opening_hours, days: { ...d.opening_hours.days, [day]: value } } }))
  const mapLink =
    draft.latitude.trim() !== '' && draft.longitude.trim() !== ''
      ? `https://www.google.com/maps?q=${encodeURIComponent(`${draft.latitude.trim()},${draft.longitude.trim()}`)}`
      : null

  return (
    <div style={{ maxWidth: '52rem' }}>
      <div className="d-flex justify-content-between align-items-center mb-2">
        <h2 className="h5 mb-0">Locations</h2>
        {canEdit && editing === null ? (
          <button type="button" className="btn btn-primary btn-sm" onClick={() => startEdit('new')}>
            Add a location
          </button>
        ) : null}
      </div>
      <p className="small text-body-secondary">
        Your offices, shops and branches, warehouses and pick-up points. Choose which appear in the storefront footer and on the
        “Our stores” page.
      </p>
      {notice !== null ? (
        <div className="alert alert-success" role="status">
          {notice}
        </div>
      ) : null}

      {editing !== null ? (
        <form className="card card-body mb-3" onSubmit={submit} noValidate aria-label={editing === 'new' ? 'New location' : 'Edit location'}>
          <FormError message={error} fields={fields} />
          <div className="row">
            <TextField className="col-md-6 mb-3" label="Name of this location" required value={draft.label} errors={fields.label} onChange={set('label')} />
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
            <SelectField className="col-md-4 mb-3" label="Country" options={countries} value={draft.country_code} errors={fields.country_code} onChange={set('country_code')} />
            <TextField className="col-md-4 mb-3" label="Phone (optional)" type="tel" value={draft.phone ?? ''} errors={fields.phone} onChange={set('phone')} />
            <TextField className="col-md-4 mb-3" label="Email (optional)" type="email" value={draft.email ?? ''} errors={fields.email} onChange={set('email')} />
          </div>
          <fieldset className="mb-3">
            <legend className="form-label fs-6">Map pin (optional)</legend>
            <div className="row align-items-end">
              <TextField className="col-md-4 mb-2" label="Latitude" inputMode="decimal" placeholder="18.5362" value={draft.latitude} errors={fields.latitude} onChange={set('latitude')} />
              <TextField className="col-md-4 mb-2" label="Longitude" inputMode="decimal" placeholder="73.8939" value={draft.longitude} errors={fields.longitude} onChange={set('longitude')} />
              <div className="col-md-4 mb-3 small">
                {mapLink !== null ? (
                  <a href={mapLink} target="_blank" rel="noopener noreferrer">
                    Check the pin in Google Maps
                  </a>
                ) : (
                  <span className="text-body-secondary">In Google Maps, right-click the place to copy its coordinates.</span>
                )}
              </div>
            </div>
          </fieldset>

          <fieldset className="mb-3">
            <legend className="form-label fs-6">Opening hours</legend>
            <CheckboxField
              label="Show opening hours"
              checked={hours !== null}
              onChange={(e) => setDraft((d) => ({ ...d, opening_hours: e.target.checked ? structuredClone(DEFAULT_HOURS) : null }))}
            />
            {hours !== null ? (
              <div className="ms-1">
                {DAYS.map(([day, name]) => {
                  const entry = hours.days[day]
                  return (
                    <div className="row g-2 align-items-center mb-1" key={day}>
                      <div className="col-4 col-md-3 small">{name}</div>
                      <div className="col-8 col-md-3">
                        <div className="form-check mb-0">
                          <input
                            id={`hours-${day}-closed`}
                            className="form-check-input"
                            type="checkbox"
                            checked={entry === null}
                            onChange={(e) => setDay(day, e.target.checked ? null : { open: '09:00', close: '18:00' })}
                          />
                          <label className="form-check-label small" htmlFor={`hours-${day}-closed`}>
                            Closed
                          </label>
                        </div>
                      </div>
                      {entry !== null ? (
                        <>
                          <div className="col-6 col-md-3">
                            <label className="visually-hidden" htmlFor={`hours-${day}-open`}>{`${name} opens`}</label>
                            <input id={`hours-${day}-open`} type="time" className="form-control form-control-sm" value={entry.open} onChange={(e) => setDay(day, { ...entry, open: e.target.value })} />
                          </div>
                          <div className="col-6 col-md-3">
                            <label className="visually-hidden" htmlFor={`hours-${day}-close`}>{`${name} closes`}</label>
                            <input id={`hours-${day}-close`} type="time" className="form-control form-control-sm" value={entry.close} onChange={(e) => setDay(day, { ...entry, close: e.target.value })} />
                          </div>
                        </>
                      ) : null}
                      {fields[`opening_hours.${day}`] ? <div className="col-12 small text-danger">{fields[`opening_hours.${day}`]?.join(' ')}</div> : null}
                    </div>
                  )
                })}
                <TextField
                  className="mt-2"
                  label="Note (optional)"
                  placeholder="Closed on public holidays"
                  maxLength={200}
                  value={hours.note}
                  errors={fields['opening_hours.note']}
                  onChange={(e) => setDraft((d) => (d.opening_hours === null ? d : { ...d, opening_hours: { ...d.opening_hours, note: e.target.value } }))}
                />
              </div>
            ) : null}
          </fieldset>

          <fieldset className="mb-2">
            <legend className="form-label fs-6">On your storefront and in the store</legend>
            <CheckboxField label="Show in the storefront footer" checked={draft.show_in_footer} errors={fields.show_in_footer} onChange={flag('show_in_footer')} />
            <CheckboxField label="Show on the “Our stores” page" checked={draft.show_in_locator} errors={fields.show_in_locator} onChange={flag('show_in_locator')} />
            <CheckboxField label="Customers can pick up orders here (used when checkout arrives)" checked={draft.pickup_available} onChange={flag('pickup_available')} />
            <CheckboxField label="Active" checked={draft.is_active} errors={fields.is_active} onChange={flag('is_active')} />
            <CheckboxField label="Primary location" checked={draft.is_primary} disabled={editing !== 'new' && editing.is_primary} onChange={flag('is_primary')} />
          </fieldset>
          <div className="d-flex gap-2 mt-2">
            <button type="submit" className="btn btn-primary">
              Save location
            </button>
            <button type="button" className="btn btn-outline-secondary" onClick={() => setEditing(null)}>
              Cancel
            </button>
          </div>
        </form>
      ) : null}

      {items.length === 0 ? (
        <EmptyState title="No locations yet." />
      ) : (
        <ul className="list-group">
          {items.map((a) => (
            <li key={a.id} className={`list-group-item d-flex justify-content-between align-items-start gap-2 ${a.is_active ? '' : 'text-body-secondary'}`}>
              <div>
                <div className="fw-semibold d-flex flex-wrap gap-1 align-items-center">
                  {a.label}
                  <span className="badge text-bg-light border">{TYPE_LABEL[a.type] ?? a.type}</span>
                  {a.is_primary ? <span className="badge text-bg-primary">Primary</span> : null}
                  {a.show_in_footer ? <span className="badge text-bg-secondary">Footer</span> : null}
                  {a.show_in_locator ? <span className="badge text-bg-info">Our stores</span> : null}
                  {a.pickup_available ? <span className="badge text-bg-success">Pick-up</span> : null}
                  {!a.is_active ? <span className="badge text-bg-warning">Inactive</span> : null}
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
                      if (!window.confirm(`Delete the location "${a.label}"?`)) return
                      try {
                        await deleteAddress(a.id)
                        setNotice('Location deleted.')
                        refresh()
                      } catch (e) {
                        setNotice(e instanceof ApiError ? e.message : 'The location could not be deleted.')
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
