import type { ComponentProps, ReactNode } from 'react'
import { Link } from 'react-router'
import styles from './Button.module.css'

type Common = { variant?: 'primary' | 'secondary'; className?: string; children: ReactNode }
type AsButton = Common & Omit<ComponentProps<'button'>, 'className' | 'children'> & { to?: undefined }
type AsLink = Common & { to: string }

/**
 * The one button of the app: primary (yellow) for the main action, secondary (purple) for the rest.
 * Same height, padding and radius everywhere. Pass `to` to get a link that looks like a button.
 * `className` is for placement (margins, alignment) only, never for looks.
 */
export default function Button(props: AsButton | AsLink) {
  const { variant = 'primary', className, children } = props
  const classes = [styles.button, styles[variant], className].filter(Boolean).join(' ')

  if (props.to !== undefined) {
    return (
      <Link to={props.to} className={classes} data-button>
        {children}
      </Link>
    )
  }

  const { variant: _variant, className: _className, to: _to, ...rest } = props
  return (
    <button type="button" {...rest} className={classes} data-button>
      {children}
    </button>
  )
}
