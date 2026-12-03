import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError, apiGet, apiPatch, apiPost, fieldErrors, UNAUTHENTICATED_EVENT } from './client'

function mockFetch(status: number, body: unknown, headers: Record<string, string> = {}) {
  const text = typeof body === 'string' ? body : JSON.stringify(body)
  return vi.spyOn(globalThis, 'fetch').mockResolvedValue(new Response(text, { status, headers }))
}

describe('apiRequest', () => {
  afterEach(() => vi.restoreAllMocks())

  it('returns data and meta from a success envelope', async () => {
    const spy = mockFetch(200, { data: { status: 'ok' }, meta: { request_id: 'r1' } })

    const res = await apiGet<{ status: string }>('/health/live')

    expect(res.data.status).toBe('ok')
    expect(res.meta.request_id).toBe('r1')
    const [url, init] = spy.mock.calls[0]!
    expect(url).toBe('/api/v1/health/live')
    expect(new Headers(init?.headers).get('Accept')).toBe('application/json')
    expect(init?.credentials).toBe('same-origin')
  })

  it('throws ApiError with code, details and request id from an error envelope', async () => {
    mockFetch(422, {
      error: { code: 'VALIDATION_FAILED', message: 'Invalid', details: { fields: { a: ['x'] } }, request_id: 'r2' },
    })

    const err = await apiGet('/x').catch((e: unknown) => e)

    expect(err).toBeInstanceOf(ApiError)
    const apiErr = err as ApiError
    expect(apiErr.status).toBe(422)
    expect(apiErr.code).toBe('VALIDATION_FAILED')
    expect(apiErr.details).toEqual({ fields: { a: ['x'] } })
    expect(apiErr.requestId).toBe('r2')
  })

  it('maps network failures to NETWORK_ERROR', async () => {
    vi.spyOn(globalThis, 'fetch').mockRejectedValue(new TypeError('Failed to fetch'))

    await expect(apiGet('/x')).rejects.toMatchObject({ code: 'NETWORK_ERROR', status: 0 })
  })

  it('maps non-JSON responses to INVALID_RESPONSE and keeps the header request id', async () => {
    mockFetch(502, '<html>Bad gateway</html>', { 'X-Request-Id': 'hdr-1' })

    await expect(apiGet('/x')).rejects.toMatchObject({ code: 'INVALID_RESPONSE', status: 502, requestId: 'hdr-1' })
  })

  it('rejects a 2xx response that is not an envelope', async () => {
    mockFetch(200, { unexpected: true })

    await expect(apiGet('/x')).rejects.toMatchObject({ code: 'INVALID_RESPONSE' })
  })
})

describe('CSRF and session handling (Phase 03)', () => {
  afterEach(() => {
    vi.restoreAllMocks()
    document.head.querySelector('meta[name="csrf-token"]')?.remove()
  })

  it('sends the page CSRF token on unsafe requests only', async () => {
    const meta = document.createElement('meta')
    meta.name = 'csrf-token'
    meta.content = 'tok-123'
    document.head.appendChild(meta)
    const spy = vi
      .spyOn(globalThis, 'fetch')
      .mockImplementation(async () => new Response(JSON.stringify({ data: {}, meta: {} }), { status: 200 }))

    await apiPost('/admin/auth/logout')
    await apiPatch('/admin/staff/u1', { status: 'disabled' })
    await apiGet('/admin/auth/me')

    expect(new Headers(spy.mock.calls[0]![1]?.headers).get('X-CSRF-Token')).toBe('tok-123')
    expect(spy.mock.calls[1]![1]?.method).toBe('PATCH')
    expect(new Headers(spy.mock.calls[1]![1]?.headers).get('X-CSRF-Token')).toBe('tok-123')
    expect(new Headers(spy.mock.calls[2]![1]?.headers).has('X-CSRF-Token')).toBe(false)
  })

  it('announces an expired session, but not a failed login', async () => {
    const listener = vi.fn()
    window.addEventListener(UNAUTHENTICATED_EVENT, listener)
    mockFetch(401, { error: { code: 'INVALID_CREDENTIALS', message: 'x' } })
    await apiPost('/admin/auth/login').catch(() => undefined)
    expect(listener).not.toHaveBeenCalled()

    vi.restoreAllMocks()
    mockFetch(401, { error: { code: 'UNAUTHENTICATED', message: 'x' } })
    await apiGet('/admin/staff').catch(() => undefined)
    expect(listener).toHaveBeenCalledOnce()
    window.removeEventListener(UNAUTHENTICATED_EVENT, listener)
  })

  it('extracts field errors from a validation failure', () => {
    const err = new ApiError(422, 'VALIDATION_FAILED', 'x', { fields: { email: ['Bad email.'], other: 'ignored' } })
    expect(fieldErrors(err)).toEqual({ email: ['Bad email.'] })
    expect(fieldErrors(new ApiError(400, 'INVALID_TOKEN', 'x'))).toEqual({})
  })
})
