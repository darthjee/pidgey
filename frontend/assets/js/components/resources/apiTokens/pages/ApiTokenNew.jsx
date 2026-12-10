import { useEffect, useMemo, useState } from 'react';
import ApiTokenNewController, { COPY_IDLE } from './controllers/ApiTokenNewController.js';
import ApiTokenNewHelper from './helpers/ApiTokenNewHelper.jsx';

const INITIAL_SCOPES = ['send'];
const INITIAL_INTEGRATION_IDS = [];
const INITIAL_LOAD_STATE = { loading: true, loadError: null };

/**
 * Build the mount-time load effect: triggers `controller.load()`. Extracted as a plain function
 * so it can be exercised directly in tests without a React renderer.
 *
 * @param {ApiTokenNewController} controller - The page's controller.
 * @returns {Function} Effect callback.
 */
export function buildLoadEffect(controller) {
  return () => {
    controller.load();
  };
}

/**
 * API token create page: a Name field, the Scopes checkboxes (`send` checked by default) and
 * the mandatory Integrations checkboxes, loaded on mount; once created, the form is replaced by the one-time token panel. The plain token lives only
 * in this component's state — never in storage, the URL or a module variable — so it is gone
 * once the page unmounts (Done or any other navigation).
 *
 * @returns {React.ReactElement} The rendered create page.
 */
export default function ApiTokenNew() {
  const [name, setName] = useState('');
  const [scopes, setScopes] = useState(INITIAL_SCOPES);
  const [integrations, setIntegrations] = useState(null);
  const [integrationIds, setIntegrationIds] = useState(INITIAL_INTEGRATION_IDS);
  const [loadState, setLoadState] = useState(INITIAL_LOAD_STATE);
  const [fieldErrors, setFieldErrors] = useState({});
  const [submitError, setSubmitError] = useState(null);
  const [submitting, setSubmitting] = useState(false);
  const [createdToken, setCreatedToken] = useState(null);
  const [copyState, setCopyState] = useState(COPY_IDLE);

  const controller = useMemo(
    () => new ApiTokenNewController({
      setScopes, setFieldErrors, setSubmitError, setSubmitting, setCreatedToken, setCopyState,
      setIntegrations, setIntegrationIds, setLoadState,
    }),
    [],
  );

  useEffect(() => buildLoadEffect(controller)(), [controller]);

  const onSubmit = (event) => {
    event.preventDefault();
    return controller.handleSubmit({ name, scopes, integrationIds });
  };

  return ApiTokenNewHelper.render(
    {
      name, scopes, integrations, integrationIds, ...loadState,
      fieldErrors, submitError, submitting, createdToken, copyState,
    },
    {
      onSubmit,
      onNameChange: (event) => setName(event.target.value),
      onToggleScope: (scope) => () => controller.toggleScope(scope),
      onToggleIntegration: (id) => () => controller.toggleIntegration(id),
      onCopy: () => controller.handleCopy(createdToken),
    },
  );
}
