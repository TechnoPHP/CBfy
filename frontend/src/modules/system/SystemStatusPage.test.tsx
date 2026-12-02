import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { SystemStatusPage } from './SystemStatusPage'

function respond(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status })
}

const readyBody = {
  data: { status: 'ok', checks: [{ name: 'database', status: 'ok', duration_ms: 3 }] },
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

describe('SystemStatusPage', () => {
  afterEach(() => vi.restoreAllMocks())

  it('shows loading, then all services operational', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(respond(200, readyBody))
    render(<SystemStatusPage />)

    expect(screen.getByText('Checking services…')).toBeInTheDocument()
    expect(await screen.findByText('All services are operational.')).toBeInTheDocument()
    const row = screen.getByRole('row', { name: /database/i })
    expect(within(row).getByText('Operational')).toBeInTheDocument()
    expect(screen.getByText('req-ready')).toBeInTheDocument()
  })

  it('treats 503 with a report as degraded, not as an error', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(respond(503, degradedBody))
    render(<SystemStatusPage />)

    expect(await screen.findByText('Some services are unavailable.')).toBeInTheDocument()
    expect(screen.getByText('Unavailable')).toBeInTheDocument()
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('shows an error with reference and retries successfully', async () => {
    const fetchSpy = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        respond(500, { error: { code: 'INTERNAL_ERROR', message: 'An internal error occurred.', request_id: 'req-err' } }),
      )
      .mockResolvedValueOnce(respond(200, readyBody))
    render(<SystemStatusPage />)

    const alert = await screen.findByRole('alert')
    expect(within(alert).getByText('An internal error occurred.')).toBeInTheDocument()
    expect(within(alert).getByText('req-err')).toBeInTheDocument()

    await userEvent.click(within(alert).getByRole('button', { name: 'Try again' }))

    expect(await screen.findByText('All services are operational.')).toBeInTheDocument()
    expect(fetchSpy).toHaveBeenCalledTimes(2)
  })

  it('shows the empty state when no checks are configured', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      respond(200, { data: { status: 'ok', checks: [] }, meta: { request_id: 'r' } }),
    )
    render(<SystemStatusPage />)

    expect(await screen.findByText('No checks are configured.')).toBeInTheDocument()
  })
})
