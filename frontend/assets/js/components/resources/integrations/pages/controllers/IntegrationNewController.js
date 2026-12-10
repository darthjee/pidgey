import IntegrationsClient from '../../../../../client/IntegrationsClient.js';
import { redirectTo } from '../../../../../utils/routing/redirects.js';
import IntegrationRules from './IntegrationRules.js';

const VALIDATION_FAILED = 'VALIDATION_FAILED';

/**
 * Controller for the integration create page: validates and submits the form, then goes to
 * the new integration. A submit resolving to `undefined` (session ended) returns without
 * navigating — `ApiClient` already opened the login modal itself.
 */
export default class IntegrationNewController {
  /**
   * Create an integration create-page controller.
   *
   * @param {object} options - Controller dependencies.
   * @param {Function} options.setFieldErrors - React state setter for per-field errors.
   * @param {Function} options.setSubmitError - React state setter for the submit error.
   * @param {Function} options.setSubmitting - React state setter for the in-flight flag.
   * @param {typeof IntegrationsClient} [options.client] - HTTP client override, for
   *   testability.
   * @param {Function} [options.navigate] - Navigation override (receives the route path), for
   *   testability; defaults to {@link redirectTo}.
   */
  constructor({
    setFieldErrors, setSubmitError, setSubmitting,
    client = IntegrationsClient, navigate = redirectTo,
  }) {
    this.setFieldErrors = setFieldErrors;
    this.setSubmitError = setSubmitError;
    this.setSubmitting = setSubmitting;
    this.client = client;
    this.navigate = navigate;
  }

  /**
   * Validate and submit the form. Invalid input sets the field errors and sends nothing;
   * otherwise the trimmed name and the slug are sent.
   *
   * @param {{name: string, slug: string}} fields - Form field values.
   * @returns {Promise<void>} Resolves once submission handling finishes.
   */
  async handleSubmit(fields) {
    const errors = IntegrationRules.validate(fields);

    this.setSubmitError(null);
    this.setFieldErrors(errors);

    if (Object.keys(errors).length > 0) {
      return;
    }

    this.setSubmitting(true);

    try {
      const result = await this.client.create({ name: fields.name.trim(), slug: fields.slug });

      if (result) {
        this.navigate(`/integrations/${result.integration.id}`);
      }
    } catch (error) {
      this.#handleSubmitError(error);
    } finally {
      this.setSubmitting(false);
    }
  }

  #handleSubmitError(error) {
    if (error.code !== VALIDATION_FAILED || !error.details?.length) {
      this.setSubmitError(error.message);
      return;
    }

    const { fieldErrors, unmatched } = IntegrationRules.mapValidationDetails(error.details);

    this.setFieldErrors(fieldErrors);

    if (unmatched.length > 0) {
      this.setSubmitError(unmatched.join('; '));
    }
  }
}
