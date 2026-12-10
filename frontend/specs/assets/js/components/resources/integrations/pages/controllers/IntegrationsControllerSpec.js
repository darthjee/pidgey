import IntegrationsController from '../../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationsController.js';
import {
  DELETE_CONFIRM_MESSAGE, DISABLE_CONFIRM_MESSAGE, IN_USE_GUIDANCE, MISSING_MESSAGE,
} from '../../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationRules.js';
import ApiError from '../../../../../../../../assets/js/client/ApiError.js';
import loadFixture, { loadApiError } from '../../../../../../../support/loadFixture.js';
import { installFakeWindow, uninstallFakeWindow } from '../../../../../../../support/fakeWindow.js';

describe('IntegrationsController', () => {
  let integrations;
  let setIntegrations;
  let setLoadState;
  let setListError;
  let client;
  let confirm;
  let controller;

  const { integrations: listed } = loadFixture('integrations/list');
  const invoices = listed[1];

  beforeEach(() => {
    integrations = listed;
    setIntegrations = jasmine.createSpy('setIntegrations').and.callFake((value) => {
      integrations = typeof value === 'function' ? value(integrations) : value;
    });
    setLoadState = jasmine.createSpy('setLoadState');
    setListError = jasmine.createSpy('setListError');
    client = jasmine.createSpyObj('client', ['list', 'enable', 'disable', 'remove']);
    client.list.and.resolveTo(listed);
    confirm = jasmine.createSpy('confirm').and.returnValue(true);
    controller = new IntegrationsController({
      setIntegrations, setLoadState, setListError, client, confirm,
    });
  });

  describe('#load', () => {
    it('stores the integrations, in the API order', async () => {
      await controller.load();

      expect(setIntegrations).toHaveBeenCalledWith(listed);
      expect(setLoadState).toHaveBeenCalledWith({ loading: false, loadError: null });
    });

    it('stores the load error on failure', async () => {
      client.list.and.rejectWith(new ApiError(500, 'Server error'));

      await controller.load();

      expect(setLoadState).toHaveBeenCalledWith({ loading: false, loadError: 'Server error' });
    });

    it('stays idle when the session ended', async () => {
      client.list.and.resolveTo(undefined);

      await controller.load();

      expect(setIntegrations).not.toHaveBeenCalled();
    });
  });

  describe('#handleDisable', () => {
    it('confirms, warning about linked tokens, and replaces the row', async () => {
      client.disable.and.resolveTo(loadFixture('integrations/disabled'));

      await controller.handleDisable(3);

      expect(confirm).toHaveBeenCalledWith(DISABLE_CONFIRM_MESSAGE);
      expect(DISABLE_CONFIRM_MESSAGE).toContain('409 NO_SMTP_CONNECTION');
      expect(client.disable).toHaveBeenCalledWith(3);
      expect(integrations.map((item) => item.enabled)).toEqual([true, false, true]);
    });

    it('sends nothing when declined', async () => {
      confirm.and.returnValue(false);

      await controller.handleDisable(3);

      expect(client.disable).not.toHaveBeenCalled();
    });

    it('shows an error on the list', async () => {
      client.disable.and.rejectWith(new ApiError(500, 'Server error'));

      await controller.handleDisable(3);

      expect(setListError).toHaveBeenCalledWith('Server error');
    });
  });

  describe('#handleEnable', () => {
    it('replaces the row without confirmation', async () => {
      integrations = [loadFixture('integrations/disabled').integration];
      client.enable.and.resolveTo(loadFixture('integrations/item'));

      await controller.handleEnable(3);

      expect(confirm).not.toHaveBeenCalled();
      expect(integrations[0].enabled).toBeTrue();
    });

    it('changes nothing when the session ended', async () => {
      client.enable.and.resolveTo(undefined);

      await controller.handleEnable(3);

      expect(setIntegrations).not.toHaveBeenCalled();
    });
  });

  describe('#handleDelete', () => {
    it('confirms that the connections go too and removes the row', async () => {
      client.remove.and.resolveTo({});

      await controller.handleDelete(invoices);

      expect(confirm).toHaveBeenCalledWith(DELETE_CONFIRM_MESSAGE);
      expect(DELETE_CONFIRM_MESSAGE).toContain('SMTP connections are deleted');
      expect(DELETE_CONFIRM_MESSAGE).toContain('cannot be undone');
      expect(client.remove).toHaveBeenCalledWith(3);
      expect(integrations.map((item) => item.id)).toEqual([1, 7]);
    });

    it('sends nothing when declined', async () => {
      confirm.and.returnValue(false);

      await controller.handleDelete(invoices);

      expect(client.remove).not.toHaveBeenCalled();
    });

    it('shows the in-use message with guidance and keeps the row', async () => {
      client.remove.and.rejectWith(loadApiError('integrations/inUse'));

      await controller.handleDelete(invoices);

      expect(setListError).toHaveBeenCalledWith(
        `The integration is linked to active API tokens. ${IN_USE_GUIDANCE}`,
      );
      expect(setIntegrations).not.toHaveBeenCalled();
    });

    it('reloads and says it no longer exists on a 404', async () => {
      client.remove.and.rejectWith(loadApiError('integrations/notFound'));

      await controller.handleDelete(invoices);

      expect(client.list).toHaveBeenCalled();
      expect(setListError.calls.mostRecent().args).toEqual([MISSING_MESSAGE]);
    });

    it('changes nothing when the session ended', async () => {
      client.remove.and.resolveTo(undefined);

      await controller.handleDelete(invoices);

      expect(setIntegrations).not.toHaveBeenCalled();
    });
  });

  describe('default confirm', () => {
    afterEach(() => uninstallFakeWindow());

    it('defaults to window.confirm', async () => {
      const fakeConfirm = jasmine.createSpy('confirm').and.returnValue(false);
      installFakeWindow({ confirm: fakeConfirm });
      const defaulted = new IntegrationsController({ setIntegrations, setLoadState, setListError, client });

      await defaulted.handleDelete(invoices);

      expect(fakeConfirm).toHaveBeenCalledWith(DELETE_CONFIRM_MESSAGE);
    });
  });
});
