import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { ApiError } from '../../shared/api/client'
import { ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { getDashboard, type DashboardData } from '../settings/api'

type Load = { state: 'loading' } | { state: 'error'; error: ApiError | null } | { state: 'ready'; data: DashboardData }

/** Admin home (Phase 04): store summary and the setup checklist the user may act on. */
export function DashboardPage() {
  const [load, setLoad] = useState<Load>({ state: 'loading' })
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    let active = true
    getDashboard()
      .then((data) => active && setLoad({ state: 'ready', data }))
      .catch((e: unknown) => active && setLoad({ state: 'error', error: e instanceof ApiError ? e : null }))
    return () => {
      active = false
    }
  }, [attempt])

  if (load.state === 'loading') return <LoadingState label="Loading dashboard…" />
  if (load.state === 'error') {
    return (
      <ErrorState
        message={load.error?.message ?? 'Could not load the dashboard.'}
        requestId={load.error?.requestId}
        onRetry={() => setAttempt((n) => n + 1)}
      />
    )
  }

  const { store, checklist } = load.data
  const done = checklist.filter((item) => item.done).length
  return (
    <section aria-labelledby="dashboard-title">
      <h1 id="dashboard-title" className="h3 mb-1">
        {store.name !== '' ? store.name : 'Your store'}
      </h1>
      <p className="text-body-secondary">
        {store.host} · {store.currency} · {store.timezone} ·{' '}
        {store.storefront_status === 'maintenance' ? (
          <span className="badge text-bg-warning">Storefront in maintenance</span>
        ) : (
          <span className="badge text-bg-success">Storefront open</span>
        )}
      </p>

      {checklist.length > 0 ? (
        <div className="card" style={{ maxWidth: '40rem' }}>
          <div className="card-body">
            <h2 className="h5 card-title">
              Set up your store{' '}
              <span className="small text-body-secondary">
                ({done} of {checklist.length} done)
              </span>
            </h2>
            <ul className="list-unstyled mb-0">
              {checklist.map((item) => (
                <li key={item.key} className="d-flex align-items-center gap-2 py-1">
                  <span aria-hidden="true">{item.done ? '✅' : '⬜'}</span>
                  <span className="visually-hidden">{item.done ? 'Done:' : 'To do:'}</span>
                  {item.done ? <span>{item.label}</span> : <Link to={item.link}>{item.label}</Link>}
                </li>
              ))}
            </ul>
          </div>
        </div>
      ) : (
        <p>Welcome. Use the menu to get started.</p>
      )}
    </section>
  )
}
