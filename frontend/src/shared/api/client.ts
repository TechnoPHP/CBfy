/**
 * The only module that talks HTTP to the backend. It understands the standard
 * envelope (docs/API_STANDARDS.md):
 *   success: { data, meta: { request_id, ... } }
 *   error:   { error: { code, message, details, request_id } }
 *
 * Rules:
 * - Never trust or compute business values (prices, totals, permissions) here;
 *   the backend is authoritative.
 * - Never send tenant ids/DB names: the backend resolves the tenant from the host.
 */

export interface ApiMeta {
  request_id: string | null
  [key: string]: unknown
}

/** `meta.pagination` of list responses (docs/API_STANDARDS.md). */
export interface Pagination {
  page: number
  per_page: number
  total: number
  total_pages: number
}

export interface ApiSuccess<T> {
  data: T
  meta: ApiMeta
}

/** Error codes the client distinguishes itself (not sent by the server). */
export const CLIENT_ERROR_CODES = {
  NETWORK_ERROR: 'NETWORK_ERROR',
  INVALID_RESPONSE: 'INVALID_RESPONSE',
} as const

export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly details: Record<string, unknown>
  readonly requestId: string | null

  constructor(
    status: number,
    code: string,
    message: string,
    details: Record<string, unknown> = {},
    requestId: string | null = null,
  ) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
    this.details = details
    this.requestId = requestId
  }
}

const API_BASE = '/api/v1'

/** Fired on window when the server says the session is missing or expired (401 UNAUTHENTICATED). */
export const UNAUTHENTICATED_EVENT = 'admin:unauthenticated'

const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS']

/**
 * CSRF token for unsafe requests (Phase 03). The server renders it into
 * <meta name="csrf-token"> on the admin page; the csrfToken cookie itself is HttpOnly.
 */
export function csrfToken(): string | null {
  const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
  const value = meta?.content ?? ''
  return value === '' ? null : value
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function asString(value: unknown): string | null {
  return typeof value === 'string' ? value : null
}

/**
 * Perform a request against /api/v1. Resolves with the success envelope for 2xx,
 * rejects with ApiError otherwise (including network and malformed responses).
 */
export async function apiRequest<T>(
  path: string,
  init: RequestInit = {},
): Promise<ApiSuccess<T>> {
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  // FormData (file uploads): the browser sets multipart/form-data with its boundary.
  if (init.body !== undefined && !(init.body instanceof FormData) && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }
  const method = (init.method ?? 'GET').toUpperCase()
  const token = SAFE_METHODS.includes(method) ? null : csrfToken()
  if (token !== null) {
    headers.set('X-CSRF-Token', token)
  }

  let response: Response
  try {
    response = await fetch(`${API_BASE}${path}`, {
      ...init,
      headers,
      credentials: 'same-origin',
    })
  } catch {
    throw new ApiError(0, CLIENT_ERROR_CODES.NETWORK_ERROR, 'Unable to reach the server. Check your connection.')
  }

  const headerRequestId = response.headers.get('X-Request-Id')
  let body: unknown
  try {
    body = await response.json()
  } catch {
    throw new ApiError(
      response.status,
      CLIENT_ERROR_CODES.INVALID_RESPONSE,
      'The server returned an unexpected response.',
      {},
      headerRequestId,
    )
  }

  if (response.ok && isRecord(body) && 'data' in body) {
    const meta = isRecord(body.meta) ? body.meta : {}
    return {
      data: body.data as T,
      meta: { ...meta, request_id: asString(meta.request_id) ?? headerRequestId },
    }
  }

  if (isRecord(body) && isRecord(body.error)) {
    const err = body.error
    if (response.status === 401 && err.code === 'UNAUTHENTICATED') {
      window.dispatchEvent(new CustomEvent(UNAUTHENTICATED_EVENT))
    }
    throw new ApiError(
      response.status,
      asString(err.code) ?? 'UNKNOWN_ERROR',
      asString(err.message) ?? 'The request failed.',
      isRecord(err.details) ? err.details : {},
      asString(err.request_id) ?? headerRequestId,
    )
  }

  throw new ApiError(
    response.status,
    CLIENT_ERROR_CODES.INVALID_RESPONSE,
    'The server returned an unexpected response.',
    {},
    headerRequestId,
  )
}

export function apiGet<T>(path: string, init: RequestInit = {}): Promise<ApiSuccess<T>> {
  return apiRequest<T>(path, { ...init, method: 'GET' })
}

export function apiPost<T>(path: string, body: unknown = {}): Promise<ApiSuccess<T>> {
  return apiRequest<T>(path, { method: 'POST', body: JSON.stringify(body) })
}

export function apiPatch<T>(path: string, body: unknown): Promise<ApiSuccess<T>> {
  return apiRequest<T>(path, { method: 'PATCH', body: JSON.stringify(body) })
}

export function apiDelete<T>(path: string): Promise<ApiSuccess<T>> {
  return apiRequest<T>(path, { method: 'DELETE' })
}

/** Field errors of a 422 VALIDATION_FAILED response: { field: [messages] }. */
export function fieldErrors(error: unknown): Record<string, string[]> {
  if (!(error instanceof ApiError) || error.code !== 'VALIDATION_FAILED') return {}
  const fields = error.details.fields
  if (!isRecord(fields)) return {}
  const out: Record<string, string[]> = {}
  for (const [field, messages] of Object.entries(fields)) {
    if (Array.isArray(messages)) out[field] = messages.filter((m): m is string => typeof m === 'string')
  }
  return out
}
