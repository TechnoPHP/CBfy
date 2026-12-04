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

  it('media storage is the own S3 of the store, with write-only keys (Addendum A)', async () => {
    const storage = {
      ...smtp(false),
      code: 'storage',
      label: 'Media storage (S3)',
      description: 'Your own Amazon S3 bucket for all store images.',
      fields: {
        bucket: { type: 'pattern', label: 'Bucket', required: true },
        region: { type: 'pattern', label: 'Region', required: true },
        folder: { type: 'folder', label: 'Folder in the bucket (empty = bucket root)' },
      },
      settings: { bucket: 'alpha-media', region: 'ap-south-1', folder: 'uuid-1' },
      secrets: {
        access_key_id: { label: 'AWS access key ID', configured: true },
        secret_access_key: { label: 'AWS secret access key', configured: true },
      },
      read_only: {},
    }
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/integrations/storage': () => ok(storage),
      'PUT /admin/integrations/storage': () => ok(storage),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/settings/integrations/storage')

    expect(await screen.findByLabelText('Bucket')).toHaveValue('alpha-media')
    expect(screen.getByText('Recommended AWS permissions')).toBeInTheDocument()
    const secret = screen.getByLabelText('AWS secret access key')
    expect(secret).toHaveValue('')
    expect(secret).toHaveAttribute('type', 'password')
    expect(screen.queryByText(/Images already uploaded stay/)).not.toBeInTheDocument()

    await userEvent.clear(screen.getByLabelText('Bucket'))
    await userEvent.type(screen.getByLabelText('Bucket'), 'new-bucket')
    expect(screen.getByText(/Images already uploaded stay in the current bucket/)).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Saved.')
    expect(server.calls.find((c) => c.method === 'PUT')?.body).toMatchObject({ settings: { bucket: 'new-bucket' }, secrets: {} })
  })

  it('manages locations with opening hours and storefront choices (Addendum A)', async () => {
    const office = {
      id: 1, label: 'Head office', type: 'registered', line1: '1 MG Road', line2: null, city: 'Pune', region: null,
      postal_code: null, country_code: 'IN', phone: null, email: null, latitude: null, longitude: null, opening_hours: null,
      is_primary: true, show_in_footer: true, show_in_locator: false, pickup_available: false, is_active: true,
    }
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/settings': () => ok(settingsPayload()),
      'GET /admin/settings/addresses': () => ok([office]),
      'POST /admin/settings/addresses': () => ({ status: 201, body: { data: { ...office, id: 2 }, meta: {} } }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/settings/locations')

    expect(await screen.findByText('Head office')).toBeInTheDocument()
    expect(screen.getByText('Footer')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Add a location' }))
    await userEvent.type(screen.getByLabelText(/Name of this location/), 'KP shop')
    await userEvent.type(screen.getByLabelText(/Address line 1/), 'Lane 5')
    await userEvent.type(screen.getByLabelText(/^City/), 'Pune')
    await userEvent.type(screen.getByLabelText('Latitude'), '18.5362')
    await userEvent.type(screen.getByLabelText('Longitude'), '73.8939')
    expect(screen.getByRole('link', { name: 'Check the pin in Google Maps' })).toHaveAttribute('href', 'https://www.google.com/maps?q=18.5362%2C73.8939')
    await userEvent.click(screen.getByLabelText('Show opening hours'))
    await userEvent.click(screen.getByLabelText('Show on the “Our stores” page'))
    await userEvent.click(screen.getByRole('button', { name: 'Save location' }))
    expect(await screen.findByText('Location saved.')).toBeInTheDocument()

    const body = server.calls.find((c) => c.method === 'POST')?.body as Record<string, unknown>
    expect(body).toMatchObject({
      label: 'KP shop', type: 'store', latitude: '18.5362', longitude: '73.8939',
      show_in_locator: true, show_in_footer: false, is_active: true,
    })
    expect((body.opening_hours as { days: Record<string, unknown> }).days.sun).toBeNull()
    expect((body.opening_hours as { days: Record<string, unknown> }).days.mon).toEqual({ open: '09:00', close: '18:00' })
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
