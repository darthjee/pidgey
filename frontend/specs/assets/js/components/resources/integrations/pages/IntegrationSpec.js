import Integration, { buildLoadEffect } from '../../../../../../../assets/js/components/resources/integrations/pages/Integration.jsx';
import IntegrationHelper from '../../../../../../../assets/js/components/resources/integrations/pages/helpers/IntegrationHelper.jsx';
import IntegrationController from '../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationController.js';
import { renderCapturingHandlers } from '../../../../../../support/renderCapturingHandlers.js';
import { installFakeWindow, uninstallFakeWindow } from '../../../../../../support/fakeWindow.js';

describe('Integration', () => {
  const prototype = IntegrationController.prototype;

  beforeEach(() => installFakeWindow({ location: { hash: '#/integrations/3' } }));
  afterEach(() => uninstallFakeWindow());

  it('loads the integration of the route', () => {
    const controller = jasmine.createSpyObj('controller', ['load']);

    buildLoadEffect(controller, '3')();

    expect(controller.load).toHaveBeenCalledWith('3');
  });

  it('delegates the actions to the controller with the route id', async () => {
    ['handleRename', 'handleEnable', 'handleDisable', 'handleDelete'].forEach(
      (name) => spyOn(prototype, name).and.resolveTo(),
    );
    const handlers = renderCapturingHandlers(Integration, IntegrationHelper);
    const event = { preventDefault: jasmine.createSpy('preventDefault') };

    await handlers.onRename(event);
    handlers.onEnable();
    handlers.onDisable();
    handlers.onDelete();

    expect(event.preventDefault).toHaveBeenCalled();
    expect(prototype.handleRename).toHaveBeenCalledWith('3', '');
    expect(prototype.handleEnable).toHaveBeenCalledWith('3');
    expect(prototype.handleDisable).toHaveBeenCalledWith('3');
    expect(prototype.handleDelete).toHaveBeenCalledWith('3');
    expect(() => handlers.onNameChange({ target: { value: 'x' } })).not.toThrow();
  });

  it('records the active connection reported by the connections section', () => {
    spyOn(prototype, 'setActiveConnection');
    const handlers = renderCapturingHandlers(Integration, IntegrationHelper);

    handlers.onActiveConnectionChange(13);

    expect(prototype.setActiveConnection).toHaveBeenCalledWith(13);
  });
});
