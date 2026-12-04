import type { MediaUse } from './api'

/** Format an ISO time for people, in their browser's time zone. */
export function when(iso: string | null): string {
  if (iso === null) return ''
  return new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
}

const WHERE: Record<MediaUse['where'], string> = {
  design: 'store design',
  draft: 'draft',
  live: 'published',
  scheduled: 'scheduled',
  old: 'earlier version',
}

/** Where an image is used, in words ("About us (published)"). */
export function describeUse(use: MediaUse): string {
  return use.type === 'design' ? 'Store design' : `${use.label} (${WHERE[use.where]})`
}
