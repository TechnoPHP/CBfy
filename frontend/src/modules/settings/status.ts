import type { Integration } from './api'

/** How an integration's status is shown (Phase 04). */
export const STATUS_LABEL: Record<Integration['status'], { text: string; badge: string }> = {
  not_configured: { text: 'Not set up', badge: 'text-bg-light border' },
  configured: { text: 'Set up', badge: 'text-bg-success' },
  error: { text: 'Needs attention', badge: 'text-bg-danger' },
}
