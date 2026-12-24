import RequestLogStatusBadge from './RequestLogStatusBadge.jsx';

/**
 * Format an ISO 8601 timestamp for display in the user's locale.
 *
 * @param {string} value - The ISO 8601 timestamp.
 * @returns {string} The localized date and time.
 */
function formatDate(value) {
  return new Date(value).toLocaleString();
}

/**
 * Render the integration cell: a link to the integration's detail page, or plain text once the
 * integration has been deleted.
 *
 * @param {{integrationId: (number|null), integrationSlug: (string|null)}} item - The row's
 *   request log entry.
 * @returns {React.ReactElement|string} The cell content.
 */
function renderIntegration(item) {
  if (item.integrationId === null) {
    return 'Deleted integration';
  }

  return <a href={`#/integrations/${item.integrationId}`}>{item.integrationSlug}</a>;
}

/**
 * One row of the request log table.
 *
 * @description Shows the integration (linked, or "Deleted integration" once it no longer
 * exists), the recipient, a status badge and the entry's date, in the user's locale.
 * @param {object} props - Component props.
 * @param {object} props.item - The row's request log entry.
 * @returns {React.ReactElement} The rendered row.
 */
export default function RequestLogRow({ item }) {
  return (
    <tr>
      <td>{renderIntegration(item)}</td>
      <td>{item.to}</td>
      <td><RequestLogStatusBadge status={item.status} /></td>
      <td>{formatDate(item.createdAt)}</td>
    </tr>
  );
}
