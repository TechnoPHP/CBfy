import { useEffect, useState } from 'react'
import { ApiError } from '../../shared/api/client'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import type { DesignContext } from './DesignPage'
import { getHistory, rollback, type Publication } from './api'

/**
 * Published versions, newest first. Each can be previewed; "Roll back" publishes a copy of it as
 * a new version (history is never rewritten).
 */
export function HistoryTab({ library, canPublish, busy, run, tryOn }: DesignContext) {
  const [items, setItems] = useState<Publication[] | null>(null)
  const [error, setError] = useState<ApiError | null>(null)
  const liveVersion = library.live.version

  useEffect(() => {
    let active = true
    getHistory()
      .then((res) => active && setItems(res.items))
      .catch((e: unknown) => active && setError(e instanceof ApiError ? e : null))
    return () => {
      active = false
    }
  }, [liveVersion])

  if (error !== null) return <ErrorState message={error.message} requestId={error.requestId} />
  if (items === null) return <LoadingState label="Loading history…" />
  if (items.length === 0) {
    return <EmptyState title="Nothing published yet.">Your storefront shows the default design until you publish.</EmptyState>
  }

  const restore = (p: Publication) => {
    const note = window.prompt(`Roll back to version ${p.version} (${p.layout_name} · ${p.theme.name})? Optional note:`, '')
    if (note === null) return
    void run(async () => {
      await rollback(p.version, note.trim())
    }, `Version ${p.version} is live again (as a new version).`)
  }

  return (
    <div className="table-responsive">
      <table className="table align-middle">
        <thead>
          <tr>
            <th scope="col">Version</th>
            <th scope="col">Design</th>
            <th scope="col">Published</th>
            <th scope="col">Note</th>
            <th scope="col">
              <span className="visually-hidden">Actions</span>
            </th>
          </tr>
        </thead>
        <tbody>
          {items.map((p) => (
            <tr key={p.version}>
              <td>
                {p.version} {p.live ? <span className="badge text-bg-success ms-1">Live</span> : null}
                {p.source === 'rollback' ? <div className="small text-body-secondary">Rollback of v{p.rolled_back_from}</div> : null}
              </td>
              <td>
                {p.layout_name} · {p.theme.name}
                {!p.layout_available ? <div className="small text-danger">Layout no longer available</div> : null}
              </td>
              <td className="small">
                {p.published_at !== null ? new Date(p.published_at).toLocaleString() : ''}
                {p.published_by_name ? <div className="text-body-secondary">by {p.published_by_name}</div> : null}
              </td>
              <td className="small">{p.note}</td>
              <td className="text-end text-nowrap">
                <button
                  type="button"
                  className="btn btn-sm btn-outline-primary me-2"
                  disabled={!p.layout_available}
                  onClick={() => tryOn({ title: `Version ${p.version}: ${p.layout_name} · ${p.theme.name}`, src: `/?preview_version=${p.version}` })}
                >
                  Preview
                </button>
                {canPublish && !p.live ? (
                  <button type="button" className="btn btn-sm btn-outline-danger" disabled={busy || !p.layout_available} onClick={() => restore(p)}>
                    Roll back
                  </button>
                ) : null}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
