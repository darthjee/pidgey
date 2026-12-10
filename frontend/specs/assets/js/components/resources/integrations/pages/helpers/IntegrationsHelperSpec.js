import IntegrationsHelper from '../../../../../../../../assets/js/components/resources/integrations/pages/helpers/IntegrationsHelper.jsx';
import loadFixture from '../../../../../../../support/loadFixture.js';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('IntegrationsHelper', () => {
  const noop = () => () => null;
  const handlers = { onEnable: noop, onDisable: noop, onDelete: noop };
  const render = (state) => renderedOutput(IntegrationsHelper.render(
    { integrations: [], loading: false, loadError: null, listError: null, ...state },
    handlers,
  ));

  it('shows a loading indicator', () => {
    expect(render({ loading: true }).contains('spinner-border')).toBeTrue();
  });

  it('shows the load error', () => {
    expect(render({ loadError: 'Server error' }).contains('Server error')).toBeTrue();
  });

  it('shows the empty state and the New integration button', () => {
    const page = render({ integrations: loadFixture('integrations/emptyList').integrations });

    expect(page.contains('No integrations yet')).withContext('empty').toBeTrue();
    expect(page.containsAttribute('href', '#/integrations/new')).withContext('new').toBeTrue();
  });

  it('lists the integrations in order, with the list error', () => {
    const page = render({ ...loadFixture('integrations/list'), listError: 'Oops' });

    expect(page.containsInOrder('Oops', 'Default', 'Invoices', 'Newsletter')).toBeTrue();
    expect(page.containsAttribute('href', '#/integrations/3')).toBeTrue();
  });
});
