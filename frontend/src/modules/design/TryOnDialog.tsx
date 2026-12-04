import { useEffect, useRef, useState } from 'react'
import { DEVICES, type Device } from './devices'
import { PreviewFrame } from './PreviewFrame'

interface TryOnDialogProps {
  title: string
  src: string
  /** The live design, for "Compare with live". */
  liveSrc: string
  /** "Use this" puts the choice into the draft; absent when the admin can't edit or it is already chosen. */
  onUse?: () => void
  useLabel?: string
  busy?: boolean
  onClose: () => void
}

/**
 * Large "try-on" preview of a layout + theme (plan §1a): Phone / Tablet / Desktop, optionally next
 * to the live design. Nothing changes until the admin clicks "Use this"; Close changes nothing.
 */
export function TryOnDialog({ title, src, liveSrc, onUse, useLabel = 'Use this', busy = false, onClose }: TryOnDialogProps) {
  const [device, setDevice] = useState<Device>('desktop')
  const [compare, setCompare] = useState(false)
  const closeButton = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    closeButton.current?.focus()
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') onClose()
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [onClose])

  return (
    <div
      className="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-start justify-content-center overflow-auto"
      style={{ background: 'rgba(0,0,0,.5)', zIndex: 1060 }}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="try-on-title"
        className="bg-body rounded shadow my-4 p-3"
        style={{ width: 'min(96vw, 1400px)' }}
      >
        <div className="d-flex flex-wrap align-items-center gap-2 mb-3">
          <h2 className="h5 mb-0 me-auto" id="try-on-title">
            {title}
          </h2>
          <div className="btn-group btn-group-sm" role="group" aria-label="Screen size">
            {(Object.keys(DEVICES) as Device[]).map((d) => (
              <button
                key={d}
                type="button"
                className={`btn ${device === d ? 'btn-primary' : 'btn-outline-primary'}`}
                aria-pressed={device === d}
                onClick={() => setDevice(d)}
              >
                {DEVICES[d].label}
              </button>
            ))}
          </div>
          <div className="form-check form-switch mb-0 ms-2">
            <input
              className="form-check-input"
              type="checkbox"
              role="switch"
              id="try-on-compare"
              checked={compare}
              onChange={(e) => setCompare(e.target.checked)}
            />
            <label className="form-check-label small" htmlFor="try-on-compare">
              Compare with live
            </label>
          </div>
          {onUse !== undefined ? (
            <button type="button" className="btn btn-sm btn-primary" disabled={busy} onClick={onUse}>
              {busy ? 'Saving…' : useLabel}
            </button>
          ) : null}
          <button ref={closeButton} type="button" className="btn btn-sm btn-outline-secondary" onClick={onClose}>
            Close
          </button>
        </div>
        <p className="small text-body-secondary">
          Preview with your store's name, logo and address and sample products. Nothing changes until you choose
          {onUse !== undefined ? ` “${useLabel}”` : ' it'} and publish.
        </p>
        <div className="row g-3">
          <div className={compare ? 'col-lg-6' : 'col-12'}>
            {compare ? <div className="small fw-semibold mb-1">This choice</div> : null}
            <PreviewFrame src={src} title={`${title} (${DEVICES[device].label})`} device={device} />
          </div>
          {compare ? (
            <div className="col-lg-6">
              <div className="small fw-semibold mb-1">Live now</div>
              <PreviewFrame src={liveSrc} title={`Live design (${DEVICES[device].label})`} device={device} />
            </div>
          ) : null}
        </div>
      </div>
    </div>
  )
}
