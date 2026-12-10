import { AlertCircle, CircleCheck, Inbox, LoaderCircle } from 'lucide-react'
import { useEffect, useRef } from 'react'
import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'

export function PageContainer({ children }: { children: ReactNode }) {
  return <main className="page" id="main-content" tabIndex={-1}>{children}</main>
}

export function Breadcrumbs({ title, group }: { title: string; group?: string }) {
  return (
    <nav aria-label="Breadcrumb" className="breadcrumbs">
      {group && <><Link to="/dashboard">Dashboard</Link><span aria-hidden="true">/</span>
        <span>{group}</span><span aria-hidden="true">/</span></>}
      <span aria-current="page">{title}</span>
    </nav>
  )
}

export function LoadingState({ message = 'Loading…' }: { message?: string }) {
  return <div className="state" role="status"><LoaderCircle className="spin" size={22} aria-hidden="true" />{message}</div>
}

export function EmptyState({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="state empty-state">
      <span className="state-icon"><Inbox size={21} aria-hidden="true" /></span>
      <strong>{title}</strong>
      <p>{children}</p>
    </div>
  )
}

export function ErrorState({ message, retry }: { message: string; retry: () => void }) {
  return (
    <div className="state">
      <p className="error-text" role="alert"><AlertCircle size={18} aria-hidden="true" />{message}</p>
      <button className="btn secondary" type="button" onClick={retry}>Try again</button>
    </div>
  )
}

export function ConfirmationDialog({ onClose, onConfirm }: { onClose: () => void; onConfirm: () => void }) {
  const dialog = useRef<HTMLDialogElement>(null)
  const cancel = useRef<HTMLButtonElement>(null)
  useEffect(() => {
    const element = dialog.current
    element?.showModal()
    cancel.current?.focus()
    return () => { element?.close() }
  }, [])

  return (
    <dialog className="confirmation" ref={dialog} aria-labelledby="confirmation-title"
      onCancel={(event) => { event.preventDefault(); onClose() }}>
      <h2 id="confirmation-title">Sign out?</h2>
      <p>You’ll need to sign in again to access the admin panel.</p>
      <div className="dialog-actions">
        <button className="btn secondary" type="button" ref={cancel} onClick={onClose}>Cancel</button>
        <button className="btn primary" type="button" onClick={onConfirm}>Sign out</button>
      </div>
    </dialog>
  )
}

export function Toast({ message, dismiss, variant = 'error' }: {
  message: string | null; dismiss: () => void; variant?: 'error' | 'success'
}) {
  const Icon = variant === 'success' ? CircleCheck : AlertCircle
  return (
    <div className="toast-region" aria-live="polite" aria-atomic="true">
      {message && <div className="toast">
        <Icon size={18} aria-hidden="true" /><span>{message}</span>
        <button className="text-btn" type="button" onClick={dismiss}>Dismiss</button>
      </div>}
    </div>
  )
}
