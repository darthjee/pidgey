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

  describe('item methods', () => {
    const item = loadFixture('integrations/item');

    it('gets the item endpoint', async () => {
      spyOn(ApiClient, 'getJson').and.resolveTo(item);

      expect(await IntegrationsClient.get(3)).toEqual(item);
      expect(ApiClient.getJson).toHaveBeenCalledWith('/integrations/3.json');
    });

    it('creates with only name and slug', async () => {
      const created = loadFixture('integrations/created');
      spyOn(ApiClient, 'postJson').and.resolveTo(created);

      const response = await IntegrationsClient.create({ name: 'Newsletter', slug: 'newsletter', enabled: false });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/integrations.json', { name: 'Newsletter', slug: 'newsletter' });
      expect(response).toEqual(created);
    });

    it('patches only the name, never the slug', async () => {
      spyOn(ApiClient, 'patchJson').and.resolveTo(item);

      await IntegrationsClient.update(3, { name: 'Receipts', slug: 'receipts' });

      expect(ApiClient.patchJson).toHaveBeenCalledWith('/integrations/3.json', { name: 'Receipts' });
    });

    it('deletes the item endpoint', async () => {
      spyOn(ApiClient, 'deleteJson').and.resolveTo({});

      await IntegrationsClient.remove(3);

      expect(ApiClient.deleteJson).toHaveBeenCalledWith('/integrations/3.json');
    });

    ['enable', 'disable'].forEach((action) => {
      it(`posts to the ${action} endpoint without a body`, async () => {
        spyOn(ApiClient, 'postJson').and.resolveTo(item);

        expect(await IntegrationsClient[action](3)).toEqual(item);
        expect(ApiClient.postJson).toHaveBeenCalledWith(`/integrations/3/${action}.json`);
        expect(ApiClient.postJson.calls.mostRecent().args.length).toBe(1);
      });
    });

    it('resolves to undefined when the session is expired', async () => {
      spyOn(ApiClient, 'getJson').and.resolveTo(undefined);
      spyOn(ApiClient, 'postJson').and.resolveTo(undefined);
      spyOn(ApiClient, 'patchJson').and.resolveTo(undefined);
      spyOn(ApiClient, 'deleteJson').and.resolveTo(undefined);

      expect(await IntegrationsClient.get(3)).toBeUndefined();
      expect(await IntegrationsClient.create({ name: 'a', slug: 'a' })).toBeUndefined();
      expect(await IntegrationsClient.update(3, { name: 'a' })).toBeUndefined();
      expect(await IntegrationsClient.remove(3)).toBeUndefined();
      expect(await IntegrationsClient.enable(3)).toBeUndefined();
      expect(await IntegrationsClient.disable(3)).toBeUndefined();
    });
  });
});
