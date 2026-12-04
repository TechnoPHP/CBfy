import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { visibleNavigation } from '../../app/navigation'
import { adminRoutes } from '../../app/routes'
import { fail, fakeServer, ok, superAdmin } from '../../test/fakeServer'

const ALL = ['pages.view', 'pages.manage', 'pages.publish', 'media.view', 'media.manage', 'forms.view', 'forms.manage']
const owner = { ...superAdmin, permissions: [...superAdmin.permissions, ...ALL] }
const viewer = { ...superAdmin, permissions: ['account.self', 'pages.view'] }
const UUID = '11111111-2222-3333-4444-555555555555'

const library = {
  widgets: [
    {
      type: 'heading', name: 'Heading', category: 'basic', icon: 'type-h1', description: 'A title.', requires: null, available: true,
      fields: {
        text: { type: 'text', label: 'Heading', max: 150, default: 'Your heading' },
        level: { type: 'select', label: 'Size', options: { h2: 'Large (H2)', h3: 'Medium (H3)' }, default: 'h2' },
      },
    },
    {
      type: 'product_grid', name: 'Product grid', category: 'products', icon: 'grid', description: 'Products.', requires: 'products', available: false,
      fields: { heading: { type: 'text', label: 'Heading', max: 100, default: 'Our products' } },
    },
  ],
  categories: { basic: 'Basic', marketing: 'Marketing', store: 'Store', products: 'Products' },
  section_fields: {
    background: { type: 'theme_color', label: 'Background color', allow: ['none', 'surface', 'primary'], default: 'none' },
  },
  templates: { default: 'Standard', full_width: 'Full width', landing: 'Landing page' },
  colors: [{ name: 'surface', label: 'Cards and panels' }, { name: 'primary', label: 'Primary' }],
  pages: [{ uuid: UUID, title: 'About us', slug: 'about-us', is_home: false, live: true }],
  product_sources: { featured: 'Featured products' },
  limits: { sections: 60, columns: 4, widgets_per_column: 40, widgets: 400 },
}

const pageData = (extra: Record<string, unknown> = {}, draft: Record<string, unknown> = {}) => ({
  uuid: UUID,
  is_home: false,
  title: 'About us',
  slug: 'about-us',
  status: 'active',
  state: 'draft',
  archive_action: null,
  archive_redirect: null,
  url: '/pages/about-us',
  live: null,
  scheduled: [],
  has_changes: false,
  modified: '2026-12-04T10:00:00+00:00',
  draft: {
    revision: 3,
    title: 'About us',
    slug: 'about-us',
    template: 'default',
    seo_title: '',
    seo_description: '',
    noindex: false,
    featured_media_id: null,
    content: { schema: 1, sections: [] },
    modified: null,
    updated_by_name: null,
    ...draft,
  },
  ...extra,
})

function renderAt(path: string) {
  render(<RouterProvider router={createMemoryRouter(adminRoutes, { initialEntries: [path] })} />)
}

afterEach(() => {
  vi.restoreAllMocks()
})

describe('CMS navigation', () => {
  it('shows each screen only with its permission', () => {
    const labels = (perms: string[]) => visibleNavigation((p) => perms.includes(p)).flatMap((s) => s.items.map((i) => i.label))
    expect(labels(['account.self'])).not.toContain('Pages')
    expect(labels(['pages.view'])).toEqual(expect.arrayContaining(['Pages', 'Menus']))
    expect(labels(['pages.view'])).not.toContain('Media')
    expect(labels(['media.view'])).toContain('Media')
    expect(labels(['forms.view'])).toEqual(expect.arrayContaining(['Messages', 'Subscribers']))
  })
})

describe('Pages list', () => {
  it('lists pages with their state and creates a new page', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/pages': () =>
        ok([pageData({ state: 'published', live: { version: 2, title: 'About us', slug: 'about-us', url: '/pages/about-us', go_live_at: null } })], {
          pagination: { page: 1, per_page: 50, total: 1, total_pages: 1 },
        }),
      'POST /admin/pages': () => ok(pageData()),
      [`GET /admin/pages/${UUID}`]: () => ok(pageData()),
      'GET /admin/widgets': () => ok(library),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/pages')
    expect(await screen.findByRole('link', { name: 'About us' })).toBeInTheDocument()
    expect(within(screen.getByRole('table')).getByText('Published')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Build the home page' })).toHaveAttribute('href', '/pages/home')

    await userEvent.click(screen.getByRole('button', { name: 'New page' }))
    const dialog = screen.getByRole('dialog', { name: 'New page' })
    await userEvent.type(within(dialog).getByLabelText('Title'), 'Our story')
    expect(within(dialog).getByText('The page will be at /pages/our-story')).toBeInTheDocument()
    await userEvent.click(within(dialog).getByRole('button', { name: 'Create and edit' }))
    expect(server.calls.find((c) => c.method === 'POST')?.body).toEqual({ title: 'Our story', template: 'default' })
    expect(await screen.findByRole('heading', { name: 'About us', level: 1 })).toBeInTheDocument()
  })
})

describe('Page builder', () => {
  it('adds a widget, edits it and saves the draft automatically', async () => {
    const puts: unknown[] = []
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      [`GET /admin/pages/${UUID}`]: () => ok(pageData()),
      'GET /admin/widgets': () => ok(library),
      [`PUT /admin/pages/${UUID}`]: (body) => {
        puts.push(body)
        const content = (body as { content: unknown }).content
        return ok(pageData({}, { revision: 4, content }))
      },
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt(`/pages/${UUID}`)
    expect(await screen.findByText('This page is empty.')).toBeInTheDocument()
    // Products widgets are marked as waiting for the catalog.
    expect(screen.getAllByText('After products').length).toBeGreaterThan(0)

    await userEvent.click(screen.getByRole('button', { name: 'Add Heading' }))
    const settings = screen.getByRole('complementary', { name: 'Settings' })
    const input = within(settings).getByLabelText('Heading')
    expect(input).toHaveValue('Your heading')
    await userEvent.clear(input)
    await userEvent.type(input, 'Our story')
    expect(screen.getByRole('button', { pressed: true, name: /Heading\s*Our story/ })).toBeInTheDocument()

    await waitFor(() => expect(puts.length).toBeGreaterThan(0), { timeout: 4000 })
    const sent = puts[puts.length - 1] as { revision: number; content: { sections: { columns: { widgets: { type: string; settings: { text: string } }[] }[] }[] } }
    expect(sent.revision).toBe(3)
    expect(sent.content.sections[0]?.columns[0]?.widgets[0]).toMatchObject({ type: 'heading', settings: { text: 'Our story', level: 'h2' } })
    expect(await screen.findByText(/Draft saved|No changes yet/)).toBeInTheDocument()

    // Undo removes the widget again.
    await userEvent.click(screen.getByRole('button', { name: 'Undo' }))
    await userEvent.click(screen.getByRole('button', { name: 'Undo' }))
    await userEvent.click(screen.getByRole('button', { name: 'Undo' }))
    expect(screen.queryByRole('button', { name: /Heading\s*Our story/ })).not.toBeInTheDocument()
  }, 15000)

  it('shows server problems on the widget and publishes', async () => {
    const content = {
      schema: 1,
      sections: [{ id: 's1', settings: {}, hidden_on: [], columns: [{ id: 'c1', width: { phone: 12, tablet: 12, desktop: 12 }, widgets: [
        { id: 'w1', type: 'heading', settings: { text: 'Hi', level: 'h2' }, hidden_on: [] },
      ] }] }],
    }
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      [`GET /admin/pages/${UUID}`]: () => ok(pageData({}, { content })),
      'GET /admin/widgets': () => ok(library),
      [`PUT /admin/pages/${UUID}`]: () =>
        fail(422, 'VALIDATION_FAILED', 'The submitted data is invalid.', {
          fields: { 'content.sections.0.columns.0.widgets.0.settings.text': ['Use at most 150 characters.'] },
        }),
      [`POST /admin/pages/${UUID}/publish`]: () => ok(pageData({ state: 'published', live: { version: 1, title: 'About us', slug: 'about-us', url: '/pages/about-us', go_live_at: null } }, { content })),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt(`/pages/${UUID}`)
    await userEvent.click(await screen.findByRole('button', { name: /Heading\s*Hi/ }))
    const settings = screen.getByRole('complementary', { name: 'Settings' })
    await userEvent.type(within(settings).getByLabelText('Heading'), '!')
    expect(await screen.findByText('Needs attention', {}, { timeout: 4000 })).toBeInTheDocument()
    expect(within(settings).getByText('Use at most 150 characters.')).toBeInTheDocument()
    expect(screen.getByText('Not saved: fix the highlighted problems')).toBeInTheDocument()

    // Fix it back to the saved text, then publish.
    await userEvent.type(within(settings).getByLabelText('Heading'), '{Backspace}')
    await userEvent.click(screen.getByRole('button', { name: 'Publish…' }))
    const dialog = screen.getByRole('dialog', { name: 'Publish "About us"' })
    await userEvent.click(within(dialog).getByRole('button', { name: 'Publish now' }))
    expect(await screen.findByText('Published. Customers see it now.')).toBeInTheDocument()
    expect(server.calls.find((c) => c.path.endsWith('/publish'))?.body).toEqual({ revision: 3, go_live_at: null, note: '' })
  }, 15000)

  it('is read-only without pages.manage', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: viewer }),
      [`GET /admin/pages/${UUID}`]: () => ok(pageData()),
      'GET /admin/widgets': () => ok(library),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt(`/pages/${UUID}`)
    expect(await screen.findByText('This page is empty.')).toBeInTheDocument()
    expect(screen.queryByRole('complementary', { name: 'Widget library' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Publish…' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: '+ Add section' })).not.toBeInTheDocument()
  })

  it('reports when someone else changed the page', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      [`GET /admin/pages/${UUID}`]: () => ok(pageData()),
      'GET /admin/widgets': () => ok(library),
      [`PUT /admin/pages/${UUID}`]: () => fail(409, 'CONFLICT', 'Someone else changed this page. Reload to see their changes.', { reason: 'stale_revision' }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt(`/pages/${UUID}`)
    await userEvent.click(await screen.findByRole('button', { name: 'Add Heading' }))
    expect(await screen.findByText(/Someone else changed this page. Reload/, {}, { timeout: 4000 })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Reload' })).toBeInTheDocument()
  }, 10000)
})

describe('Menus', () => {
  it('builds a nested main menu with the product categories and saves the tree', async () => {
    let saved: unknown = null
    const menus = {
      menus: {
        header: { location: 'header', name: 'Main menu', max_depth: null, saved: false, modified: null, items: [] },
        footer: { location: 'footer', name: 'Footer menu', max_depth: 2, saved: false, modified: null, items: [] },
      },
      sources: [{ code: 'categories', label: 'Product categories', description: '', requires: 'products', available: false }],
      pages: library.pages,
      has_locations: false,
    }
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/menus': () => ok(menus),
      'PUT /admin/menus/header': (body) => {
        saved = body
        return ok({ ...menus.menus.header, saved: true, items: (body as { items: unknown[] }).items })
      },
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/menus')
    expect(await screen.findByText(/This menu isn't set up yet/)).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Add product categories' }))
    expect(screen.getByText('Appears once you have categories')).toBeInTheDocument()

    for (const label of ['Shop', 'About']) {
      await userEvent.click(screen.getByRole('button', { name: 'Add item' }))
      const dialog = screen.getByRole('dialog', { name: 'Add menu item' })
      await userEvent.type(within(dialog).getByLabelText('Label'), label)
      await userEvent.selectOptions(within(dialog).getByLabelText('Goes to'), 'page')
      await userEvent.click(within(dialog).getByRole('button', { name: 'Done' }))
    }
    // "About" becomes a sub-item of "Shop"; nothing can go under the categories item.
    expect(screen.getByRole('button', { name: 'Make Shop a sub-item' })).toBeDisabled()
    await userEvent.click(screen.getByRole('button', { name: 'Make About a sub-item' }))
    await userEvent.click(screen.getByRole('button', { name: 'Save menu' }))
    expect(await screen.findByText('Menu saved. Your storefront shows it now.')).toBeInTheDocument()
    expect(saved).toEqual({
      items: [
        { label: 'Product categories', link: { kind: 'source', source: 'categories' }, new_tab: false, children: [] },
        {
          label: 'Shop', link: { kind: 'page', page: UUID }, new_tab: false,
          children: [{ label: 'About', link: { kind: 'page', page: UUID }, new_tab: false, children: [] }],
        },
      ],
    })
  })
})

describe('Media and forms', () => {
  it('asks to set up media storage before uploads', async () => {
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/media': () => ok([], { pagination: { page: 1, per_page: 48, total: 0, total_pages: 0 }, storage_ready: false }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/media')
    expect(await screen.findByText(/Set up media storage first/)).toBeInTheDocument()
    expect(screen.queryByText('Upload images')).not.toBeInTheDocument()
  })

  it('opens a message and marks it read', async () => {
    const message = { uuid: 'm1', name: 'Asha', email: 'asha@example.com', phone: null, message: 'Do you ship to Pune?', status: 'new', page_title: 'Contact', created: '2026-12-04T10:00:00+00:00' }
    const server = fakeServer({
      'GET /admin/auth/me': () => ok({ user: owner }),
      'GET /admin/forms/messages': () => ok([message], { pagination: { page: 1, per_page: 50, total: 1, total_pages: 1 }, unread: 1 }),
      'GET /admin/forms/messages/m1': () => ok(message),
      'PATCH /admin/forms/messages/m1': () => ok({ ...message, status: 'read' }),
    })
    vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
    renderAt('/forms/messages')
    expect(await screen.findByText('1 new')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Asha/ }))
    const dialog = await screen.findByRole('dialog', { name: 'Message from Asha' })
    expect(within(dialog).getByText('Do you ship to Pune?')).toBeInTheDocument()
    expect(within(dialog).getByRole('link', { name: 'Reply by email' })).toHaveAttribute('href', 'mailto:asha@example.com')
    await waitFor(() => expect(server.calls.some((c) => c.method === 'PATCH')).toBe(true))
  })
})
