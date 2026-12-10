import IntegrationNewController from '../../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationNewController.js';
import ApiError from '../../../../../../../../assets/js/client/ApiError.js';
import loadFixture, { loadApiError } from '../../../../../../../support/loadFixture.js';

describe('IntegrationNewController', () => {
  let setFieldErrors;
  let setSubmitError;
  let setSubmitting;
  let client;
  let navigate;
  let controller;

  const fields = { name: '  Newsletter ', slug: 'newsletter' };

  beforeEach(() => {
    setFieldErrors = jasmine.createSpy('setFieldErrors');
    setSubmitError = jasmine.createSpy('setSubmitError');
    setSubmitting = jasmine.createSpy('setSubmitting');
    client = jasmine.createSpyObj('client', ['create']);
    navigate = jasmine.createSpy('navigate');
    controller = new IntegrationNewController({
      setFieldErrors, setSubmitError, setSubmitting, client, navigate,
    });
  });

  it('makes no call when a client-side rule fails', async () => {
    await controller.handleSubmit({ name: ' ', slug: 'Bad Slug' });

    expect(client.create).not.toHaveBeenCalled();
    expect(setFieldErrors).toHaveBeenCalledWith({ name: jasmine.any(String), slug: jasmine.any(String) });
  });

  it('creates with the trimmed name and goes to the new integration', async () => {
    client.create.and.resolveTo(loadFixture('integrations/created'));

    await controller.handleSubmit(fields);

    expect(client.create).toHaveBeenCalledWith({ name: 'Newsletter', slug: 'newsletter' });
    expect(navigate).toHaveBeenCalledWith('/integrations/7');
    expect(setSubmitting.calls.allArgs()).toEqual([[true], [false]]);
  });

  it('shows the API details on the field they name', async () => {
    client.create.and.rejectWith(loadApiError('integrations/validationFailed'));

    await controller.handleSubmit(fields);

    expect(setFieldErrors.calls.mostRecent().args).toEqual([
      { slug: 'slug is already used in this organization' },
    ]);
    expect(setSubmitError.calls.allArgs()).toEqual([[null]]);
  });

  it('shows unmatched details as a submit error', async () => {
    client.create.and.rejectWith(new ApiError(400, 'x', 'VALIDATION_FAILED', ['something else']));

    await controller.handleSubmit(fields);

    expect(setSubmitError.calls.mostRecent().args).toEqual(['something else']);
  });

  it('shows any other error as a submit error', async () => {
    client.create.and.rejectWith(new ApiError(500, 'Server error'));

    await controller.handleSubmit(fields);

    expect(setSubmitError).toHaveBeenCalledWith('Server error');
    expect(navigate).not.toHaveBeenCalled();
  });

  it('does not navigate when the session ended', async () => {
    client.create.and.resolveTo(undefined);

    await controller.handleSubmit(fields);

    expect(navigate).not.toHaveBeenCalled();
  });
});
