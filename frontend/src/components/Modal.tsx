import { useEffect, useRef, type ReactNode } from 'react'
import styles from './Modal.module.css'

/**
 * A popup built on the native <dialog> element: showModal() gives the dimmed backdrop, focus trapping
 * and Escape-to-close. We add click-outside-to-close. Render it always and control it with `open`.
 */
export default function Modal({ open, onClose, children }: { open: boolean; onClose: () => void; children: ReactNode }) {
  const ref = useRef<HTMLDialogElement>(null)

  useEffect(() => {
    const dialog = ref.current
    if (!dialog) return
    if (open && !dialog.open) dialog.showModal()
    if (!open && dialog.open) dialog.close()
  }, [open])

  return (
    <dialog
      ref={ref}
      className={styles.modal}
      // Escape closes the dialog natively; this tells the parent so `open` stays in sync.
      onClose={onClose}
      // The padding lives on the inner div, so a click that lands on the <dialog> itself is on the backdrop.
      onClick={(e) => e.target === ref.current && onClose()}
    >
      <div className={styles.body}>{children}</div>
    </dialog>
  )
}
