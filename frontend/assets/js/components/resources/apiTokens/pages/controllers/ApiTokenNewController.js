import ApiTokensClient from '../../../../../client/ApiTokensClient.js';
import IntegrationsClient from '../../../../../client/IntegrationsClient.js';
import ApiTokenFormRules from './ApiTokenFormRules.js';

const VALIDATION_FAILED = 'VALIDATION_FAILED';

/**
 * Copy state shown by the one-time token panel: nothing copied yet.
 *
 * @type {string}
 */
export const COPY_IDLE = 'idle';

/**
 * Copy state shown by the one-time token panel: the token was copied to the clipboard.
 *
 * @type {string}
 */
export const COPY_DONE = 'copied';

/**
 * Copy state shown by the one-time token panel: the clipboard is missing or refused the copy.
 *
 * @type {string}
 */
export const COPY_FAILED = 'failed';

/**
 * Add a value to a selection, or remove it when already selected.
 *
 * @param {Array} current - The current selection.
 * @param {*} value - The toggled value.
 * @returns {Array} The new selection.
 */
function toggled(current, value) {
  return current.includes(value) ? current.filter((item) => item !== value) : [...current, value];
}

/**
 * Controller for the API token create page: loads the integrations, toggles scopes and
 * integrations, validates and submits the form, and copies the created token. The plain token is only handed to `setCreatedToken` (the
 * page's component state); it is never stored, persisted nor logged here. A submit resolving to
 * `undefined` (session ended) returns without touching any further state — `ApiClient` already
 * opened the login modal itself.
 */
export default class ApiTokenNewController {
  /**
   * Create an API token create-page controller.
   *
   * @param {object} options - Controller dependencies.
   * @param {Function} options.setScopes - React state setter for the selected scopes.
   * @param {Function} options.setIntegrations - React state setter for the loaded
   *   integrations.
   * @param {Function} options.setIntegrationIds - React state setter for the selected
   *   integration ids.
   * @param {Function} options.setLoadState - React state setter for the integrations load
   *   state, `{ loading: boolean, loadError: (string|null) }`.
   * @param {Function} options.setFieldErrors - React state setter for per-field errors.
   * @param {Function} options.setSubmitError - React state setter for the submit error.
   * @param {Function} options.setSubmitting - React state setter for the in-flight flag.
   * @param {Function} options.setCreatedToken - React state setter for the plain token shown
   *   once after creation.
   * @param {Function} options.setCopyState - React state setter for the copy state
   *   ({@link COPY_IDLE}, {@link COPY_DONE} or {@link COPY_FAILED}).
   * @param {typeof ApiTokensClient} [options.client] - HTTP client override, for testability.
   * @param {typeof IntegrationsClient} [options.integrationsClient] - Integrations HTTP client
   *   override, for testability.
   * @param {{writeText: Function}} [options.clipboard] - Clipboard override, for testability;
   *   defaults to `navigator.clipboard`, looked up when copying.
   */
  constructor({
    setScopes, setFieldErrors, setSubmitError, setSubmitting, setCreatedToken, setCopyState,
    setIntegrations, setIntegrationIds, setLoadState,
    client = ApiTokensClient, integrationsClient = IntegrationsClient, clipboard,
  }) {
    this.setScopes = setScopes;
    this.setIntegrations = setIntegrations;
    this.setIntegrationIds = setIntegrationIds;
    this.setLoadState = setLoadState;
    this.integrationsClient = integrationsClient;
    this.setFieldErrors = setFieldErrors;
    this.setSubmitError = setSubmitError;
    this.setSubmitting = setSubmitting;
    this.setCreatedToken = setCreatedToken;
    this.setCopyState = setCopyState;
    this.client = client;
    this.clipboard = clipboard;
  }

  /**
   * Load the organization's integrations, or store the load error on failure. An only
   * integration starts selected; with several, none is. When the session ended (`undefined`
   * result), the field is left empty, without an error.
   *
   * @returns {Promise<void>} Resolves once the load finishes.
   */
  async load() {
    try {
      const integrations = await this.integrationsClient.list();

      if (integrations) {
        this.setIntegrations(integrations);
        this.setIntegrationIds(integrations.length === 1 ? [integrations[0].id] : []);
      }

      this.setLoadState({ loading: false, loadError: null });
    } catch (error) {
      this.setLoadState({ loading: false, loadError: error.message });
    }
  }

  /**
   * Select or unselect a scope.
   *
   * @param {string} scope - The scope name.
   * @returns {void}
   */
  toggleScope(scope) {
    this.setScopes((current) => toggled(current, scope));
  }

  /**
   * Select or unselect an integration.
   *
   * @param {number} id - The integration id.
   * @returns {void}
   */
  toggleIntegration(id) {
    this.setIntegrationIds((current) => toggled(current, id));
  }

  /**
   * Validate and submit the form. Invalid input sets the field errors and sends nothing;
   * otherwise the trimmed name, the scopes and the integration ids are sent and, on success,
   * the plain token is handed to the one-time panel.
   *
   * @param {{name: string, scopes: string[], integrationIds: number[]}} fields - Form field
   *   values.
   * @returns {Promise<void>} Resolves once submission handling finishes.
   */
  async handleSubmit(fields) {
    const errors = ApiTokenFormRules.validate(fields);

    this.setSubmitError(null);
    this.setFieldErrors(errors);

    if (Object.keys(errors).length > 0) {
      return;
    }

    this.setSubmitting(true);

    try {
      const result = await this.client.create({
        name: fields.name.trim(), scopes: fields.scopes, integrationIds: fields.integrationIds,
      });

      if (result) {
        this.setCopyState(COPY_IDLE);
        this.setCreatedToken(result.apiToken.token);
      }
    } catch (error) {
      this.#handleSubmitError(error);
    } finally {
      this.setSubmitting(false);
    }
  }

  /**
   * Copy the token to the clipboard. A missing clipboard (non-secure context) or a rejected
   * write sets {@link COPY_FAILED}, so the panel shows the manual-copy fallback.
   *
   * @param {string} token - The plain token.
   * @returns {Promise<void>} Resolves once the copy attempt finishes.
   */
  async handleCopy(token) {
    const clipboard = this.clipboard ?? globalThis.navigator?.clipboard;

    try {
      await clipboard.writeText(token);
      this.setCopyState(COPY_DONE);
    } catch {
      this.setCopyState(COPY_FAILED);
    }
  }

  #handleSubmitError(error) {
    if (error.code !== VALIDATION_FAILED || !error.details?.length) {
      this.setSubmitError(error.message);
      return;
    }

    const { fieldErrors, unmatched } = ApiTokenFormRules.mapValidationDetails(error.details);

    this.setFieldErrors(fieldErrors);

    if (unmatched.length > 0) {
      this.setSubmitError(unmatched.join('; '));
    }
  }
}
