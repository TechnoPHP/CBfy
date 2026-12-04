import { useId, useState } from 'react'
import type { FieldDefinition, LinkTarget, LinkValue, MediaItem, ProductSourceValue, Settings, WidgetLibrary } from './api'
import { MediaPicker } from './MediaLibrary'
import { RichTextEditor } from './RichTextEditor'

/** What every field input may need from the builder. */
export interface FieldEnv {
  library: WidgetLibrary
  /** Known images (thumbnails for picked ids). */
  media: Record<number, MediaItem>
  rememberMedia: (items: MediaItem[]) => void
  canManage: boolean
  readOnly: boolean
}

interface FieldInputProps {
  name: string
  field: FieldDefinition
  value: unknown
  onChange: (value: unknown) => void
  env: FieldEnv
  errors?: string[] | undefined
}

/** One settings field of a widget or section, chosen by its type (plan §4 field list). */
export function FieldInput({ name, field, value, onChange, env, errors = [] }: FieldInputProps) {
  const id = useId()
  const invalid = errors.length > 0
  const feedback = invalid ? (
    <div id={`${id}-error`} className="invalid-feedback d-block">
      {errors.join(' ')}
    </div>
  ) : null
  const describedBy = invalid ? `${id}-error` : undefined
  const label = (
    <label className="form-label" htmlFor={id}>
      {field.label}
    </label>
  )

  switch (field.type) {
    case 'text': {
      const text = typeof value === 'string' ? value : ''
      const common = {
        id,
        className: `form-control${invalid ? ' is-invalid' : ''}`,
        value: text,
        maxLength: field.max,
        readOnly: env.readOnly,
        'aria-invalid': invalid || undefined,
        'aria-describedby': describedBy,
      }
      return (
        <div className="mb-3">
          {label}
          {field.multiline ? (
            <textarea {...common} rows={3} onChange={(e) => onChange(e.target.value)} />
          ) : (
            <input {...common} type="text" onChange={(e) => onChange(e.target.value)} />
          )}
          {field.max !== undefined ? <div className="form-text">{text.length} / {field.max}</div> : null}
          {feedback}
        </div>
      )
    }
    case 'richtext':
      return (
        <RichTextEditor
          label={field.label}
          value={typeof value === 'string' ? value : ''}
          onChange={onChange}
          readOnly={env.readOnly}
          errors={errors}
        />
      )
    case 'select':
      return (
        <div className="mb-3">
          {label}
          <select
            id={id}
            className={`form-select${invalid ? ' is-invalid' : ''}`}
            value={String(value ?? '')}
            disabled={env.readOnly}
            aria-describedby={describedBy}
            onChange={(e) => onChange(e.target.value)}
          >
            {Object.entries(field.options ?? {}).map(([key, text]) => (
              <option key={key} value={key}>
                {text}
              </option>
            ))}
          </select>
          {feedback}
        </div>
      )
    case 'boolean':
      return (
        <div className="form-check form-switch mb-3">
          <input
            id={id}
            className="form-check-input"
            type="checkbox"
            role="switch"
            checked={value === true}
            disabled={env.readOnly}
            onChange={(e) => onChange(e.target.checked)}
          />
          <label className="form-check-label" htmlFor={id}>
            {field.label}
          </label>
          {feedback}
        </div>
      )
    case 'integer':
      return (
        <div className="mb-3">
          {label}
          <input
            id={id}
            type="number"
            className={`form-control${invalid ? ' is-invalid' : ''}`}
            min={field.min}
            max={field.max}
            step={1}
            value={typeof value === 'number' ? value : ''}
            readOnly={env.readOnly}
            aria-describedby={describedBy}
            onChange={(e) => onChange(e.target.value === '' ? field.min ?? 0 : Math.round(Number(e.target.value)))}
          />
          {feedback}
        </div>
      )
    case 'theme_color': {
      const allowed = field.allow ?? ['none', ...env.library.colors.map((c) => c.name)]
      const labels = Object.fromEntries(env.library.colors.map((c) => [c.name, c.label]))
      return (
        <div className="mb-3">
          {label}
          <select
            id={id}
            className={`form-select${invalid ? ' is-invalid' : ''}`}
            value={String(value ?? 'none')}
            disabled={env.readOnly}
            aria-describedby={`${id}-hint${describedBy ? ` ${describedBy}` : ''}`}
            onChange={(e) => onChange(e.target.value)}
          >
            {allowed.map((name) => (
              <option key={name} value={name}>
                {name === 'none' ? 'None' : (labels[name] ?? name)}
              </option>
            ))}
          </select>
          <div id={`${id}-hint`} className="form-text">
            Colors come from your theme, so the page follows it if you change the theme.
          </div>
          {feedback}
        </div>
      )
    }
    case 'video':
    case 'email':
      return (
        <div className="mb-3">
          {label}
          <input
            id={id}
            type={field.type === 'email' ? 'email' : 'url'}
            className={`form-control${invalid ? ' is-invalid' : ''}`}
            value={typeof value === 'string' ? value : ''}
            placeholder={field.type === 'video' ? 'https://www.youtube.com/watch?v=…' : ''}
            readOnly={env.readOnly}
            aria-describedby={describedBy}
            onChange={(e) => onChange(e.target.value)}
          />
          {feedback}
        </div>
      )
    case 'datetime':
      return (
        <div className="mb-3">
          {label}
          <input
            id={id}
            type="datetime-local"
            className={`form-control${invalid ? ' is-invalid' : ''}`}
            value={typeof value === 'string' ? value : ''}
            readOnly={env.readOnly}
            aria-describedby={describedBy}
            onChange={(e) => onChange(e.target.value.slice(0, 16))}
          />
          {feedback}
        </div>
      )
    case 'link':
      return (
        <LinkInput
          id={id}
          label={field.label}
          value={(value as LinkValue | null) ?? { kind: 'none' }}
          pages={env.library.pages}
          readOnly={env.readOnly}
          onChange={onChange}
          feedback={feedback}
        />
      )
    case 'media':
    case 'media_list':
      return (
        <MediaInput
          label={field.label}
          multiple={field.type === 'media_list'}
          max={field.max ?? 1}
          value={field.type === 'media' ? (typeof value === 'number' ? [value] : []) : Array.isArray(value) ? (value as number[]) : []}
          onChange={(ids) => onChange(field.type === 'media' ? (ids[0] ?? null) : ids)}
          env={env}
          feedback={feedback}
        />
      )
    case 'product_source': {
      const source = (value as ProductSourceValue | null) ?? { source: 'featured', count: 8, category: null }
      return (
        <fieldset className="mb-3">
          <legend className="form-label fs-6">{field.label}</legend>
          <div className="row g-2">
            <div className="col-7">
              <label className="visually-hidden" htmlFor={id}>
                Which products
              </label>
              <select
                id={id}
                className="form-select"
                value={source.source}
                disabled={env.readOnly}
                onChange={(e) => onChange({ ...source, source: e.target.value })}
              >
                {Object.entries(env.library.product_sources).map(([key, text]) => (
                  <option key={key} value={key}>
                    {text}
                  </option>
                ))}
              </select>
            </div>
            <div className="col-5">
              <label className="visually-hidden" htmlFor={`${id}-count`}>
                How many
              </label>
              <input
                id={`${id}-count`}
                className="form-control"
                type="number"
                min={field.min}
                max={field.max}
                value={source.count}
                readOnly={env.readOnly}
                onChange={(e) => onChange({ ...source, count: Math.round(Number(e.target.value)) })}
              />
            </div>
            {source.source === 'category' ? (
              <div className="col-12">
                <label className="form-label small" htmlFor={`${id}-category`}>
                  Category address
                </label>
                <input
                  id={`${id}-category`}
                  className="form-control"
                  value={source.category ?? ''}
                  readOnly={env.readOnly}
                  onChange={(e) => onChange({ ...source, category: e.target.value })}
                />
              </div>
            ) : null}
          </div>
          <div className="form-text">Products appear on the storefront once your catalog exists (Phase 07).</div>
          {feedback}
        </fieldset>
      )
    }
    case 'items':
      return (
        <ItemsInput
          name={name}
          field={field}
          value={Array.isArray(value) ? (value as Settings[]) : []}
          onChange={onChange}
          env={env}
          errors={errors}
        />
      )
  }
  return null
}

interface LinkInputProps {
  id: string
  label: string
  value: LinkValue
  pages: LinkTarget[]
  readOnly: boolean
  onChange: (value: LinkValue) => void
  feedback: React.ReactNode
}

function LinkInput({ id, label, value, pages, readOnly, onChange, feedback }: LinkInputProps) {
  const kinds: Record<LinkValue['kind'], string> = {
    none: 'No link',
    home: 'Home page',
    stores: 'Our stores',
    page: 'One of my pages',
    url: 'Web address',
  }
  return (
    <fieldset className="mb-3">
      <legend className="form-label fs-6">{label}</legend>
      <label className="visually-hidden" htmlFor={id}>
        {label}: where it goes
      </label>
      <select
        id={id}
        className="form-select mb-2"
        value={value.kind}
        disabled={readOnly}
        onChange={(e) => {
          const kind = e.target.value as LinkValue['kind']
          if (kind === 'page') onChange({ kind, page: pages[0]?.uuid ?? '' })
          else if (kind === 'url') onChange({ kind, url: '' })
          else onChange({ kind })
        }}
      >
        {(Object.keys(kinds) as LinkValue['kind'][]).map((kind) => (
          <option key={kind} value={kind}>
            {kinds[kind]}
          </option>
        ))}
      </select>
      {value.kind === 'page' ? (
        <>
          <label className="visually-hidden" htmlFor={`${id}-page`}>
            Page
          </label>
          <select
            id={`${id}-page`}
            className="form-select"
            value={value.page}
            disabled={readOnly}
            onChange={(e) => onChange({ kind: 'page', page: e.target.value })}
          >
            {pages.map((page) => (
              <option key={page.uuid} value={page.uuid}>
                {page.title}
                {page.live ? '' : ' (not published: shown as plain text)'}
              </option>
            ))}
          </select>
        </>
      ) : null}
      {value.kind === 'url' ? (
        <>
          <label className="visually-hidden" htmlFor={`${id}-url`}>
            Web address
          </label>
          <input
            id={`${id}-url`}
            className="form-control"
            value={value.url}
            placeholder="https://…, /pages/…, mailto: or tel:"
            readOnly={readOnly}
            onChange={(e) => onChange({ kind: 'url', url: e.target.value })}
          />
        </>
      ) : null}
      {feedback}
    </fieldset>
  )
}

interface MediaInputProps {
  label: string
  multiple: boolean
  max: number
  value: number[]
  onChange: (ids: number[]) => void
  env: FieldEnv
  feedback: React.ReactNode
}

function MediaInput({ label, multiple, max, value, onChange, env, feedback }: MediaInputProps) {
  const [picking, setPicking] = useState(false)
  const move = (index: number, direction: -1 | 1) => {
    const next = [...value]
    const [item] = next.splice(index, 1)
    if (item === undefined) return
    next.splice(index + direction, 0, item)
    onChange(next)
  }
  return (
    <fieldset className="mb-3">
      <legend className="form-label fs-6">{label}</legend>
      {value.length === 0 ? <p className="small text-body-secondary mb-2">No image chosen.</p> : null}
      <ul className="list-unstyled d-flex flex-wrap gap-2 mb-2">
        {value.map((mediaId, index) => {
          const item = env.media[mediaId]
          return (
            <li key={`${mediaId}-${index}`} className="border rounded p-1 text-center" style={{ width: 96 }}>
              {item?.url ? (
                <img src={item.url} alt={item.alt_text} className="w-100 object-fit-cover rounded" style={{ height: 64 }} />
              ) : (
                <span className="d-block small text-body-secondary" style={{ height: 64 }}>
                  Image {mediaId}
                </span>
              )}
              {!env.readOnly ? (
                <div className="btn-group btn-group-sm mt-1" role="group" aria-label={`Image ${index + 1}`}>
                  {multiple ? (
                    <>
                      <button type="button" className="btn btn-outline-secondary" disabled={index === 0} onClick={() => move(index, -1)} aria-label="Move earlier">
                        ‹
                      </button>
                      <button type="button" className="btn btn-outline-secondary" disabled={index === value.length - 1} onClick={() => move(index, 1)} aria-label="Move later">
                        ›
                      </button>
                    </>
                  ) : null}
                  <button type="button" className="btn btn-outline-danger" onClick={() => onChange(value.filter((_, i) => i !== index))} aria-label="Remove image">
                    ×
                  </button>
                </div>
              ) : null}
            </li>
          )
        })}
      </ul>
      {!env.readOnly && (multiple ? value.length < max : true) ? (
        <button type="button" className="btn btn-sm btn-outline-primary" onClick={() => setPicking(true)}>
          {multiple ? 'Add images' : value.length > 0 ? 'Change image' : 'Choose image'}
        </button>
      ) : null}
      {feedback}
      {picking ? (
        <MediaPicker
          multiple={multiple}
          initial={value}
          canManage={env.canManage}
          onClose={() => setPicking(false)}
          onChoose={(items) => {
            env.rememberMedia(items)
            const ids = items.map((i) => i.id)
            onChange(multiple ? [...value, ...ids.filter((id) => !value.includes(id))].slice(0, max) : ids.slice(0, 1))
            setPicking(false)
          }}
        />
      ) : null}
    </fieldset>
  )
}

interface ItemsInputProps {
  name: string
  field: FieldDefinition
  value: Settings[]
  onChange: (value: Settings[]) => void
  env: FieldEnv
  errors: string[]
}

/** Repeatable group (slides, FAQ entries, testimonials, logos). */
function ItemsInput({ field, value, onChange, env, errors }: ItemsInputProps) {
  const [open, setOpen] = useState(0)
  const fields = field.fields ?? {}
  const itemLabel = field.item_label ?? 'Item'
  const max = field.max ?? 10
  const min = field.min ?? 0
  const blank = () => Object.fromEntries(Object.entries(fields).map(([k, f]) => [k, structuredClone(f.default)]))
  const update = (index: number, key: string, next: unknown) =>
    onChange(value.map((item, i) => (i === index ? { ...item, [key]: next } : item)))
  const move = (index: number, direction: -1 | 1) => {
    const next = [...value]
    const [item] = next.splice(index, 1)
    if (item === undefined) return
    next.splice(index + direction, 0, item)
    onChange(next)
    setOpen(index + direction)
  }
  const title = (item: Settings, index: number) => {
    const first = Object.values(item).find((v) => typeof v === 'string' && v.trim() !== '' && !v.startsWith('<'))
    return `${itemLabel} ${index + 1}${typeof first === 'string' ? `: ${first.slice(0, 40)}` : ''}`
  }
  return (
    <fieldset className="mb-3">
      <legend className="form-label fs-6">{field.label}</legend>
      {errors.length > 0 ? <div className="invalid-feedback d-block mb-2">{errors.join(' ')}</div> : null}
      <ol className="list-unstyled mb-2">
        {value.map((item, index) => (
          <li key={index} className="border rounded mb-2">
            <div className="d-flex align-items-center gap-1 p-2">
              <button
                type="button"
                className="btn btn-sm btn-link text-start flex-grow-1 text-decoration-none"
                aria-expanded={open === index}
                onClick={() => setOpen(open === index ? -1 : index)}
              >
                {title(item, index)}
              </button>
              {!env.readOnly ? (
                <>
                  <button type="button" className="btn btn-sm btn-outline-secondary" disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Move ${itemLabel.toLowerCase()} ${index + 1} up`}>
                    ↑
                  </button>
                  <button type="button" className="btn btn-sm btn-outline-secondary" disabled={index === value.length - 1} onClick={() => move(index, 1)} aria-label={`Move ${itemLabel.toLowerCase()} ${index + 1} down`}>
                    ↓
                  </button>
                  <button type="button" className="btn btn-sm btn-outline-danger" disabled={value.length <= min} onClick={() => onChange(value.filter((_, i) => i !== index))} aria-label={`Remove ${itemLabel.toLowerCase()} ${index + 1}`}>
                    ×
                  </button>
                </>
              ) : null}
            </div>
            {open === index ? (
              <div className="px-2 pb-1">
                {Object.entries(fields).map(([key, inner]) => (
                  <FieldInput key={key} name={key} field={inner} value={item[key]} env={env} onChange={(next) => update(index, key, next)} />
                ))}
              </div>
            ) : null}
          </li>
        ))}
      </ol>
      {!env.readOnly && value.length < max ? (
        <button
          type="button"
          className="btn btn-sm btn-outline-primary"
          onClick={() => {
            onChange([...value, blank()])
            setOpen(value.length)
          }}
        >
          Add {itemLabel.toLowerCase()}
        </button>
      ) : null}
    </fieldset>
  )
}
