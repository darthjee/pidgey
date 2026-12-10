import IntegrationController from '../../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationController.js';
import {
  DELETE_CONFIRM_MESSAGE, DISABLE_CONFIRM_MESSAGE, IN_USE_GUIDANCE,
} from '../../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationRules.js';
import ApiClient from '../../../../../../../../assets/js/client/ApiClient.js';
import ApiError from '../../../../../../../../assets/js/client/ApiError.js';
import loadFixture, { loadApiError } from '../../../../../../../support/loadFixture.js';

describe('IntegrationController', () => {
  let integration;
  let setters;
  let client;
  let confirm;
  let navigate;
  let controller;

  const item = loadFixture('integrations/item');

  beforeEach(() => {
    integration = item.integration;
    setters = {
      setIntegration: jasmine.createSpy('setIntegration').and.callFake((value) => {
        integration = typeof value === 'function' ? value(integration) : value;
      }),
      setName: jasmine.createSpy('setName'),
      setLoadState: jasmine.createSpy('setLoadState'),
      setFieldErrors: jasmine.createSpy('setFieldErrors'),
      setActionError: jasmine.createSpy('setActionError'),
    };
    client = jasmine.createSpyObj('client', ['get', 'update', 'enable', 'disable', 'remove']);
    confirm = jasmine.createSpy('confirm').and.returnValue(true);
    navigate = jasmine.createSpy('navigate');
    controller = new IntegrationController({ ...setters, client, confirm, navigate });
  });

  describe('#load', () => {
    it('shows the integration and fills the rename input', async () => {
      client.get.and.resolveTo(item);

      await controller.load('3');

      expect(client.get).toHaveBeenCalledWith('3');
      expect(setters.setName).toHaveBeenCalledWith('Invoices');
      expect(setters.setLoadState).toHaveBeenCalledWith({ loading: false, loadError: null, notFound: false });
    });

    [
      ['a 404', loadApiError('integrations/notFound')],
      ['a malformed id', new ApiError(400, 'Validation failed (numeric string is expected)', 'BAD_REQUEST')],
    ].forEach(([label, error]) => {
      it(`marks ${label} as not found`, async () => {
        client.get.and.rejectWith(error);

        await controller.load('x');

        expect(setters.setLoadState).toHaveBeenCalledWith({ loading: false, loadError: null, notFound: true });
      });
    });

    it('stores other errors', async () => {
      client.get.and.rejectWith(new ApiError(500, 'Server error'));

      await controller.load('3');

      expect(setters.setLoadState).toHaveBeenCalledWith(
        { loading: false, loadError: 'Server error', notFound: false },
      );
    });
  });

  describe('#handleRename', () => {
    it('sends only the trimmed name, never the slug', async () => {
      spyOn(ApiClient, 'patchJson').and.resolveTo({ integration: { ...item.integration, name: 'Receipts' } });
      const real = new IntegrationController(setters);

      await real.handleRename('3', '  Receipts ');

      expect(ApiClient.patchJson).toHaveBeenCalledWith('/integrations/3.json', { name: 'Receipts' });
      expect(integration.name).toBe('Receipts');
      expect(setters.setName).toHaveBeenCalledWith('Receipts');
    });

    it('sends nothing for a blank name', async () => {
      await controller.handleRename('3', '  ');

      expect(client.update).not.toHaveBeenCalled();
      expect(setters.setFieldErrors).toHaveBeenCalledWith({ name: 'Name is required' });
    });

    it('shows the 400 details on the name field', async () => {
      client.update.and.rejectWith(new ApiError(400, 'x', 'VALIDATION_FAILED', ['name should not be empty']));

      await controller.handleRename('3', 'a');

      expect(setters.setFieldErrors.calls.mostRecent().args).toEqual([{ name: 'name should not be empty' }]);
    });

    it('shows other errors on the page', async () => {
      client.update.and.rejectWith(new ApiError(500, 'Server error'));

      await controller.handleRename('3', 'a');

      expect(setters.setActionError).toHaveBeenCalledWith('Server error');
    });

    it('changes nothing when the session ended', async () => {
      client.update.and.resolveTo(undefined);

      await controller.handleRename('3', 'a');

      expect(setters.setIntegration).not.toHaveBeenCalled();
    });
  });

  describe('enable and disable', () => {
    it('confirms disabling and shows the returned item', async () => {
      client.disable.and.resolveTo(loadFixture('integrations/disabled'));

      await controller.handleDisable('3');

      expect(confirm).toHaveBeenCalledWith(DISABLE_CONFIRM_MESSAGE);
      expect(integration.enabled).toBeFalse();
    });

    it('sends nothing when disabling is declined', async () => {
      confirm.and.returnValue(false);

      await controller.handleDisable('3');

      expect(client.disable).not.toHaveBeenCalled();
    });

    it('enables without confirmation and shows the returned item', async () => {
      integration = loadFixture('integrations/disabled').integration;
      client.enable.and.resolveTo(item);

      await controller.handleEnable('3');

      expect(confirm).not.toHaveBeenCalled();
      expect(integration.enabled).toBeTrue();
    });

    it('shows an error', async () => {
      client.enable.and.rejectWith(new ApiError(500, 'Server error'));

      await controller.handleEnable('3');

      expect(setters.setActionError).toHaveBeenCalledWith('Server error');
    });
  });

  describe('#handleDelete', () => {
    it('confirms and goes to the list on 204', async () => {
      client.remove.and.resolveTo({});

      await controller.handleDelete('3');

      expect(confirm).toHaveBeenCalledWith(DELETE_CONFIRM_MESSAGE);
      expect(navigate).toHaveBeenCalledWith('/integrations');
    });

    it('sends nothing when declined', async () => {
      confirm.and.returnValue(false);

      await controller.handleDelete('3');

      expect(client.remove).not.toHaveBeenCalled();
    });

    it('stays on the page with the guidance on 409', async () => {
      client.remove.and.rejectWith(loadApiError('integrations/inUse'));

      await controller.handleDelete('3');

      expect(setters.setActionError).toHaveBeenCalledWith(
        `The integration is linked to active API tokens. ${IN_USE_GUIDANCE}`,
      );
      expect(navigate).not.toHaveBeenCalled();
    });

    it('goes to the list with the notice on 404', async () => {
      client.remove.and.rejectWith(loadApiError('integrations/notFound'));

      await controller.handleDelete('3');

      expect(navigate).toHaveBeenCalledWith('/integrations?missing=1');
    });
  });

  describe('#setActiveConnection', () => {
    it('patches the active connection of the shown item', () => {
      controller.setActiveConnection(null);

      expect(integration).toEqual({ ...item.integration, activeSmtpConnectionId: null });
    });

    it('does nothing before the integration is loaded', () => {
      integration = null;

      controller.setActiveConnection(4);

      expect(integration).toBeNull();
    });
  });
});
