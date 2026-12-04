import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { Link } from 'react-router'
import { ApiError, fieldErrors } from '../../shared/api/client'
import type { DesignContext } from './DesignPage'
import { listAssets, uploadAsset, type Asset, type LayoutField, type LayoutSettings, type SettingValue } from './api'

/**
 * The draft layout's own settings, generated from its definition (header, navigation, hero,
 * page layout, phones and tablets, footer, logo and favicon). Saved to the draft.
 */
export function LayoutSettingsTab({ library, draft, canManage, busy, change, fields }: DesignContext) {
  const layout = library.layouts.find((l) => l.code === draft.layout_code)
  const [values, setValues] = useState<LayoutSettings>(structuredClone(draft.layout_settings))
  const [assets, setAssets] = useState<Asset[]>([])
  const [storageReady, setStorageReady] = useState(true)
  const [uploadError, setUploadError] = useState<string | null>(null)
  const [uploading, setUploading] = useState(false)

  useEffect(() => {
    listAssets()
      .then((res) => {
        setAssets(res.assets)
        setStorageReady(res.storageReady)
      })
      .catch(() => setAssets([]))
  }, [])

  if (layout === undefined) return null

  const set = (group: string, name: string, value: SettingValue) =>
    setValues((v) => ({ ...v, [group]: { ...v[group], [name]: value } }))

  const submit = (event: FormEvent) => {
    event.preventDefault()
    void change({ layout_settings: values }, 'Layout settings saved to the draft.')
  }

  const upload = async (kind: 'logo' | 'favicon', file: File | undefined, group: string, name: string) => {
    if (file === undefined) return
    setUploading(true)
    setUploadError(null)
    try {
      const asset = await uploadAsset(kind, file)
      setAssets((list) => [asset, ...list])
      set(group, name, asset.id)
    } catch (e) {
      const messages = Object.values(fieldErrors(e)).flat()
      setUploadError(messages[0] ?? (e instanceof ApiError ? e.message : 'The upload failed.'))
    } finally {
      setUploading(false)
    }
  }

  const input = (group: string, name: string, field: LayoutField) => {
    const id = `ls-${group}-${name}`
    const value = values[group]?.[name] ?? field.default
    const errors = fields[`layout_settings.${group}.${name}`] ?? []
    const disabled = !canManage
    const invalid = errors.length > 0 ? ' is-invalid' : ''
    let control: ReactNode = null
    switch (field.type) {
      case 'boolean':
        return (
          <div className="form-check form-switch mb-3" key={id}>
            <input id={id} className={`form-check-input${invalid}`} type="checkbox" role="switch" checked={value === true} disabled={disabled} onChange={(e) => set(group, name, e.target.checked)} />
            <label className="form-check-label" htmlFor={id}>
              {field.label}
            </label>
            {errors.map((m) => (
              <div key={m} className="invalid-feedback d-block">
                {m}
              </div>
            ))}
          </div>
        )
      case 'select':
        control = (
          <select id={id} className={`form-select${invalid}`} value={String(value)} disabled={disabled} onChange={(e) => set(group, name, e.target.value)}>
            {Object.entries(field.options ?? {}).map(([k, label]) => (
              <option key={k} value={k}>
                {label}
              </option>
            ))}
          </select>
        )
        break
      case 'integer':
        control = (
          <input id={id} type="number" className={`form-control${invalid}`} min={field.min} max={field.max} value={Number(value)} disabled={disabled} onChange={(e) => set(group, name, Number(e.target.value))} />
        )
        break
      case 'text':
        control = field.multiline ? (
          <textarea id={id} className={`form-control${invalid}`} rows={3} maxLength={field.max} value={String(value ?? '')} disabled={disabled} onChange={(e) => set(group, name, e.target.value)} />
        ) : (
          <input id={id} className={`form-control${invalid}`} maxLength={field.max} value={String(value ?? '')} disabled={disabled} onChange={(e) => set(group, name, e.target.value)} />
        )
        break
      case 'url':
        control = (
          <input id={id} className={`form-control${invalid}`} placeholder="https://… or /page" value={String(value ?? '')} disabled={disabled} onChange={(e) => set(group, name, e.target.value)} />
        )
        break
      case 'asset': {
        const kind = field.kind ?? 'logo'
        const options = assets.filter((a) => a.kind === kind)
        const chosen = options.find((a) => a.id === value)
        control = (
          <div>
            {chosen?.url ? <img src={chosen.url} alt="" className="border rounded mb-2 d-block" style={{ maxHeight: 64, maxWidth: 240 }} /> : null}
            <select
              id={id}
              className={`form-select${invalid}`}
              value={typeof value === 'number' ? String(value) : ''}
              disabled={disabled}
              onChange={(e) => set(group, name, e.target.value === '' ? null : Number(e.target.value))}
            >
              <option value="">{kind === 'logo' ? 'None (show the store name)' : 'None'}</option>
              {options.map((a) => (
                <option key={a.id} value={a.id}>
                  {a.original_name} ({a.width}×{a.height})
                </option>
              ))}
            </select>
            {canManage && !storageReady ? (
              <div className="alert alert-info small mt-2 mb-0" role="status">
                Set up media storage first: images are stored in your own Amazon S3.{' '}
                <Link to="/settings/integrations/storage">Settings → Integrations → Media storage</Link>
              </div>
            ) : null}
            {canManage && storageReady ? (
              <div className="mt-2">
                <label className="form-label small mb-1" htmlFor={`${id}-upload`}>
                  Upload a new {kind} (JPEG, PNG, WebP or GIF{kind === 'favicon' ? '; square, at least 32 px' : ''})
                </label>
                <input
                  id={`${id}-upload`}
                  type="file"
                  className="form-control form-control-sm"
                  accept="image/png,image/jpeg,image/webp,image/gif"
                  disabled={uploading}
                  onChange={(e) => void upload(kind, e.target.files?.[0], group, name)}
                />
              </div>
            ) : null}
          </div>
        )
        break
      }
      case 'social_links': {
        const links = (typeof value === 'object' && value !== null ? value : {}) as Record<string, string>
        control = (
          <div className="row g-2">
            {Object.entries(library.social_networks).map(([network, label]) => (
              <div className="col-sm-6" key={network}>
                <label className="form-label small mb-0" htmlFor={`${id}-${network}`}>
                  {label}
                </label>
                <input
                  id={`${id}-${network}`}
                  className="form-control form-control-sm"
                  placeholder="https://"
                  value={links[network] ?? ''}
                  disabled={disabled}
                  onChange={(e) => set(group, name, { ...links, [network]: e.target.value })}
                />
              </div>
            ))}
          </div>
        )
        break
      }
    }
    return (
      <div className="mb-3" key={id}>
        <label className="form-label" htmlFor={field.type === 'social_links' ? undefined : id}>
          {field.label}
        </label>
        {control}
        {errors.map((m) => (
          <div key={m} className="invalid-feedback d-block">
            {m}
          </div>
        ))}
      </div>
    )
  }

  return (
    <form onSubmit={submit} noValidate>
      <p className="text-body-secondary">
        Settings of the <strong>{layout.name}</strong> layout. Each layout keeps its own settings, so switching layouts doesn't lose them.
      </p>
      {uploadError !== null ? (
        <div className="alert alert-danger" role="alert">
          {uploadError}
        </div>
      ) : null}
      <div className="row g-3">
        {Object.entries(layout.settings).map(([group, definition]) => (
          <div className="col-lg-6" key={group}>
            <fieldset className="card h-100">
              <div className="card-body">
                <legend className="h6">{definition.label}</legend>
                {Object.entries(definition.fields).map(([name, field]) => input(group, name, field))}
              </div>
            </fieldset>
          </div>
        ))}
      </div>
      {canManage ? (
        <div className="mt-3">
          <button type="submit" className="btn btn-primary" disabled={busy}>
            {busy ? 'Saving…' : 'Save to draft'}
          </button>
        </div>
      ) : null}
    </form>
  )
}
