import IntegrationNew from '../../../../../../../assets/js/components/resources/integrations/pages/IntegrationNew.jsx';
import IntegrationNewHelper from '../../../../../../../assets/js/components/resources/integrations/pages/helpers/IntegrationNewHelper.jsx';
import IntegrationNewController from '../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationNewController.js';
import { renderCapturingHandlers } from '../../../../../../support/renderCapturingHandlers.js';

describe('IntegrationNew', () => {
  it('submits the fields, preventing default navigation', async () => {
    spyOn(IntegrationNewController.prototype, 'handleSubmit').and.resolveTo();
    const handlers = renderCapturingHandlers(IntegrationNew, IntegrationNewHelper);
    const event = { preventDefault: jasmine.createSpy('preventDefault') };

    await handlers.onSubmit(event);

    expect(event.preventDefault).toHaveBeenCalled();
    expect(IntegrationNewController.prototype.handleSubmit).toHaveBeenCalledWith({ name: '', slug: '' });
  });

  it('keeps field changes local', () => {
    const handlers = renderCapturingHandlers(IntegrationNew, IntegrationNewHelper);

    expect(() => handlers.onNameChange({ target: { value: 'a' } })).not.toThrow();
    expect(() => handlers.onSlugChange({ target: { value: 'a' } })).not.toThrow();
  });
});
