/*
 * The prototype's .btn (spec §0.3: 40px, sm 32px). Disabled buttons explain why
 * (spec §0.4): pass `disabledReason` and the button is disabled with that reason as its
 * tooltip, as in the prototype (`disabled title="Needs the hotel server"`).
 */
import type { ButtonHTMLAttributes } from 'react'

export type ButtonVariant = 'default' | 'primary' | 'go' | 'danger' | 'ghost' | 'on'

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: ButtonVariant
  size?: 'default' | 'sm'
  wide?: boolean
  /** Disables the button and says why. */
  disabledReason?: string | null
}

export function Button({
  variant = 'default',
  size = 'default',
  wide = false,
  disabledReason,
  disabled,
  title,
  className,
  type = 'button',
  ...rest
}: ButtonProps) {
  const classes = ['btn', variant !== 'default' && variant, size === 'sm' && 'sm', wide && 'wide', className]
    .filter(Boolean)
    .join(' ')
  return (
    <button
      type={type}
      className={classes}
      disabled={disabled || !!disabledReason}
      title={disabledReason || title}
      {...rest}
    />
  )
}
