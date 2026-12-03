import { useCallback, useEffect, useState } from 'react'
import { ApiError } from '../../shared/api/client'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { StoreCard } from '../tenant/StoreCard'
import { fetchReadiness, type ReadinessResult } from './api'

/** Human labels for readiness check names; unknown names are shown as-is. */
const CHECK_LABELS: Record<string, string> = {
  database: 'Platform database',
  tenant_database: 'Store database',
}

type State =
  | { status: 'loading' }
  | { status: 'loaded'; result: ReadinessResult }
  | { status: 'error'; message: string; requestId: string | null }

/**
 * Shows which store this admin belongs to (Phase 02) and backend readiness. Exercises
 * the API client, the envelope, and the shared loading/error/empty states.
 */
export function SystemStatusPage() {
  const [state, setState] = useState<State>({ status: 'loading' })
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    fetchReadiness(controller.signal)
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
  }, [attempt])

  const retry = useCallback(() => {
    setState({ status: 'loading' })
    setAttempt((n) => n + 1)
  }, [])

  return (
    <section aria-labelledby="system-status-heading">
      <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h1 id="system-status-heading" className="h3 mb-0">
          System status
        </h1>
        <button
          type="button"
          className="btn btn-outline-secondary btn-sm"
          onClick={retry}
          disabled={state.status === 'loading'}
        >
          Refresh
        </button>
      </div>

      <StoreCard key={attempt} onRetry={retry} />

      {state.status === 'loading' && <LoadingState label="Checking services…" />}

      {state.status === 'error' && (
        <ErrorState
          title="Could not load system status"
          message={state.message}
          requestId={state.requestId}
          onRetry={retry}
        />
      )}

      {state.status === 'loaded' && <ReadinessView result={state.result} />}
    </section>
  )
}

function ReadinessView({ result }: { result: ReadinessResult }) {
  const ready = result.kind === 'ready'
  return (
    <>
      <div className={`alert ${ready ? 'alert-success' : 'alert-warning'}`} role="status">
        {ready ? 'All services are operational.' : 'Some services are unavailable.'}
      </div>

      {result.report.checks.length === 0 ? (
        <EmptyState title="No checks are configured." />
      ) : (
        <div className="table-responsive">
          <table className="table table-sm align-middle">
            <caption className="visually-hidden">Service checks</caption>
            <thead>
              <tr>
                <th scope="col">Service</th>
                <th scope="col">Status</th>
                <th scope="col" className="text-end">
                  Response time
                </th>
              </tr>
            </thead>
            <tbody>
              {result.report.checks.map((check) => (
                <tr key={check.name}>
                  <td>{CHECK_LABELS[check.name] ?? check.name}</td>
                  <td>
                    <span className={`badge ${check.status === 'ok' ? 'text-bg-success' : 'text-bg-danger'}`}>
                      {check.status === 'ok' ? 'Operational' : 'Unavailable'}
                    </span>
                  </td>
                  <td className="text-end">{check.duration_ms} ms</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {result.requestId ? (
        <p className="small text-body-secondary">
          Reference: <code>{result.requestId}</code>
        </p>
      ) : null}
    </>
  )
}
