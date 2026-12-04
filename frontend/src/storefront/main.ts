/**
 * Storefront script: only what the server-rendered pages need to be interactive.
 *
 * - Phase 05: Bootstrap collapse (drop-down mobile menu) and offcanvas (slide-in mobile menu).
 * - Phase 06: the hero slider (Bootstrap carousel), the desktop mega menu, the phone drill-down
 *   menu and countdowns. Every page works without this script (links stay links, all menu levels
 *   are listed, countdowns show their end date).
 *
 * No store-provided JavaScript is ever loaded (brief §2 security).
 */
import 'bootstrap/js/dist/collapse'
import 'bootstrap/js/dist/offcanvas'
import 'bootstrap/js/dist/carousel'

import { initCountdowns } from './countdown'
import { initDrillMenus } from './drill-menu'
import { initMegaMenus } from './mega-menu'

function start(): void {
  initMegaMenus(document)
  initDrillMenus(document)
  initCountdowns(document)
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', start)
} else {
  start()
}
