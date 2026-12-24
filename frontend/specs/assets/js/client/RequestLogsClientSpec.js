import ApiClient from '../../../../assets/js/client/ApiClient.js';
import RequestLogsClient from '../../../../assets/js/client/RequestLogsClient.js';
import loadFixture from '../../../support/loadFixture.js';

describe('RequestLogsClient', () => {
  describe('.search', () => {
    it('posts to the search endpoint with no body when called without arguments', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(loadFixture('requestLogs/list'));

      const response = await RequestLogsClient.search();

      expect(ApiClient.postJson).toHaveBeenCalledWith('/integration-request-logs/search.json', {});
      expect(response).toEqual(loadFixture('requestLogs/list'));
    });

    it('sends only integrationId when only it is given', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(loadFixture('requestLogs/list'));

      await RequestLogsClient.search({ integrationId: 3 });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/integration-request-logs/search.json', { integrationId: 3 });
    });

    it('sends only page and perPage when only they are given', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(loadFixture('requestLogs/list'));

      await RequestLogsClient.search({ page: 2, perPage: 10 });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/integration-request-logs/search.json', { page: 2, perPage: 10 });
    });

    it('sends integrationId, page and perPage when all are given', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(loadFixture('requestLogs/list'));

      await RequestLogsClient.search({ integrationId: 3, page: 2, perPage: 10 });

      expect(ApiClient.postJson).toHaveBeenCalledWith(
        '/integration-request-logs/search.json',
        { integrationId: 3, page: 2, perPage: 10 },
      );
    });

    it('resolves to undefined when the session is expired', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(undefined);

      expect(await RequestLogsClient.search()).toBeUndefined();
    });
  });
});
