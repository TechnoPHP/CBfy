import type { DeviceName, PageContent, Settings, WidgetDefinition } from './api'
import { COLUMN_PRESETS, DEVICE_NAMES, findWidget, presetKey } from './builder'
import type { Selection } from './BuilderCanvas'
import { FieldInput, type FieldEnv } from './FieldInput'

interface SettingsPanelProps {
  content: PageContent
  selection: Selection | null
  definitions: Record<string, WidgetDefinition>
  env: FieldEnv
  /** Server errors for the selected item: field → messages. */
  errors: Record<string, string[]>
  onWidgetChange: (id: string, settings: Settings) => void
  onSectionChange: (id: string, settings: Settings) => void
  onColumns: (id: string, preset: string) => void
  onToggleHidden: (id: string, device: DeviceName) => void
}

const DEVICE_LABEL: Record<DeviceName, string> = { phone: 'Phone', tablet: 'Tablet', desktop: 'Desktop' }

function Visibility({ id, hidden, readOnly, onToggle }: { id: string; hidden: DeviceName[]; readOnly: boolean; onToggle: (id: string, d: DeviceName) => void }) {
  return (
    <fieldset className="mb-3">
      <legend className="form-label fs-6">Show on</legend>
      <div className="btn-group btn-group-sm" role="group">
        {DEVICE_NAMES.map((device) => {
          const shown = !hidden.includes(device)
          return (
            <button
              key={device}
              type="button"
              className={`btn ${shown ? 'btn-primary' : 'btn-outline-secondary'}`}
              aria-pressed={shown}
              disabled={readOnly}
              onClick={() => onToggle(id, device)}
            >
              {DEVICE_LABEL[device]}
            </button>
          )
        })}
      </div>
    </fieldset>
  )
}

/** The right-hand panel: settings of the selected section or widget, generated from its schema. */
export function SettingsPanel({
  content,
  selection,
  definitions,
  env,
  errors,
  onWidgetChange,
  onSectionChange,
  onColumns,
  onToggleHidden,
}: SettingsPanelProps) {
  if (selection === null) {
    return (
      <div className="small text-body-secondary">
        <h2 className="h6 text-body">Settings</h2>
        <p>Choose a section or widget on the page to change it.</p>
        <p>Add widgets from the library with + or by dragging them onto a column.</p>
      </div>
    )
  }

  if (selection.kind === 'section') {
    const index = content.sections.findIndex((s) => s.id === selection.id)
    const section = content.sections[index]
    if (section === undefined) return null
    const preset = presetKey(section) ?? ''
    return (
      <div>
        <h2 className="h6">Section {index + 1}</h2>
        <div className="mb-3">
          <label className="form-label" htmlFor="section-columns">
            Columns
          </label>
          <select
            id="section-columns"
            className="form-select"
            value={preset}
            disabled={env.readOnly}
            onChange={(e) => onColumns(section.id, e.target.value)}
          >
            {preset === '' ? <option value="">Custom widths</option> : null}
            {COLUMN_PRESETS.map((p) => (
              <option key={p.key} value={p.key}>
                {p.label}
              </option>
            ))}
          </select>
          <div className="form-text">On phones, columns stack (except four columns: two per row).</div>
        </div>
        {Object.entries(env.library.section_fields).map(([name, field]) => (
          <FieldInput
            key={name}
            name={name}
            field={field}
            value={section.settings[name] ?? field.default}
            env={env}
            errors={errors[name]}
            onChange={(value) => onSectionChange(section.id, { [name]: value })}
          />
        ))}
        <Visibility id={section.id} hidden={section.hidden_on} readOnly={env.readOnly} onToggle={onToggleHidden} />
      </div>
    )
  }

  const found = findWidget(content, selection.id)
  if (found === null) return null
  const definition = definitions[found.widget.type]
  if (definition === undefined) {
    return <p className="small text-danger">This widget is no longer available. Delete it from the page.</p>
  }
  const typeErrors = errors.type ?? errors['']
  return (
    <div>
      <h2 className="h6 mb-1">{definition.name}</h2>
      <p className="small text-body-secondary">{definition.description}</p>
      {!definition.available ? (
        <div className="alert alert-warning small py-2">
          Shown on your storefront once your product catalog exists (Phase 07). Previews show sample content.
        </div>
      ) : null}
      {typeErrors ? <div className="alert alert-danger small py-2">{typeErrors.join(' ')}</div> : null}
      {Object.entries(definition.fields).map(([name, field]) => {
        const fieldErrors = Object.entries(errors)
          .filter(([path]) => path === name || path.startsWith(`${name}.`))
          .flatMap(([, messages]) => messages)
        return (
          <FieldInput
            key={`${found.widget.id}-${name}`}
            name={name}
            field={field}
            value={found.widget.settings[name] ?? field.default}
            env={env}
            errors={fieldErrors}
            onChange={(value) => onWidgetChange(found.widget.id, { [name]: value })}
          />
        )
      })}
      <Visibility id={found.widget.id} hidden={found.widget.hidden_on} readOnly={env.readOnly} onToggle={onToggleHidden} />
    </div>
  )
}
