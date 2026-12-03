/*
 * Method-aware fake API for screen tests. Deliberately does NOT import 'vitest' (see mockApi.ts).
 * Use with: vi.spyOn(globalThis, 'fetch').mockImplementation(server.fetch)
 */

export interface RecordedCall {
  method: string
  path: string
  body: unknown
  headers: Headers
}

type Handler = (body: unknown) => { status: number; body: unknown }

export function fakeServer(routes: Record<string, Handler>) {
  const calls: RecordedCall[] = []
  const fetch = async (input: string | URL | Request, init?: RequestInit): Promise<Response> => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url
    const method = (init?.method ?? 'GET').toUpperCase()
    const path = url.replace(/^\/api\/v1/, '').split('?')[0] ?? ''
    const body: unknown = typeof init?.body === 'string' ? JSON.parse(init.body) : undefined
    calls.push({ method, path, body, headers: new Headers(init?.headers) })
    const handler = routes[`${method} ${path}`]
    if (handler === undefined) throw new Error(`Unexpected request: ${method} ${path}`)
    const res = handler(body)
    return new Response(JSON.stringify(res.body), { status: res.status })
  }
  return { fetch, calls }
}

export const ok = (data: unknown, meta: Record<string, unknown> = {}) => ({
  status: 200,
  body: { data, meta: { request_id: 'req-1', ...meta } },
})

export const fail = (status: number, code: string, message: string, details: Record<string, unknown> = {}) => ({
  status,
  body: { error: { code, message, details, request_id: 'req-err' } },
})

export const superAdmin = {
  uuid: 'u-owner',
  email: 'owner@alpha.test',
  name: 'Olive Owner',
  realm: 'staff',
  role: { code: 'super_admin', name: 'Super Admin (Owner)' },
  permissions: ['account.self', 'audit.view', 'roles.view', 'staff.manage', 'staff.view'],
}

export const storeManager = {
  ...superAdmin,
  uuid: 'u-manager',
  email: 'manager@alpha.test',
  name: 'Max Manager',
  role: { code: 'store_manager', name: 'Store Manager' },
  permissions: ['account.self'],
}
