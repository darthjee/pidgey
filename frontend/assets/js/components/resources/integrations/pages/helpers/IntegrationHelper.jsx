import FormFieldsHelper from '../../../../common/forms/helpers/FormFieldsHelper.jsx';
import IntegrationSmtpConnections from '../../../smtpConnections/pages/IntegrationSmtpConnections.jsx';
import CannotSendNotice from '../items/CannotSendNotice.jsx';
import IntegrationStateBadge from '../items/IntegrationStateBadge.jsx';
import IntegrationToggleButton from '../items/IntegrationToggleButton.jsx';

const ID_PREFIX = 'integration-';

/**
 * Render the integration's part of the page: a loading indicator, the not-found message, the
 * load error, or the details. Nothing is rendered when the load ended without an item (the
 * session expired).
 *
 * @param {object} state - Page state.
 * @param {object} handlers - Event handlers.
 * @returns {React.ReactElement|null} The rendered part.
 */
function renderDetails(state, handlers) {
  if (state.loading) {
    return <div className="spinner-border" role="status" aria-label="Loading" />;
  }

  if (state.notFound) {
    return (
      <div className="alert alert-warning">
        Integration not found. <a href="#/integrations">Back to integrations</a>
      </div>
    );
  }

  if (state.loadError) {
    return <div className="alert alert-danger">{state.loadError}</div>;
  }

  return state.integration ? renderIntegration(state, handlers) : null;
}

/**
 * Render the loaded integration: header, cannot-send notice, last action error, rename form
 * and the Enable / Disable and Delete buttons.
 *
 * @param {object} state - Page state.
 * @param {object} handlers - Event handlers.
 * @returns {React.ReactElement} The rendered details.
 */
function renderIntegration(state, handlers) {
  const { integration } = state;

  return (
    <>
      <h1>{integration.name}</h1>
      <p>
        <code className="me-2">{integration.slug}</code>
        <IntegrationStateBadge enabled={integration.enabled} />
      </p>
      <CannotSendNotice integration={integration} />
      {renderActionError(state)}
      <form onSubmit={handlers.onRename} noValidate>
        {FormFieldsHelper.renderField('name', 'text', 'Name', state, handlers.onNameChange, ID_PREFIX)}
        <button type="submit" className="btn btn-sm btn-primary mb-3">Rename</button>
      </form>
      <div className="mb-4">
        <IntegrationToggleButton
          enabled={integration.enabled}
          onEnable={handlers.onEnable}
          onDisable={handlers.onDisable}
        />
        <button type="button" className="btn btn-sm btn-danger" onClick={handlers.onDelete}>Delete</button>
      </div>
    </>
  );
}

/**
 * Render the error of the last action, if any.
 *
 * @param {{actionError: (string|null)}} state - Page state.
 * @returns {React.ReactElement|null} The error alert, or `null` when there is none.
 */
function renderActionError(state) {
  if (!state.actionError) {
    return null;
  }

  return <div className="alert alert-danger">{state.actionError}</div>;
}

/**
 * Render the connections section. It is shown while the integration is still loading, so both
 * load in parallel, and left out when the integration cannot be shown.
 *
 * @param {object} state - Page state.
 * @param {object} handlers - Event handlers.
 * @returns {React.ReactElement|null} The section, or `null`.
 */
function renderConnections(state, handlers) {
  if (state.notFound || state.loadError) {
    return null;
  }

  return (
    <IntegrationSmtpConnections
      integrationId={state.id}
      onActiveConnectionChange={handlers.onActiveConnectionChange}
    />
  );
}

/**
 * Rendering helper for the integration detail page.
 */
const IntegrationHelper = {
  /**
   * Render the detail page: the integration, then its SMTP connections.
   *
   * @param {{id: string, integration: (object|null), name: string, loading: boolean,
   *   loadError: (string|null), notFound: boolean, fieldErrors: object,
   *   actionError: (string|null)}} state - Page state.
   * @param {{onNameChange: Function, onRename: Function, onEnable: Function,
   *   onDisable: Function, onDelete: Function, onActiveConnectionChange: Function}} handlers -
   *   Event handlers.
   * @returns {React.ReactElement} The rendered page.
   */
  render(state, handlers) {
    return (
      <div className="container mt-4">
        {renderDetails(state, handlers)}
        {renderConnections(state, handlers)}
      </div>
    );
  },
};

export default IntegrationHelper;
