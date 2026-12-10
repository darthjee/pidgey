import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import AppHelper from '../../../../../assets/js/components/helpers/AppHelper.jsx';
import LoginModal from '../../../../../assets/js/components/common/loginModal/LoginModal.jsx';
import ModalRedirect from '../../../../../assets/js/components/common/ModalRedirect.jsx';
import ResetPasswordLanding from '../../../../../assets/js/components/resources/accounts/pages/ResetPasswordLanding.jsx';
import Organization from '../../../../../assets/js/components/resources/organization/pages/Organization.jsx';
import SmtpConnectionNew from '../../../../../assets/js/components/resources/smtpConnections/pages/SmtpConnectionNew.jsx';
import SmtpConnectionEdit from '../../../../../assets/js/components/resources/smtpConnections/pages/SmtpConnectionEdit.jsx';
import ApiTokens from '../../../../../assets/js/components/resources/apiTokens/pages/ApiTokens.jsx';
import ApiTokenNew from '../../../../../assets/js/components/resources/apiTokens/pages/ApiTokenNew.jsx';

import Integrations from '../../../../../assets/js/components/resources/integrations/pages/Integrations.jsx';
import IntegrationNew from '../../../../../assets/js/components/resources/integrations/pages/IntegrationNew.jsx';

import Integration from '../../../../../assets/js/components/resources/integrations/pages/Integration.jsx';

describe('AppHelper', () => {
  const markupFor = (page) => renderToStaticMarkup(
    React.createElement('div', null, AppHelper.render(page)),
  );

  const partsOf = (page) => {
    const [header, loginModal] = AppHelper.render(page).props.children;
    return { page: header.props.children, loginModal };
  };

  it('redirects the register key into the register-mode modal', () => {
    const { page } = partsOf('register');

    expect(page.type).toBe(ModalRedirect);
    expect(page.props.mode).toBe('register');
  });

  it('redirects the login key into the password-mode modal', () => {
    const { page } = partsOf('login');

    expect(page.type).toBe(ModalRedirect);
    expect(page.props.mode).toBe('password');
  });

  it('mounts the login modal alongside the header, route-independent', () => {
    expect(partsOf('home').loginModal.type).toBe(LoginModal);
    expect(partsOf('reset-password').loginModal.type).toBe(LoginModal);
  });

  it('renders the reset-password landing for the reset-password key', () => {
    expect(partsOf('reset-password').page.type).toBe(ResetPasswordLanding);
  });

  it('falls back to the home page for the removed recover key', () => {
    expect(markupFor('recover')).toContain('pidgey');
  });

  it('renders the admin users page for the admin-users key', () => {
    expect(markupFor('admin-users')).toContain('Admin Users');
  });

  it('renders the authorization requests page for the authorization-requests key', () => {
    expect(markupFor('authorization-requests')).toContain('Authorization Requests');
  });

  it('renders the API token pages for their keys', () => {
    expect(partsOf('api-tokens').page.type).withContext('list').toBe(ApiTokens);
    expect(partsOf('api-token-new').page.type).withContext('new').toBe(ApiTokenNew);
  });

  it('renders the SMTP connection pages for their keys', () => {
    expect(partsOf('smtp-connection-new').page.type).withContext('new').toBe(SmtpConnectionNew);
    expect(partsOf('smtp-connection-edit').page.type).withContext('edit').toBe(SmtpConnectionEdit);
  });

  it('falls back to the home page for the removed smtp-connections key', () => {
    expect(partsOf('smtp-connections').page.type).toBe(partsOf('home').page.type);
  });

  it('renders the integration pages for their keys', () => {
    expect(partsOf('integrations').page.type).withContext('list').toBe(Integrations);
    expect(partsOf('integration-new').page.type).withContext('new').toBe(IntegrationNew);
    expect(partsOf('integration').page.type).withContext('detail').toBe(Integration);
  });

  it('renders the organization page for the organization key', () => {
    expect(partsOf('organization').page.type).toBe(Organization);
  });

  it('renders the home page for the home key', () => {
    expect(markupFor('home')).toContain('pidgey');
  });

  it('falls back to the home page for an unknown key', () => {
    expect(markupFor('unknown')).toContain('pidgey');
  });

  it('always renders the header', () => {
    expect(markupFor('home')).toContain('navbar');
  });
});
