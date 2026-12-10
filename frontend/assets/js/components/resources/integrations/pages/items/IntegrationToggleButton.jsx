/**
 * The Enable button of a disabled integration, or the Disable button of an enabled one.
 *
 * @param {object} props - Component props.
 * @param {boolean} props.enabled - The integration's flag.
 * @param {Function} props.onEnable - Click handler enabling the integration.
 * @param {Function} props.onDisable - Click handler disabling the integration.
 * @returns {React.ReactElement} The rendered button.
 */
export default function IntegrationToggleButton({ enabled, onEnable, onDisable }) {
  return (
    <button
      type="button"
      className={`btn btn-sm me-2 ${enabled ? 'btn-warning' : 'btn-success'}`}
      onClick={enabled ? onDisable : onEnable}
    >
      {enabled ? 'Disable' : 'Enable'}
    </button>
  );
}
