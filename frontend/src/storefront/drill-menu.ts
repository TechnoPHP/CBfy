/**
 * Phone menu drill-down (Phase 06, CR-03). The server renders the whole tree as nested lists (all
 * visible without JavaScript). This turns it into one level at a time: an item's arrow opens its
 * sub-items (with "Back" and "All in …"), Back returns to the level above.
 */
export function initDrillMenus(root: ParentNode): void {
  for (const nav of Array.from(root.querySelectorAll<HTMLElement>('[data-sf-drill]'))) {
    nav.dataset.enhanced = 'true'

    nav.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null
      const next = target?.closest<HTMLButtonElement>('.sf-drill-next')
      const back = target?.closest<HTMLButtonElement>('.sf-drill-back')
      if (next && nav.contains(next)) {
        const item = next.closest<HTMLElement>('.sf-drill-item')
        const list = item?.parentElement
        if (!item || !list) {
          return
        }
        item.classList.add('sf-drill-open')
        list.classList.add('sf-drill-has-open')
        next.setAttribute('aria-expanded', 'true')
        item.querySelector<HTMLElement>(':scope > .sf-drill-sub .sf-drill-back')?.focus()
      } else if (back && nav.contains(back)) {
        const item = back.closest<HTMLElement>('.sf-drill-open')
        const list = item?.parentElement
        if (!item || !list) {
          return
        }
        item.classList.remove('sf-drill-open')
        list.classList.remove('sf-drill-has-open')
        const toggle = item.querySelector<HTMLButtonElement>(':scope > .sf-drill-row .sf-drill-next')
        toggle?.setAttribute('aria-expanded', 'false')
        toggle?.focus()
      }
    })
  }
}
