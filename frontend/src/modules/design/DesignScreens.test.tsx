import { fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { visibleNavigation } from '../../app/navigation'
import { adminRoutes } from '../../app/routes'
import { fail, fakeServer, ok, storeManager, superAdmin } from '../../test/fakeServer'

const owner = {
  ...superAdmin,
  permissions: [...superAdmin.permissions, 'design.view', 'design.manage', 'design.publish'],
}
const viewer = { ...storeManager, permissions: ['account.self', 'design.view'] }

const daylight = {
  primary: '#1d4ed8', on_primary: '#ffffff', secondary: '#0f172a', on_secondary: '#f8fafc', accent: '#b45309',
  background: '#ffffff', surface: '#f8fafc', text: '#0f172a', muted_text: '#475569', border: '#e2e8f0',
  link: '#1d4ed8', header_bg: '#ffffff', header_text: '#0f172a', footer_bg: '#0f172a', footer_text: '#e2e8f0',
  announcement_bg: '#1d4ed8', announcement_text: '#ffffff', success: '#15803d', danger: '#b91c1c',
  heading_font: 'system', body_font: 'system', base_size: 16, heading_weight: '700',
}
const midnight = { ...daylight, primary: '#38bdf8', on_primary: '#0b1120', background: '#0b1120', text: '#f1f5f9' }

const settingsSchema = {
  hero: {
    label: 'Home page hero',
    fields: {
      heading: { type: 'text', label: 'Heading', max: 80, default: 'Welcome' },
      button_link: { type: 'url', label: 'Button link', default: '/' },
    },
  },
  brand: { label: 'Logo and icon', fields: { logo: { type: 'asset', kind: 'logo', label: 'Logo', default: null } } },
}

const library = (extra: Record<string, unknown> = {}) => ({
  layouts: [
    { code: 'classic', name: 'Classic', version: '1.0.0', description: 'Familiar retail layout.', features: ['Logo left', 'Full-width hero'], themes: 'all', settings: settingsSchema, theme_codes: ['daylight', 'midnight'] },
    { code: 'minimal', name: 'Minimal', version: '1.0.0', description: 'Calm and spacious.', features: ['Centred logo'], themes: 'all', settings: settingsSchema, theme_codes: ['daylight', 'midnight'] },
  ],
  themes: [
    { source: 'platform', ref: 'daylight', code: 'daylight', name: 'Daylight', description: 'Clean white pages.', tokens: daylight, contrast_warnings: [] },
    { source: 'platform', ref: 'midnight', code: 'midnight', name: 'Midnight', description: 'Dark navy.', tokens: midnight, contrast_warnings: [] },
  ],
  store_themes: [],
  fonts: { system: 'System UI', old_style: 'Old style serif' },
  tokens: {
    primary: { group: 'colors', type: 'color', label: 'Primary (buttons, highlights)' },
    text: { group: 'colors', type: 'color', label: 'Text' },
    background: { group: 'colors', type: 'color', label: 'Page background' },
    heading_font: { group: 'fonts', type: 'font', label: 'Heading font', default: 'system' },
  },
  social_networks: { instagram: 'Instagram' },
  live: { version: 3, layout_code: 'classic', layout_name: 'Classic', theme: { source: 'platform', ref: 'daylight', name: 'Daylight' }, published_at: '2026-12-04T10:00:00+00:00' },
  draft: { revision: 4, layout_code: 'classic', theme: { source: 'platform', ref: 'daylight', name: 'Daylight', base: 'daylight', customised: false, exists: true }, has_changes: false },
  ...extra,
})

const draft = (extra: Record<string, unknown> = {}) => ({
  revision: 4,
  layout_code: 'classic',
  layout_settings: { hero: { heading: 'Welcome', button_link: '/' }, brand: { logo: null } },
  theme: { source: 'platform', ref: 'daylight', name: 'Daylight', base: 'daylight', customised: false, exists: true },
  tokens: daylight,
  contrast_warnings: [],
  modified: null,
  has_changes: false,
  problems: [],
  ...extra,
})

function renderAt(path: string) {
  render(<RouterProvider router={createMemoryRouter(adminRoutes, { initialEntries: [path] })} />)
}

describe('Design navigation', () => {
  it('is shown only with design.view', () => {
    const labels = (perms: string[]) =>
      visibleNavigation((p) => perms.includes(p)).flatMap((s) => s.items.map((i) => i.label))
    expect(labels(['account.self'])).not.toContain('Design')
    expect(labels(['design.view'])).toContain('Design')
  })
})

describe('Design screens', () => {
  afterEach(() => vi.restoreAllMocks())

  it('shows layout cards with live thumbnails and puts a chosen layout into the draft', async () => {
    let current = draft()
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/design': () => ok(library()),
      'GET /admin/design/draft': () => ok(current),
      'PUT /admin/design/draft': () => {
        current = draft({ revision: 5, layout_code: 'minimal', has_changes: true })
        return ok(current)
      },
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/design')

    const thumb = await screen.findByTitle('Minimal layout preview')
    expect(thumb.getAttribute('src')).toBe('/__design/preview?layout=minimal&theme=draft')
    expect(thumb).toHaveAttribute('sandbox', 'allow-same-origin')
    expect(screen.getByText('Full-width hero')).toBeInTheDocument()
    expect(screen.getByText('Same as live')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Use this layout' }))
    expect(await screen.findByText('Minimal layout chosen for the draft.')).toBeInTheDocument()
    expect(server.calls.find((c) => c.method === 'PUT')?.body).toEqual({ revision: 4, layout_code: 'minimal' })
    expect(screen.getByText('Unpublished changes')).toBeInTheDocument()
  })

  it('try-on preview switches devices and compares with the live design', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/design': () => ok(library()),
      'GET /admin/design/draft': () => ok(draft()),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/design')

    const cards = await screen.findAllByRole('button', { name: 'Preview on phone, tablet and desktop' })
    await userEvent.click(cards[1] as HTMLElement)
    const dialog = screen.getByRole('dialog', { name: 'Minimal layout' })
    expect(within(dialog).getByTitle('Minimal layout (Desktop)')).toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Phone' }))
    expect(within(dialog).getByRole('button', { name: 'Phone' })).toHaveAttribute('aria-pressed', 'true')
    expect(within(dialog).getByTitle('Minimal layout (Phone)')).toBeInTheDocument()
    await userEvent.click(within(dialog).getByLabelText('Compare with live'))
    expect(within(dialog).getByTitle('Live design (Phone)').getAttribute('src')).toBe('/?preview_version=3')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Close' }))
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(server.calls.some((c) => c.method !== 'GET')).toBe(false)
  })

  it('shows theme mock-ups and customises colors into a store theme', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/design': () => ok(library()),
      'GET /admin/design/draft': () => ok(draft()),
      'POST /admin/design/themes': () => ok({ source: 'store', ref: 'aaaaaaaa-0000-0000-0000-000000000001', uuid: 'aaaaaaaa-0000-0000-0000-000000000001', name: 'Daylight (my colors)', tokens: daylight, contrast_warnings: [], base_theme: 'daylight' }),
      'PUT /admin/design/draft': () => ok(draft({ revision: 5 })),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/design')
    await userEvent.click(await screen.findByRole('tab', { name: 'Theme (colors)' }))

    expect(screen.getByRole('img', { name: 'Midnight theme sample' })).toBeInTheDocument()
    expect(screen.getAllByText('Easy to read')).toHaveLength(2)

    await userEvent.click(screen.getAllByRole('button', { name: 'Customize' })[0] as HTMLElement)
    const text = screen.getByLabelText('Text')
    // Near-white text on a white page: readability warning appears while editing.
    fireEvent.change(text, { target: { value: '#fefefe' } })
    expect(await screen.findByText(/Hard to read for some visitors/)).toBeInTheDocument()
    expect(screen.getByTitle('Theme preview')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Save as my theme' }))
    expect(await screen.findByText(/Saved as “Daylight \(my colors\)”/)).toBeInTheDocument()
    const post = server.calls.find((c) => c.method === 'POST' && c.path === '/admin/design/themes')
    expect(post?.body).toMatchObject({ name: 'Daylight (my colors)', base_theme: 'daylight', tokens: { text: '#fefefe' } })
    expect(server.calls.find((c) => c.method === 'PUT')?.body).toEqual({
      revision: 4,
      theme: { source: 'store', ref: 'aaaaaaaa-0000-0000-0000-000000000001' },
    })
  })

  it('publishes with a confirmation naming the layout and theme, and handles a stale draft', async () => {
    let publishes = 0
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/design': () => ok(library({ draft: { ...library().draft, has_changes: true } })),
      'GET /admin/design/draft': () => ok(draft({ has_changes: true, layout_code: 'minimal', theme: { ...draft().theme, ref: 'midnight', name: 'Midnight' } })),
      'POST /admin/design/publish': () =>
        ++publishes === 1
          ? fail(409, 'CONFLICT', 'Someone else changed the draft design. Reload to see their changes.')
          : { status: 201, body: { data: { version: 4 }, meta: {} } },
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/design')

    await userEvent.click(await screen.findByRole('button', { name: 'Publish…' }))
    expect(screen.getByText('Publish the Minimal layout with the Midnight theme?')).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('Note (optional)'), 'Winter look')
    await userEvent.click(screen.getByRole('button', { name: 'Publish now' }))
    expect(await screen.findByText(/Someone else changed the draft design/)).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Publish now' }))
    expect(await screen.findByText('Published. Your storefront now shows this design.')).toBeInTheDocument()
    expect(server.calls.filter((c) => c.method === 'POST').at(-1)?.body).toEqual({ revision: 4, note: 'Winter look' })
  })

  it('history previews versions and rolls back', async () => {
    const versions = [
      { version: 3, layout_code: 'classic', layout_name: 'Classic', layout_available: true, theme: { source: 'platform', ref: 'daylight', name: 'Daylight' }, tokens: daylight, source: 'publish', rolled_back_from: null, note: null, published_by: 1, published_by_name: 'Olive', published_at: '2026-12-04T10:00:00+00:00', live: true },
      { version: 2, layout_code: 'minimal', layout_name: 'Minimal', layout_available: true, theme: { source: 'platform', ref: 'midnight', name: 'Midnight' }, tokens: midnight, source: 'publish', rolled_back_from: null, note: 'Dark', published_by: 1, published_by_name: 'Olive', published_at: '2026-12-03T10:00:00+00:00', live: false },
    ]
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/design': () => ok(library()),
      'GET /admin/design/draft': () => ok(draft()),
      'GET /admin/design/history': () => ok(versions, { pagination: { page: 1, per_page: 20, total: 2, total_pages: 1 } }),
      'POST /admin/design/history/2/rollback': () => ({ status: 201, body: { data: { version: 4 }, meta: {} } }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    vi.spyOn(window, 'prompt').mockReturnValue('Back to dark')
    renderAt('/design')
    await userEvent.click(await screen.findByRole('tab', { name: 'History' }))

    expect(await screen.findByText('Minimal · Midnight')).toBeInTheDocument()
    expect(screen.getAllByRole('button', { name: 'Roll back' })).toHaveLength(1)
    await userEvent.click(screen.getAllByRole('button', { name: 'Preview' })[1] as HTMLElement)
    expect(screen.getByRole('dialog').querySelector('iframe')?.getAttribute('src')).toBe('/?preview_version=2')
    await userEvent.click(screen.getByRole('button', { name: 'Close' }))

    await userEvent.click(screen.getByRole('button', { name: 'Roll back' }))
    expect(await screen.findByText(/Version 2 is live again/)).toBeInTheDocument()
    expect(server.calls.find((c) => c.method === 'POST')?.body).toEqual({ note: 'Back to dark' })
  })

  it('saves layout settings and shows field errors', async () => {
    let puts = 0
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/design': () => ok(library()),
      'GET /admin/design/draft': () => ok(draft()),
      'GET /admin/design/assets': () => ok([]),
      'PUT /admin/design/draft': () =>
        ++puts === 1
          ? fail(422, 'VALIDATION_FAILED', 'The submitted data is invalid.', { fields: { 'layout_settings.hero.button_link': ['Use a link starting with https:// or a page on this store starting with /.'] } })
          : ok(draft({ revision: 5 })),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/design')
    await userEvent.click(await screen.findByRole('tab', { name: 'Layout settings' }))

    // No media storage yet (Addendum A): the logo field explains where to set it up instead of an upload button.
    expect(await screen.findByRole('link', { name: 'Settings → Integrations → Media storage' })).toHaveAttribute('href', '/settings/integrations/storage')
    expect(screen.queryByLabelText(/Upload a new logo/)).not.toBeInTheDocument()

    const heading = screen.getByLabelText('Heading')
    await userEvent.clear(heading)
    await userEvent.type(heading, 'Big sale')
    await userEvent.clear(screen.getByLabelText('Button link'))
    await userEvent.type(screen.getByLabelText('Button link'), 'javascript:alert(1)')
    await userEvent.click(screen.getByRole('button', { name: 'Save to draft' }))
    expect(await screen.findAllByText(/Use a link starting with https/)).not.toHaveLength(0)

    await userEvent.clear(screen.getByLabelText('Button link'))
    await userEvent.type(screen.getByLabelText('Button link'), '/sale')
    await userEvent.click(screen.getByRole('button', { name: 'Save to draft' }))
    expect(await screen.findByText('Layout settings saved to the draft.')).toBeInTheDocument()
    expect(server.calls.filter((c) => c.method === 'PUT').at(-1)?.body).toEqual({
      revision: 4,
      layout_settings: { hero: { heading: 'Big sale', button_link: '/sale' }, brand: { logo: null } },
    })
  })

  it('is read-only without design.manage and design.publish', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: viewer }),
      'GET /admin/design': () => ok(library()),
      'GET /admin/design/draft': () => ok(draft()),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/design')
    expect(await screen.findByText('You can look at the design but not change it.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Use this layout' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Publish…' })).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('tab', { name: 'Theme (colors)' }))
    expect(screen.queryByRole('button', { name: 'Customize' })).not.toBeInTheDocument()
    expect(screen.getAllByRole('button', { name: 'Preview' }).length).toBeGreaterThan(0)
  })
})
