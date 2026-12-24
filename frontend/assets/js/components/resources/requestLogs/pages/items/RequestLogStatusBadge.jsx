/**
 * Badge telling whether a request log entry was sent or failed.
 *
 * @param {object} props - Component props.
 * @param {string} props.status - The entry's status, `sent` or `failed`.
 * @returns {React.ReactElement} The rendered badge.
 */
export default function RequestLogStatusBadge({ status }) {
  return (
    <span className={`badge ${status === 'sent' ? 'bg-success' : 'bg-danger'}`}>
      {status === 'sent' ? 'Sent' : 'Failed'}
    </span>
  );
}
