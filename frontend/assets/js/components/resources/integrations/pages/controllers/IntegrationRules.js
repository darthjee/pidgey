/** Maximum integration name length (after trimming); mirrors the backend's limit. */
export const MAX_INTEGRATION_NAME_LENGTH = 255;

/** The slug format the API accepts. */
export const SLUG_PATTERN = /^[a-z0-9-]{1,64}$/;

/**
 * Confirmation text shown before disabling an integration.
 *
 * @type {string}
 */
export const DISABLE_CONFIRM_MESSAGE = 'Disable this integration? API tokens linked to it stop '
  + 'sending through it: a token with no other usable integration gets 409 NO_SMTP_CONNECTION, '
  + 'and a token with another usable one sends through that one.';

/**
 * Confirmation text shown before deleting an integration.
 *
 * @type {string}
 */
export const DELETE_CONFIRM_MESSAGE = 'Delete this integration? Its SMTP connections are deleted '
  + 'with it. This cannot be undone.';

/**
 * Guidance shown when an integration cannot be deleted because tokens are linked to it.
 *
 * @type {string}
 */
export const IN_USE_GUIDANCE = 'Disable the integration, or revoke the API tokens linked to it first.';

/**
 * Message shown on the list when the integration acted upon no longer exists (`404`).
 *
 * @type {string}
 */
export const MISSING_MESSAGE = 'This integration no longer exists.';

/**
 * List route carrying the notice that the integration acted upon no longer exists.
 *
 * @type {string}
 */
export const MISSING_PATH = '/integrations?missing=1';

const IN_USE = 'INTEGRATION_IN_USE';
const FIELDS = ['name', 'slug'];

/**
 * Validate the slug against the API's format.
 *
 * @param {string} slug - The slug value.
 * @returns {object} `{ slug: message }` when it does not match, otherwise `{}`.
 */
function validateSlug(slug) {
  if (SLUG_PATTERN.test(slug)) {
    return {};
  }

  return { slug: 'Slug must be 1 to 64 characters among a-z, 0-9 and -' };
}

/**
 * Validation and messaging rules shared by the integration screens. The API stays the source
 * of truth; the checks only spare a round trip.
 */
const IntegrationRules = {
  /**
   * Validate a name: after trimming, 1 to 255 characters.
   *
   * @param {string} name - The name value.
   * @returns {object} `{ name: message }` when invalid, otherwise `{}`.
   */
  validateName(name) {
    const trimmed = (name ?? '').trim();

    if (!trimmed) {
      return { name: 'Name is required' };
    }

    if (trimmed.length > MAX_INTEGRATION_NAME_LENGTH) {
      return { name: `Name must be at most ${MAX_INTEGRATION_NAME_LENGTH} characters` };
    }

    return {};
  },

  /**
   * Validate the create form.
   *
   * @param {{name: string, slug: string}} fields - Form field values.
   * @returns {object} A map of field name to error message, empty when the form is valid.
   */
  validate({ name, slug }) {
    return { ...IntegrationRules.validateName(name), ...validateSlug(slug) };
  },

  /**
   * Map `VALIDATION_FAILED` details to the field each one names (its first word).
   *
   * @param {string[]} details - The API's validation messages.
   * @param {string[]} [fields] - The fields the form has.
   * @returns {{fieldErrors: object, unmatched: string[]}} The per-field messages (joined with
   *   `; `) and the details matching no field.
   */
  mapValidationDetails(details, fields = FIELDS) {
    const fieldOf = (detail) => detail.split(' ')[0];
    const entries = fields
      .map((field) => [field, details.filter((detail) => fieldOf(detail) === field).join('; ')])
      .filter(([, message]) => message);

    return {
      fieldErrors: Object.fromEntries(entries),
      unmatched: details.filter((detail) => !fields.includes(fieldOf(detail))),
    };
  },

  /**
   * List why an integration cannot send.
   *
   * @param {{enabled: boolean, activeSmtpConnectionId: (number|null)}} integration - The
   *   integration.
   * @returns {string[]} One reason per failed condition; empty when it can send.
   */
  cannotSendReasons(integration) {
    const reasons = [];

    if (!integration.enabled) {
      reasons.push('It is disabled.');
    }

    if (integration.activeSmtpConnectionId === null) {
      reasons.push('It has no active SMTP connection.');
    }

    return reasons;
  },

  /**
   * Tell whether the failure of a load by id means there is no such resource: a `404`, or the
   * `400 BAD_REQUEST` the API answers to a malformed id in the path.
   *
   * @param {{status: number, code: (string|undefined)}} error - The load failure.
   * @returns {boolean} Whether to show the resource as not found.
   */
  isNotFound(error) {
    return error.status === 404 || error.code === 'BAD_REQUEST';
  },

  /**
   * Build the message of a failed delete, adding the guidance when the integration is in use.
   *
   * @param {{message: string, code: (string|undefined)}} error - The delete failure.
   * @returns {string} The message to show.
   */
  deleteErrorMessage(error) {
    return error.code === IN_USE ? `${error.message}. ${IN_USE_GUIDANCE}` : error.message;
  },
};

export default IntegrationRules;
