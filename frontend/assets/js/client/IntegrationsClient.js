import ApiClient from './ApiClient.js';

const COLLECTION_PATH = '/integrations.json';

/**
 * HTTP client for the caller's organization integrations (read-only). A `401` is recovered (or
 * ends the session) by {@link ApiClient}, in which case the methods resolve to `undefined`.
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
};

export default IntegrationsClient;
