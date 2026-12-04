import { useEffect, useState, type FormEvent } from 'react'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { FormError, SelectField, TextAreaField, TextField } from '../../shared/ui/Form'
import { ErrorState, ForbiddenState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { getSettings, updateSettings, type SettingsGroup, type SettingsPayload } from './api'

const INTRO: Record<SettingsGroup, string> = {
  general: 'How your business appears to customers and how they can reach you.',
  regional: 'Language and number formats, time zone and the currency your prices are in.',
  storefront:
    'Put the storefront into maintenance while you work on it. The admin keeps working. ' +
    'Suspending a store is done by the platform, not here.',
}

const INPUT_TYPES: Record<string, string> = { email: 'email', phone: 'tel', url: 'url' }

function optionList(payload: SettingsPayload, name: string): Array<{ value: string; label: string }> {
  if (name === 'timezones') return payload.options.timezones.map((tz) => ({ value: tz, label: tz }))
  const map = (payload.options as unknown as Record<string, Record<string, string>>)[name] ?? {}
  return Object.entries(map).map(([value, label]) => ({ value, label }))
}

/** One settings group (general, regional, storefront) drawn from the server's field definitions. */
export function SettingsGroupPage({ group, title }: { group: SettingsGroup; title: string }) {
  const { can } = useAuth()
  const canEdit = can(PERMISSIONS.SETTINGS_MANAGE)
  const [payload, setPayload] = useState<SettingsPayload | null>(null)
  const [values, setValues] = useState<Record<string, string>>({})
  const [loadError, setLoadError] = useState<ApiError | null | undefined>(undefined)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})
  const [saved, setSaved] = useState(false)

  useEffect(() => {
    let active = true
    getSettings()
      .then((p) => {
        if (!active) return
        setPayload(p)
        setValues({ ...p.values[group] })
        setLoadError(null)
      })
      .catch((e: unknown) => active && setLoadError(e instanceof ApiError ? e : null))
    return () => {
      active = false
    }
  }, [group])

  if (loadError !== undefined && loadError !== null && loadError.status === 403) return <ForbiddenState />
  if (loadError !== undefined && loadError !== null) return <ErrorState message={loadError.message} requestId={loadError.requestId} />
  if (payload === null) return <LoadingState label="Loading settings…" />

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setBusy(true)
    setError(null)
    setFields({})
    setSaved(false)
    try {
      const next = await updateSettings({ [group]: values })
      setPayload(next)
      setValues({ ...next.values[group] })
      setSaved(true)
    } catch (e) {
      // Server field keys are "group.key".
      const prefixed = fieldErrors(e)
      setFields(Object.fromEntries(Object.entries(prefixed).map(([k, v]) => [k.replace(`${group}.`, ''), v])))
      setError(e instanceof ApiError ? e.message : 'The settings could not be saved.')
    } finally {
      setBusy(false)
    }
  }

  const definitions = payload.fields[group]
  return (
    <form onSubmit={submit} noValidate style={{ maxWidth: '40rem' }}>
      <h2 className="h5">{title}</h2>
      <p className="text-body-secondary">{INTRO[group]}</p>
      {saved ? (
        <div className="alert alert-success" role="status">
          Settings saved.
        </div>
      ) : null}
      <FormError message={error} fields={fields} />
      {!canEdit ? <p className="small text-body-secondary">You can view these settings but not change them.</p> : null}
      {Object.entries(definitions).map(([key, field]) => {
        const common = {
          label: field.label,
          errors: fields[key],
          disabled: !canEdit,
          required: field.required === true,
        }
        if (field.type === 'enum' && typeof field.options === 'string') {
          return (
            <SelectField
              key={key}
              {...common}
              options={optionList(payload, field.options)}
              value={values[key] ?? ''}
              onChange={(e) => setValues((v) => ({ ...v, [key]: e.target.value }))}
            />
          )
        }
        if (field.type === 'text') {
          return (
            <TextAreaField
              key={key}
              {...common}
              rows={3}
              maxLength={field.max}
              value={values[key] ?? ''}
              onChange={(e) => setValues((v) => ({ ...v, [key]: e.target.value }))}
            />
          )
        }
        return (
          <TextField
            key={key}
            {...common}
            type={INPUT_TYPES[field.type] ?? 'text'}
            maxLength={field.max}
            value={values[key] ?? ''}
            onChange={(e) => setValues((v) => ({ ...v, [key]: e.target.value }))}
          />
        )
      })}
      {canEdit ? (
        <button type="submit" className="btn btn-primary" disabled={busy}>
          {busy ? 'Saving…' : 'Save'}
        </button>
      ) : null}
    </form>
  )
}
