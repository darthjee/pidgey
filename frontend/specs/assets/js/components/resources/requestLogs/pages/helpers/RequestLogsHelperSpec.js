import RequestLogsHelper from '../../../../../../../../assets/js/components/resources/requestLogs/pages/helpers/RequestLogsHelper.jsx';
import loadFixture from '../../../../../../../support/loadFixture.js';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('RequestLogsHelper', () => {
  const render = (state) => renderedOutput(RequestLogsHelper.render({
    requestLogs: [],
    pagination: {
      page: 1, perPage: 20, totalCount: 0, totalPages: 0,
    },
    integrationIdFilter: undefined,
    loading: false,
    loadError: null,
    ...state,
  }));

  it('shows a loading indicator', () => {
    expect(render({ loading: true }).contains('spinner-border')).toBeTrue();
  });

  it('shows the load error', () => {
    expect(render({ loadError: 'Server error' }).contains('Server error')).toBeTrue();
  });

  it('shows the unfiltered empty state', () => {
    expect(render({}).contains('No request log entries yet.')).toBeTrue();
  });

  it('shows the filtered empty state', () => {
    const page = render({ integrationIdFilter: 3 });

    expect(page.contains('No request log entries match this filter.')).toBeTrue();
  });

  it('lists the entries, including a deleted integration', () => {
    const page = render(loadFixture('requestLogs/list'));

    expect(page.contains('invoices')).toBeTrue();
    expect(page.contains('user@example.com')).toBeTrue();
    expect(page.contains('Deleted integration')).toBeTrue();
    expect(page.containsAttribute('href', '#/integrations/3')).toBeTrue();
  });
});
