/*
 * Test helpers for API calls. Deliberately does NOT import 'vitest': a non-test module that
 * imports vitest gets picked up by Vite's dependency optimizer, which then loads a second
 * vitest instance and every suite fails with "Vitest failed to find the current suite".
 * Use with: vi.spyOn(globalThis, 'fetch').mockImplementation(apiRoutes({...}))
 */

export function respond(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), { status })
}

/**
 * fetch implementation that answers per API path (e.g. '/health/ready', '/tenant'). Each path
 * takes a list of responses used in order; the last one repeats. Unknown paths throw.
 */
export function apiRoutes(routes: Record<string, Array<() => Response>>) {
  const calls: Record<string, number> = {}
  return async (input: string | URL | Request): Promise<Response> => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url
    const path = Object.keys(routes).find((p) => url.endsWith(p))
    if (path === undefined) throw new Error(`Unexpected fetch: ${url}`)
    const list = routes[path] ?? []
    const n = calls[path] ?? 0
    calls[path] = n + 1
    const factory = list[Math.min(n, list.length - 1)]
    if (!factory) throw new Error(`No response configured for ${path}`)
    return factory()
  }
}
