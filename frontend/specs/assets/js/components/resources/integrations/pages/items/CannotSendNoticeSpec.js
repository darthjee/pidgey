import React from 'react';
import CannotSendNotice from '../../../../../../../../assets/js/components/resources/integrations/pages/items/CannotSendNotice.jsx';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('CannotSendNotice', () => {
  const render = (enabled, activeSmtpConnectionId) => renderedOutput(React.createElement(
    CannotSendNotice,
    { integration: { enabled, activeSmtpConnectionId } },
  ));

  it('renders nothing when the integration can send', () => {
    expect(render(true, 12).isEmpty()).toBeTrue();
  });

  it('says it is disabled', () => {
    const notice = render(false, 12);

    expect(notice.contains('It is disabled.')).toBeTrue();
    expect(notice.contains('no active SMTP connection')).toBeFalse();
  });

  it('says it has no active connection', () => {
    const notice = render(true, null);

    expect(notice.contains('no active SMTP connection')).toBeTrue();
    expect(notice.contains('It is disabled.')).toBeFalse();
  });

  it('lists both reasons', () => {
    expect(render(false, null).containsInOrder('It is disabled.', 'no active SMTP connection')).toBeTrue();
  });
});
