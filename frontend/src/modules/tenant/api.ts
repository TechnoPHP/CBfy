import { ApiError, apiGet } from '../../shared/api/client'

/** The store served at this host (GET /api/v1/tenant). Never contains database details. */
export interface CurrentStore {
  display_name: string | null
  status: string
  host: string | null
  primary_host: string | null
}

export type CurrentStoreResult =
  | { kind: 'store'; store: CurrentStore }
  /** 404 TENANT_NOT_FOUND: this host (e.g. the platform host) serves no store. */
  | { kind: 'none' }

export async function fetchCurrentStore(signal?: AbortSignal): Promise<CurrentStoreResult> {
  try {
    const res = await apiGet<CurrentStore>('/tenant', { signal })
    return { kind: 'store', store: res.data }
  } catch (err) {
    if (err instanceof ApiError && err.code === 'TENANT_NOT_FOUND') {
      return { kind: 'none' }
    }
    throw err
  }
}
