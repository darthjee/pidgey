import React from 'react';
import IntegrationStateBadge from '../../../../../../../../assets/js/components/resources/integrations/pages/items/IntegrationStateBadge.jsx';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('IntegrationStateBadge', () => {
  const render = (enabled) => renderedOutput(React.createElement(IntegrationStateBadge, { enabled }));

  it('shows the state', () => {
    expect(render(true).contains('Enabled')).toBeTrue();
    expect(render(false).contains('Disabled')).toBeTrue();
  });
});
