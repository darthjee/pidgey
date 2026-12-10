import { useMemo, useState } from 'react';
import IntegrationNewController from './controllers/IntegrationNewController.js';
import IntegrationNewHelper from './helpers/IntegrationNewHelper.jsx';

/**
 * Integration create page (`#/integrations/new`): the Name and Slug form; once created, the
 * user is sent to the new integration.
 *
 * @returns {React.ReactElement} The rendered create page.
 */
export default function IntegrationNew() {
  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [submitError, setSubmitError] = useState(null);
  const [submitting, setSubmitting] = useState(false);

  const controller = useMemo(
    () => new IntegrationNewController({ setFieldErrors, setSubmitError, setSubmitting }),
    [],
  );

  const onSubmit = (event) => {
    event.preventDefault();
    return controller.handleSubmit({ name, slug });
  };

  return IntegrationNewHelper.render(
    { name, slug, fieldErrors, submitError, submitting },
    {
      onSubmit,
      onNameChange: (event) => setName(event.target.value),
      onSlugChange: (event) => setSlug(event.target.value),
    },
  );
}
