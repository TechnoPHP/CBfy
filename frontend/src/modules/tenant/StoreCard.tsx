import { useEffect, useState } from 'react'
import { ApiError } from '../../shared/api/client'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { fetchCurrentStore, type CurrentStoreResult } from './api'

type State =
  | { status: 'loading' }
  | { status: 'loaded'; result: CurrentStoreResult }
  | { status: 'error'; message: string; requestId: string | null }

/**
 * Which store this admin belongs to, as resolved by the backend from the host name.
 * Loads once on mount; to refresh, the parent remounts it (React `key`).
 */
export function StoreCard({ onRetry }: { onRetry?: () => void }) {
  const [state, setState] = useState<State>({ status: 'loading' })

  useEffect(() => {
    const controller = new AbortController()
    fetchCurrentStore(controller.signal)
      .then((result) => setState({ status: 'loaded', result }))
      .catch((err: unknown) => {
        if (controller.signal.aborted) return
        setState({
          status: 'error',
          message: err instanceof ApiError ? err.message : 'Unexpected error.',
          requestId: err instanceof ApiError ? err.requestId : null,
        })
      })
    return () => controller.abort()
  }, [])

  return (
    <div className="card mb-4" aria-labelledby="store-card-heading">
      <div className="card-body">
        <h2 id="store-card-heading" className="h5 card-title">
          Store
        </h2>
        {state.status === 'loading' && <LoadingState label="Loading store…" />}
        {state.status === 'error' && (
          <ErrorState
            title="Could not load store details"
            message={state.message}
            requestId={state.requestId}
            onRetry={onRetry}
          />
        )}
        {state.status === 'loaded' && state.result.kind === 'none' && (
          <EmptyState title="No store is served at this address." />
        )}
        {state.status === 'loaded' && state.result.kind === 'store' && (
          <dl className="row mb-0">
            <dt className="col-sm-3">Name</dt>
            <dd className="col-sm-9">{state.result.store.display_name ?? '—'}</dd>
            <dt className="col-sm-3">Status</dt>
            <dd className="col-sm-9">
              <span className="badge text-bg-success text-capitalize">{state.result.store.status}</span>
            </dd>
            <dt className="col-sm-3">Address</dt>
            <dd className="col-sm-9">
              <code>{state.result.store.host ?? '—'}</code>
              {state.result.store.primary_host && state.result.store.primary_host !== state.result.store.host ? (
                <span className="small text-body-secondary ms-2">
                  (primary: <code>{state.result.store.primary_host}</code>)
                </span>
              ) : null}
            </dd>
          </dl>
        )}
      </div>
    </div>
  )
}
