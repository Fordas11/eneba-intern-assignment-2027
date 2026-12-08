import styles from './Pagination.module.css'
import Button from './Button'

type Props = { page: number; lastPage: number; onChange: (page: number) => void }

export default function Pagination({ page, lastPage, onChange }: Props) {
  if (lastPage <= 1) return null
  return (
    <nav className={styles.pagination} aria-label="Pagination">
      <Button variant="secondary" disabled={page <= 1} onClick={() => onChange(page - 1)}>
        Previous
      </Button>
      <span>
        Page {page} of {lastPage}
      </span>
      <Button variant="secondary" disabled={page >= lastPage} onClick={() => onChange(page + 1)}>
        Next
      </Button>
    </nav>
  )
}
