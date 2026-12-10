import IntegrationsClient from '../../../../../client/IntegrationsClient.js';
import SmtpConnectionsClient from '../../../../../client/SmtpConnectionsClient.js';
import IntegrationRules from '../../../integrations/pages/controllers/IntegrationRules.js';
import { redirectTo } from '../../../../../utils/routing/redirects.js';
import SmtpConnectionFormRules from './SmtpConnectionFormRules.js';

const VALIDATION_FAILED = 'VALIDATION_FAILED';

/**
 * Build the route of the integration a connection belongs to.
 *
 * @param {(number|string)} integrationId - The integration id.
 * @returns {string} The route path.
 */
function integrationPath(integrationId) {
  return `/integrations/${integrationId}`;
}

/**
 * Turn an SMTP connection item into form field values; the password input is always empty
 * (the API never returns the password).
 *
 * @param {object} item - The SMTP connection item.
 * @returns {object} The form field values.
 */
function fieldsFrom(item) {
  return {
    name: item.name,
    host: item.host,
    port: String(item.port),
    encryption: item.encryption,
    username: item.username ?? '',
    password: '',
    fromAddress: item.fromAddress,
  };
}

/**
 * Extract from an SMTP connection item what the form keeps on edit: the stored credentials and
 * the settings they are sent to (compared by the form rules), and the integration to go back
 * to.
 *
 * @param {object} item - The SMTP connection item.
 * @returns {{integrationId: number, username: (string|null), hasPassword: boolean,
 *   host: string, port: number, encryption: string}} The stored credentials, settings and
 *   integration.
 */
function storedFrom(item) {
  return {
    integrationId: item.integrationId,
    username: item.username,
    hasPassword: item.hasPassword,
    host: item.host,
    port: item.port,
    encryption: item.encryption,
  };
}

/**
 * Controller for the SMTP connection create / edit form: loads the integration on create or the
 * connection on edit, validates, submits, goes back to the integration and removes the
 * credentials. Every method that reaches
 * {@link SmtpConnectionsClient} treats an `undefined` result the same way: return without
 * touching any further state — `ApiClient` already opened the login modal itself.
 */
export default class SmtpConnectionFormController {
  /**
   * Create an SMTP connection form controller.
   *
   * @param {object} options - Controller dependencies.
   * @param {Function} options.setFields - React state setter for the form fields.
   * @param {Function} options.setStored - React state setter for the stored credentials and
   *   settings, `{ username: (string|null), hasPassword: boolean, host: string, port: number,
   *   encryption: string }`.
   * @param {Function} options.setLoadState - React state setter for the load state,
   *   `{ loading: boolean, loadError: (string|null), notFound: boolean }`.
   * @param {Function} options.setFieldErrors - React state setter for per-field errors.
   * @param {Function} options.setSubmitError - React state setter for the submit error.
   * @param {Function} options.setSuccess - React state setter for the success flag.
   * @param {Function} [options.setIntegrationName] - React state setter for the name of the
   *   integration a new connection is created in (create only).
   * @param {(number|string)} [options.integrationId] - The integration a new connection is
   *   created in (create only).
   * @param {typeof IntegrationsClient} [options.integrationsClient] - Integrations HTTP
   *   client override, for testability.
   * @param {typeof SmtpConnectionsClient} [options.client] - HTTP client override, for
   *   testability.
   * @param {Function} [options.navigate] - Navigation override (receives the route path), for
   *   testability; defaults to {@link redirectTo}.
   */
  constructor({
    setFields, setStored, setLoadState, setFieldErrors, setSubmitError, setSuccess,
    setIntegrationName, integrationId, integrationsClient = IntegrationsClient,
    client = SmtpConnectionsClient, navigate = redirectTo,
  }) {
    this.setIntegrationName = setIntegrationName;
    this.integrationId = integrationId;
    this.integrationsClient = integrationsClient;
    this.setFields = setFields;
    this.setStored = setStored;
    this.setLoadState = setLoadState;
    this.setFieldErrors = setFieldErrors;
    this.setSubmitError = setSubmitError;
    this.setSuccess = setSuccess;
    this.client = client;
    this.navigate = navigate;
  }

  /**
   * Load the connection being edited into the form. A missing one is marked as not found; any
   * other failure stores the load error; an ended session leaves the screen idle.
   *
   * @param {(number|string)} id - The connection id, from the route.
   * @returns {Promise<void>} Resolves once the load finishes.
   */
  async load(id) {
    await this.#loadWith(
      () => this.client.get(id),
      (result) => this.#applyItem(result.smtpConnection),
    );
  }

  /**
   * Load the integration a new connection is created in, to show its name. A missing one is
   * marked as not found, as in {@link SmtpConnectionFormController#load}.
   *
   * @returns {Promise<void>} Resolves once the load finishes.
   */
  async loadIntegration() {
    await this.#loadWith(
      () => this.integrationsClient.get(this.integrationId),
      (result) => this.setIntegrationName(result.integration.name),
    );
  }

  /**
   * Validate and submit the form: create inside the integration when there is no `id`, update
   * otherwise; on success, go back to the connection's integration.
   *
   * @param {(number|string|undefined)} id - The connection id on edit; `undefined` on create.
   * @param {object} fields - Form field values.
   * @param {({username: (string|null), hasPassword: boolean, host: string, port: number,
   *   encryption: string}|null)} stored - The stored credentials and settings on edit; `null`
   *   on create.
   * @returns {Promise<void>} Resolves once submission handling finishes.
   */
  async handleSubmit(id, fields, stored) {
    const errors = SmtpConnectionFormRules.validate(fields, stored);

    this.#resetOutcome(errors);

    if (Object.keys(errors).length > 0) {
      return;
    }

    if (id === undefined) {
      await this.#create(fields);
    } else {
      await this.#save(id, SmtpConnectionFormRules.buildUpdatePayload(fields, stored));
    }
  }

  /**
   * Remove the stored credentials: sends `username: ""` and `password: ""`, then refills the
   * form from the returned item and confirms, staying on it.
   *
   * @param {(number|string)} id - The connection id.
   * @returns {Promise<void>} Resolves once the request finishes.
   */
  async handleRemoveCredentials(id) {
    this.#resetOutcome({});
    await this.#update(id, { username: '', password: '' }, (item) => {
      this.#applyItem(item);
      this.setSuccess(true);
    });
  }

  async #loadWith(request, apply) {
    try {
      const result = await request();

      if (result) {
        apply(result);
      }

      this.setLoadState({ loading: false, loadError: null, notFound: false });
    } catch (error) {
      const notFound = IntegrationRules.isNotFound(error);

      this.setLoadState({ loading: false, loadError: notFound ? null : error.message, notFound });
    }
  }

  async #create(fields) {
    try {
      const result = await this.client.create(
        this.integrationId, SmtpConnectionFormRules.buildCreatePayload(fields),
      );

      if (result) {
        this.navigate(integrationPath(this.integrationId));
      }
    } catch (error) {
      this.#handleSubmitError(error);
    }
  }

  async #save(id, payload) {
    await this.#update(id, payload, (item) => this.navigate(integrationPath(item.integrationId)));
  }

  async #update(id, payload, onSaved) {
    try {
      const result = await this.client.update(id, payload);

      if (result) {
        onSaved(result.smtpConnection);
      }
    } catch (error) {
      this.#handleSubmitError(error);
    }
  }

  #applyItem(item) {
    this.setFields(fieldsFrom(item));
    this.setStored(storedFrom(item));
  }

  #resetOutcome(errors) {
    this.setSuccess(false);
    this.setSubmitError(null);
    this.setFieldErrors(errors);
  }

  #handleSubmitError(error) {
    if (error.code !== VALIDATION_FAILED || !error.details?.length) {
      this.setSubmitError(error.message);
      return;
    }

    const { fieldErrors, unmatched } = SmtpConnectionFormRules.mapValidationDetails(error.details);

    this.setFieldErrors(fieldErrors);

    if (unmatched.length > 0) {
      this.setSubmitError(unmatched.join('; '));
    }
  }
}
