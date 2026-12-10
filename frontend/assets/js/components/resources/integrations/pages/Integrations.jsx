import { useEffect, useMemo, useState } from 'react';
import IntegrationsController from './controllers/IntegrationsController.js';
import IntegrationsHelper from './helpers/IntegrationsHelper.jsx';
import { MISSING_MESSAGE, MISSING_PATH } from './controllers/IntegrationRules.js';

const INITIAL_INTEGRATIONS = [];
const INITIAL_LOAD_STATE = { loading: true, loadError: null };

/**
 * Build the mount-time load effect: triggers `controller.load()`. Extracted as a plain
 * function so it can be exercised directly in tests without a React renderer.
 *
 * @param {IntegrationsController} controller - The page's controller.
 * @returns {Function} Effect callback.
 */
export function buildLoadEffect(controller) {
  return () => {
    controller.load();
  };
}

/**
 * Tell the list error the page starts with: the "no longer exists" notice when the route is
 * the one a detail page redirects to after a `404`.
 *
 * @param {string} hash - The window location hash.
 * @returns {(string|null)} The initial list error.
 */
export function initialListError(hash) {
  return hash === `#${MISSING_PATH}` ? MISSING_MESSAGE : null;
}

/**
 * Integrations page: lists the organization's integrations, with per-row Enable / Disable and
 * Delete actions. Open to any logged-in, approved user; a `401` is handled by `ApiClient`.
 *
 * @returns {React.ReactElement} The rendered integrations page.
 */
export default function Integrations() {
  const [integrations, setIntegrations] = useState(INITIAL_INTEGRATIONS);
  const [loadState, setLoadState] = useState(INITIAL_LOAD_STATE);
  const [listError, setListError] = useState(
    () => initialListError(globalThis.window?.location.hash ?? ''),
  );

  const controller = useMemo(
    () => new IntegrationsController({ setIntegrations, setLoadState, setListError }),
    [],
  );

  useEffect(() => buildLoadEffect(controller)(), [controller]);

  return IntegrationsHelper.render(
    { integrations, ...loadState, listError },
    {
      onEnable: (id) => () => controller.handleEnable(id),
      onDisable: (id) => () => controller.handleDisable(id),
      onDelete: (integration) => () => controller.handleDelete(integration),
    },
  );
}
