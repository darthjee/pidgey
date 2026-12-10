import IntegrationRules from '../controllers/IntegrationRules.js';
import IntegrationStateBadge from './IntegrationStateBadge.jsx';
import IntegrationToggleButton from './IntegrationToggleButton.jsx';

/**
 * Render the warning of an integration that cannot send.
 *
 * @param {object} integration - The row's integration.
 * @returns {React.ReactElement|null} The badge, or `null` when the integration can send.
 */
function renderCannotSend(integration) {
  if (IntegrationRules.cannotSendReasons(integration).length === 0) {
    return null;
  }

  return <span className="badge bg-warning text-dark ms-2">Cannot send</span>;
}

/**
 * One row of the integrations table.
 *
 * @description Shows the name (linking to the detail page), the slug, whether it is enabled,
 * whether it has an active SMTP connection, a "Cannot send" warning when it cannot, and the
 * Enable / Disable and Delete actions.
 * @param {object} props - Component props.
 * @param {object} props.integration - The row's integration item.
 * @param {Function} props.onEnable - Click handler, already bound to the row.
 * @param {Function} props.onDisable - Click handler, already bound to the row.
 * @param {Function} props.onDelete - Click handler, already bound to the row.
 * @returns {React.ReactElement} The rendered row.
 */
export default function IntegrationRow({ integration, onEnable, onDisable, onDelete }) {
  return (
    <tr>
      <td><a href={`#/integrations/${integration.id}`}>{integration.name}</a></td>
      <td><code>{integration.slug}</code></td>
      <td>
        <IntegrationStateBadge enabled={integration.enabled} />
        {renderCannotSend(integration)}
      </td>
      <td>{integration.activeSmtpConnectionId === null ? 'None' : 'Yes'}</td>
      <td>
        <IntegrationToggleButton enabled={integration.enabled} onEnable={onEnable} onDisable={onDisable} />
        <button type="button" className="btn btn-sm btn-danger" onClick={onDelete}>Delete</button>
      </td>
    </tr>
  );
}
