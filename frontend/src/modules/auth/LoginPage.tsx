import { useState, type FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { ApiError } from '../../shared/api/client'
import { FormError, TextField } from '../../shared/ui/Form'
import { login } from './api'
import { AuthLayout } from './AuthLayout'
import { safeNext, useAuth, useRedirectIfSignedIn } from './useAuth'

export function LoginPage() {
  const [params] = useSearchParams()
  const next = safeNext(params.get('next'))
  const { setUser } = useAuth()
  const navigate = useNavigate()
  useRedirectIfSignedIn(next)

  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const user = await login(email, password)
      setUser(user)
      navigate(next, { replace: true })
    } catch (e) {
      setPassword('')
      if (e instanceof ApiError && e.code === 'RATE_LIMITED') {
        setError('Too many attempts. Please wait a few minutes and try again.')
      } else {
        setError(e instanceof ApiError ? e.message : 'Sign-in failed. Please try again.')
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthLayout title="Sign in to the store admin">
      <form onSubmit={submit} noValidate>
        <FormError message={error} />
        <TextField
          label="Email"
          type="email"
          autoComplete="username"
          required
          value={email}
          onChange={(e) => setEmail(e.target.value)}
        />
        <TextField
          label="Password"
          type="password"
          autoComplete="current-password"
          required
          value={password}
          onChange={(e) => setPassword(e.target.value)}
        />
        <button type="submit" className="btn btn-primary w-100" disabled={busy}>
          {busy ? 'Signing in…' : 'Sign in'}
        </button>
      </form>
      <p className="mt-3 mb-0 text-center">
        <Link to="/forgot-password">Forgot your password?</Link>
      </p>
    </AuthLayout>
  )
}
