import React from 'react';
import Integrations, { buildLoadEffect } from '../../../../../../../assets/js/components/resources/integrations/pages/Integrations.jsx';
import IntegrationsHelper from '../../../../../../../assets/js/components/resources/integrations/pages/helpers/IntegrationsHelper.jsx';
import IntegrationsController from '../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationsController.js';
import { renderCapturingHandlers } from '../../../../../../support/renderCapturingHandlers.js';
import { renderedOutput } from '../../../../../../support/renderedOutput.js';

describe('Integrations', () => {
  it('renders the loading list', () => {
    expect(renderedOutput(React.createElement(Integrations)).contains('spinner-border')).toBeTrue();
  });

  it('loads on mount', () => {
    const controller = jasmine.createSpyObj('controller', ['load']);

    buildLoadEffect(controller)();

    expect(controller.load).toHaveBeenCalled();
  });

  it('delegates the row actions to the controller', () => {
    const prototype = IntegrationsController.prototype;
    ['handleEnable', 'handleDisable', 'handleDelete'].forEach((name) => spyOn(prototype, name).and.resolveTo());
    const handlers = renderCapturingHandlers(Integrations, IntegrationsHelper);

    handlers.onEnable(3)();
    handlers.onDisable(4)();
    handlers.onDelete({ id: 5 })();

    expect(prototype.handleEnable).toHaveBeenCalledWith(3);
    expect(prototype.handleDisable).toHaveBeenCalledWith(4);
    expect(prototype.handleDelete).toHaveBeenCalledWith({ id: 5 });
  });
});
