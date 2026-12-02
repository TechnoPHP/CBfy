import { ApiError, apiGet } from '../../shared/api/client'

export interface HealthCheck {
  name: string
  status: 'ok' | 'fail'
  duration_ms: number
}

export interface ReadinessReport {
  status: 'ok' | 'fail'
  checks: HealthCheck[]
}

export type ReadinessResult =
  | { kind: 'ready'; report: ReadinessReport; requestId: string | null }
  | { kind: 'degraded'; report: ReadinessReport; requestId: string | null }

function isReadinessReport(value: unknown): value is ReadinessReport {
  if (typeof value !== 'object' || value === null) return false
  const v = value as Record<string, unknown>
  return (v.status === 'ok' || v.status === 'fail') && Array.isArray(v.checks)
}

/**
 * GET /api/v1/health/ready. A 503 SERVICE_UNAVAILABLE carrying a report is a
 * valid "degraded" answer, not a failure. Anything else rejects with ApiError.
 */
export async function fetchReadiness(signal?: AbortSignal): Promise<ReadinessResult> {
  try {
    const res = await apiGet<ReadinessReport>('/health/ready', { signal })
    return { kind: 'ready', report: res.data, requestId: res.meta.request_id }
  } catch (err) {
    if (err instanceof ApiError && err.code === 'SERVICE_UNAVAILABLE' && isReadinessReport(err.details)) {
      return { kind: 'degraded', report: err.details, requestId: err.requestId }
    }
    throw err
  }
}
