import { useEffect, useState } from 'react';
import Form from 'react-bootstrap/cjs/Form.js';
import IntegrationsClient from '../../../../../client/IntegrationsClient.js';

const INITIAL_STATE = { integrations: null, loading: true, loadError: null };

/**
 * Build the mount-time load effect: loads the organization's integrations into `setState`.
 * Extracted as a plain function so it can be exercised directly in tests without a React
 * renderer.
 *
 * @param {Function} setState - React state setter for `{ integrations, loading, loadError }`.
 * @returns {Function} Effect callback.
 */
export function buildLoadEffect(setState) {
  return () => {
    IntegrationsClient.list()
      .then((integrations) => {
        if (integrations) {
          setState({ integrations, loading: false, loadError: null });
        }
      })
      .catch((error) => {
        setState({ integrations: null, loading: false, loadError: error.message });
      });
  };
}

/**
 * Render one integration's option, in `Name (slug)` form.
 *
 * @param {object} integration - The integration.
 * @returns {React.ReactElement} The rendered option.
 */
function renderOption(integration) {
  return (
    <option key={integration.id} value={integration.id}>
      {`${integration.name} (${integration.slug})`}
    </option>
  );
}

/**
 * Render the filter for a given load state: `null` while loading or on error, otherwise the
 * `<select>`. Extracted as a plain function so it can be exercised directly in tests without
 * mounting the component — the load state is internal, driven by {@link buildLoadEffect}.
 *
 * @param {{integrations: (object[]|null), loading: boolean, loadError: (string|null)}} state -
 *   The component's internal load state.
 * @param {(number|string|undefined)} value - The current filter's integration id.
 * @param {Function} onChange - Called with the new filter value (`undefined` for "All
 *   integrations").
 * @returns {React.ReactElement|null} The rendered filter, or `null` while loading or on error.
 */
export function renderFilter(state, value, onChange) {
  if (state.loading || state.loadError) {
    return null;
  }

  const handleChange = (event) => onChange(event.target.value || undefined);

  return (
    <Form.Select value={value ?? ''} onChange={handleChange} className="mb-3" style={{ maxWidth: '20rem' }}>
      <option value="">All integrations</option>
      {state.integrations.map(renderOption)}
    </Form.Select>
  );
}

/**
 * Integration filter for the request log list: a single `<select>` loaded from
 * `IntegrationsClient.list()`, independent of the log list's own loading state. Hides itself
 * entirely while loading or when the load failed, so a broken or empty filter is never shown.
 *
 * @param {object} props - Component props.
 * @param {(number|string|undefined)} props.value - The current filter's integration id.
 * @param {Function} props.onChange - Called with the new filter value (`undefined` for "All
 *   integrations").
 * @returns {React.ReactElement|null} The rendered filter, or `null` while loading or on error.
 */
export default function RequestLogFilter({ value, onChange }) {
  const [state, setState] = useState(INITIAL_STATE);

  useEffect(() => buildLoadEffect(setState)(), []);

  return renderFilter(state, value, onChange);
}
