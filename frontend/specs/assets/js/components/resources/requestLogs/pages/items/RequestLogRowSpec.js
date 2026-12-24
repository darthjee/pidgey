import React from 'react';
import RequestLogRow from '../../../../../../../../assets/js/components/resources/requestLogs/pages/items/RequestLogRow.jsx';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('RequestLogRow', () => {
  const render = (item) => renderedOutput(React.createElement(
    'table',
    null,
    React.createElement('tbody', null, React.createElement(RequestLogRow, { item })),
  ));

  it('links the integration slug to its detail page', () => {
    const row = render({
      id: 1,
      integrationId: 3,
      integrationSlug: 'invoices',
      to: 'user@example.com',
      status: 'sent',
      createdAt: '2026-12-20T10:00:00.000Z',
    });

    expect(row.containsAttribute('href', '#/integrations/3')).toBeTrue();
    expect(row.containsInOrder('invoices', 'user@example.com', 'Sent')).toBeTrue();
  });

  it('shows a deleted integration as plain text', () => {
    const row = render({
      id: 2,
      integrationId: null,
      integrationSlug: null,
      to: 'deleted@example.com',
      status: 'failed',
      createdAt: '2026-12-19T08:30:00.000Z',
    });

    expect(row.contains('Deleted integration')).toBeTrue();
    expect(row.contains('Failed')).toBeTrue();
  });
});
