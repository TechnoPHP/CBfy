import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { Navigate, Outlet, useLocation } from 'react-router'
import { ApiError, UNAUTHENTICATED_EVENT } from '../../shared/api/client'
import { ErrorState, ForbiddenState, LoadingState } from '../../shared/ui/StateViews'
import { fetchMe, logout as apiLogout, type StaffUser } from './api'
import { AuthContext, useAuth, type AuthState } from './useAuth'

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUserState] = useState<StaffUser | null>(null)
  const [status, setStatus] = useState<AuthState['status']>('loading')
  const [error, setError] = useState<ApiError | null>(null)
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    let active = true
    fetchMe()
      .then((me) => {
        if (!active) return
        setUserState(me)
        setStatus('signed-in')
      })
      .catch((e: unknown) => {
        if (!active) return
        setUserState(null)
        if (e instanceof ApiError && e.status === 401) {
          setStatus('signed-out')
        } else {
          setError(e instanceof ApiError ? e : null)
          setStatus('error')
        }
      })
    return () => {
      active = false
    }
  }, [attempt])

  // Any API call that finds the session gone signs the UI out.
  useEffect(() => {
    const onUnauthenticated = () => {
      setUserState(null)
      setStatus('signed-out')
    }
    window.addEventListener(UNAUTHENTICATED_EVENT, onUnauthenticated)
    return () => window.removeEventListener(UNAUTHENTICATED_EVENT, onUnauthenticated)
  }, [])

  const setUser = useCallback((next: StaffUser) => {
    setUserState(next)
    setStatus('signed-in')
  }, [])
  const reload = useCallback(() => {
    setStatus('loading')
    setAttempt((n) => n + 1)
  }, [])
  const signOut = useCallback(async () => {
    try {
      await apiLogout()
    } finally {
      setUserState(null)
      setStatus('signed-out')
    }
  }, [])
  const can = useCallback((permission: string) => user?.permissions.includes(permission) ?? false, [user])

  const value = useMemo(
    () => ({ status, user, error, setUser, reload, signOut, can }),
    [status, user, error, setUser, reload, signOut, can],
  )
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

/** Route guard: signed-in store admins only; others go to /login?next=<where they were>. */
export function RequireAuth() {
  const { status, error, reload } = useAuth()
  const location = useLocation()
  if (status === 'loading') return <LoadingState label="Checking your session…" />
  if (status === 'error') {
    return (
      <div className="container py-4">
        <ErrorState
          message={error?.message ?? 'Could not check your session.'}
          requestId={error?.requestId}
          onRetry={reload}
        />
      </div>
    )
  }
  if (status === 'signed-out') {
    const next = location.pathname + location.search
    return <Navigate to={`/login?next=${encodeURIComponent(next)}`} replace />
  }
  return <Outlet />
}

/** Route guard: shows the "not allowed" state when the user lacks a permission. */
export function RequirePermission({ permission, children }: { permission: string; children: ReactNode }) {
  const { can } = useAuth()
  return can(permission) ? <>{children}</> : <ForbiddenState />
}
