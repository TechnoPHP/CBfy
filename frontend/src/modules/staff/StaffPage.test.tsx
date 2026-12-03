import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { adminRoutes } from '../../app/routes'
import { fail, fakeServer, ok, superAdmin } from '../../test/fakeServer'

const roles = [
  { code: 'super_admin', name: 'Super Admin (Owner)', description: null, is_system: true, permissions: [] },
  { code: 'store_manager', name: 'Store Manager', description: null, is_system: true, permissions: [] },
  { code: 'catalog_manager', name: 'Catalog Manager', description: null, is_system: true, permissions: [] },
]

const member = (overrides: Record<string, unknown>) => ({
  uuid: 'u-x',
  email: 'x@alpha.test',
  name: 'X',
  status: 'active',
  role: { code: 'store_manager', name: 'Store Manager' },
  last_login_at: null,
  created: null,
  ...overrides,
})

const page = (items: unknown[]) => ok(items, { pagination: { page: 1, per_page: 20, total: items.length, total_pages: 1 } })

describe('Store admins screen', () => {
  afterEach(() => vi.restoreAllMocks())

  it('lists admins, invites one and shows server rules as messages', async () => {
    let staff = [member({ uuid: 'u-owner', email: 'owner@alpha.test', name: 'Olive Owner', role: superAdmin.role }), member({ uuid: 'u-sam', email: 'sam@alpha.test', name: 'Sam' })]
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: superAdmin }),
      'GET /admin/staff': () => page(staff),
      'GET /admin/roles': () => ok(roles),
      'POST /admin/staff': (body) => {
        const b = body as { email: string; name: string }
        const created = member({ uuid: 'u-new', email: b.email, name: b.name, status: 'invited' })
        staff = [...staff, created]
        return { status: 201, body: { data: created, meta: { request_id: 'r' } } }
      },
      'PATCH /admin/staff/u-sam': () => fail(409, 'CONFLICT', 'The store must keep at least one Super Admin.'),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    render(<RouterProvider router={createMemoryRouter(adminRoutes, { initialEntries: ['/staff'] })} />)

    const table = await screen.findByRole('table')
    const ownerRow = within(table).getByText('Olive Owner').closest('tr')!
    expect(within(ownerRow).getByText('(you)')).toBeInTheDocument()
    expect(within(ownerRow).queryByRole('button', { name: 'Disable' })).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Invite a store admin' }))
    const dialog = screen.getByRole('dialog', { name: 'Invite a store admin' })
    await userEvent.type(within(dialog).getByLabelText('Email'), 'cat@alpha.test')
    await userEvent.type(within(dialog).getByLabelText('Name'), 'Cat')
    await userEvent.selectOptions(within(dialog).getByLabelText('Role'), 'catalog_manager')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send invitation' }))

    expect(await screen.findByText('Invitation sent to cat@alpha.test.')).toBeInTheDocument()
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(server.calls.find((c) => c.method === 'POST')?.body).toEqual({ email: 'cat@alpha.test', name: 'Cat', role_code: 'catalog_manager' })
    expect(await screen.findByText('cat@alpha.test')).toBeInTheDocument()

    const samRow = screen.getByText('Sam').closest('tr')!
    await userEvent.click(within(samRow).getByRole('button', { name: 'Disable' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('The store must keep at least one Super Admin.')
  })

  it('invite dialog shows field errors and closes with Escape', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: superAdmin }),
      'GET /admin/staff': () => page([]),
      'GET /admin/roles': () => ok(roles),
      'POST /admin/staff': () =>
        fail(422, 'VALIDATION_FAILED', 'The submitted data is invalid.', { fields: { email: ['Enter a valid email address.'] } }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    render(<RouterProvider router={createMemoryRouter(adminRoutes, { initialEntries: ['/staff'] })} />)

    expect(await screen.findByText('No store admins match these filters.')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Invite a store admin' }))
    const dialog = screen.getByRole('dialog')
    expect(within(dialog).getByLabelText('Email')).toHaveFocus()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send invitation' }))
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('Enter a valid email address.')
    await userEvent.keyboard('{Escape}')
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })

  it('shows "not allowed" when the server refuses', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: superAdmin }),
      'GET /admin/staff': () => fail(403, 'FORBIDDEN', 'You do not have permission to perform this action.'),
      'GET /admin/roles': () => fail(403, 'FORBIDDEN', 'x'),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    render(<RouterProvider router={createMemoryRouter(adminRoutes, { initialEntries: ['/staff'] })} />)
    expect(await screen.findByText('Not allowed')).toBeInTheDocument()
  })
})
