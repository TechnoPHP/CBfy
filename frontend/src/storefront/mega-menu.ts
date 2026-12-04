/**
 * Desktop mega menu (Phase 06, CR-03). Each top-level item with sub-items has a toggle button
 * (aria-expanded / aria-controls) and a panel. Opens on click, Enter/Space, ArrowDown, or hover
 * (after a short delay); Escape or a click outside closes it and returns focus to the toggle.
 */
const HOVER_DELAY = 150

export function initMegaMenus(root: ParentNode): void {
  const items = Array.from(root.querySelectorAll<HTMLElement>('.sf-mega-item'))
  if (items.length === 0) {
    return
  }
  const entries = items
    .map((item) => {
      const toggle = item.querySelector<HTMLButtonElement>('.sf-mega-toggle')
      const panelId = toggle?.getAttribute('aria-controls') ?? ''
      const panel = panelId !== '' ? document.getElementById(panelId) : null
      return toggle && panel ? { item, toggle, panel } : null
    })
    .filter((e): e is { item: HTMLElement; toggle: HTMLButtonElement; panel: HTMLElement } => e !== null)

  const close = (except?: HTMLElement): void => {
    for (const e of entries) {
      if (e.item !== except) {
        e.toggle.setAttribute('aria-expanded', 'false')
        e.panel.hidden = true
      }
    }
  }
  const open = (entry: (typeof entries)[number]): void => {
    close(entry.item)
    entry.toggle.setAttribute('aria-expanded', 'true')
    entry.panel.hidden = false
  }

  for (const entry of entries) {
    let timer: number | undefined
    entry.toggle.addEventListener('click', () => {
      if (entry.toggle.getAttribute('aria-expanded') === 'true') {
        close()
      } else {
        open(entry)
      }
    })
    entry.toggle.addEventListener('keydown', (event) => {
      if (event.key === 'ArrowDown') {
        event.preventDefault()
        open(entry)
        entry.panel.querySelector<HTMLAnchorElement>('a')?.focus()
      }
    })
    entry.item.addEventListener('mouseenter', () => {
      window.clearTimeout(timer)
      timer = window.setTimeout(() => open(entry), HOVER_DELAY)
    })
    entry.item.addEventListener('mouseleave', () => {
      window.clearTimeout(timer)
      timer = window.setTimeout(() => {
        if (!entry.item.contains(document.activeElement)) {
          entry.toggle.setAttribute('aria-expanded', 'false')
          entry.panel.hidden = true
        }
      }, HOVER_DELAY)
    })
    entry.panel.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        close()
        entry.toggle.focus()
      }
    })
    entry.item.addEventListener('focusout', (event) => {
      const next = event.relatedTarget
      if (next instanceof Node && !entry.item.contains(next)) {
        entry.toggle.setAttribute('aria-expanded', 'false')
        entry.panel.hidden = true
      }
    })
  }

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      close()
    }
  })
  document.addEventListener('click', (event) => {
    const target = event.target
    if (target instanceof Node && !entries.some((e) => e.item.contains(target))) {
      close()
    }
  })
}
