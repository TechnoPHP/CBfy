/**
 * Countdown widget (Phase 06). data-ends is the end time in milliseconds (computed on the server in
 * the store's time zone). Updates once a second; when the time is over it hides the widget or
 * shows its message (data-when-over).
 */
export interface Remaining {
  days: number
  hours: number
  minutes: number
  seconds: number
}

export function remaining(endsAt: number, now: number): Remaining | null {
  const diff = endsAt - now
  if (diff <= 0) {
    return null
  }
  const total = Math.floor(diff / 1000)
  return {
    days: Math.floor(total / 86400),
    hours: Math.floor((total % 86400) / 3600),
    minutes: Math.floor((total % 3600) / 60),
    seconds: total % 60,
  }
}

export function initCountdowns(root: ParentNode): void {
  const widgets = Array.from(root.querySelectorAll<HTMLElement>('[data-sf-countdown]'))
  if (widgets.length === 0) {
    return
  }
  const tick = (): boolean => {
    let running = false
    for (const widget of widgets) {
      const endsAt = Number(widget.dataset.ends)
      if (!Number.isFinite(endsAt) || widget.dataset.done === 'true') {
        continue
      }
      const left = remaining(endsAt, Date.now())
      if (left === null) {
        widget.dataset.done = 'true'
        if (widget.dataset.whenOver === 'hide') {
          widget.hidden = true
        } else {
          widget.querySelector<HTMLElement>('.sf-countdown-units')?.setAttribute('hidden', '')
          widget.querySelector<HTMLElement>('.sf-countdown-over')?.removeAttribute('hidden')
        }
        continue
      }
      running = true
      for (const unit of ['days', 'hours', 'minutes', 'seconds'] as const) {
        const el = widget.querySelector<HTMLElement>(`[data-unit="${unit}"]`)
        if (el) {
          el.textContent = String(left[unit]).padStart(unit === 'days' ? 1 : 2, '0')
        }
      }
    }
    return running
  }
  if (tick()) {
    const timer = window.setInterval(() => {
      if (!tick()) {
        window.clearInterval(timer)
      }
    }, 1000)
  }
}
