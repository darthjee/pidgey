import RequestLogsClient from '../../../../../client/RequestLogsClient.js';

const CLAMP_PAGE = 1;

/**
 * Controller for the request log list page: loads the organization's integration request log
 * entries, clamping back to page 1 when the requested page turns out to be past the last one.
 * A `401` is recovered (or ends the session) by `ApiClient`, in which case `load` leaves every
 * piece of state untouched — `ApiClient` already opened the login modal itself.
 */
export default class RequestLogsController {
  /**
   * Create a request log list controller.
   *
   * @param {object} options - Controller dependencies.
   * @param {Function} options.setRequestLogs - React state setter for the listed entries.
   * @param {Function} options.setPagination - React state setter for the pagination metadata.
   * @param {Function} options.setLoadState - React state setter for the load state,
   *   `{ loading: boolean, loadError: (string|null) }`.
   * @param {typeof RequestLogsClient} [options.client] - HTTP client override, for
   *   testability.
   */
  constructor({
    setRequestLogs, setPagination, setLoadState, client = RequestLogsClient,
  }) {
    this.setRequestLogs = setRequestLogs;
    this.setPagination = setPagination;
    this.setLoadState = setLoadState;
    this.client = client;
  }

  /**
   * Load one page of the organization's request log entries, or store the load error on
   * failure. When the requested page turns out to be past the last page (and there is at least
   * one result page), re-loads page 1 instead of rendering the out-of-range result. When the
   * session ended (`undefined` result), the screen is left idle, without an error.
   *
   * @param {object} [filters] - The search filters.
   * @param {number|string} [filters.integrationId] - Only entries for this integration.
   * @param {number} [filters.page] - The page to fetch (1-based).
   * @returns {Promise<void>} Resolves once the load (and any clamping re-load) finishes.
   */
  async load({ integrationId, page } = {}) {
    try {
      const response = await this.client.search({ integrationId, page });

      if (!response) {
        return;
      }

      if (this.#isPastLastPage(response.pagination)) {
        await this.load({ integrationId, page: CLAMP_PAGE });
        return;
      }

      this.setRequestLogs(response.requestLogs);
      this.setPagination(response.pagination);
      this.setLoadState({ loading: false, loadError: null });
    } catch (error) {
      this.setLoadState({ loading: false, loadError: error.message });
    }
  }

  #isPastLastPage(pagination) {
    return pagination.totalPages > 0 && pagination.page > pagination.totalPages;
  }
}
