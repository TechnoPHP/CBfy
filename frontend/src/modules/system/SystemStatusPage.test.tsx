import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { apiRoutes, respond } from '../../test/mockApi'
import { SystemStatusPage } from './SystemStatusPage'

const mockApi = (routes: Parameters<typeof apiRoutes>[0]) =>
  vi.spyOn(globalThis, 'fetch').mockImplementation(apiRoutes(routes))

const readyBody = {
  data: {
    status: 'ok',
    checks: [
      { name: 'database', status: 'ok', duration_ms: 3 },
      { name: 'tenant_database', status: 'ok', duration_ms: 2 },
    ],
  },
  meta: { request_id: 'req-ready' },
}

const degradedBody = {
  error: {
    code: 'SERVICE_UNAVAILABLE',
    message: 'One or more dependencies are unavailable.',
    details: { status: 'fail', checks: [{ name: 'database', status: 'fail', duration_ms: 3001 }] },
    request_id: 'req-degraded',
  },
}

const storeBody = {
  data: { display_name: 'Alpha Store', status: 'active', host: 'alpha.shopify.local', primary_host: 'alpha.shopify.local' },
  meta: { request_id: 'req-store' },
}

const store = () => respond(200, storeBody)

describe('SystemStatusPage', () => {
  afterEach(() => vi.restoreAllMocks())

  it('shows loading, then the store and all services operational', async () => {
    mockApi({ '/health/ready': [() => respond(200, readyBody)], '/tenant': [store] })
    render(<SystemStatusPage />)

    expect(screen.getByText('Checking services…')).toBeInTheDocument()
    expect(await screen.findByText('All services are operational.')).toBeInTheDocument()
    expect(await screen.findByText('Alpha Store')).toBeInTheDocument()
    const row = screen.getByRole('row', { name: /store database/i })
    expect(within(row).getByText('Operational')).toBeInTheDocument()
    expect(screen.getByRole('row', { name: /platform database/i })).toBeInTheDocument()
    expect(screen.getByText('req-ready')).toBeInTheDocument()
  })

  it('treats 503 with a report as degraded, not as an error', async () => {
    mockApi({ '/health/ready': [() => respond(503, degradedBody)], '/tenant': [store] })
    render(<SystemStatusPage />)

    expect(await screen.findByText('Some services are unavailable.')).toBeInTheDocument()
    expect(screen.getByText('Unavailable')).toBeInTheDocument()
    await screen.findByText('Alpha Store')
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('shows an error with reference and retries successfully', async () => {
    const fetchSpy = mockApi({
      '/health/ready': [
        () => respond(500, { error: { code: 'INTERNAL_ERROR', message: 'An internal error occurred.', request_id: 'req-err' } }),
        () => respond(200, readyBody),
      ],
      '/tenant': [store],
    })
    render(<SystemStatusPage />)

    const alert = await screen.findByRole('alert')
    expect(within(alert).getByText('An internal error occurred.')).toBeInTheDocument()
    expect(within(alert).getByText('req-err')).toBeInTheDocument()

    await userEvent.click(within(alert).getByRole('button', { name: 'Try again' }))

    expect(await screen.findByText('All services are operational.')).toBeInTheDocument()
    // readiness twice, store twice (the page refresh reloads both)
    expect(fetchSpy).toHaveBeenCalledTimes(4)
  })

  it('shows the empty state when no checks are configured', async () => {
    mockApi({
      '/health/ready': [() => respond(200, { data: { status: 'ok', checks: [] }, meta: { request_id: 'r' } })],
      '/tenant': [store],
    })
    render(<SystemStatusPage />)

    expect(await screen.findByText('No checks are configured.')).toBeInTheDocument()
  })
})
