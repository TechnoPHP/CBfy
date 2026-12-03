import { useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { ApiError, fieldErrors } from '../../shared/api/client'
import { FormError, TextField } from '../../shared/ui/Form'
import { readTokenFromHash } from '../../shared/url/token'
import { acceptInvitation, changePassword, forgotPassword, resetPassword } from './api'
import { AuthLayout } from './AuthLayout'

const PASSWORD_HINT = 'At least 12 characters. A few unrelated words make a strong password.'

function messageOf(e: unknown): string {
  return e instanceof ApiError ? e.message : 'Something went wrong. Please try again.'
}

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setBusy(true)
    setError(null)
    try {
      setDone(await forgotPassword(email))
    } catch (e) {
      setError(messageOf(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthLayout title="Reset your password">
      {done !== null ? (
        <div className="alert alert-success" role="status">
          {done}
        </div>
      ) : (
        <form onSubmit={submit} noValidate>
          <FormError message={error} />
          <p>Enter the email address of your store admin account. We will email you a link to choose a new password.</p>
          <TextField
            label="Email"
            type="email"
            autoComplete="username"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
          />
          <button type="submit" className="btn btn-primary w-100" disabled={busy}>
            {busy ? 'Sending…' : 'Send reset link'}
          </button>
        </form>
      )}
      <p className="mt-3 mb-0 text-center">
        <Link to="/login">Back to sign in</Link>
      </p>
    </AuthLayout>
  )
}

const TITLES: Record<SetPasswordProps['mode'], string> = {
  reset: 'Choose a new password',
  invitation: 'Set up your store admin account',
}

interface SetPasswordProps {
  mode: 'reset' | 'invitation'
}

/** Reset password and accept invitation: both read the single-use token from #token=. */
function SetPasswordPage({ mode }: SetPasswordProps) {
  const [token] = useState(readTokenFromHash)
  const [name, setName] = useState('')
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})

  const title = TITLES[mode]

  if (token === '') {
    return (
      <AuthLayout title={title}>
        <div className="alert alert-warning" role="alert">
          This link is incomplete. Open the link from your email again, or request a new one.
        </div>
        <Link to={mode === 'reset' ? '/forgot-password' : '/login'}>
          {mode === 'reset' ? 'Request a new link' : 'Back to sign in'}
        </Link>
      </AuthLayout>
    )
  }

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setError(null)
    setFields({})
    if (password !== confirm) {
      setFields({ confirm: ['The two passwords do not match.'] })
      setError('Please correct the highlighted fields.')
      return
    }
    setBusy(true)
    try {
      setDone(mode === 'reset' ? await resetPassword(token, password) : await acceptInvitation(token, password, name))
    } catch (e) {
      setFields(fieldErrors(e))
      setError(messageOf(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthLayout title={title}>
      {done !== null ? (
        <>
          <div className="alert alert-success" role="status">
            {done}
          </div>
          <Link className="btn btn-primary w-100" to="/login">
            Sign in
          </Link>
        </>
      ) : (
        <form onSubmit={submit} noValidate>
          <FormError message={error} fields={fields} />
          {mode === 'invitation' ? (
            <TextField
              label="Your name (optional)"
              autoComplete="name"
              value={name}
              errors={fields.name}
              onChange={(e) => setName(e.target.value)}
            />
          ) : null}
          <TextField
            label="New password"
            type="password"
            autoComplete="new-password"
            required
            hint={PASSWORD_HINT}
            value={password}
            errors={fields.password}
            onChange={(e) => setPassword(e.target.value)}
          />
          <TextField
            label="Repeat the new password"
            type="password"
            autoComplete="new-password"
            required
            value={confirm}
            errors={fields.confirm}
            onChange={(e) => setConfirm(e.target.value)}
          />
          <button type="submit" className="btn btn-primary w-100" disabled={busy}>
            {busy ? 'Saving…' : 'Save password'}
          </button>
        </form>
      )}
    </AuthLayout>
  )
}

export function ResetPasswordPage() {
  return <SetPasswordPage mode="reset" />
}

export function AcceptInvitationPage() {
  return <SetPasswordPage mode="invitation" />
}

/** Signed-in screen: change your own password (other devices are signed out). */
export function ChangePasswordPage() {
  const [current, setCurrent] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [fields, setFields] = useState<Record<string, string[]>>({})

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setBusy(true)
    setError(null)
    setFields({})
    setDone(null)
    try {
      setDone(await changePassword(current, password))
      setCurrent('')
      setPassword('')
    } catch (e) {
      setFields(fieldErrors(e))
      setError(messageOf(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section aria-labelledby="change-password-title" style={{ maxWidth: '32rem' }}>
      <h1 id="change-password-title" className="h3 mb-4">
        Change password
      </h1>
      {done !== null ? (
        <div className="alert alert-success" role="status">
          {done}
        </div>
      ) : null}
      <form onSubmit={submit} noValidate>
        <FormError message={error} fields={fields} />
        <TextField
          label="Current password"
          type="password"
          autoComplete="current-password"
          required
          value={current}
          errors={fields.current_password}
          onChange={(e) => setCurrent(e.target.value)}
        />
        <TextField
          label="New password"
          type="password"
          autoComplete="new-password"
          required
          hint={PASSWORD_HINT}
          value={password}
          errors={fields.password}
          onChange={(e) => setPassword(e.target.value)}
        />
        <button type="submit" className="btn btn-primary" disabled={busy}>
          {busy ? 'Saving…' : 'Change password'}
        </button>
      </form>
    </section>
  )
}
