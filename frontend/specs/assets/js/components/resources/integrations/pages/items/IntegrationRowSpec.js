import React from 'react';
import IntegrationRow from '../../../../../../../../assets/js/components/resources/integrations/pages/items/IntegrationRow.jsx';
import loadFixture from '../../../../../../../support/loadFixture.js';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('IntegrationRow', () => {
  const render = (fixture, changes = {}) => renderedOutput(React.createElement(
    'table',
    null,
    React.createElement('tbody', null, React.createElement(IntegrationRow, {
      integration: { ...loadFixture(fixture).integration, ...changes },
    })),
  ));

  it('shows a sending integration without a warning', () => {
    const row = render('integrations/item');

    expect(row.containsInOrder('Invoices', 'invoices', 'Enabled', 'Yes', 'Disable', 'Delete')).toBeTrue();
    expect(row.contains('Cannot send')).toBeFalse();
  });

  it('says a disabled integration cannot send and offers Enable', () => {
    const row = render('integrations/disabled');

    expect(row.containsInOrder('Disabled', 'Cannot send', 'Enable')).toBeTrue();
  });

  it('says an integration with no active connection cannot send', () => {
    const row = render('integrations/created');

    expect(row.containsInOrder('Enabled', 'Cannot send', 'None')).toBeTrue();
  });
});
