import {
  useEffect,
  useId,
  useRef,
  type InputHTMLAttributes,
  type SelectHTMLAttributes,
  type TextareaHTMLAttributes,
} from 'react'

/**
 * Accessible form building blocks: every field has a visible label, its error is linked with
 * aria-describedby, and a summary at the top lists every problem and receives focus.
 */

interface TextFieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'id'> {
  label: string
  errors?: string[] | undefined
  hint?: string
}

export function TextField({ label, errors = [], hint, className, ...input }: TextFieldProps) {
  const id = useId()
  const errorId = `${id}-error`
  const hintId = `${id}-hint`
  const describedBy = [hint ? hintId : null, errors.length > 0 ? errorId : null].filter(Boolean).join(' ')
  return (
    <div className={className ?? 'mb-3'}>
      <label className="form-label" htmlFor={id}>
        {label}
      </label>
      <input
        id={id}
        className={`form-control${errors.length > 0 ? ' is-invalid' : ''}`}
        aria-invalid={errors.length > 0 ? true : undefined}
        aria-describedby={describedBy === '' ? undefined : describedBy}
        {...input}
      />
      {hint ? (
        <div id={hintId} className="form-text">
          {hint}
        </div>
      ) : null}
      {errors.length > 0 ? (
        <div id={errorId} className="invalid-feedback">
          {errors.join(' ')}
        </div>
      ) : null}
    </div>
  )
}

interface FormErrorProps {
  message: string | null
  fields?: Record<string, string[]>
}

/** Alert listing the form problems; focused when it appears so screen readers announce it. */
export function FormError({ message, fields = {} }: FormErrorProps) {
  const ref = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (message !== null) ref.current?.focus()
  }, [message])
  if (message === null) return null
  const fieldMessages = Object.values(fields).flat()
  return (
    <div ref={ref} className="alert alert-danger" role="alert" tabIndex={-1}>
      <p className="mb-0">{message}</p>
      {fieldMessages.length > 0 ? (
        <ul className="mb-0 mt-2">
          {fieldMessages.map((m) => (
            <li key={m}>{m}</li>
          ))}
        </ul>
      ) : null}
    </div>
  )
}

interface SelectFieldProps extends Omit<SelectHTMLAttributes<HTMLSelectElement>, 'id'> {
  label: string
  options: Array<{ value: string; label: string }>
  errors?: string[] | undefined
  hint?: string
  placeholder?: string
}

export function SelectField({ label, options, errors = [], hint, placeholder, className, ...select }: SelectFieldProps) {
  const id = useId()
  const describedBy = [hint ? `${id}-hint` : null, errors.length > 0 ? `${id}-error` : null].filter(Boolean).join(' ')
  return (
    <div className={className ?? 'mb-3'}>
      <label className="form-label" htmlFor={id}>
        {label}
      </label>
      <select
        id={id}
        className={`form-select${errors.length > 0 ? ' is-invalid' : ''}`}
        aria-invalid={errors.length > 0 ? true : undefined}
        aria-describedby={describedBy === '' ? undefined : describedBy}
        {...select}
      >
        {placeholder !== undefined ? <option value="">{placeholder}</option> : null}
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
      {hint ? (
        <div id={`${id}-hint`} className="form-text">
          {hint}
        </div>
      ) : null}
      {errors.length > 0 ? (
        <div id={`${id}-error`} className="invalid-feedback">
          {errors.join(' ')}
        </div>
      ) : null}
    </div>
  )
}

interface TextAreaFieldProps extends Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'id'> {
  label: string
  errors?: string[] | undefined
}

export function TextAreaField({ label, errors = [], className, ...area }: TextAreaFieldProps) {
  const id = useId()
  return (
    <div className={className ?? 'mb-3'}>
      <label className="form-label" htmlFor={id}>
        {label}
      </label>
      <textarea
        id={id}
        className={`form-control${errors.length > 0 ? ' is-invalid' : ''}`}
        aria-invalid={errors.length > 0 ? true : undefined}
        aria-describedby={errors.length > 0 ? `${id}-error` : undefined}
        {...area}
      />
      {errors.length > 0 ? (
        <div id={`${id}-error`} className="invalid-feedback">
          {errors.join(' ')}
        </div>
      ) : null}
    </div>
  )
}

interface CheckboxFieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'id' | 'type'> {
  label: string
  errors?: string[] | undefined
}

export function CheckboxField({ label, errors = [], className, ...input }: CheckboxFieldProps) {
  const id = useId()
  return (
    <div className={className ?? 'form-check mb-2'}>
      <input id={id} type="checkbox" className={`form-check-input${errors.length > 0 ? ' is-invalid' : ''}`} {...input} />
      <label className="form-check-label" htmlFor={id}>
        {label}
      </label>
      {errors.length > 0 ? <div className="invalid-feedback">{errors.join(' ')}</div> : null}
    </div>
  )
}
