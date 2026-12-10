import IntegrationsClient from '../../../../../client/IntegrationsClient.js';
import { redirectTo } from '../../../../../utils/routing/redirects.js';
import IntegrationRules, {
  DELETE_CONFIRM_MESSAGE, DISABLE_CONFIRM_MESSAGE, MISSING_PATH,
} from './IntegrationRules.js';

const VALIDATION_FAILED = 'VALIDATION_FAILED';
const LIST_PATH = '/integrations';
const defaultConfirm = (message) => window.confirm(message);

/**
 * Controller for the integration detail page: loads the integration, renames, enables,
 * disables and deletes it. Every successful change replaces the shown item with the returned
 * one. An `undefined` client result (session ended) leaves the screen untouched —
 * `ApiClient` already opened the login modal itself.
 */
export default class IntegrationController {
  /**
   * Create an integration detail controller.
   *
   * @param {object} options - Controller dependencies.
   * @param {Function} options.setIntegration - React state setter for the shown integration.
   * @param {Function} options.setName - React state setter for the rename input.
   * @param {Function} options.setLoadState - React state setter for the load state,
   *   `{ loading: boolean, loadError: (string|null), notFound: boolean }`.
   * @param {Function} options.setFieldErrors - React state setter for the rename errors.
   * @param {Function} options.setActionError - React state setter for the error of the last
   *   action.
   * @param {typeof IntegrationsClient} [options.client] - HTTP client override, for
   *   testability.
   * @param {Function} [options.confirm] - Confirmation dialog override, for testability;
   *   defaults to `window.confirm`.
   * @param {Function} [options.navigate] - Navigation override (receives the route path), for
   *   testability; defaults to {@link redirectTo}.
   */
  constructor({
    setIntegration, setName, setLoadState, setFieldErrors, setActionError,
    client = IntegrationsClient, confirm = defaultConfirm, navigate = redirectTo,
  }) {
    this.setIntegration = setIntegration;
    this.setName = setName;
    this.setLoadState = setLoadState;
    this.setFieldErrors = setFieldErrors;
    this.setActionError = setActionError;
    this.client = client;
    this.confirm = confirm;
    this.navigate = navigate;
  }

  /**
   * Load the integration. A missing one is marked as not found; any other failure stores the
   * load error; an ended session leaves the screen idle.
   *
   * @param {(number|string)} id - The integration id, from the route.
   * @returns {Promise<void>} Resolves once the load finishes.
   */
  async load(id) {
    try {
      const result = await this.client.get(id);

      if (result) {
        this.#show(result.integration);
      }

      this.setLoadState({ loading: false, loadError: null, notFound: false });
    } catch (error) {
      const notFound = IntegrationRules.isNotFound(error);

      this.setLoadState({ loading: false, loadError: notFound ? null : error.message, notFound });
    }
  }

  /**
   * Validate and save the new name; only the trimmed name is sent. An invalid name sends
   * nothing; `400 VALIDATION_FAILED` details are shown on the name field.
   *
   * @param {(number|string)} id - The integration id.
   * @param {string} name - The name input's value.
   * @returns {Promise<void>} Resolves once submission handling finishes.
   */
  async handleRename(id, name) {
    const errors = IntegrationRules.validateName(name);

    this.setActionError(null);
    this.setFieldErrors(errors);

    if (errors.name) {
      return;
    }

    try {
      const result = await this.client.update(id, { name: name.trim() });

      if (result) {
        this.#show(result.integration);
      }
    } catch (error) {
      this.#handleRenameError(error);
    }
  }

  /**
   * Enable the integration.
   *
   * @param {(number|string)} id - The integration id.
   * @returns {Promise<void>} Resolves once the request finishes.
   */
  async handleEnable(id) {
    await this.#toggle(() => this.client.enable(id));
  }

  /**
   * Ask for confirmation, then disable the integration. Cancelling sends nothing.
   *
   * @param {(number|string)} id - The integration id.
   * @returns {Promise<void>} Resolves once the request finishes, or immediately when
   *   cancelled.
   */
  async handleDisable(id) {
    if (!this.confirm(DISABLE_CONFIRM_MESSAGE)) {
      return;
    }

    await this.#toggle(() => this.client.disable(id));
  }

  /**
   * Ask for confirmation, then delete the integration and go to the list. A `404` goes to the
   * list too, which says it no longer exists; an integration in use stays shown, with
   * guidance. Cancelling sends nothing.
   *
   * @param {(number|string)} id - The integration id.
   * @returns {Promise<void>} Resolves once the request finishes, or immediately when
   *   cancelled.
   */
  async handleDelete(id) {
    if (!this.confirm(DELETE_CONFIRM_MESSAGE)) {
      return;
    }

    this.setActionError(null);

    try {
      const result = await this.client.remove(id);

      if (result) {
        this.navigate(LIST_PATH);
      }
    } catch (error) {
      if (error.status === 404) {
        this.navigate(MISSING_PATH);
        return;
      }

      this.setActionError(IntegrationRules.deleteErrorMessage(error));
    }
  }

  /**
   * Record which connection of the integration is now active, without reloading it, so the
   * cannot-send notice follows the connections section.
   *
   * @param {(number|null)} activeSmtpConnectionId - The active connection id, or `null`.
   * @returns {void}
   */
  setActiveConnection(activeSmtpConnectionId) {
    this.setIntegration((current) => current && { ...current, activeSmtpConnectionId });
  }

  #show(integration) {
    this.setIntegration(integration);
    this.setName(integration.name);
  }

  async #toggle(request) {
    this.setActionError(null);

    try {
      const result = await request();

      if (result) {
        this.setIntegration(result.integration);
      }
    } catch (error) {
      this.setActionError(error.message);
    }
  }

  #handleRenameError(error) {
    if (error.code !== VALIDATION_FAILED || !error.details?.length) {
      this.setActionError(error.message);
      return;
    }

    this.setFieldErrors({ name: error.details.join('; ') });
  }
}
