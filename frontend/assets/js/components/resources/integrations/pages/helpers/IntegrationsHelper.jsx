import Table from 'react-bootstrap/cjs/Table.js';
import IntegrationRow from '../items/IntegrationRow.jsx';

/**
 * Render the page body: a loading indicator while loading, the load error alert when the load
 * failed, otherwise the list.
 *
 * @param {object} state - Page state.
 * @param {object} handlers - Event handlers.
 * @returns {React.ReactElement} The rendered body.
 */
function renderBody(state, handlers) {
  if (state.loading) {
    return <div className="spinner-border" role="status" aria-label="Loading" />;
  }

  if (state.loadError) {
    return <div className="alert alert-danger">{state.loadError}</div>;
  }

  return (
    <>
      {renderListError(state)}
      {renderList(state, handlers)}
    </>
  );
}

/**
 * Render the error of the last row action, if any.
 *
 * @param {{listError: (string|null)}} state - Page state.
 * @returns {React.ReactElement|null} The error alert, or `null` when there is none.
 */
function renderListError(state) {
  if (!state.listError) {
    return null;
  }

  return <div className="alert alert-danger">{state.listError}</div>;
}

/**
 * Render the integrations table, in the API order, or an empty-state message when there is
 * none.
 *
 * @param {{integrations: Array<object>}} state - Page state.
 * @param {object} handlers - Event handlers.
 * @returns {React.ReactElement} The rendered table or empty-state message.
 */
function renderList(state, handlers) {
  if (state.integrations.length === 0) {
    return <p>No integrations yet. Create one to start sending email.</p>;
  }

  return (
    <Table striped bordered hover>
      <thead>
        <tr>
          <th>Name</th>
          <th>Slug</th>
          <th>Status</th>
          <th>Active connection</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        {state.integrations.map((integration) => (
          <IntegrationRow
            key={integration.id}
            integration={integration}
            onEnable={handlers.onEnable(integration.id)}
            onDisable={handlers.onDisable(integration.id)}
            onDelete={handlers.onDelete(integration)}
          />
        ))}
      </tbody>
    </Table>
  );
}

/**
 * Rendering helper for the integrations list page.
 */
const IntegrationsHelper = {
  /**
   * Render the integrations page: a heading with the New integration button, then a loading
   * indicator, the load error, or the list (with the last row action's error).
   *
   * @param {{integrations: Array<object>, loading: boolean, loadError: (string|null),
   *   listError: (string|null)}} state - Page state.
   * @param {{onEnable: Function, onDisable: Function, onDelete: Function}} handlers - Event
   *   handlers; `onEnable` / `onDisable` take an id, `onDelete` an integration, and each
   *   returns that row's click handler.
   * @returns {React.ReactElement} The rendered integrations page.
   */
  render(state, handlers) {
    return (
      <div className="container mt-4">
        <div className="d-flex justify-content-between align-items-center mb-3">
          <h1>Integrations</h1>
          <a href="#/integrations/new" className="btn btn-primary">New integration</a>
        </div>
        {renderBody(state, handlers)}
      </div>
    );
  },
};

export default IntegrationsHelper;
