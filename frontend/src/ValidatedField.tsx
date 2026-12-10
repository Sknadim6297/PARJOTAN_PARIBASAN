import { Check } from 'lucide-react'
import { useState } from 'react'
import type { InputHTMLAttributes, ReactNode } from 'react'
import { useController, useForm } from 'react-hook-form'
import type { FieldPath, FieldValues, UseFormProps } from 'react-hook-form'
import { formErrors } from './api'

export function useInlineForm<T extends FieldValues>(
  options: Pick<UseFormProps<T>, 'defaultValues' | 'resolver'>,
  fieldOrder: readonly FieldPath<T>[],
) {
  const form = useForm<T>({ ...options, mode: 'all', reValidateMode: 'onChange' })
  const [serverErrors, setServerErrors] = useState<Partial<Record<FieldPath<T>, string>>>({})

  function applyServerErrors(failure: unknown) {
    const response = formErrors(failure)
    const messages: Partial<Record<FieldPath<T>, string>> = {}
    for (const name of fieldOrder) {
      if (response[name]?.[0]) messages[name] = response[name][0]
    }
    setServerErrors(messages)
    const first = fieldOrder.find((name) => messages[name])
    if (first) form.setFocus(first)
  }

  function clearServerError(name: FieldPath<T>) {
    setServerErrors((current) => current[name] ? { ...current, [name]: undefined } : current)
  }

  return { form, serverErrors, applyServerErrors, clearServerError }
}

type FieldProps<T extends FieldValues> = Omit<
  InputHTMLAttributes<HTMLInputElement>, 'id' | 'name' | 'value' | 'defaultValue' | 'onChange' | 'onBlur' | 'size'
> & {
  name: FieldPath<T>
  label: string
  validation: ReturnType<typeof useInlineForm<T>>
  hintId?: string
  action?: ReactNode
  onValueChange?: () => void
  as?: 'input' | 'select'
  options?: Array<{ value: string; label: string }>
}

export function ValidatedField<T extends FieldValues>({
  name, label, validation, hintId, action, onValueChange, required = true, as = 'input', options = [], ...inputProps
}: FieldProps<T>) {
  const [interacted, setInteracted] = useState(false)
  const { field, fieldState, formState } = useController({ name, control: validation.form.control })
  const showFeedback = interacted || formState.isSubmitted
  const message = validation.serverErrors[name] ?? (showFeedback ? fieldState.error?.message : undefined)
  const valid = showFeedback && !message && !fieldState.isValidating && Boolean(field.value)
  const errorId = name + '-error'
  const descriptions = [hintId, message ? errorId : undefined].filter(Boolean).join(' ')

  return (
    <div className="field">
      <label htmlFor={name}>{label}{required && <span className="field-required" aria-hidden="true"> *</span>}</label>
      <div className={action ? 'validated-input password-field' : 'validated-input'}>
        {as === 'select' ? <select {...field} id={name} required={required} disabled={Boolean(inputProps.readOnly)}
          aria-invalid={Boolean(message)} aria-describedby={descriptions || undefined} data-valid={valid || undefined}
          onChange={(event) => {
            setInteracted(true)
            validation.clearServerError(name)
            field.onChange(event)
            onValueChange?.()
          }} onBlur={() => { setInteracted(true); field.onBlur() }}>
          <option value="">Select an option</option>{options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select> : <input {...inputProps} {...field} id={name} required={required}
          aria-invalid={Boolean(message)} aria-describedby={descriptions || undefined} data-valid={valid || undefined}
          onChange={(event) => {
            setInteracted(true)
            validation.clearServerError(name)
            field.onChange(event)
            onValueChange?.()
          }}
          onBlur={() => {
            setInteracted(true)
            field.onBlur()
          }} />}
        {valid && <Check className="field-check" size={15} aria-hidden="true" />}
        {action}
      </div>
      <div className="field-feedback" aria-live="polite">
        {message && <span id={errorId} className="field-error">{message}</span>}
      </div>
    </div>
  )
}
