/**
 * Badge telling whether an integration is enabled or disabled.
 *
 * @param {object} props - Component props.
 * @param {boolean} props.enabled - The integration's flag.
 * @returns {React.ReactElement} The rendered badge.
 */
export default function IntegrationStateBadge({ enabled }) {
  return (
    <span className={`badge ${enabled ? 'bg-success' : 'bg-secondary'}`}>
      {enabled ? 'Enabled' : 'Disabled'}
    </span>
  );
}
