import { useEffect, useState } from 'react'
import { ApiError, type Pagination } from '../../shared/api/client'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { listHistory, type HistoryEvent } from './api'

const ACTIONS: Record<string, string> = {
  'settings.updated': 'Settings changed',
  'address.created': 'Address added',
  'address.updated': 'Address changed',
  'address.deleted': 'Address deleted',
  'integration.updated': 'Integration changed',
  'integration.secret_replaced': 'Credential replaced',
  'integration.secret_removed': 'Credential removed',
  'integration.tested': 'Connection tested',
}

function summary(event: HistoryEvent): string {
  const m = event.metadata ?? {}
  const keys = (obj: unknown) => (obj !== null && typeof obj === 'object' ? Object.keys(obj) : [])
  if (event.action === 'settings.updated') return keys(m.changes).join(', ')
  if (event.action === 'integration.updated') return [event.target_id, ...keys(m.changes)].filter(Boolean).join(': ')
  if (event.action.startsWith('integration.secret')) return `${event.target_id ?? ''} (${(m.fields as string[] | undefined)?.join(', ') ?? ''})`
  if (event.action === 'integration.tested') return `${event.target_id ?? ''}: ${String(m.result ?? '')}`
  return String(m.label ?? (m.fields as string[] | undefined)?.join(', ') ?? '')
}

/** Who changed which setting and when (Phase 04). Secret values are never recorded. */
export function HistoryPage() {
  const [page, setPage] = useState(1)
  const [data, setData] = useState<{ items: HistoryEvent[]; pagination: Pagination } | null>(null)
  const [error, setError] = useState<ApiError | null>(null)

  useEffect(() => {
    let active = true
    listHistory(page)
      .then((d) => active && setData(d))
      .catch((e: unknown) => active && setError(e instanceof ApiError ? e : null))
    return () => {
      active = false
    }
  }, [page])

  if (error !== null) return <ErrorState message={error.message} requestId={error.requestId} />
  if (data === null) return <LoadingState label="Loading history…" />
  if (data.items.length === 0) return <EmptyState title="No changes yet." />
  return (
    <div className="table-responsive">
      <table className="table">
        <thead>
          <tr>
            <th scope="col">When</th>
            <th scope="col">Change</th>
            <th scope="col">Details</th>
            <th scope="col">By</th>
          </tr>
        </thead>
        <tbody>
          {data.items.map((e) => (
            <tr key={e.id}>
              <td className="text-nowrap small">{e.occurred_at ? new Date(e.occurred_at).toLocaleString() : ''}</td>
              <td>{ACTIONS[e.action] ?? e.action}</td>
              <td className="small">{summary(e)}</td>
              <td className="small">{e.actor_type === 'platform' ? 'Platform' : `${e.actor_type} #${e.actor_ref ?? ''}`}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {data.pagination.total_pages > 1 ? (
        <nav aria-label="History pages" className="d-flex gap-2 align-items-center">
          <button type="button" className="btn btn-sm btn-outline-secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>
            Previous
          </button>
          <span className="small">
            Page {data.pagination.page} of {data.pagination.total_pages}
          </span>
          <button
            type="button"
            className="btn btn-sm btn-outline-secondary"
            disabled={page >= data.pagination.total_pages}
            onClick={() => setPage(page + 1)}
          >
            Next
          </button>
        </nav>
      ) : null}
    </div>
  )
}
