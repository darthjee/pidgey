import SmtpConnectionsClient from '../../../../../client/SmtpConnectionsClient.js';

/**
 * Confirmation text shown before deleting an inactive SMTP connection.
 *
 * @type {string}
 */
export const DELETE_CONFIRM_MESSAGE = 'Delete this SMTP connection? This cannot be undone.';

const STOPS_SENDING = 'This integration stops sending until another of its connections is '
  + 'activated (a token with no other usable integration gets 409 NO_SMTP_CONNECTION).';

/**
 * Confirmation text shown before deleting the active SMTP connection: the integration stops
 * sending until another of its connections is activated.
 *
 * @type {string}
 */
export const DELETE_ACTIVE_CONFIRM_MESSAGE = `Delete the active SMTP connection? ${STOPS_SENDING}`;

/**
 * Confirmation text shown before deactivating the active SMTP connection: the integration
 * stops sending until another of its connections is activated.
 *
 * @type {string}
 */
export const DEACTIVATE_CONFIRM_MESSAGE = `Deactivate the active SMTP connection? ${STOPS_SENDING}`;

const defaultConfirm = (message) => window.confirm(message);
const ignoreChange = () => undefined;

/**
 * Controller for the SMTP connections section of an integration: loads the integration's
 * connections, activates, deactivates or deletes one. Every method that reaches {@link SmtpConnectionsClient}
 * treats an `undefined` result the same way: return without touching any further state —
 * `ApiClient` already opened the login modal itself on a session-expired `401`.
 */
export default class SmtpConnectionsController {
  /**
   * Create an SMTP connections controller.
   *
   * @param {object} options - Controller dependencies.
   * @param {(number|string)} options.integrationId - The integration whose connections are
   *   listed.
   * @param {Function} [options.onActiveConnectionChange] - Called with the integration's
   *   active connection id, or `null`, when an action changes it.
   * @param {Function} options.setConnections - React state setter for the listed connections.
   * @param {Function} options.setLoadState - React state setter for the load state,
   *   `{ loading: boolean, loadError: (string|null) }`.
   * @param {Function} options.setListError - React state setter for the error of the last
   *   row action (activate / deactivate / delete).
   * @param {typeof SmtpConnectionsClient} [options.client] - SMTP connections HTTP client
   *   override, for testability.
   * @param {Function} [options.confirm] - Confirmation dialog override (receives the message
   *   and returns a boolean), for testability; defaults to `window.confirm`.
   */
  constructor({
    integrationId, setConnections, setLoadState, setListError,
    onActiveConnectionChange = ignoreChange, client = SmtpConnectionsClient, confirm = defaultConfirm,
  }) {
    this.integrationId = integrationId;
    this.onActiveConnectionChange = onActiveConnectionChange;
    this.setConnections = setConnections;
    this.setLoadState = setLoadState;
    this.setListError = setListError;
    this.client = client;
    this.confirm = confirm;
  }

  /**
   * Load the integration's connections, or store the load error on failure. When the session
   * ended (`undefined` result), the screen is left idle, without an error.
   *
   * @returns {Promise<void>} Resolves once the load finishes.
   */
  async load() {
    try {
      const result = await this.client.list(this.integrationId);

      if (result) {
        this.setConnections(result.smtpConnections);
      }

      this.setLoadState({ loading: false, loadError: null });
    } catch (error) {
      this.setLoadState({ loading: false, loadError: error.message });
    }
  }

  /**
   * Activate a connection; on success it becomes the only active row of the integration
   * (replaced by the returned item) and the active connection change is reported, on failure the error is shown above the list.
   *
   * @param {number} id - The connection id.
   * @returns {Promise<void>} Resolves once the request finishes.
   */
  async handleActivate(id) {
    this.setListError(null);

    try {
      const result = await this.client.activate(id);

      if (!result) {
        return;
      }

      const activated = result.smtpConnection;

      this.setConnections((current) => current.map(
        (connection) => (connection.id === activated.id ? activated : { ...connection, active: false }),
      ));
      this.onActiveConnectionChange(activated.id);
    } catch (error) {
      this.setListError(error.message);
    }
  }

  /**
   * Ask for confirmation, then deactivate the connection and reload the list; on failure the
   * error is shown above the list. Cancelling sends nothing.
   *
   * @param {number} id - The connection id.
   * @returns {Promise<void>} Resolves once the request (and the reload) finishes, or
   *   immediately when cancelled.
   */
  async handleDeactivate(id) {
    if (!this.confirm(DEACTIVATE_CONFIRM_MESSAGE)) {
      return;
    }

    this.setListError(null);

    try {
      const result = await this.client.deactivate(id);

      if (!result) {
        return;
      }

      this.onActiveConnectionChange(null);
      await this.load();
    } catch (error) {
      this.setListError(error.message);
    }
  }

  /**
   * Ask for confirmation (with a warning when the connection is the active one), then delete
   * the connection and remove its row; on failure the error is shown above the list.
   * Cancelling sends nothing.
   *
   * @param {{id: number, active: boolean}} connection - The row's connection.
   * @returns {Promise<void>} Resolves once the request finishes (or immediately when cancelled).
   */
  async handleDelete(connection) {
    const message = connection.active ? DELETE_ACTIVE_CONFIRM_MESSAGE : DELETE_CONFIRM_MESSAGE;

    if (!this.confirm(message)) {
      return;
    }

    this.setListError(null);

    try {
      const result = await this.client.remove(connection.id);

      if (!result) {
        return;
      }

      this.setConnections((current) => current.filter((item) => item.id !== connection.id));

      if (connection.active) {
        this.onActiveConnectionChange(null);
      }
    } catch (error) {
      this.setListError(error.message);
    }
  }
}
