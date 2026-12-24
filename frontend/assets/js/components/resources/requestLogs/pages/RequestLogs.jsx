import { useEffect, useMemo, useState } from 'react';
import RequestLogsController from './controllers/RequestLogsController.js';
import RequestLogsHelper from './helpers/RequestLogsHelper.jsx';

const INITIAL_REQUEST_LOGS = [];
const INITIAL_PAGINATION = {
  page: 1, perPage: 20, totalCount: 0, totalPages: 0,
};
const INITIAL_LOAD_STATE = { loading: true, loadError: null };
const INITIAL_PAGE = 1;
const INITIAL_INTEGRATION_ID_FILTER = undefined;

/**
 * Build the load effect: triggers `controller.load()` for the current filter and page.
 * Extracted as a plain function so it can be exercised directly in tests without a React
 * renderer.
 *
 * @param {RequestLogsController} controller - The page's controller.
 * @param {(number|string|undefined)} integrationIdFilter - The current integration filter.
 * @param {number} page - The current page.
 * @returns {Function} Effect callback.
 */
export function buildLoadEffect(controller, integrationIdFilter, page) {
  return () => {
    controller.load({ integrationId: integrationIdFilter, page });
  };
}

/**
 * Request log page: lists the organization's integration request log entries, newest first.
 * Open to any logged-in, approved user; a `401` is handled by `ApiClient`.
 *
 * @returns {React.ReactElement} The rendered request log page.
 */
export default function RequestLogs() {
  const [requestLogs, setRequestLogs] = useState(INITIAL_REQUEST_LOGS);
  const [pagination, setPagination] = useState(INITIAL_PAGINATION);
  const [integrationIdFilter, setIntegrationIdFilter] = useState(INITIAL_INTEGRATION_ID_FILTER);
  const [page, setPage] = useState(INITIAL_PAGE);
  const [loadState, setLoadState] = useState(INITIAL_LOAD_STATE);

  const controller = useMemo(
    () => new RequestLogsController({ setRequestLogs, setPagination, setLoadState }),
    [],
  );

  useEffect(
    () => buildLoadEffect(controller, integrationIdFilter, page)(),
    [controller, integrationIdFilter, page],
  );

  return RequestLogsHelper.render(
    {
      requestLogs, pagination, integrationIdFilter, ...loadState,
    },
    {
      onFilterChange: (newFilter) => {
        setIntegrationIdFilter(newFilter);
        setPage(1);
      },
      onPrevious: () => setPage(pagination.page - 1),
      onNext: () => setPage(pagination.page + 1),
    },
  );
}
