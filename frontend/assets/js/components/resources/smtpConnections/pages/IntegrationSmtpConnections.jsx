import { useEffect, useMemo, useState } from 'react';
import SmtpConnectionsController from './controllers/SmtpConnectionsController.js';
import SmtpConnectionTestController, {
  CLOSED_TEST_STATE, buildRecipientUpdate,
} from './controllers/SmtpConnectionTestController.js';
import SmtpConnectionsHelper from './helpers/SmtpConnectionsHelper.jsx';

const INITIAL_CONNECTIONS = [];
const INITIAL_LOAD_STATE = { loading: true, loadError: null };

/**
 * Build the mount-time load effect: triggers `controller.load()` once, unconditionally — a
 * logged-out `401` is handled entirely by `ApiClient`'s refresh/login-modal flow. Extracted as
 * a plain function so it can be exercised directly in tests without a React renderer.
 *
 * @param {SmtpConnectionsController} controller - The page's controller.
 * @returns {Function} Effect callback.
 */
export function buildLoadEffect(controller) {
  return () => {
    controller.load();
  };
}

/**
 * SMTP connections section of the integration detail page: lists the integration's
 * connections, with per-row Activate, Deactivate, Send test email and Delete actions. A
 * `401` is handled by `ApiClient`.
 *
 * @param {object} props - Component props.
 * @param {(number|string)} props.integrationId - The integration id.
 * @param {Function} props.onActiveConnectionChange - Called with the active connection id (or
 *   `null`) when an action changes it; must keep the same identity across renders.
 * @returns {React.ReactElement} The rendered section.
 */
export default function IntegrationSmtpConnections({ integrationId, onActiveConnectionChange }) {
  const [connections, setConnections] = useState(INITIAL_CONNECTIONS);
  const [loadState, setLoadState] = useState(INITIAL_LOAD_STATE);
  const [listError, setListError] = useState(null);
  const [testState, setTestState] = useState(CLOSED_TEST_STATE);

  const controller = useMemo(
    () => new SmtpConnectionsController({
      integrationId, onActiveConnectionChange, setConnections, setLoadState, setListError,
    }),
    [integrationId, onActiveConnectionChange],
  );
  const testController = useMemo(() => new SmtpConnectionTestController(setTestState), []);

  useEffect(() => buildLoadEffect(controller)(), [controller]);

  const onSubmitTest = (event) => {
    event.preventDefault();
    return testController.submit(testState);
  };

  return SmtpConnectionsHelper.render(
    {
      integrationId, connections, ...loadState, listError, test: testState,
    },
    {
      onActivate: (id) => () => controller.handleActivate(id),
      onDeactivate: (id) => () => controller.handleDeactivate(id),
      onDelete: (connection) => () => controller.handleDelete(connection),
      onOpenTest: (connection) => () => testController.open(connection),
      onCloseTest: () => testController.close(),
      onRecipientChange: (event) => setTestState(buildRecipientUpdate(event.target.value)),
      onSubmitTest,
    },
  );
}
