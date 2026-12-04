import { useState } from 'react'
import { PERMISSIONS } from '../auth/api'
import { useAuth } from '../auth/useAuth'
import type { MediaItem } from './api'
import { MediaDetails, MediaGrid } from './MediaLibrary'

/** Online store → Media (Phase 06, P6-D3): the store's image library. */
export function MediaPage() {
  const { can } = useAuth()
  const canManage = can(PERMISSIONS.MEDIA_MANAGE)
  const [open, setOpen] = useState<MediaItem | null>(null)
  const [reload, setReload] = useState(0)
  return (
    <div>
      <h1 className="h3">Media</h1>
      <p className="text-body-secondary">
        Images for your pages, stored in your own media storage. Add alt text so everyone can understand your pictures.
      </p>
      <MediaGrid canManage={canManage} onOpen={setOpen} reloadKey={reload} />
      {open !== null ? (
        <MediaDetails item={open} canManage={canManage} onClose={() => setOpen(null)} onChanged={() => setReload((n) => n + 1)} />
      ) : null}
    </div>
  )
}
