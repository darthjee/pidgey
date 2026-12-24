import RequestLogsController from '../../../../../../../../assets/js/components/resources/requestLogs/pages/controllers/RequestLogsController.js';
import ApiError from '../../../../../../../../assets/js/client/ApiError.js';
import loadFixture from '../../../../../../../support/loadFixture.js';

describe('RequestLogsController', () => {
  let setRequestLogs;
  let setPagination;
  let setLoadState;
  let client;
  let controller;

  const { requestLogs: listed, pagination } = loadFixture('requestLogs/list');

  beforeEach(() => {
    setRequestLogs = jasmine.createSpy('setRequestLogs');
    setPagination = jasmine.createSpy('setPagination');
    setLoadState = jasmine.createSpy('setLoadState');
    client = jasmine.createSpyObj('client', ['search']);
    client.search.and.resolveTo({ requestLogs: listed, pagination });
    controller = new RequestLogsController({
      setRequestLogs, setPagination, setLoadState, client,
    });
  });

  describe('#load', () => {
    it('stores the entries and pagination', async () => {
      await controller.load({ integrationId: 3, page: 1 });

      expect(client.search).toHaveBeenCalledWith({ integrationId: 3, page: 1 });
      expect(setRequestLogs).toHaveBeenCalledWith(listed);
      expect(setPagination).toHaveBeenCalledWith(pagination);
      expect(setLoadState).toHaveBeenCalledWith({ loading: false, loadError: null });
    });

    it('stores the load error on failure', async () => {
      client.search.and.rejectWith(new ApiError(500, 'Server error'));

      await controller.load({ page: 1 });

      expect(setLoadState).toHaveBeenCalledWith({ loading: false, loadError: 'Server error' });
    });

    it('stays idle when the session ended', async () => {
      client.search.and.resolveTo(undefined);

      await controller.load({ page: 1 });

      expect(setRequestLogs).not.toHaveBeenCalled();
      expect(setPagination).not.toHaveBeenCalled();
      expect(setLoadState).not.toHaveBeenCalled();
    });

    it('clamps back to page 1 when the requested page is past the last page', async () => {
      const outOfRange = {
        requestLogs: [],
        pagination: {
          page: 5, perPage: 20, totalCount: 2, totalPages: 1,
        },
      };
      const firstPage = { requestLogs: listed, pagination: { ...pagination, page: 1 } };
      client.search.and.callFake(
        ({ page }) => Promise.resolve(page === 5 ? outOfRange : firstPage),
      );

      await controller.load({ integrationId: 3, page: 5 });

      expect(client.search).toHaveBeenCalledWith({ integrationId: 3, page: 5 });
      expect(client.search).toHaveBeenCalledWith({ integrationId: 3, page: 1 });
      expect(setRequestLogs).toHaveBeenCalledWith(listed);
      expect(setPagination).toHaveBeenCalledWith(firstPage.pagination);
    });

    it('does not clamp when there are no results at all (totalPages 0)', async () => {
      client.search.and.resolveTo(loadFixture('requestLogs/emptyList'));

      await controller.load({ page: 3 });

      expect(client.search).toHaveBeenCalledTimes(1);
      expect(setRequestLogs).toHaveBeenCalledWith([]);
    });
  });
});
