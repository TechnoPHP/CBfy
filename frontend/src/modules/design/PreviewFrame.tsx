import { useEffect, useRef, useState } from 'react'
import { DEVICES, type Device } from './devices'

interface PreviewFrameProps {
  src: string
  title: string
  device?: Device
  /** Visible height in CSS pixels after scaling (thumbnails); default: the device's own height scaled. */
  maxHeight?: number
  /** Load only when scrolled into view (thumbnails). */
  lazy?: boolean
}

/**
 * A storefront page rendered at a real device width and scaled down to fit its container, so the
 * admin sees exactly what customers will see on a phone, tablet or desktop.
 *
 * The frame is sandboxed WITHOUT scripts (nothing in a preview can run code in the admin) but keeps
 * the same origin so the staff session reaches the staff-only preview route.
 */
export function PreviewFrame({ src, title, device = 'desktop', maxHeight, lazy = false }: PreviewFrameProps) {
  const box = useRef<HTMLDivElement>(null)
  const [width, setWidth] = useState(0)
  const [loadedSrc, setLoadedSrc] = useState<string | null>(null)
  const loaded = loadedSrc === src
  const spec = DEVICES[device]

  useEffect(() => {
    const element = box.current
    if (element === null) return
    const measure = () => setWidth(element.clientWidth)
    measure()
    if (typeof ResizeObserver === 'undefined') return
    const observer = new ResizeObserver(measure)
    observer.observe(element)
    return () => observer.disconnect()
  }, [])

  // Render at the real device width, scale down to the space available (never up).
  const scale = width > 0 ? Math.min(1, width / spec.width) : 1
  const height = maxHeight ?? Math.round(spec.height * scale)

  return (
    <div ref={box} className="w-100">
      <div
        className="position-relative overflow-hidden border rounded bg-body-tertiary mx-auto"
        style={{ height, width: Math.round(spec.width * scale) }}
      >
        {!loaded ? (
          <div className="position-absolute top-50 start-50 translate-middle small text-body-secondary" aria-hidden="true">
            Loading preview…
          </div>
        ) : null}
        <iframe
          title={title}
          src={src}
          sandbox="allow-same-origin"
          loading={lazy ? 'lazy' : 'eager'}
          onLoad={() => setLoadedSrc(src)}
          tabIndex={maxHeight !== undefined ? -1 : 0}
          style={{
            width: spec.width,
            height: Math.ceil(height / scale),
            transform: `scale(${scale})`,
            transformOrigin: '0 0',
            border: 0,
            pointerEvents: maxHeight !== undefined ? 'none' : 'auto',
          }}
        />
      </div>
    </div>
  )
}
