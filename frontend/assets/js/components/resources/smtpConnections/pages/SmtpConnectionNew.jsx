import { useMemo } from 'react';
import Router from '../../../../utils/routing/Router.js';
import SmtpConnectionForm from './SmtpConnectionForm.jsx';

/**
 * SMTP connection create page (`#/integrations/:integrationId/smtp-connections/new`): the
 * shared form, with no id, for the integration taken from the route.
 *
 * @returns {React.ReactElement} The rendered create page.
 */
export default function SmtpConnectionNew() {
  const integrationId = useMemo(
    () => Router.extractParams(
      '/integrations/:integrationId/smtp-connections/new', globalThis.window?.location.hash,
    ).integrationId,
    [],
  );

  return <SmtpConnectionForm integrationId={integrationId} />;
}
