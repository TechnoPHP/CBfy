import { useDraggable, useDroppable } from '@dnd-kit/core'
import { SortableContext, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import type { CSSProperties, ReactNode } from 'react'
import type { DeviceName, PageContent, Section, Widget, WidgetDefinition } from './api'
import { DEVICE_NAMES } from './builder'
import { widgetSummary } from './widgetSummary'

/**
 * The builder canvas (Phase 06, P6-D6): a structural editor of sections → columns → widgets with
 * readable summaries. Drag with the handle (mouse, touch or keyboard: Space, arrows, Space), or
 * use the move buttons. The live preview next to it shows the real storefront rendering.
 */

export interface Selection {
  kind: 'section' | 'widget'
  id: string
}

export interface CanvasActions {
  select: (selection: Selection) => void
  moveSection: (id: string, direction: -1 | 1) => void
  duplicateSection: (id: string) => void
  removeSection: (id: string) => void
  nudgeWidget: (id: string, direction: -1 | 1) => void
  duplicateWidget: (id: string) => void
  removeWidget: (id: string) => void
  addSectionAfter: (index: number) => void
}

interface CanvasProps {
  content: PageContent
  definitions: Record<string, WidgetDefinition>
  selection: Selection | null
  errorIds: Set<string>
  readOnly: boolean
  actions: CanvasActions
}

const DEVICE_SHORT: Record<DeviceName, string> = { phone: 'phone', tablet: 'tablet', desktop: 'desktop' }

function hiddenNote(hidden: DeviceName[]): string | null {
  return hidden.length === 0 ? null : `Hidden on ${hidden.map((d) => DEVICE_SHORT[d]).join(', ')}`
}

export function BuilderCanvas({ content, definitions, selection, errorIds, readOnly, actions }: CanvasProps) {
  return (
    <div aria-label="Page structure">
      <SortableContext items={content.sections.map((s) => `section:${s.id}`)} strategy={verticalListSortingStrategy}>
        {content.sections.map((section, index) => (
          <SortableSection
            key={section.id}
            section={section}
            index={index}
            count={content.sections.length}
            definitions={definitions}
            selection={selection}
            errorIds={errorIds}
            readOnly={readOnly}
            actions={actions}
          />
        ))}
      </SortableContext>
      {!readOnly ? (
        <button type="button" className="btn btn-outline-primary w-100 mt-2" onClick={() => actions.addSectionAfter(content.sections.length)}>
          + Add section
        </button>
      ) : null}
    </div>
  )
}

interface SectionProps {
  section: Section
  index: number
  count: number
  definitions: Record<string, WidgetDefinition>
  selection: Selection | null
  errorIds: Set<string>
  readOnly: boolean
  actions: CanvasActions
}

function SortableSection({ section, index, count, definitions, selection, errorIds, readOnly, actions }: SectionProps) {
  const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({
    id: `section:${section.id}`,
    disabled: readOnly,
  })
  const style: CSSProperties = { transform: CSS.Transform.toString(transform), transition, opacity: isDragging ? 0.6 : 1 }
  const selected = selection?.kind === 'section' && selection.id === section.id
  const hasError = errorIds.has(section.id)
  const note = hiddenNote(section.hidden_on)
  const background = typeof section.settings.background === 'string' ? section.settings.background : 'none'

  return (
    <section
      ref={setNodeRef}
      style={style}
      className={`card mb-3 ${selected ? 'border-primary border-2' : ''} ${hasError ? 'border-danger border-2' : ''}`}
      aria-label={`Section ${index + 1}`}
    >
      <div className="card-header d-flex align-items-center gap-1 py-1 px-2 small">
        {!readOnly ? (
          <button
            type="button"
            ref={setActivatorNodeRef}
            className="btn btn-sm btn-light"
            aria-label={`Drag section ${index + 1}`}
            {...attributes}
            {...listeners}
          >
            ⠿
          </button>
        ) : null}
        <button type="button" className="btn btn-sm btn-link text-decoration-none me-auto" onClick={() => actions.select({ kind: 'section', id: section.id })}>
          Section {index + 1}
          {background !== 'none' ? ` · ${background}` : ''}
          {section.columns.length > 1 ? ` · ${section.columns.length} columns` : ''}
        </button>
        {note !== null ? <span className="badge text-bg-light">{note}</span> : null}
        {hasError ? <span className="badge text-bg-danger">Needs attention</span> : null}
        {!readOnly ? (
          <>
            <button type="button" className="btn btn-sm btn-light" disabled={index === 0} onClick={() => actions.moveSection(section.id, -1)} aria-label={`Move section ${index + 1} up`}>
              ↑
            </button>
            <button type="button" className="btn btn-sm btn-light" disabled={index === count - 1} onClick={() => actions.moveSection(section.id, 1)} aria-label={`Move section ${index + 1} down`}>
              ↓
            </button>
            <button type="button" className="btn btn-sm btn-light" onClick={() => actions.duplicateSection(section.id)} aria-label={`Duplicate section ${index + 1}`}>
              ⧉
            </button>
            <button type="button" className="btn btn-sm btn-light text-danger" onClick={() => actions.removeSection(section.id)} aria-label={`Delete section ${index + 1}`}>
              ×
            </button>
          </>
        ) : null}
      </div>
      <div className="card-body p-2">
        <div className="row g-2">
          {section.columns.map((column, c) => (
            <div key={column.id} className={`col-12 col-lg-${column.width.desktop}`}>
              <ColumnDrop id={column.id} label={`Section ${index + 1}, column ${c + 1}`} empty={column.widgets.length === 0}>
                <SortableContext items={column.widgets.map((w) => `widget:${w.id}`)} strategy={verticalListSortingStrategy}>
                  {column.widgets.map((widget) => (
                    <SortableWidget
                      key={widget.id}
                      widget={widget}
                      definition={definitions[widget.type]}
                      selected={selection?.kind === 'widget' && selection.id === widget.id}
                      hasError={errorIds.has(widget.id)}
                      readOnly={readOnly}
                      actions={actions}
                    />
                  ))}
                </SortableContext>
              </ColumnDrop>
            </div>
          ))}
        </div>
      </div>
    </section>
  )
}

function ColumnDrop({ id, label, empty, children }: { id: string; label: string; empty: boolean; children: ReactNode }) {
  const { setNodeRef, isOver } = useDroppable({ id: `column:${id}` })
  return (
    <div
      ref={setNodeRef}
      className={`rounded p-1 h-100 ${isOver ? 'bg-primary-subtle' : 'bg-body-tertiary'}`}
      style={{ minHeight: 56 }}
      aria-label={label}
      role="group"
    >
      {children}
      {empty ? <p className="small text-body-secondary text-center my-3">Drop a widget here</p> : null}
    </div>
  )
}

interface WidgetProps {
  widget: Widget
  definition: WidgetDefinition | undefined
  selected: boolean
  hasError: boolean
  readOnly: boolean
  actions: CanvasActions
}

function SortableWidget({ widget, definition, selected, hasError, readOnly, actions }: WidgetProps) {
  const { attributes, listeners, setNodeRef, setActivatorNodeRef, transform, transition, isDragging } = useSortable({
    id: `widget:${widget.id}`,
    disabled: readOnly,
  })
  const style: CSSProperties = { transform: CSS.Transform.toString(transform), transition, opacity: isDragging ? 0.6 : 1 }
  const name = definition?.name ?? widget.type
  const note = hiddenNote(widget.hidden_on)
  return (
    <div
      ref={setNodeRef}
      style={style}
      className={`card mb-1 ${selected ? 'border-primary border-2' : ''} ${hasError ? 'border-danger border-2' : ''}`}
    >
      <div className="d-flex align-items-center gap-1 p-1">
        {!readOnly ? (
          <button type="button" ref={setActivatorNodeRef} className="btn btn-sm btn-light" aria-label={`Drag ${name}`} {...attributes} {...listeners}>
            ⠿
          </button>
        ) : null}
        <button
          type="button"
          className="btn btn-sm btn-link text-start text-decoration-none text-body flex-grow-1 overflow-hidden"
          aria-pressed={selected}
          onClick={() => actions.select({ kind: 'widget', id: widget.id })}
        >
          <span className="fw-semibold d-block">
            {name}
            {definition !== undefined && !definition.available ? (
              <span className="badge text-bg-warning ms-1">After products</span>
            ) : null}
          </span>
          <span className="small text-body-secondary d-block text-truncate">{widgetSummary(definition, widget.settings)}</span>
          {note !== null ? <span className="badge text-bg-light">{note}</span> : null}
          {hasError ? <span className="badge text-bg-danger ms-1">Needs attention</span> : null}
        </button>
        {!readOnly ? (
          <div className="btn-group-vertical btn-group-sm">
            <button type="button" className="btn btn-light py-0" onClick={() => actions.nudgeWidget(widget.id, -1)} aria-label={`Move ${name} up`}>
              ↑
            </button>
            <button type="button" className="btn btn-light py-0" onClick={() => actions.nudgeWidget(widget.id, 1)} aria-label={`Move ${name} down`}>
              ↓
            </button>
          </div>
        ) : null}
        {!readOnly ? (
          <div className="btn-group-vertical btn-group-sm">
            <button type="button" className="btn btn-light py-0" onClick={() => actions.duplicateWidget(widget.id)} aria-label={`Duplicate ${name}`}>
              ⧉
            </button>
            <button type="button" className="btn btn-light py-0 text-danger" onClick={() => actions.removeWidget(widget.id)} aria-label={`Delete ${name}`}>
              ×
            </button>
          </div>
        ) : null}
      </div>
    </div>
  )
}

/** A widget in the library that can be dragged onto the canvas (or added with its button). */
export function LibraryItem({ definition, disabled, onAdd }: { definition: WidgetDefinition; disabled: boolean; onAdd: () => void }) {
  const { attributes, listeners, setNodeRef, isDragging } = useDraggable({ id: `library:${definition.type}`, disabled })
  return (
    <li className="d-flex align-items-center gap-1 mb-1" style={{ opacity: isDragging ? 0.5 : 1 }}>
      <span ref={setNodeRef} className="btn btn-sm btn-light flex-grow-1 text-start" {...attributes} {...listeners} aria-label={`Drag ${definition.name} onto the page`} title={definition.description}>
        {definition.name}
        {!definition.available ? <span className="badge text-bg-warning ms-1">After products</span> : null}
      </span>
      <button type="button" className="btn btn-sm btn-outline-primary" disabled={disabled} onClick={onAdd} aria-label={`Add ${definition.name}`}>
        +
      </button>
    </li>
  )
}

export { DEVICE_NAMES }
