/**
 * Pagination controls for the request log list: Previous / Next buttons and a "Page X of Y
 * (Z entries total)" indicator. Hidden entirely when there is nothing to page through (a
 * single page, or no results at all).
 *
 * @param {object} props - Component props.
 * @param {object} props.pagination - The pagination metadata (`page`, `totalPages`,
 *   `totalCount`).
 * @param {Function} props.onPrevious - Click handler for the Previous button.
 * @param {Function} props.onNext - Click handler for the Next button.
 * @returns {React.ReactElement|null} The rendered controls, or `null` when there is only one
 *   page (or none) to show.
 */
export default function RequestLogPagination({ pagination, onPrevious, onNext }) {
  if (pagination.totalPages <= 1) {
    return null;
  }

  return (
    <div className="d-flex align-items-center justify-content-between mt-3">
      <button
        type="button"
        className="btn btn-outline-secondary"
        disabled={pagination.page <= 1}
        onClick={onPrevious}
      >
        Previous
      </button>
      <span>
        {`Page ${pagination.page} of ${pagination.totalPages} (${pagination.totalCount} entries total)`}
      </span>
      <button
        type="button"
        className="btn btn-outline-secondary"
        disabled={pagination.page >= pagination.totalPages}
        onClick={onNext}
      >
        Next
      </button>
    </div>
  );
}
