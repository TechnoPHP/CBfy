import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError, apiGet } from './client'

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
