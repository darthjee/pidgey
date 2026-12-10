import { useCallback, useEffect, useMemo, useState } from 'react';
import Router from '../../../../utils/routing/Router.js';
import IntegrationController from './controllers/IntegrationController.js';
import IntegrationHelper from './helpers/IntegrationHelper.jsx';

const INITIAL_LOAD_STATE = { loading: true, loadError: null, notFound: false };

/**
 * Build the mount-time load effect: triggers `controller.load(id)`. Extracted as a plain
 * function so it can be exercised directly in tests without a React renderer.
 *
 * @param {IntegrationController} controller - The page's controller.
 * @param {string} id - The integration id.
 * @returns {Function} Effect callback.
 */
export function buildLoadEffect(controller, id) {
  return () => {
    controller.load(id);
  };
}

/**
 * Integration detail page (`#/integrations/:id`): rename, enable / disable and delete the
 * integration, with a notice when it cannot send, and manage its SMTP connections.
 *
 * @returns {React.ReactElement} The rendered detail page.
 */
export default function Integration() {
  const id = useMemo(
    () => Router.extractParams('/integrations/:id', globalThis.window?.location.hash).id,
    [],
  );
  const [integration, setIntegration] = useState(null);
  const [name, setName] = useState('');
  const [loadState, setLoadState] = useState(INITIAL_LOAD_STATE);
  const [fieldErrors, setFieldErrors] = useState({});
  const [actionError, setActionError] = useState(null);

  const controller = useMemo(
    () => new IntegrationController({
      setIntegration, setName, setLoadState, setFieldErrors, setActionError,
    }),
    [],
  );

  useEffect(() => buildLoadEffect(controller, id)(), [controller, id]);

  const onActiveConnectionChange = useCallback(
    (activeId) => controller.setActiveConnection(activeId),
    [controller],
  );

  const onRename = (event) => {
    event.preventDefault();
    return controller.handleRename(id, name);
  };

  return IntegrationHelper.render(
    { id, integration, name, ...loadState, fieldErrors, actionError },
    {
      onNameChange: (event) => setName(event.target.value),
      onRename,
      onEnable: () => controller.handleEnable(id),
      onDisable: () => controller.handleDisable(id),
      onDelete: () => controller.handleDelete(id),
      onActiveConnectionChange,
    },
  );
}
