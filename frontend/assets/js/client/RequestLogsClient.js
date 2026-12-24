import ApiClient from './ApiClient.js';
import pickDefined from './pickDefined.js';

const SEARCH_PATH = '/integration-request-logs/search.json';

/**
 * HTTP client for the caller's organization integration request log. A `401` is recovered (or
 * ends the session) by {@link ApiClient}, in which case the methods resolve to `undefined`.
 */
const RequestLogsClient = {
  /**
   * Search the organization's integration request log entries, newest first.
   *
   * @param {object} [filters] - The search filters.
   * @param {number|string} [filters.integrationId] - Only entries for this integration.
   * @param {number} [filters.page] - The page to fetch (1-based).
   * @param {number} [filters.perPage] - The page size.
   * @returns {Promise<{requestLogs: object[], pagination: object}>} The matching entries and
   *   pagination metadata; `undefined` when the session turned out to be expired.
   */
  async search({ integrationId, page, perPage } = {}) {
    return ApiClient.postJson(SEARCH_PATH, pickDefined({ integrationId, page, perPage }));
  },
};

export default RequestLogsClient;
