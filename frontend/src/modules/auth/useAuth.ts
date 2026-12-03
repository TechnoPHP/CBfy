import { createContext, useContext, useEffect } from 'react'
import { useNavigate } from 'react-router'
import type { ApiError } from '../../shared/api/client'
import type { StaffUser } from './api'

/**
 * Who is signed in to the store admin. The UI uses permissions only to hide what a user cannot
 * do; the server checks every request (Phase 03).
 */
export interface AuthState {
  status: 'loading' | 'signed-in' | 'signed-out' | 'error'
  user: StaffUser | null
  error: ApiError | null
  setUser: (user: StaffUser) => void
  reload: () => void
  signOut: () => Promise<void>
  can: (permission: string) => boolean
}

export const AuthContext = createContext<AuthState | null>(null)

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext)
  if (ctx === null) throw new Error('useAuth() must be used inside <AuthProvider>')
  return ctx
}

/** Only for the sign-in screens: an already signed-in admin is sent on. */
export function useRedirectIfSignedIn(target: string) {
  const { status } = useAuth()
  const navigate = useNavigate()
  useEffect(() => {
    if (status === 'signed-in') navigate(target, { replace: true })
  }, [status, navigate, target])
}

/** Same-app paths only (no open redirect through ?next=). */
export function safeNext(next: string | null): string {
  if (next === null || !next.startsWith('/') || next.startsWith('//') || next.startsWith('/login')) return '/'
  return next
}
