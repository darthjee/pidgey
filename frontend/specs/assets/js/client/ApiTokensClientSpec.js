import ApiClient from '../../../../assets/js/client/ApiClient.js';
import ApiError from '../../../../assets/js/client/ApiError.js';
import ApiTokensClient from '../../../../assets/js/client/ApiTokensClient.js';
import loadFixture, { loadApiError } from '../../../support/loadFixture.js';

describe('ApiTokensClient', () => {

  describe('.list', () => {
    it('gets the collection endpoint', async () => {
      spyOn(ApiClient, 'getJson').and.resolveTo(loadFixture('apiTokens/list'));

      const response = await ApiTokensClient.list();

      expect(ApiClient.getJson).toHaveBeenCalledWith('/api-tokens.json');
      expect(response).toEqual(loadFixture('apiTokens/list'));
    });

    it('passes through an undefined result', async () => {
      spyOn(ApiClient, 'getJson').and.resolveTo(undefined);

      expect(await ApiTokensClient.list()).toBeUndefined();
    });

    it('passes through an ApiError', async () => {
      const error = new ApiError(500, 'Boom');
      spyOn(ApiClient, 'getJson').and.rejectWith(error);

      await expectAsync(ApiTokensClient.list()).toBeRejectedWith(error);
    });
  });

  describe('.create', () => {
    const created = loadFixture('apiTokens/created');

    it('posts name, scopes and integrationIds to the collection endpoint', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(created);
      const attributes = { name: 'Shop backend', scopes: ['send'], integrationIds: [3, 7] };

      const response = await ApiTokensClient.create(attributes);

      expect(ApiClient.postJson).toHaveBeenCalledWith('/api-tokens.json', attributes);
      expect(response).toEqual(created);
    });

    it('never sends unknown keys', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(created);

      await ApiTokensClient.create({ name: 'Shop', scopes: ['send'], id: 3, token: 'x' });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/api-tokens.json', { name: 'Shop', scopes: ['send'] });
    });

    it('drops undefined keys', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(created);

      await ApiTokensClient.create({ name: 'Shop' });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/api-tokens.json', { name: 'Shop' });
    });

    it('sends an empty body when called without attributes', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(created);

      await ApiTokensClient.create();

      expect(ApiClient.postJson).toHaveBeenCalledWith('/api-tokens.json', {});
    });

    it('passes through an ApiError', async () => {
      const error = loadApiError('apiTokens/validationFailed');
      spyOn(ApiClient, 'postJson').and.rejectWith(error);

      await expectAsync(ApiTokensClient.create({ name: 'Shop', integrationIds: [99] })).toBeRejectedWith(error);
    });

    it('passes through an undefined result', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(undefined);

      expect(await ApiTokensClient.create({ name: 'Shop', scopes: ['send'] })).toBeUndefined();
    });
  });

  describe('.revoke', () => {
    it('deletes the item endpoint without a body', async () => {
      spyOn(ApiClient, 'deleteJson').and.resolveTo({});

      const response = await ApiTokensClient.revoke(5);

      expect(ApiClient.deleteJson).toHaveBeenCalledWith('/api-tokens/5.json');
      expect(ApiClient.deleteJson.calls.mostRecent().args.length).toBe(1);
      expect(response).toEqual({});
    });

    it('passes through an ApiError', async () => {
      const error = new ApiError(404, 'API token not found', 'NOT_FOUND');
      spyOn(ApiClient, 'deleteJson').and.rejectWith(error);

      await expectAsync(ApiTokensClient.revoke(5)).toBeRejectedWith(error);
    });

    it('passes through an undefined result', async () => {
      spyOn(ApiClient, 'deleteJson').and.resolveTo(undefined);

      expect(await ApiTokensClient.revoke(5)).toBeUndefined();
    });
  });
});
