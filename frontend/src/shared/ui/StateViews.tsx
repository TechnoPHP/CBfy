import type { ReactNode } from 'react'

/**
 * Standard loading / error / empty states. Every data-driven screen must render
 * one of these instead of ad-hoc markup, so behaviour and accessibility stay
 * consistent across modules.
 */

export function LoadingState({ label = 'Loading…' }: { label?: string }) {
  return (
    <div className="d-flex align-items-center gap-2 py-4" role="status" aria-live="polite">
      <span className="spinner-border spinner-border-sm" aria-hidden="true" />
      <span>{label}</span>
    </div>
  )
}

interface ErrorStateProps {
  title?: string
  message: string
  requestId?: string | null
  onRetry?: () => void
}

export function ErrorState({ title = 'Something went wrong', message, requestId, onRetry }: ErrorStateProps) {
  return (
    <div className="alert alert-danger" role="alert">
      <h2 className="h6 alert-heading mb-1">{title}</h2>
      <p className="mb-2">{message}</p>
      {requestId ? (
        <p className="small text-body-secondary mb-2">
          Reference: <code>{requestId}</code>
        </p>
      ) : null}
      {onRetry ? (
        <button type="button" className="btn btn-sm btn-outline-danger" onClick={onRetry}>
          Try again
        </button>
      ) : null}
    </div>
  )
}

/** 403: the signed-in user may not see this screen (the server refused or the role lacks the permission). */
export function ForbiddenState({ message = 'You do not have permission to view this page.' }: { message?: string }) {
  return (
    <div className="alert alert-warning" role="alert">
      <h2 className="h6 alert-heading mb-1">Not allowed</h2>
      <p className="mb-0">{message}</p>
    </div>
  )
}

interface EmptyStateProps {
  title: string
  children?: ReactNode
}

export function EmptyState({ title, children }: EmptyStateProps) {
  return (
    <div className="text-center text-body-secondary py-5">
      <p className="h6">{title}</p>
      {children}
    </div>
  )
}
