import { PERMISSIONS } from '../modules/auth/api'

/**
 * Admin navigation (Phase 04): one list, each item with the permission it needs (any of
 * `anyOf`). Hiding items is a convenience; the server checks every request.
 */
export interface NavItem {
  to: string
  label: string
  /** Shown when the user has at least one of these; omitted = every signed-in admin. */
  anyOf?: string[]
}

export interface NavSection {
  title: string | null
  items: NavItem[]
}

export const NAVIGATION: NavSection[] = [
  { title: null, items: [{ to: '/', label: 'Dashboard' }] },
  {
    title: 'Team',
    items: [
      { to: '/staff', label: 'Store admins', anyOf: [PERMISSIONS.STAFF_VIEW] },
      { to: '/roles', label: 'Roles', anyOf: [PERMISSIONS.ROLES_VIEW] },
    ],
  },
  {
    title: 'Online store',
    items: [
      { to: '/design', label: 'Design', anyOf: [PERMISSIONS.DESIGN_VIEW] },
      { to: '/pages', label: 'Pages', anyOf: [PERMISSIONS.PAGES_VIEW] },
      { to: '/menus', label: 'Menus', anyOf: [PERMISSIONS.PAGES_VIEW] },
      { to: '/media', label: 'Media', anyOf: [PERMISSIONS.MEDIA_VIEW] },
    ],
  },
  {
    title: 'Forms',
    items: [
      { to: '/forms/messages', label: 'Messages', anyOf: [PERMISSIONS.FORMS_VIEW] },
      { to: '/forms/subscribers', label: 'Subscribers', anyOf: [PERMISSIONS.FORMS_VIEW] },
    ],
  },
  {
    title: 'Store',
    items: [
      {
        to: '/settings',
        label: 'Settings',
        anyOf: [PERMISSIONS.SETTINGS_VIEW, PERMISSIONS.INTEGRATIONS_VIEW],
      },
      { to: '/system', label: 'System status' },
    ],
  },
]

/** Sections with only the items this user may see (empty sections removed). */
export function visibleNavigation(can: (permission: string) => boolean): NavSection[] {
  return NAVIGATION.map((section) => ({
    ...section,
    items: section.items.filter((item) => item.anyOf === undefined || item.anyOf.some(can)),
  })).filter((section) => section.items.length > 0)
}
