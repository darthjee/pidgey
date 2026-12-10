import ApiTokenFormRules, {
  API_TOKEN_SCOPES,
} from '../../../../../../../../assets/js/components/resources/apiTokens/pages/controllers/ApiTokenFormRules.js';

describe('ApiTokenFormRules', () => {
  it('exposes the known scopes', () => {
    expect(API_TOKEN_SCOPES).toEqual(['send']);
  });

  describe('.validate', () => {
    it('accepts a name, one scope and one integration', () => {
      expect(ApiTokenFormRules.validate({ name: ' Shop ', scopes: ['send'], integrationIds: [3] })).toEqual({});
    });

    it('flags a blank name and empty selections', () => {
      expect(ApiTokenFormRules.validate({ name: '  ', scopes: [], integrationIds: [] })).toEqual({
        name: 'Name is required',
        scopes: 'Select at least one scope',
        integrationIds: 'Select at least one integration',
      });
    });

    it('flags a name longer than 255 characters', () => {
      const fields = { name: 'a'.repeat(256), scopes: ['send'], integrationIds: [3] };

      expect(ApiTokenFormRules.validate(fields)).toEqual({
        name: 'Name must be at most 255 characters',
      });
    });
  });

  describe('.mapValidationDetails', () => {
    it('maps the details to the name and scopes fields', () => {
      const result = ApiTokenFormRules.mapValidationDetails([
        'name should not be empty',
        'name must be shorter than or equal to 255 characters',
        'scopes should not be empty',
        'each value in scopes must be one of the following values: send',
      ]);

      expect(result).toEqual({
        fieldErrors: {
          name: 'name should not be empty; name must be shorter than or equal to 255 characters',
          scopes: 'scopes should not be empty; each value in scopes must be one of the following values: send',
        },
        unmatched: [],
      });
    });

    it('maps every integrationIds detail to its field', () => {
      const details = [
        'integrationIds must be an array',
        'each value in integrationIds must be an integer',
        'integrationIds must be a non-empty list of the organization\'s integrations',
      ];

      expect(ApiTokenFormRules.mapValidationDetails(details)).toEqual({
        fieldErrors: { integrationIds: details.join('; ') }, unmatched: [],
      });
    });

    it('keeps the details matching no field apart', () => {
      expect(ApiTokenFormRules.mapValidationDetails(['property foo should not exist'])).toEqual({
        fieldErrors: {}, unmatched: ['property foo should not exist'],
      });
    });
  });
});
