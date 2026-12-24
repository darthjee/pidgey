import React from 'react';
import RequestLogStatusBadge from '../../../../../../../../assets/js/components/resources/requestLogs/pages/items/RequestLogStatusBadge.jsx';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('RequestLogStatusBadge', () => {
  const render = (status) => renderedOutput(React.createElement(RequestLogStatusBadge, { status }));

  it('shows Sent for a sent entry', () => {
    expect(render('sent').contains('Sent')).toBeTrue();
  });

  it('shows Failed for a failed entry', () => {
    expect(render('failed').contains('Failed')).toBeTrue();
  });
});
