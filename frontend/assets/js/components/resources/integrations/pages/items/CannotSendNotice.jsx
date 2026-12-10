import IntegrationRules from '../controllers/IntegrationRules.js';

/**
 * Notice that an integration cannot send, listing each reason that applies.
 *
 * @param {object} props - Component props.
 * @param {{enabled: boolean, activeSmtpConnectionId: (number|null)}} props.integration - The
 *   integration.
 * @returns {React.ReactElement|null} The notice, or `null` when the integration can send.
 */
export default function CannotSendNotice({ integration }) {
  const reasons = IntegrationRules.cannotSendReasons(integration);

  if (reasons.length === 0) {
    return null;
  }

  return (
    <div className="alert alert-warning">
      This integration cannot send.
      <ul className="mb-0">
        {reasons.map((reason) => <li key={reason}>{reason}</li>)}
      </ul>
    </div>
  );
}
