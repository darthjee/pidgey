import React from 'react';
import RequestLogs, { buildLoadEffect } from '../../../../../../../assets/js/components/resources/requestLogs/pages/RequestLogs.jsx';
import { renderedOutput } from '../../../../../../support/renderedOutput.js';

describe('RequestLogs', () => {
  it('renders the loading list', () => {
    expect(renderedOutput(React.createElement(RequestLogs)).contains('spinner-border')).toBeTrue();
  });

  it('loads on mount with the current filter and page', () => {
    const controller = jasmine.createSpyObj('controller', ['load']);

    buildLoadEffect(controller, 3, 2)();

    expect(controller.load).toHaveBeenCalledWith({ integrationId: 3, page: 2 });
  });
});
