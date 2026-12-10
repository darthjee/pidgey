import IntegrationNewHelper from '../../../../../../../../assets/js/components/resources/integrations/pages/helpers/IntegrationNewHelper.jsx';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('IntegrationNewHelper', () => {
  const noop = () => null;
  const handlers = { onSubmit: noop, onNameChange: noop, onSlugChange: noop };
  const render = (state) => renderedOutput(IntegrationNewHelper.render(
    { name: '', slug: '', fieldErrors: {}, submitError: null, submitting: false, ...state },
    handlers,
  ));

  it('states the slug format and that it cannot be changed', () => {
    const page = render({});

    expect(page.contains('1 to 64 characters')).withContext('format').toBeTrue();
    expect(page.contains('cannot be changed after creation')).withContext('immutable').toBeTrue();
  });

  it('shows the field and submit errors', () => {
    const page = render({ fieldErrors: { slug: 'slug taken' }, submitError: 'Server error' });

    expect(page.contains('slug taken')).withContext('field').toBeTrue();
    expect(page.contains('Server error')).withContext('submit').toBeTrue();
  });

  it('links Cancel to the list', () => {
    expect(render({}).containsAttribute('href', '#/integrations')).toBeTrue();
  });
});
