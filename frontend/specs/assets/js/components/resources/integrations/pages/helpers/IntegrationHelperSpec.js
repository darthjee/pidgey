import IntegrationHelper from '../../../../../../../../assets/js/components/resources/integrations/pages/helpers/IntegrationHelper.jsx';
import loadFixture from '../../../../../../../support/loadFixture.js';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('IntegrationHelper', () => {
  const noop = () => null;
  const handlers = {
    onNameChange: noop, onRename: noop, onEnable: noop, onDisable: noop, onDelete: noop,
  };
  const { integration } = loadFixture('integrations/item');
  const render = (state) => renderedOutput(IntegrationHelper.render({
    integration, name: 'Invoices', loading: false, loadError: null, notFound: false,
    fieldErrors: {}, actionError: null, ...state,
  }, handlers));

  it('shows a loading indicator', () => {
    expect(render({ loading: true }).contains('spinner-border')).toBeTrue();
  });

  it('shows Integration not found with a link to the list', () => {
    const page = render({ integration: null, notFound: true });

    expect(page.contains('Integration not found')).toBeTrue();
    expect(page.containsAttribute('href', '#/integrations')).toBeTrue();
  });

  it('shows the load error', () => {
    expect(render({ integration: null, loadError: 'Server error' }).contains('Server error')).toBeTrue();
  });

  it('shows nothing of the integration when there is none', () => {
    expect(render({ integration: null }).containsTag('h1')).toBeFalse();
  });

  it('shows the header, rename form and buttons in order', () => {
    const page = render({ actionError: 'Oops', fieldErrors: { name: 'Bad name' } });

    expect(page.containsInOrder('<h1>Invoices', 'invoices', 'Enabled', 'Oops', 'Bad name', 'Rename', 'Disable', 'Delete'))
      .toBeTrue();
    expect(page.contains('cannot send')).toBeFalse();
  });

  it('shows the cannot-send notice', () => {
    const page = render({ integration: { ...integration, enabled: false } });

    expect(page.containsInOrder('This integration cannot send', 'It is disabled.')).toBeTrue();
  });
});
