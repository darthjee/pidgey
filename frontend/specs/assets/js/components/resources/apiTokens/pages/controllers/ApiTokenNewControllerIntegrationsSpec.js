import ApiTokenNewController from '../../../../../../../../assets/js/components/resources/apiTokens/pages/controllers/ApiTokenNewController.js';
import ApiError from '../../../../../../../../assets/js/client/ApiError.js';
import loadFixture from '../../../../../../../support/loadFixture.js';

describe('ApiTokenNewController integrations', () => {
  let setters;
  let integrationsClient;
  let controller;

  beforeEach(() => {
    setters = {
      setIntegrations: jasmine.createSpy('setIntegrations'),
      setIntegrationIds: jasmine.createSpy('setIntegrationIds'),
      setLoadState: jasmine.createSpy('setLoadState'),
    };
    integrationsClient = jasmine.createSpyObj('integrationsClient', ['list']);
    controller = new ApiTokenNewController({ ...setters, integrationsClient });
  });

  describe('#load', () => {
    const { integrations } = loadFixture('integrations/list');

    it('stores the integrations, selecting none when there are several', async () => {
      integrationsClient.list.and.resolveTo(integrations);

      await controller.load();

      expect(setters.setIntegrations).toHaveBeenCalledWith(integrations);
      expect(setters.setIntegrationIds).toHaveBeenCalledWith([]);
      expect(setters.setLoadState).toHaveBeenCalledWith({ loading: false, loadError: null });
    });

    it('preselects the only integration', async () => {
      integrationsClient.list.and.resolveTo([integrations[0]]);

      await controller.load();

      expect(setters.setIntegrationIds).toHaveBeenCalledWith([1]);
    });

    it('selects nothing when there is no integration', async () => {
      integrationsClient.list.and.resolveTo([]);

      await controller.load();

      expect(setters.setIntegrations).toHaveBeenCalledWith([]);
      expect(setters.setIntegrationIds).toHaveBeenCalledWith([]);
    });

    it('stores the load error', async () => {
      integrationsClient.list.and.rejectWith(new ApiError(500, 'Server error'));

      await controller.load();

      expect(setters.setLoadState).toHaveBeenCalledWith({ loading: false, loadError: 'Server error' });
      expect(setters.setIntegrations).not.toHaveBeenCalled();
    });

    it('stores nothing when the session ended', async () => {
      integrationsClient.list.and.resolveTo(undefined);

      await controller.load();

      expect(setters.setIntegrations).not.toHaveBeenCalled();
      expect(setters.setIntegrationIds).not.toHaveBeenCalled();
      expect(setters.setLoadState).toHaveBeenCalledWith({ loading: false, loadError: null });
    });
  });

  describe('#toggleIntegration', () => {
    const applyUpdater = (current) => setters.setIntegrationIds.calls.mostRecent().args[0](current);

    it('unselects a selected integration', () => {
      controller.toggleIntegration(3);

      expect(applyUpdater([3, 7])).toEqual([7]);
    });

    it('selects an unselected integration', () => {
      controller.toggleIntegration(3);

      expect(applyUpdater([7])).toEqual([7, 3]);
    });
  });
});
