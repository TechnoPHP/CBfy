import { useEffect, useMemo, useState } from 'react'
import { TextField } from '../../shared/ui/Form'
import type { DesignContext } from './DesignPage'
import { contrastWarnings, createStoreTheme, previewUrl, saveDraft, updateStoreTheme, type Theme, type Tokens } from './api'
import { DEVICES, type Device } from './devices'
import { PreviewFrame } from './PreviewFrame'

interface ThemeEditorProps extends DesignContext {
  theme: Theme
  onDone: () => void
}

/**
 * Edit a theme's colors and fonts with a live preview of the draft layout (updates shortly after
 * each change) and readability warnings. Apply to the draft, save as the store's own theme, or
 * (for the store's own theme) save the changes. Nothing reaches customers until published.
 */
export function ThemeEditor({ library, draft, theme, busy, run, change, onDone, fields }: ThemeEditorProps) {
  const [tokens, setTokens] = useState<Tokens>({ ...theme.tokens })
  const [debounced, setDebounced] = useState<Tokens>({})
  const [name, setName] = useState(theme.source === 'store' ? theme.name : `${theme.name} (my colors)`)
  const [device, setDevice] = useState<Device>('desktop')
  const definitions = library.tokens

  const changed = useMemo(() => {
    const out: Tokens = {}
    for (const [key, value] of Object.entries(tokens)) {
      if (String(theme.tokens[key]) !== String(value)) out[key] = value
    }
    return out
  }, [tokens, theme.tokens])

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(changed), 500)
    return () => window.clearTimeout(timer)
  }, [changed])

  const warnings = contrastWarnings(tokens)
  const set = (key: string, value: string | number) => setTokens((t) => ({ ...t, [key]: value }))
  const base = theme.source === 'store' ? (theme.base_theme ?? 'daylight') : theme.ref
  const colorKeys = Object.entries(definitions).filter(([, d]) => d.type === 'color')
  const fontKeys = Object.entries(definitions).filter(([, d]) => d.group === 'fonts')

  const applyToDraft = () =>
    change({ theme: { source: theme.source, ref: theme.ref }, tokens }, 'Colors applied to the draft.').then((ok) => {
      if (ok) onDone()
    })

  const saveAsMine = () =>
    run(async () => {
      const created = await createStoreTheme(name.trim(), base, tokens)
      await saveDraft(draft.revision, { theme: { source: 'store', ref: created.ref } })
    }, `Saved as “${name.trim()}” and chosen for the draft.`).then((ok) => {
      if (ok) onDone()
    })

  const saveChanges = () =>
    run(async () => {
      await updateStoreTheme(theme.uuid ?? '', { tokens, name: name.trim() })
    }, 'Theme saved. If the draft uses it, the draft now has the new colors.').then((ok) => {
      if (ok) onDone()
    })

  return (
    <div>
      <div className="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h2 className="h5 mb-0 me-auto">
          {theme.source === 'store' ? `Edit “${theme.name}”` : `Customize ${theme.name}`}
        </h2>
        <button type="button" className="btn btn-sm btn-outline-secondary" onClick={onDone}>
          Cancel
        </button>
      </div>
      <div className="row g-4">
        <div className="col-lg-5">
          <TextField label="Theme name" value={name} maxLength={60} onChange={(e) => setName(e.target.value)} errors={fields.name} />
          <fieldset className="mb-3">
            <legend className="h6">Colors</legend>
            <div className="row g-2">
              {colorKeys.map(([key, d]) => (
                <div className="col-sm-6" key={key}>
                  <label className="form-label small mb-0 d-flex align-items-center gap-2" htmlFor={`token-${key}`}>
                    <input
                      id={`token-${key}`}
                      type="color"
                      className="form-control form-control-color form-control-sm"
                      value={String(tokens[key] ?? '#000000')}
                      onChange={(e) => set(key, e.target.value)}
                    />
                    <span>{d.label}</span>
                  </label>
                  {fields[`tokens.${key}`]?.map((m) => (
                    <div key={m} className="small text-danger">
                      {m}
                    </div>
                  ))}
                </div>
              ))}
            </div>
          </fieldset>
          <fieldset className="mb-3">
            <legend className="h6">Fonts</legend>
            {fontKeys.map(([key, d]) => (
              <div className="mb-2" key={key}>
                <label className="form-label small mb-0" htmlFor={`token-${key}`}>
                  {d.label}
                </label>
                {d.type === 'font' ? (
                  <select id={`token-${key}`} className="form-select form-select-sm" value={String(tokens[key])} onChange={(e) => set(key, e.target.value)}>
                    {Object.entries(library.fonts).map(([code, label]) => (
                      <option key={code} value={code}>
                        {label}
                      </option>
                    ))}
                  </select>
                ) : d.type === 'weight' ? (
                  <select id={`token-${key}`} className="form-select form-select-sm" value={String(tokens[key])} onChange={(e) => set(key, e.target.value)}>
                    {['400', '500', '600', '700', '800'].map((w) => (
                      <option key={w} value={w}>
                        {w}
                      </option>
                    ))}
                  </select>
                ) : (
                  <input
                    id={`token-${key}`}
                    type="number"
                    className="form-control form-control-sm"
                    min={d.min}
                    max={d.max}
                    value={Number(tokens[key])}
                    onChange={(e) => set(key, Number(e.target.value))}
                  />
                )}
              </div>
            ))}
          </fieldset>
          {warnings.length > 0 ? (
            <div className="alert alert-warning small" role="status">
              <strong>Hard to read for some visitors:</strong>
              <ul className="mb-0">
                {warnings.map((w) => (
                  <li key={w.label}>
                    {w.label} (contrast {w.ratio}:1, aim for at least 4.5:1)
                  </li>
                ))}
              </ul>
            </div>
          ) : (
            <p className="small text-success">All text passes the readability check (WCAG AA).</p>
          )}
          <div className="d-flex flex-wrap gap-2">
            <button type="button" className="btn btn-primary btn-sm" disabled={busy} onClick={() => void applyToDraft()}>
              Apply to draft
            </button>
            {theme.source === 'store' ? (
              <button type="button" className="btn btn-outline-primary btn-sm" disabled={busy || name.trim() === ''} onClick={() => void saveChanges()}>
                Save theme
              </button>
            ) : null}
            <button type="button" className="btn btn-outline-primary btn-sm" disabled={busy || name.trim() === ''} onClick={() => void saveAsMine()}>
              {theme.source === 'store' ? 'Save as a new theme' : 'Save as my theme'}
            </button>
          </div>
        </div>
        <div className="col-lg-7">
          <div className="d-flex align-items-center gap-2 mb-2">
            <span className="small fw-semibold me-auto">Live preview ({library.layouts.find((l) => l.code === draft.layout_code)?.name} layout)</span>
            <div className="btn-group btn-group-sm" role="group" aria-label="Screen size">
              {(Object.keys(DEVICES) as Device[]).map((d) => (
                <button key={d} type="button" className={`btn ${device === d ? 'btn-secondary' : 'btn-outline-secondary'}`} aria-pressed={device === d} onClick={() => setDevice(d)}>
                  {DEVICES[d].label}
                </button>
              ))}
            </div>
          </div>
          <PreviewFrame src={previewUrl(draft.layout_code, theme, debounced)} title="Theme preview" device={device} />
        </div>
      </div>
    </div>
  )
}
