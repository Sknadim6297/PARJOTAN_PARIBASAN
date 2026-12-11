import { useSyncExternalStore } from 'react'
import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'

const mobileQuery = '(width < 768px)'

function subscribe(onChange: () => void) {
  const query = window.matchMedia(mobileQuery)
  query.addEventListener('change', onChange)
  return () => query.removeEventListener('change', onChange)
}

function isMobile() { return window.matchMedia(mobileQuery).matches }

export type ListingColumn<T> = {
  label: string
  render: (item: T) => ReactNode
  card?: 'title' | 'identity' | 'status' | 'image' | 'actions'
}

export function ResponsiveListing<T>({ label, items, rowKey, columns, wide }: {
  label: string
  items: T[]
  rowKey: (item: T) => string
  columns: ListingColumn<T>[]
  wide?: boolean
}) {
  const mobile = useSyncExternalStore(subscribe, isMobile)

  if (mobile) {
    const title = columns.find((column) => column.card === 'title')
    const identity = columns.find((column) => column.card === 'identity')
    const image = columns.find((column) => column.card === 'image')
    const status = columns.find((column) => column.card === 'status')
    const actions = columns.find((column) => column.card === 'actions')
    const fields = columns.filter((column) => !column.card)

    return (
      <ul className="record-list" aria-label={label}>
        {items.map((item) => (
          <li className="record-card" key={rowKey(item)}>
            <div className="record-card-header">
              {image?.render(item)}
              <div className="record-card-heading">
                {identity && <div className="record-card-id">{identity.render(item)}</div>}
                {title && <h2>{title.render(item)}</h2>}
                {status && <div className="record-card-status">{status.render(item)}</div>}
              </div>
            </div>
            <dl className="record-card-fields">
              {fields.map(({ label: field, render }) => <div key={field}><dt>{field}</dt><dd>{render(item)}</dd></div>)}
            </dl>
            {actions && <div className="record-card-actions">{actions.render(item)}</div>}
          </li>
        ))}
      </ul>
    )
  }

  return (
    <div className="master-table-scroll" tabIndex={0} role="region" aria-label={label}>
      <table className={wide ? 'master-table master-table-wide' : 'master-table'}>
        <thead><tr>{columns.map((column) => <th key={column.label} scope="col">{column.label}</th>)}</tr></thead>
        <tbody>{items.map((item) => (
          <tr key={rowKey(item)}>{columns.map((column) => (
            <td key={column.label} className={column.card ? `record-cell-${column.card}` : undefined}>{column.render(item)}</td>
          ))}</tr>
        ))}</tbody>
      </table>
    </div>
  )
}

export function ListingPagination({ label, page, lastPage, total, pageLink }: {
  label: string
  page: number
  lastPage: number
  total: number
  pageLink: (page: number) => string
}) {
  if (total === 0) return null

  return (
    <nav className="master-pagination" aria-label={label}>
      <span>{total} results</span>
      <div>
        {page > 1 && <Link className="btn secondary" to={pageLink(page - 1)} rel="prev">Previous</Link>}
        <span aria-current="page">Page {page} of {lastPage}</span>
        {page < lastPage && <Link className="btn secondary" to={pageLink(page + 1)} rel="next">Next</Link>}
      </div>
    </nav>
  )
}
