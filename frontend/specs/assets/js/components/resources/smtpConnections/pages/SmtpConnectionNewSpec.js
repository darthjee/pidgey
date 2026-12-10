import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import SmtpConnectionNew from '../../../../../../../assets/js/components/resources/smtpConnections/pages/SmtpConnectionNew.jsx';
import SmtpConnectionFormHelper from '../../../../../../../assets/js/components/resources/smtpConnections/pages/helpers/SmtpConnectionFormHelper.jsx';
import { installFakeWindow, uninstallFakeWindow } from '../../../../../../support/fakeWindow.js';

describe('SmtpConnectionNew', () => {
  afterEach(() => uninstallFakeWindow());

  it('renders the form in create mode for the route integration', () => {
    installFakeWindow({ location: { hash: '#/integrations/3/smtp-connections/new' } });
    spyOn(SmtpConnectionFormHelper, 'render').and.returnValue(React.createElement('div'));

    renderToStaticMarkup(React.createElement(SmtpConnectionNew));

    expect(SmtpConnectionFormHelper.render).toHaveBeenCalledWith(
      jasmine.objectContaining({ mode: 'create', integrationId: '3' }),
      jasmine.any(Object),
    );
  });
});
