import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { ApiError } from '../../shared/api/client'
import { ErrorState, ForbiddenState, LoadingState } from '../../shared/ui/StateViews'
import { listIntegrations, type Integration } from './api'
import { STATUS_LABEL } from './status'

/** Integrations overview (Phase 04): one card per integration + what comes in later phases. */
export function IntegrationsPage() {
  const [data, setData] = useState<{ items: Integration[]; upcoming: Array<{ label: string; phase: string }> } | null>(null)
  const [error, setError] = useState<ApiError | null>(null)

  useEffect(() => {
    let active = true
    listIntegrations()
      .then((d) => active && setData(d))
      .catch((e: unknown) => active && setError(e instanceof ApiError ? e : null))
    return () => {
      active = false
    }
  }, [])

  if (error?.status === 403) return <ForbiddenState />
  if (error !== null) return <ErrorState message={error.message} requestId={error.requestId} />
  if (data === null) return <LoadingState label="Loading integrations…" />
  return (
    <div>
      <div className="row g-3">
        {data.items.map((i) => (
          <div className="col-12 col-lg-6" key={i.code}>
            <div className="card h-100">
              <div className="card-body">
                <div className="d-flex justify-content-between align-items-start gap-2">
                  <h2 className="h6 card-title mb-1">
                    <Link to={i.code}>{i.label}</Link>
                  </h2>
                  <span className={`badge ${STATUS_LABEL[i.status].badge}`}>{STATUS_LABEL[i.status].text}</span>
                </div>
                <p className="small text-body-secondary mb-2">{i.description}</p>
                <span className="small">{i.enabled ? 'Enabled' : 'Disabled'}</span>
              </div>
            </div>
          </div>
        ))}
      </div>
      <h2 className="h6 mt-4">Coming in later phases</h2>
      <ul className="small text-body-secondary">
        {data.upcoming.map((u) => (
          <li key={u.label}>
            {u.label} (phase {u.phase})
          </li>
        ))}
      </ul>
    </div>
  )
}
