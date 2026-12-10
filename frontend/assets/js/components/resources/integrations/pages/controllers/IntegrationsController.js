import IntegrationsClient from '../../../../../client/IntegrationsClient.js';
import IntegrationRules, {
  DELETE_CONFIRM_MESSAGE, DISABLE_CONFIRM_MESSAGE, MISSING_MESSAGE,
} from './IntegrationRules.js';

const defaultConfirm = (message) => window.confirm(message);

/**
 * Controller for the integrations list page: loads the organization's integrations, enables,
 * disables or deletes one. Every method that reaches {@link IntegrationsClient} treats an
 * `undefined` result the same way: return without touching any further state — `ApiClient`
 * already opened the login modal itself on a session-expired `401`.
 */
export default class IntegrationsController {
  /**
   * Create an integrations list controller.
   *
   * @param {object} options - Controller dependencies.
   * @param {Function} options.setIntegrations - React state setter for the listed
   *   integrations.
   * @param {Function} options.setLoadState - React state setter for the load state,
   *   `{ loading: boolean, loadError: (string|null) }`.
   * @param {Function} options.setListError - React state setter for the error of the last
   *   row action.
   * @param {typeof IntegrationsClient} [options.client] - HTTP client override, for
   *   testability.
   * @param {Function} [options.confirm] - Confirmation dialog override (receives the message
   *   and returns a boolean), for testability; defaults to `window.confirm`.
   */
  constructor({
    setIntegrations, setLoadState, setListError,
    client = IntegrationsClient, confirm = defaultConfirm,
  }) {
    this.setIntegrations = setIntegrations;
    this.setLoadState = setLoadState;
    this.setListError = setListError;
    this.client = client;
    this.confirm = confirm;
  }

  /**
   * Load the organization's integrations, or store the load error on failure. When the
   * session ended (`undefined` result), the screen is left idle, without an error.
   *
   * @returns {Promise<void>} Resolves once the load finishes.
   */
  async load() {
    try {
      const integrations = await this.client.list();

      if (integrations) {
        this.setIntegrations(integrations);
      }

      this.setLoadState({ loading: false, loadError: null });
    } catch (error) {
      this.setLoadState({ loading: false, loadError: error.message });
    }
  }

  /**
   * Enable an integration and replace its row with the returned item.
   *
   * @param {number} id - The integration id.
   * @returns {Promise<void>} Resolves once the request finishes.
   */
  async handleEnable(id) {
    await this.#replaceRow(() => this.client.enable(id));
  }

  /**
   * Ask for confirmation, then disable an integration and replace its row with the returned
   * item. Cancelling sends nothing.
   *
   * @param {number} id - The integration id.
   * @returns {Promise<void>} Resolves once the request finishes, or immediately when
   *   cancelled.
   */
  async handleDisable(id) {
    if (!this.confirm(DISABLE_CONFIRM_MESSAGE)) {
      return;
    }

    await this.#replaceRow(() => this.client.disable(id));
  }

  /**
   * Ask for confirmation, then delete an integration and remove its row. A `404` reloads the
   * list and shows {@link MISSING_MESSAGE}; an integration in use is kept, with guidance.
   * Cancelling sends nothing.
   *
   * @param {{id: number}} integration - The row's integration.
   * @returns {Promise<void>} Resolves once the request (and reload) finishes, or immediately
   *   when cancelled.
   */
  async handleDelete(integration) {
    if (!this.confirm(DELETE_CONFIRM_MESSAGE)) {
      return;
    }

    this.setListError(null);

    try {
      const result = await this.client.remove(integration.id);

      if (result) {
        this.setIntegrations((current) => current.filter((item) => item.id !== integration.id));
      }
    } catch (error) {
      await this.#handleDeleteError(error);
    }
  }

  async #replaceRow(request) {
    this.setListError(null);

    try {
      const result = await request();

      if (!result) {
        return;
      }

      const updated = result.integration;

      this.setIntegrations((current) => current.map(
        (item) => (item.id === updated.id ? updated : item),
      ));
    } catch (error) {
      this.setListError(error.message);
    }
  }

  async #handleDeleteError(error) {
    if (error.status !== 404) {
      this.setListError(IntegrationRules.deleteErrorMessage(error));
      return;
    }

    await this.load();
    this.setListError(MISSING_MESSAGE);
  }
}
