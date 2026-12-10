import { zodResolver } from '@hookform/resolvers/zod'
import { Eye, EyeOff, LoaderCircle, ShieldCheck } from 'lucide-react'
import { useState } from 'react'
import { errorMessage, login } from './api'
import type { Admin } from './api'
import { loginSchema } from './formSchemas'
import { useInlineForm, ValidatedField } from './ValidatedField'

export function Login({ onLogin }: { onLogin: (admin: Admin) => void }) {
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState('')
  const validation = useInlineForm({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '' },
  }, ['email', 'password'])
  const { handleSubmit, formState: { isSubmitting: pending } } = validation.form
  const submit = handleSubmit(async ({ email, password }) => {
    setError('')
    try {
      onLogin(await login(email, password))
    } catch (failure) {
      setError(errorMessage(failure))
      validation.applyServerErrors(failure)
    }
  }, () => setError(''))

  return (
    <main className="login">
      <div className="login-band">
        <img className="brand-logo login-logo" src="/brand-logo.jpeg" alt="" />
        <span className="brand-name">PARJOTAN PARIBASAN</span>
        <span className="brand-caption">Business management</span>
      </div>
      <div className="login-card">
        <span className="state-icon"><ShieldCheck size={22} aria-hidden="true" /></span>
        <h1>Admin sign in</h1>
        <p>Sign in with your administrator account.</p>
        <form noValidate onSubmit={submit} aria-busy={pending}>
          {error && <p className="form-error" role="alert">{error}</p>}
          <ValidatedField validation={validation} name="email" label="Email address" inputMode="email"
            autoComplete="username" readOnly={pending} />
          <ValidatedField validation={validation} name="password" label="Password" type={showPassword ? 'text' : 'password'}
            autoComplete="current-password" readOnly={pending} action={
              <button className="icon-btn" type="button" onClick={() => setShowPassword(!showPassword)}
                aria-label={showPassword ? 'Hide password' : 'Show password'}>
                {showPassword ? <EyeOff size={18} /> : <Eye size={18} />}
              </button>
            } />
          <button className="btn primary login-submit" type="submit" disabled={pending}>
            {pending && <LoaderCircle className="spin" size={16} aria-hidden="true" />}
            {pending ? 'Signing in…' : 'Sign in'}
          </button>
        </form>
      </div>
    </main>
  )
}
