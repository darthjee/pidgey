import ApiClient from './ApiClient.js';
import pickDefined from './pickDefined.js';

const COLLECTION_PATH = '/integrations.json';

/**
 * Build the path of one integration, or of one of its actions.
 *
 * @param {number|string} id - The integration id.
 * @param {string} [action] - The action segment (`enable`, `disable`); omitted for the item.
 * @returns {string} The request path.
 */
function itemPath(id, action) {
  return action === undefined
    ? `/integrations/${id}.json`
    : `/integrations/${id}/${action}.json`;
}

/**
 * HTTP client for the caller's organization integrations. A `401` is recovered (or ends the
 * session) by {@link ApiClient}, in which case the methods resolve to `undefined`.
 */
const IntegrationsClient = {
  /**
   * List the organization's integrations.
   *
   * @returns {Promise<(object[]|undefined)>} The integrations, in the API order; `undefined`
   *   when the session turned out to be expired.
   */
  async list() {
    const response = await ApiClient.getJson(COLLECTION_PATH);

    return response?.integrations;
  },

  /**
   * Fetch one integration.
   *
   * @param {number|string} id - The integration id.
   * @returns {Promise<{integration: object}>} The integration; `undefined` when the session
   *   turned out to be expired.
   */
  async get(id) {
    return ApiClient.getJson(itemPath(id));
  },

  /**
   * Create an integration (always enabled, with no SMTP connection). Only `name` and `slug`
   * are sent.
   *
   * @param {object} attributes - The integration attributes.
   * @param {string} [attributes.name] - The display name.
   * @param {string} [attributes.slug] - The stable public name.
   * @returns {Promise<{integration: object}>} The created integration; `undefined` when the
   *   session turned out to be expired.
   */
  async create({ name, slug } = {}) {
    return ApiClient.postJson(COLLECTION_PATH, pickDefined({ name, slug }));
  },

  /**
   * Rename one integration. Only `name` is sent: the slug can never change.
   *
   * @param {number|string} id - The integration id.
   * @param {object} attributes - The attributes to change.
   * @param {string} [attributes.name] - The new display name.
   * @returns {Promise<{integration: object}>} The updated integration; `undefined` when the
   *   session turned out to be expired.
   */
  async update(id, { name } = {}) {
    return ApiClient.patchJson(itemPath(id), pickDefined({ name }));
  },

  /**
   * Delete one integration, with its SMTP connections.
   *
   * @param {number|string} id - The integration id.
   * @returns {Promise<object>} The (empty) parsed response; `undefined` when the session
   *   turned out to be expired.
   */
  async remove(id) {
    return ApiClient.deleteJson(itemPath(id));
  },

  /**
   * Enable one integration. Sends no body.
   *
   * @param {number|string} id - The integration id.
   * @returns {Promise<{integration: object}>} The enabled integration; `undefined` when the
   *   session turned out to be expired.
   */
  async enable(id) {
    return ApiClient.postJson(itemPath(id, 'enable'));
  },

  /**
   * Disable one integration. Sends no body.
   *
   * @param {number|string} id - The integration id.
   * @returns {Promise<{integration: object}>} The disabled integration; `undefined` when the
   *   session turned out to be expired.
   */
  async disable(id) {
    return ApiClient.postJson(itemPath(id, 'disable'));
  },
};

export default IntegrationsClient;
