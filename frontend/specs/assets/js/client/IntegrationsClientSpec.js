import ApiClient from '../../../../assets/js/client/ApiClient.js';
import ApiError from '../../../../assets/js/client/ApiError.js';
import IntegrationsClient from '../../../../assets/js/client/IntegrationsClient.js';
import loadFixture from '../../../support/loadFixture.js';

describe('IntegrationsClient', () => {
  describe('.list', () => {
    it('gets the collection endpoint and unwraps the integrations', async () => {
      spyOn(ApiClient, 'getJson').and.resolveTo(loadFixture('integrations/list'));

      const integrations = await IntegrationsClient.list();

      expect(ApiClient.getJson).toHaveBeenCalledWith('/integrations.json');
      expect(integrations).toEqual(loadFixture('integrations/list').integrations);
    });

    it('passes through an undefined result', async () => {
      spyOn(ApiClient, 'getJson').and.resolveTo(undefined);

      expect(await IntegrationsClient.list()).toBeUndefined();
    });

    it('passes through an ApiError', async () => {
      const error = new ApiError(500, 'Boom');
      spyOn(ApiClient, 'getJson').and.rejectWith(error);

      await expectAsync(IntegrationsClient.list()).toBeRejectedWith(error);
    });
  });
});
