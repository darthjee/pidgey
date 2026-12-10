import FormFieldsHelper from '../../../../common/forms/helpers/FormFieldsHelper.jsx';

const ID_PREFIX = 'integration-';

/**
 * Rendering helper for the integration create page.
 */
const IntegrationNewHelper = {
  /**
   * Render the create form: the submit error, the Name and Slug fields (with the slug format
   * and immutability note) and the buttons.
   *
   * @param {{name: string, slug: string, fieldErrors: object, submitError: (string|null),
   *   submitting: boolean}} state - Page state.
   * @param {{onSubmit: Function, onNameChange: Function, onSlugChange: Function}} handlers -
   *   Event handlers.
   * @returns {React.ReactElement} The rendered page.
   */
  render(state, handlers) {
    return (
      <div className="container mt-4">
        <h1>New integration</h1>
        <form onSubmit={handlers.onSubmit} noValidate>
          {FormFieldsHelper.renderSubmitError(state)}
          {FormFieldsHelper.renderField('name', 'text', 'Name', state, handlers.onNameChange, ID_PREFIX)}
          {FormFieldsHelper.renderField('slug', 'text', 'Slug', state, handlers.onSlugChange, ID_PREFIX)}
          <div className="form-text mb-3">
            1 to 64 characters among a–z, 0–9 and -. The slug cannot be changed after creation,
            because clients name the integration by it.
          </div>
          <button type="submit" className="btn btn-primary" disabled={state.submitting}>Create</button>
          <a href="#/integrations" className="btn btn-secondary ms-2">Cancel</a>
        </form>
      </div>
    );
  },
};

export default IntegrationNewHelper;
