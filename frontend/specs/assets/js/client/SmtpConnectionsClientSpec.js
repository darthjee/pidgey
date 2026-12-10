import ApiClient from '../../../../assets/js/client/ApiClient.js';
import SmtpConnectionsClient from '../../../../assets/js/client/SmtpConnectionsClient.js';
import loadFixture from '../../../support/loadFixture.js';

describe('SmtpConnectionsClient', () => {
  const { smtpConnection } = loadFixture('smtpConnections/item');
  const attributes = {
    name: 'Relay', host: 'smtp.example.com', port: 587, encryption: 'tls',
    username: 'user', password: 's3cret', fromAddress: 'noreply@example.com',
  };

  describe('.list', () => {
    it('gets the integration\'s collection endpoint', async () => {
      const list = loadFixture('smtpConnections/list');
      spyOn(ApiClient, 'getJson').and.resolveTo(list);

      const response = await SmtpConnectionsClient.list(3);

      expect(ApiClient.getJson).toHaveBeenCalledWith('/integrations/3/smtp-connections.json');
      expect(response).toEqual(list);
    });

    it('passes through an undefined result', async () => {
      spyOn(ApiClient, 'getJson').and.resolveTo(undefined);

      expect(await SmtpConnectionsClient.list(3)).toBeUndefined();
    });
  });

  describe('.create', () => {
    it('posts the accepted attributes to the integration\'s collection endpoint', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo({ smtpConnection });

      const response = await SmtpConnectionsClient.create(3, attributes);

      expect(ApiClient.postJson).toHaveBeenCalledWith('/integrations/3/smtp-connections.json', attributes);
      expect(response).toEqual({ smtpConnection });
    });

    it('never sends active or unknown keys', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo({ smtpConnection });

      await SmtpConnectionsClient.create(3, { ...attributes, active: true, id: 3, hasPassword: true });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/integrations/3/smtp-connections.json', attributes);
    });

    it('drops undefined keys', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo({ smtpConnection });

      await SmtpConnectionsClient.create(3, { ...attributes, username: undefined, password: undefined });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/integrations/3/smtp-connections.json', {
        name: 'Relay', host: 'smtp.example.com', port: 587, encryption: 'tls', fromAddress: 'noreply@example.com',
      });
    });
  });

  describe('.create on an expired session', () => {
    it('passes through an undefined result', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(undefined);

      expect(await SmtpConnectionsClient.create(3, attributes)).toBeUndefined();
    });
  });

  describe('.get', () => {
    it('gets the item endpoint', async () => {
      spyOn(ApiClient, 'getJson').and.resolveTo({ smtpConnection });

      const response = await SmtpConnectionsClient.get(12);

      expect(ApiClient.getJson).toHaveBeenCalledWith('/smtp-connections/12.json');
      expect(response).toEqual({ smtpConnection });
    });
  });

  describe('.update', () => {
    it('patches the item endpoint with only the given keys', async () => {
      spyOn(ApiClient, 'patchJson').and.resolveTo({ smtpConnection });

      await SmtpConnectionsClient.update(12, { port: 465, encryption: 'ssl', active: false });

      expect(ApiClient.patchJson).toHaveBeenCalledWith('/smtp-connections/12.json', { port: 465, encryption: 'ssl' });
    });

    it('keeps empty strings, which clear the credentials', async () => {
      spyOn(ApiClient, 'patchJson').and.resolveTo({ smtpConnection });

      await SmtpConnectionsClient.update(12, { username: '', password: '' });

      expect(ApiClient.patchJson).toHaveBeenCalledWith('/smtp-connections/12.json', { username: '', password: '' });
    });

    it('passes through an undefined result', async () => {
      spyOn(ApiClient, 'patchJson').and.resolveTo(undefined);

      expect(await SmtpConnectionsClient.update(12, { name: 'x' })).toBeUndefined();
    });
  });

  describe('.remove', () => {
    it('deletes the item endpoint without a body', async () => {
      spyOn(ApiClient, 'deleteJson').and.resolveTo({});

      await SmtpConnectionsClient.remove(12);

      expect(ApiClient.deleteJson).toHaveBeenCalledWith('/smtp-connections/12.json');
    });
  });

  describe('.activate', () => {
    it('posts to the activate endpoint without a body', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo({ smtpConnection });

      const response = await SmtpConnectionsClient.activate(12);

      expect(ApiClient.postJson).toHaveBeenCalledWith('/smtp-connections/12/activate.json');
      expect(ApiClient.postJson.calls.mostRecent().args.length).toBe(1);
      expect(response).toEqual({ smtpConnection });
    });
  });

  describe('.deactivate', () => {
    it('posts to the deactivate endpoint without a body', async () => {
      const response = { smtpConnection: { ...smtpConnection, active: false } };
      spyOn(ApiClient, 'postJson').and.resolveTo(response);

      const result = await SmtpConnectionsClient.deactivate(12);

      expect(ApiClient.postJson).toHaveBeenCalledWith('/smtp-connections/12/deactivate.json');
      expect(ApiClient.postJson.calls.mostRecent().args.length).toBe(1);
      expect(result).toEqual(response);
    });

    it('passes through an undefined result', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(undefined);

      expect(await SmtpConnectionsClient.deactivate(12)).toBeUndefined();
    });
  });

  describe('.test', () => {
    const result = loadFixture('smtpConnections/testSent');

    it('posts the recipient when given', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(result);

      const response = await SmtpConnectionsClient.test(12, { to: 'bob@example.com' });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/smtp-connections/12/test.json', { to: 'bob@example.com' });
      expect(response).toEqual(result);
    });

    it('posts an empty body when no recipient is given', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(result);

      await SmtpConnectionsClient.test(12);

      expect(ApiClient.postJson).toHaveBeenCalledWith('/smtp-connections/12/test.json', {});
    });

    it('posts an empty body when the recipient is empty', async () => {
      spyOn(ApiClient, 'postJson').and.resolveTo(result);

      await SmtpConnectionsClient.test(12, { to: '' });

      expect(ApiClient.postJson).toHaveBeenCalledWith('/smtp-connections/12/test.json', {});
    });
  });
});
