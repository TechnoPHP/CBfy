import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { apiRoutes, respond } from '../../test/mockApi'
import { StoreCard } from './StoreCard'

const mockApi = (routes: Parameters<typeof apiRoutes>[0]) =>
  vi.spyOn(globalThis, 'fetch').mockImplementation(apiRoutes(routes))

describe('StoreCard', () => {
  afterEach(() => vi.restoreAllMocks())

  it('shows loading, then the store resolved from the host', async () => {
    mockApi({
      '/tenant': [
        () =>
          respond(200, {
            data: { display_name: 'Beta Store', status: 'active', host: 'www.beta.com', primary_host: 'beta.com' },
            meta: { request_id: 'r1' },
          }),
      ],
    })
    render(<StoreCard />)

    expect(screen.getByText('Loading store…')).toBeInTheDocument()
    expect(await screen.findByText('Beta Store')).toBeInTheDocument()
    expect(screen.getByText('active')).toBeInTheDocument()
    expect(screen.getByText('www.beta.com')).toBeInTheDocument()
    expect(screen.getByText('beta.com')).toBeInTheDocument()
  })

  it('shows the empty state when no store is served at this address', async () => {
    mockApi({
      '/tenant': [
        () =>
          respond(404, {
            error: { code: 'TENANT_NOT_FOUND', message: 'No store is served at this address.', request_id: 'r2' },
          }),
      ],
    })
    render(<StoreCard />)

    expect(await screen.findByText('No store is served at this address.')).toBeInTheDocument()
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('shows an error with reference and lets the user retry', async () => {
    mockApi({
      '/tenant': [
        () =>
          respond(503, {
            error: { code: 'TENANT_SUSPENDED', message: 'This store is temporarily unavailable.', request_id: 'r3' },
          }),
      ],
    })
    const onRetry = vi.fn()
    render(<StoreCard onRetry={onRetry} />)

    const alert = await screen.findByRole('alert')
    expect(within(alert).getByText('This store is temporarily unavailable.')).toBeInTheDocument()
    expect(within(alert).getByText('r3')).toBeInTheDocument()
    await userEvent.click(within(alert).getByRole('button', { name: 'Try again' }))
    expect(onRetry).toHaveBeenCalledOnce()
  })
})
