import Table from 'react-bootstrap/cjs/Table.js';
import RequestLogRow from '../items/RequestLogRow.jsx';

/**
 * Pick the empty-state message: the generic one when there is no filter, or the
 * filter-specific one once an integration filter narrowed the results to nothing.
 *
 * @param {(number|string|undefined)} integrationIdFilter - The current integration filter.
 * @returns {string} The empty-state message.
 */
function emptyStateMessage(integrationIdFilter) {
  return integrationIdFilter === undefined
    ? 'No request log entries yet.'
    : 'No request log entries match this filter.';
}

/**
 * Render the request log table, newest first (API order), or an empty-state message when
 * there is none.
 *
 * @param {{requestLogs: Array<object>, integrationIdFilter: (number|string|undefined)}} state -
 *   Page state.
 * @returns {React.ReactElement} The rendered table or empty-state message.
 */
function renderList(state) {
  if (state.requestLogs.length === 0) {
    return <p>{emptyStateMessage(state.integrationIdFilter)}</p>;
  }

  return (
    <Table striped bordered hover>
      <thead>
        <tr>
          <th>Integration</th>
          <th>Recipient</th>
          <th>Status</th>
          <th>Date</th>
        </tr>
      </thead>
      <tbody>
        {state.requestLogs.map((item) => <RequestLogRow key={item.id} item={item} />)}
      </tbody>
    </Table>
  );
}

/**
 * Render the page body: a loading indicator while loading, the load error alert when the load
 * failed, otherwise the list.
 *
 * @param {object} state - Page state.
 * @returns {React.ReactElement} The rendered body.
 */
function renderBody(state) {
  if (state.loading) {
    return <div className="spinner-border" role="status" aria-label="Loading" />;
  }

  if (state.loadError) {
    return <div className="alert alert-danger">{state.loadError}</div>;
  }

  return renderList(state);
}

/**
 * Rendering helper for the request log list page.
 */
const RequestLogsHelper = {
  /**
   * Render the request log page: a heading, then a loading indicator, the load error, or the
   * list.
   *
   * @param {{requestLogs: Array<object>, integrationIdFilter: (number|string|undefined),
   *   loading: boolean, loadError: (string|null)}} state - Page state.
   * @returns {React.ReactElement} The rendered request log page.
   */
  render(state) {
    return (
      <div className="container mt-4">
        <h1>Request log</h1>
        {renderBody(state)}
      </div>
    );
  },
};

export default RequestLogsHelper;
