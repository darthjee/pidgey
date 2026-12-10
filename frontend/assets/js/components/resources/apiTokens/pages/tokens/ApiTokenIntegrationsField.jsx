import FieldsetFeedback from './FieldsetFeedback.jsx';

const ID_PREFIX = 'api-token-integration-';

/**
 * Render the note of an integration that cannot send now (disabled, or with no active SMTP
 * connection).
 *
 * @param {{enabled: boolean, activeSmtpConnectionId: (number|null)}} integration - The
 *   integration.
 * @returns {React.ReactElement|null} The note, or `null` when the integration can send.
 */
function renderCannotSend(integration) {
  if (integration.enabled !== false && integration.activeSmtpConnectionId !== null) {
    return null;
  }

  return <span className="text-muted ms-2">(cannot send now)</span>;
}

/**
 * Render one integration's checkbox.
 *
 * @param {object} integration - The integration.
 * @param {{selected: number[], error: (string|undefined), onToggle: Function}} props - The
 *   field props.
 * @returns {React.ReactElement} The rendered option.
 */
function renderOption(integration, { selected, error, onToggle }) {
  const id = `${ID_PREFIX}${integration.id}`;

  return (
    <div className="form-check" key={integration.id}>
      <input
        id={id}
        type="checkbox"
        className={`form-check-input${error ? ' is-invalid' : ''}`}
        checked={selected.includes(integration.id)}
        onChange={onToggle(integration.id)}
      />
      <label className="form-check-label" htmlFor={id}>
        {integration.name} (<code>{integration.slug}</code>)
        {renderCannotSend(integration)}
      </label>
    </div>
  );
}

/**
 * Render the field's content: a loading indicator, the load error, the empty-state message or
 * one checkbox per integration. Nothing is rendered when the load ended without a list (the
 * session expired).
 *
 * @param {object} props - The field props.
 * @returns {React.ReactElement|React.ReactElement[]|null} The content.
 */
function renderOptions(props) {
  if (props.loading) {
    return <div className="spinner-border" role="status" aria-label="Loading" />;
  }

  if (props.loadError) {
    return <div className="alert alert-danger">{props.loadError}</div>;
  }

  if (!props.integrations) {
    return null;
  }

  if (props.integrations.length === 0) {
    return <p>An integration is needed before a token can be created.</p>;
  }

  return props.integrations.map((integration) => renderOption(integration, props));
}

/**
 * Mandatory multi-select of the integrations a new API token is linked to.
 *
 * @description One checkbox per integration, showing its name and slug and flagging the ones
 * that cannot send now (they stay selectable), followed by the field error and a note that the
 * links cannot be changed later.
 * @param {object} props - Component props.
 * @param {(object[]|null)} props.integrations - The organization's integrations; `null` while
 *   not loaded.
 * @param {number[]} props.selected - The selected integration ids.
 * @param {boolean} props.loading - Whether the integrations are loading.
 * @param {(string|null)} props.loadError - The load error message.
 * @param {string} [props.error] - The field error message.
 * @param {Function} props.onToggle - Called with an integration id; returns that checkbox's
 *   change handler.
 * @returns {React.ReactElement} The rendered fieldset.
 */
export default function ApiTokenIntegrationsField(props) {
  return (
    <fieldset className="mb-3">
      <legend className="form-label fs-6">Integrations</legend>
      {renderOptions(props)}
      <FieldsetFeedback error={props.error} />
      <div className="form-text">
        A token&apos;s integrations cannot be changed later. To change them, create a new token and
        revoke this one.
      </div>
    </fieldset>
  );
}
