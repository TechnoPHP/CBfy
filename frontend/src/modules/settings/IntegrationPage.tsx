import { useEffect, useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { CheckboxField, FormError, SelectField, TextField } from '../../shared/ui/Form'
import { ErrorState, ForbiddenState, LoadingState } from '../../shared/ui/StateViews'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import { STATUS_LABEL } from './status'
import {
  getIntegration,
  removeCredential,
  saveIntegration,
  testIntegration,
  type Integration,
  type IntegrationValue,
} from './api'

const READ_ONLY_LABELS: Record<string, string> = {
  bucket: 'Bucket',
  region: 'Region',
  folder: 'Your store folder',
  cdn_url: 'CDN address',
}

/**
 * One integration (Phase 04). Secret fields are write-only: they are never filled with the stored
 * value; leaving one empty keeps it, typing a new value replaces it.
 */
export function IntegrationPage() {
  const { code = '' } = useParams()
  const { can } = useAuth()
  const canEdit = can(PERMISSIONS.INTEGRATIONS_MANAGE)
  const [integration, setIntegration] = useState<Integration | null>(null)
  const [settings, setSettings] = useState<Record<string, IntegrationValue>>({})
  const [enabled, setEnabled] = useState(false)
  const [secrets, setSecrets] = useState<Record<string, string>>({})
  const [loadError, setLoadError] = useState<ApiError | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})
  const [notice, setNotice] = useState<{ kind: 'success' | 'danger'; text: string } | null>(null)
  const [busy, setBusy] = useState(false)
  const [recipient, setRecipient] = useState('')

  const show = (next: Integration) => {
    setIntegration(next)
    setSettings({ ...next.settings })
    setEnabled(next.enabled)
    setSecrets({})
  }

  useEffect(() => {
    let active = true
    getIntegration(code)
      .then((i) => active && show(i))
      .catch((e: unknown) => active && setLoadError(e instanceof ApiError ? e : null))
    return () => {
      active = false
    }
  }, [code])

  if (loadError?.status === 403) return <ForbiddenState />
  if (loadError !== null) return <ErrorState message={loadError.message} requestId={loadError.requestId} />
  if (integration === null) return <LoadingState label="Loading integration…" />

  const run = async (action: () => Promise<void>) => {
    setBusy(true)
    setError(null)
    setFields({})
    setNotice(null)
    try {
      await action()
    } catch (e) {
      const errs = fieldErrors(e)
      setFields(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k.replace(/^settings\./, ''), v])))
      setError(e instanceof ApiError ? e.message : 'The request failed.')
    } finally {
      setBusy(false)
    }
  }

  const submit = (event: FormEvent) => {
    event.preventDefault()
    void run(async () => {
      const filled = Object.fromEntries(Object.entries(secrets).filter(([, v]) => v !== ''))
      show(await saveIntegration(code, { enabled, settings, secrets: filled }))
      setNotice({ kind: 'success', text: 'Saved.' })
    })
  }

  const test = () =>
    run(async () => {
      const res = await testIntegration(code, recipient.trim() === '' ? undefined : recipient.trim())
      show(res.integration)
      setNotice({ kind: res.result.ok ? 'success' : 'danger', text: res.result.message })
    })

  const remove = () => {
    if (!window.confirm('Remove the stored credential? The integration will be disabled.')) return
    void run(async () => {
      show(await removeCredential(code))
      setNotice({ kind: 'success', text: 'Credential removed. The integration is disabled.' })
    })
  }

  const setValue = (name: string, value: IntegrationValue) => setSettings((s) => ({ ...s, [name]: value }))
  const anySecretSet = Object.values(integration.secrets).some((s) => s.configured)
  const readOnly = Object.entries(integration.read_only).filter(([k]) => k in READ_ONLY_LABELS)

  return (
    <div style={{ maxWidth: '44rem' }}>
      <p>
        <Link to="..">← All integrations</Link>
      </p>
      <div className="d-flex align-items-center gap-2 mb-1">
        <h2 className="h5 mb-0">{integration.label}</h2>
        <span className={`badge ${STATUS_LABEL[integration.status].badge}`}>{STATUS_LABEL[integration.status].text}</span>
      </div>
      <p className="text-body-secondary">{integration.description}</p>
      {code === 'storage' ? (
        <details className="small mb-3">
          <summary>Recommended AWS permissions</summary>
          <p className="mt-2 mb-1">
            Create an IAM user for this store with only these permissions, and enter its keys below. The keys are stored
            encrypted and never shown again.
          </p>
          <pre className="bg-body-tertiary p-2 rounded small mb-0">
            {`{"Effect": "Allow",
 "Action": ["s3:PutObject", "s3:GetObject", "s3:DeleteObject"],
 "Resource": "arn:aws:s3:::${String(settings.bucket || '<bucket>')}/${String(settings.folder ? `${String(settings.folder)}/` : '')}*"}`}
          </pre>
        </details>
      ) : null}

      {notice !== null ? (
        <div className={`alert alert-${notice.kind}`} role={notice.kind === 'danger' ? 'alert' : 'status'}>
          {notice.text}
        </div>
      ) : null}

      {readOnly.length > 0 ? (
        <div className="card card-body mb-3">
          <h3 className="h6">Provided by the platform (read-only)</h3>
          <dl className="row mb-0 small">
            {readOnly.map(([key, value]) => (
              <div className="d-contents" key={key}>
                <dt className="col-sm-4">{READ_ONLY_LABELS[key]}</dt>
                <dd className="col-sm-8">
                  <code>{value === null || value === '' ? 'not set on the server' : String(value)}</code>
                </dd>
              </div>
            ))}
          </dl>
        </div>
      ) : null}

      <form onSubmit={submit} noValidate>
        <FormError message={error} fields={fields} />
        {!canEdit ? <p className="small text-body-secondary">You can view this integration but not change it.</p> : null}
        <CheckboxField label="Enabled" checked={enabled} disabled={!canEdit} onChange={(e) => setEnabled(e.target.checked)} errors={fields.enabled} />

        {Object.entries(integration.fields).map(([name, field]) => {
          const value = settings[name]
          if (field.type === 'bool') {
            return (
              <CheckboxField
                key={name}
                label={field.label}
                checked={value === true}
                disabled={!canEdit}
                errors={fields[name]}
                onChange={(e) => setValue(name, e.target.checked)}
              />
            )
          }
          if (field.type === 'enum' && typeof field.options === 'object') {
            return (
              <SelectField
                key={name}
                label={field.label}
                options={Object.entries(field.options).map(([v, l]) => ({ value: v, label: l }))}
                value={String(value ?? '')}
                disabled={!canEdit}
                errors={fields[name]}
                onChange={(e) => setValue(name, e.target.value)}
              />
            )
          }
          if (field.type === 'list' && typeof field.options === 'object') {
            const list = Array.isArray(value) ? value : []
            return (
              <fieldset key={name} className="mb-3">
                <legend className="form-label fs-6">{field.label}</legend>
                {Object.entries(field.options).map(([v, l]) => (
                  <CheckboxField
                    key={v}
                    className="form-check form-check-inline"
                    label={l}
                    checked={list.includes(v)}
                    disabled={!canEdit}
                    onChange={(e) => setValue(name, e.target.checked ? [...list, v] : list.filter((x) => x !== v))}
                  />
                ))}
                {fields[name] ? <div className="text-danger small">{fields[name].join(' ')}</div> : null}
              </fieldset>
            )
          }
          return (
            <TextField
              key={name}
              label={field.label}
              type={field.type === 'int' ? 'number' : field.type === 'email' ? 'email' : 'text'}
              min={field.min}
              max={field.max}
              required={field.required === true}
              value={String(value ?? '')}
              disabled={!canEdit}
              errors={fields[name]}
              onChange={(e) => setValue(name, field.type === 'int' ? Number(e.target.value) : e.target.value)}
            />
          )
        })}

        {code === 'storage' &&
        integration.settings.bucket !== '' &&
        (settings.bucket !== integration.settings.bucket || settings.folder !== integration.settings.folder) ? (
          <div className="alert alert-warning small" role="status">
            Images already uploaded stay in the current bucket and folder. After changing them, upload your logo, favicon and
            other images again.
          </div>
        ) : null}

        {Object.entries(integration.secrets).map(([name, secret]) => (
          <TextField
            key={name}
            label={secret.label}
            type="password"
            autoComplete="new-password"
            value={secrets[name] ?? ''}
            disabled={!canEdit}
            errors={fields[name]}
            hint={
              secret.configured
                ? `${secret.label} is set. Leave this empty to keep it, or enter a new one to replace it.`
                : `${secret.label} is not set.`
            }
            onChange={(e) => setSecrets((s) => ({ ...s, [name]: e.target.value }))}
          />
        ))}

        {canEdit ? (
          <div className="d-flex flex-wrap gap-2 mb-4">
            <button type="submit" className="btn btn-primary" disabled={busy}>
              {busy ? 'Working…' : 'Save'}
            </button>
            {anySecretSet ? (
              <button type="button" className="btn btn-outline-danger" disabled={busy} onClick={remove}>
                Remove credential
              </button>
            ) : null}
          </div>
        ) : null}
      </form>

      {integration.testable ? (
        <div className="card card-body">
          <h3 className="h6">Test the connection</h3>
          {integration.last_test !== null ? (
            <p className="small mb-2">
              Last test: <strong>{integration.last_test.status === 'ok' ? 'passed' : 'failed'}</strong>
              {integration.last_test.at ? ` on ${new Date(integration.last_test.at).toLocaleString()}` : ''}
              {integration.last_test.message ? ` — ${integration.last_test.message}` : ''}
            </p>
          ) : (
            <p className="small mb-2">Not tested since the last change.</p>
          )}
          {code === 'smtp' ? (
            <TextField
              label="Also send a test email to (optional)"
              type="email"
              value={recipient}
              disabled={!canEdit}
              errors={fields.recipient}
              onChange={(e) => setRecipient(e.target.value)}
            />
          ) : null}
          {canEdit ? (
            <div>
              <button type="button" className="btn btn-outline-primary" disabled={busy} onClick={() => void test()}>
                Test connection
              </button>
            </div>
          ) : null}
        </div>
      ) : (
        <p className="small text-body-secondary">These values are checked when you save; there is no connection test.</p>
      )}
    </div>
  )
}
