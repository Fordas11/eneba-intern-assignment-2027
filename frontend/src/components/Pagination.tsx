import styles from './Pagination.module.css'

type Props = { page: number; lastPage: number; onChange: (page: number) => void }

export default function Pagination({ page, lastPage, onChange }: Props) {
  if (lastPage <= 1) return null
  return (
    <nav className={styles.pagination} aria-label="Pagination">
      <button disabled={page <= 1} onClick={() => onChange(page - 1)}>
        Previous
      </button>
      <span>
        Page {page} of {lastPage}
      </span>
      <button disabled={page >= lastPage} onClick={() => onChange(page + 1)}>
        Next
      </button>
    </nav>
  )
}
