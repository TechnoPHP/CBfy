import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { visibleNavigation } from '../../app/navigation'
import { adminRoutes } from '../../app/routes'
import { fail, fakeServer, ok, storeManager, superAdmin } from '../../test/fakeServer'

const owner = {
  ...superAdmin,
  permissions: [...superAdmin.permissions, 'settings.view', 'settings.manage', 'integrations.view', 'integrations.manage'],
}
const viewer = { ...storeManager, permissions: ['account.self', 'settings.view'] }
const integrationViewer = { ...storeManager, permissions: ['account.self', 'integrations.view'] }

const settingsPayload = (general: Record<string, string> = {}) => ({
  values: {
    general: { business_name: 'Alpha', contact_email: '', ...general },
    regional: { locale: 'en_IN', timezone: 'Asia/Kolkata', currency: 'INR' },
    storefront: { status: 'open', maintenance_message: 'Back soon' },
  },
  fields: {
    general: {
      business_name: { type: 'string', label: 'Business name', max: 150 },
      contact_email: { type: 'email', label: 'Contact email' },
    },
    regional: {
      locale: { type: 'enum', label: 'Language and format', options: 'locales', required: true },
      timezone: { type: 'enum', label: 'Time zone', options: 'timezones', required: true },
      currency: { type: 'enum', label: 'Default currency', options: 'currencies', required: true },
    },
    storefront: {
      status: { type: 'enum', label: 'Storefront status', options: 'storefront_statuses', required: true },
      maintenance_message: { type: 'text', label: 'Maintenance message', max: 500 },
    },
  },
  options: {
    locales: { en_IN: 'English (India)', en_US: 'English (United States)' },
    timezones: ['Asia/Kolkata', 'Europe/London'],
    currencies: { INR: 'INR — Indian Rupee', USD: 'USD — US Dollar' },
    countries: { IN: 'India' },
    storefront_statuses: { open: 'Open', maintenance: 'Maintenance' },
  },
})

const smtp = (configured: boolean, extra: Record<string, unknown> = {}) => ({
  code: 'smtp',
  label: 'Email (SMTP)',
  description: 'Send store email.',
  testable: true,
  enabled: configured,
  status: configured ? 'configured' : 'not_configured',
  environment: 'development',
  settings: { host: 'smtp.alpha.test', port: 587, encryption: 'starttls', username: 'u', from_name: 'Alpha', from_email: 'a@alpha.test', reply_to: '' },
  fields: {
    host: { type: 'host', label: 'SMTP host', required: true },
    port: { type: 'int', label: 'Port', min: 1, max: 65535, required: true },
    encryption: { type: 'enum', label: 'Encryption', options: { starttls: 'STARTTLS', tls: 'TLS / SSL', none: 'None' } },
  },
  secrets: { password: { label: 'Password', configured } },
  read_only: {},
  missing: [],
  last_test: null,
  ...extra,
})

function renderAt(path: string) {
  render(<RouterProvider router={createMemoryRouter(adminRoutes, { initialEntries: [path] })} />)
}

describe('navigation', () => {
  it('shows only what the permissions allow', () => {
    const labels = (perms: string[]) =>
      visibleNavigation((p) => perms.includes(p)).flatMap((s) => s.items.map((i) => i.label))
    expect(labels([])).toEqual(['Dashboard', 'System status'])
    expect(labels(['integrations.view'])).toEqual(['Dashboard', 'Settings', 'System status'])
    expect(labels(owner.permissions)).toEqual(['Dashboard', 'Store admins', 'Roles', 'Settings', 'System status'])
  })
})

describe('Settings screens', () => {
  afterEach(() => vi.restoreAllMocks())

  it('saves general settings and maps server field errors', async () => {
    let patches = 0
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/settings': () => ok(settingsPayload()),
      'PATCH /admin/settings': () =>
        ++patches === 1
          ? fail(422, 'VALIDATION_FAILED', 'The submitted data is invalid.', { fields: { 'general.contact_email': ['Enter a valid email address.'] } })
          : ok(settingsPayload({ contact_email: 'hello@alpha.test' })),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/settings/general')

    const email = await screen.findByLabelText('Contact email')
    await userEvent.type(email, 'nope')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Enter a valid email address.')
    expect(screen.getByLabelText('Contact email')).toHaveAttribute('aria-invalid', 'true')

    await userEvent.clear(screen.getByLabelText('Contact email'))
    await userEvent.type(screen.getByLabelText('Contact email'), 'hello@alpha.test')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('Settings saved.')).toBeInTheDocument()
    expect(server.calls.filter((c) => c.method === 'PATCH').at(-1)?.body).toEqual({
      general: { business_name: 'Alpha', contact_email: 'hello@alpha.test' },
    })
  })

  it('regional settings use the server option lists', async () => {
    const server = fakeServer({ 'GET /admin/auth/me': () => ok({ user: owner }), 'GET /admin/settings': () => ok(settingsPayload()) })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/settings/regional')
    const currency = await screen.findByLabelText('Default currency')
    expect(currency).toHaveValue('INR')
    expect(within(currency).getByRole('option', { name: 'USD — US Dollar' })).toBeInTheDocument()
  })

  it('is read-only without the manage permission', async () => {
    const server = fakeServer({ 'GET /admin/auth/me': () => ok({ user: viewer }), 'GET /admin/settings': () => ok(settingsPayload()) })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/settings/general')
    expect(await screen.findByLabelText('Business name')).toBeDisabled()
    expect(screen.queryByRole('button', { name: 'Save' })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Integrations' })).not.toBeInTheDocument()
  })

  it('opens the first section the user may see', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: integrationViewer }),
      'GET /admin/integrations': () => ok([smtp(false)], { upcoming: [{ label: 'Payment providers', phase: '15' }] }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/settings')
    expect(await screen.findByRole('link', { name: 'Email (SMTP)' })).toBeInTheDocument()
    expect(screen.getByText('Payment providers (phase 15)')).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'General' })).not.toBeInTheDocument()
  })

  it('never shows a stored secret and only sends one that was typed', async () => {
    let current = smtp(true)
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/integrations/smtp': () => ok(current),
      'PUT /admin/integrations/smtp': () => ok(current),
      'POST /admin/integrations/smtp/test': () => {
        current = smtp(true, { last_test: { at: '2026-12-03T10:00:00+00:00', status: 'ok', message: 'Connected and signed in.' } })
        return ok({ result: { ok: true, message: 'Connected and signed in.' }, integration: current })
      },
      'DELETE /admin/integrations/smtp/credential': () => {
        current = smtp(false)
        return ok(current)
      },
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    renderAt('/settings/integrations/smtp')

    const password = await screen.findByLabelText('Password')
    expect(password).toHaveValue('')
    expect(password).toHaveAttribute('type', 'password')
    expect(screen.getByText(/Password is set\. Leave this empty to keep it/)).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Saved.')
    expect(server.calls.find((c) => c.method === 'PUT')?.body).toMatchObject({ secrets: {} })

    await userEvent.type(screen.getByLabelText('Password'), 'New-Secret-1')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Saved.')
    expect(server.calls.filter((c) => c.method === 'PUT').at(-1)?.body).toMatchObject({ secrets: { password: 'New-Secret-1' } })
    expect(screen.getByLabelText('Password')).toHaveValue('')

    await userEvent.click(screen.getByRole('button', { name: 'Test connection' }))
    expect(await screen.findByRole('status')).toHaveTextContent('Connected and signed in.')
    expect(screen.getByText(/Last test:/)).toHaveTextContent('passed')

    await userEvent.click(screen.getByRole('button', { name: 'Remove credential' }))
    expect(await screen.findByText(/Credential removed/)).toBeInTheDocument()
    expect(screen.getByText('Password is not set.')).toBeInTheDocument()
  })

  it('shows the platform storage values read-only', async () => {
    const storage = {
      ...smtp(false),
      code: 'storage',
      label: 'Media storage (S3)',
      secrets: {},
      fields: { delivery: { type: 'enum', label: 'Delivery', options: { public: 'Public URL', signed: 'Signed links' } } },
      settings: { delivery: 'public' },
      read_only: { bucket: 'platform-bucket', region: 'us-east-1', folder: 'uuid-1/', cdn_url: null, configured_on_server: true },
    }
    const server = fakeServer({ 'GET /admin/auth/me': () => ok({ user: owner }), 'GET /admin/integrations/storage': () => ok(storage) })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/settings/integrations/storage')
    expect(await screen.findByText('platform-bucket')).toBeInTheDocument()
    expect(screen.getByText('uuid-1/')).toBeInTheDocument()
    expect(screen.getByText('not set on the server')).toBeInTheDocument()
    expect(screen.queryByLabelText(/bucket/i)).not.toBeInTheDocument()
  })

  it('dashboard shows the setup checklist', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/dashboard': () =>
        ok({
          store: { name: 'Alpha', host: 'alpha.shopify.local', storefront_status: 'maintenance', currency: 'INR', timezone: 'Asia/Kolkata' },
          checklist: [
            { key: 'profile', label: 'Add your business name and contact email', done: true, link: '/settings/general' },
            { key: 'email', label: 'Set up and test your store email (SMTP)', done: false, link: '/settings/integrations/smtp' },
          ],
        }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/')
    expect(await screen.findByRole('heading', { name: 'Alpha' })).toBeInTheDocument()
    expect(screen.getByText('Storefront in maintenance')).toBeInTheDocument()
    expect(screen.getByText('(1 of 2 done)')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Set up and test your store email (SMTP)' })).toHaveAttribute('href', '/settings/integrations/smtp')
    expect(screen.queryByRole('link', { name: 'Add your business name and contact email' })).not.toBeInTheDocument()
  })
})
