import IntegrationRules, {
  IN_USE_GUIDANCE,
} from '../../../../../../../../assets/js/components/resources/integrations/pages/controllers/IntegrationRules.js';
import loadFixture, { loadApiError } from '../../../../../../../support/loadFixture.js';

describe('IntegrationRules', () => {
  describe('.validate', () => {
    it('accepts a trimmed name and a well-formed slug', () => {
      expect(IntegrationRules.validate({ name: '  Invoices ', slug: 'in-voices-2' })).toEqual({});
    });

    it('accepts the length limits', () => {
      expect(IntegrationRules.validate({ name: 'a'.repeat(255), slug: 'a'.repeat(64) })).toEqual({});
    });

    it('rejects a blank or too long name', () => {
      expect(IntegrationRules.validateName('   ').name).toBe('Name is required');
      expect(IntegrationRules.validateName(undefined).name).toBe('Name is required');
      expect(IntegrationRules.validateName('a'.repeat(256)).name).toContain('255');
    });

    ['', 'Invoices', 'a b', 'a_b', ' a', 'a'.repeat(65)].forEach((slug) => {
      it(`rejects the slug "${slug}"`, () => {
        expect(IntegrationRules.validate({ name: 'x', slug }).slug).toContain('1 to 64 characters');
      });
    });
  });

  describe('.mapValidationDetails', () => {
    it('maps each detail to the field it names, keeping the others', () => {
      const result = IntegrationRules.mapValidationDetails([
        'name should not be empty',
        'slug must be shorter than or equal to 64 characters',
        'slug must contain only lowercase letters, digits and hyphens',
        'something else',
      ]);

      expect(result.fieldErrors).toEqual({
        name: 'name should not be empty',
        slug: 'slug must be shorter than or equal to 64 characters; '
          + 'slug must contain only lowercase letters, digits and hyphens',
      });
      expect(result.unmatched).toEqual(['something else']);
    });
  });

  describe('.cannotSendReasons', () => {
    const { integration } = loadFixture('integrations/item');

    it('is empty for an enabled integration with an active connection', () => {
      expect(IntegrationRules.cannotSendReasons(integration)).toEqual([]);
    });

    it('lists every reason', () => {
      const reasons = IntegrationRules.cannotSendReasons(
        { ...integration, enabled: false, activeSmtpConnectionId: null },
      );

      expect(reasons).toEqual(['It is disabled.', 'It has no active SMTP connection.']);
    });
  });

  describe('.deleteErrorMessage', () => {
    it('adds the guidance to the in-use message', () => {
      expect(IntegrationRules.deleteErrorMessage(loadApiError('integrations/inUse')))
        .toBe(`The integration is linked to active API tokens. ${IN_USE_GUIDANCE}`);
      expect(IN_USE_GUIDANCE).toContain('Disable the integration, or revoke the API tokens');
    });

    it('keeps any other message as is', () => {
      expect(IntegrationRules.deleteErrorMessage({ message: 'Boom' })).toBe('Boom');
    });
  });
});
