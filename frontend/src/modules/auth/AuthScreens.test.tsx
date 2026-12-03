import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { adminRoutes } from '../../app/routes'
import { fail, fakeServer, ok, storeManager, superAdmin } from '../../test/fakeServer'

function renderAt(path: string) {
  const router = createMemoryRouter(adminRoutes, { initialEntries: [path] })
  render(<RouterProvider router={router} />)
  return router
}

const staffPage = {
  'GET /admin/staff': () =>
    ok([{ uuid: 'u-owner', email: 'owner@alpha.test', name: 'Olive Owner', status: 'active', role: superAdmin.role, last_login_at: null, created: null }], {
      pagination: { page: 1, per_page: 20, total: 1, total_pages: 1 },
    }),
  'GET /admin/roles': () =>
    ok([
      { code: 'super_admin', name: 'Super Admin (Owner)', description: null, is_system: true, permissions: [] },
      { code: 'store_manager', name: 'Store Manager', description: null, is_system: true, permissions: [] },
    ]),
}

describe('store admin sign-in', () => {
  beforeEach(() => {
    const meta = document.createElement('meta')
    meta.name = 'csrf-token'
    meta.content = 'csrf-from-page'
    document.head.appendChild(meta)
  })
  afterEach(() => {
    vi.restoreAllMocks()
    document.head.querySelector('meta[name="csrf-token"]')?.remove()
  })

  it('sends a signed-out admin to the login page and back after signing in', async () => {
    let signedIn = false
    const server = fakeServer({
      'GET /admin/auth/me': () => (signedIn ? ok({ user: superAdmin }) : fail(401, 'UNAUTHENTICATED', 'Authentication is required.')),
      'POST /admin/auth/login': (body) => {
        const { password } = body as { password: string }
        if (password !== 'Right-Password-1') {
          return fail(401, 'INVALID_CREDENTIALS', 'Invalid email or password, or the account is temporarily locked.')
        }
        signedIn = true
        return ok({ user: superAdmin })
      },
      ...staffPage,
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    const router = renderAt('/staff')

    expect(await screen.findByRole('heading', { name: 'Sign in to the store admin' })).toBeInTheDocument()
    expect(router.state.location.search).toBe('?next=%2Fstaff')

    await userEvent.type(screen.getByLabelText('Email'), 'owner@alpha.test')
    await userEvent.type(screen.getByLabelText('Password'), 'wrong')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Invalid email or password')
    expect(screen.getByLabelText('Password')).toHaveValue('')

    await userEvent.type(screen.getByLabelText('Password'), 'Right-Password-1')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    expect(await screen.findByRole('heading', { name: 'Store admins' })).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/staff')

    const login = server.calls.find((c) => c.method === 'POST' && c.path === '/admin/auth/login')
    expect(login?.headers.get('X-CSRF-Token')).toBe('csrf-from-page')
  })

  it('shows a lockout-friendly message when rate limited', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => fail(401, 'UNAUTHENTICATED', 'Authentication is required.'),
      'POST /admin/auth/login': () => fail(429, 'RATE_LIMITED', 'Too many attempts.'),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/login')
    await userEvent.type(await screen.findByLabelText('Email'), 'a@b.test')
    await userEvent.type(screen.getByLabelText('Password'), 'x')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Too many attempts. Please wait')
  })

  it('hides store-admin management from other roles and shows "not allowed" if opened directly', async () => {
    const server = fakeServer({ 'GET /admin/auth/me': () => ok({ user: storeManager }) })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/staff')
    expect(await screen.findByText('Not allowed')).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Store admins' })).not.toBeInTheDocument()
    expect(server.calls.some((c) => c.path === '/admin/staff')).toBe(false)
  })

  it('signs out', async () => {
    let signedIn = true
    const server = fakeServer({
      'GET /admin/auth/me': () => (signedIn ? ok({ user: superAdmin }) : fail(401, 'UNAUTHENTICATED', 'x')),
      'POST /admin/auth/logout': () => {
        signedIn = false
        return ok({ signed_out: true })
      },
      'GET /health/ready': () => ok({ status: 'ok', checks: [] }),
      'GET /tenant': () => ok({ display_name: 'Alpha', status: 'active', host: 'a', primary_host: 'a' }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    const router = renderAt('/system')
    await userEvent.click(await screen.findByRole('button', { name: 'Sign out' }))
    await waitFor(() => expect(router.state.location.pathname).toBe('/login'))
  })

  it('reset password reads the token from the link fragment and clears it', async () => {
    window.history.replaceState(null, '', '/admin/reset-password#token=tok_ABC-123')
    const server = fakeServer({
      'GET /admin/auth/me': () => fail(401, 'UNAUTHENTICATED', 'x'),
      'POST /admin/auth/password/reset': () => ok({ message: 'Your password has been changed. You can sign in now.' }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/reset-password')

    await userEvent.type(await screen.findByLabelText('New password'), 'Brand-New-Pass-1')
    await userEvent.type(screen.getByLabelText('Repeat the new password'), 'Brand-New-Pass-1')
    await userEvent.click(screen.getByRole('button', { name: 'Save password' }))
    expect(await screen.findByRole('status')).toHaveTextContent('Your password has been changed')
    const call = server.calls.find((c) => c.path === '/admin/auth/password/reset')
    expect(call?.body).toEqual({ token: 'tok_ABC-123', password: 'Brand-New-Pass-1' })
    expect(window.location.hash).toBe('')
  })

  it('accept invitation shows field errors from the server', async () => {
    window.history.replaceState(null, '', '/admin/accept-invitation#token=tok_1')
    const server = fakeServer({
      'GET /admin/auth/me': () => fail(401, 'UNAUTHENTICATED', 'x'),
      'POST /admin/auth/invitation/accept': () =>
        fail(422, 'VALIDATION_FAILED', 'The submitted data is invalid.', { fields: { password: ['Use at least 12 characters.'] } }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/accept-invitation')
    await userEvent.type(await screen.findByLabelText('New password'), 'short')
    await userEvent.type(screen.getByLabelText('Repeat the new password'), 'short')
    await userEvent.click(screen.getByRole('button', { name: 'Save password' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Use at least 12 characters.')
    expect(screen.getByLabelText('New password')).toHaveAttribute('aria-invalid', 'true')
  })

  it('a link without a token explains what to do', async () => {
    window.history.replaceState(null, '', '/admin/reset-password')
    vi.spyOn(globalThis, 'fetch').mockImplementation(fakeServer({ 'GET /admin/auth/me': () => fail(401, 'UNAUTHENTICATED', 'x') }).fetch)
    renderAt('/reset-password')
    expect(await screen.findByText(/This link is incomplete/)).toBeInTheDocument()
  })
})
