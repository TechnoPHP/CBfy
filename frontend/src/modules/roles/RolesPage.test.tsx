import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { adminRoutes } from '../../app/routes'
import { fail, fakeServer, ok, storeManager, superAdmin } from '../../test/fakeServer'

const owner = { ...superAdmin, permissions: [...superAdmin.permissions, 'roles.manage'] }

const permissions = [
  { code: 'account.self', label: 'Own account', group: 'Account', description: 'Own profile.', reserved: false },
  { code: 'staff.manage', label: 'Manage store admins', group: 'Store administration', description: 'x', reserved: true },
]

const baseRole = { description: null, is_system: false, is_locked: false, staff_count: 0, permissions: ['account.self'] }
const roles = () => [
  { ...baseRole, code: 'super_admin', name: 'Super Admin (Owner)', is_system: true, is_locked: true, staff_count: 1, permissions: ['account.self', 'staff.manage'] },
  { ...baseRole, code: 'custom_managers', name: 'Managers', permissions: [] },
  { ...baseRole, code: 'custom_packers', name: 'Packers', staff_count: 2 },
]

function renderRoles() {
  render(<RouterProvider router={createMemoryRouter(adminRoutes, { initialEntries: ['/roles'] })} />)
}

describe('Roles screen', () => {
  afterEach(() => vi.restoreAllMocks())

  it('lists roles, locks the Super Admin and creates a role', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/roles': () => ok(roles()),
      'GET /admin/permissions': () => ok(permissions),
      'POST /admin/roles': (body) => ({ status: 201, body: { data: { ...baseRole, ...(body as object), code: 'custom_night', is_system: false }, meta: {} } }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderRoles()

    const table = await screen.findByRole('table')
    const ownerRow = within(table).getByText('Super Admin (Owner)').closest('tr')!
    expect(within(ownerRow).getByText('Owner')).toBeInTheDocument()
    expect(within(ownerRow).getByText('Everything')).toBeInTheDocument()
    expect(within(ownerRow).queryByRole('button')).not.toBeInTheDocument()
    expect(within(within(table).getByText('Packers').closest('tr')!).getByRole('button', { name: 'Delete' })).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Create a role' }))
    const dialog = screen.getByRole('dialog', { name: 'Create a role' })
    expect(within(dialog).getByLabelText('Role name')).toHaveFocus()
    const reserved = within(dialog).getByRole('checkbox', { name: /Manage store admins/ })
    expect(reserved).toBeDisabled()
    expect(within(dialog).getByText('Super Admin only')).toBeInTheDocument()

    await userEvent.type(within(dialog).getByLabelText('Role name'), 'Night shift')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save role' }))
    expect(await screen.findByText('The role Night shift was saved.')).toBeInTheDocument()
    const post = server.calls.find((c) => c.method === 'POST' && c.path === '/admin/roles')
    expect(post?.body).toEqual({ name: 'Night shift', description: '', permissions: ['account.self'] })
  })

  it('edits a role and shows server refusals', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/roles': () => ok(roles()),
      'GET /admin/permissions': () => ok(permissions),
      'PATCH /admin/roles/custom_managers': () => ok({ ...roles()[1], name: 'Store managers', permissions: ['account.self'] }),
      'DELETE /admin/roles/custom_packers': () => fail(409, 'CONFLICT', 'This role is assigned to 2 store admin(s). Give them another role first.'),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    renderRoles()

    const managerRow = (await screen.findByText('Managers')).closest('tr')!
    await userEvent.click(within(managerRow).getByRole('button', { name: 'Edit' }))
    const dialog = screen.getByRole('dialog')
    const nameField = within(dialog).getByLabelText('Role name')
    await userEvent.clear(nameField)
    await userEvent.type(nameField, 'Store managers')
    await userEvent.click(within(dialog).getByRole('checkbox', { name: /Own account/ }))
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save role' }))
    expect(await screen.findByText('The role Store managers was saved.')).toBeInTheDocument()
    expect(server.calls.find((c) => c.method === 'PATCH')?.body).toEqual({
      name: 'Store managers',
      description: '',
      permissions: ['account.self'],
    })

    await userEvent.click(within(screen.getByText('Packers').closest('tr')!).getByRole('button', { name: 'Delete' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('This role is assigned to 2 store admin(s).')
  })

  it('is not offered to other roles', async () => {
    const server = fakeServer({ 'GET /admin/auth/me': () => ok({ user: storeManager }) })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderRoles()
    expect(await screen.findByText('Not allowed')).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Roles' })).not.toBeInTheDocument()
  })
})
