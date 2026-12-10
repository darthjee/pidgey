import React from 'react';
import ApiTokenIntegrationsField from '../../../../../../../../assets/js/components/resources/apiTokens/pages/tokens/ApiTokenIntegrationsField.jsx';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';
import loadFixture from '../../../../../../../support/loadFixture.js';

describe('ApiTokenIntegrationsField', () => {
  const { integrations } = loadFixture('integrations/list');
  const [first] = integrations;
  const CANNOT_SEND = '(cannot send now)';

  let onToggle;

  beforeEach(() => {
    onToggle = jasmine.createSpy('onToggle').and.returnValue(jasmine.createSpy('handler'));
  });

  const render = (overrides = {}) => renderedOutput(React.createElement(ApiTokenIntegrationsField, {
    integrations, selected: [], loading: false, loadError: null, onToggle, ...overrides,
  }));

  it('renders a checkbox per integration, with its name and slug, in the given order', () => {
    const field = render();

    expect(field.containsInOrder('Default (<code>default</code>)', 'Invoices (<code>invoices</code>)',
      'Newsletter (<code>newsletter</code>)')).toBeTrue();
    expect(onToggle.calls.allArgs()).toEqual([[1], [3], [7]]);
  });

  it('checks only the selected integrations', () => {
    expect(render().contains('checked=""')).withContext('none').toBeFalse();

    const field = render({ selected: [3] });

    expect(field.contains('id="api-token-integration-3" type="checkbox" class="form-check-input" checked=""'))
      .withContext('selected').toBeTrue();
  });

  it('flags an integration without an active connection, keeping it selectable', () => {
    const field = render();

    expect(field.containsInOrder('<code>newsletter</code>', CANNOT_SEND)).toBeTrue();
    expect(field.contains('disabled')).toBeFalse();
  });

  it('flags a disabled integration', () => {
    expect(render({ integrations: [{ ...first, enabled: false }] }).contains(CANNOT_SEND)).toBeTrue();
  });

  it('does not flag an integration that can send', () => {
    expect(render({ integrations: [first] }).contains(CANNOT_SEND)).toBeFalse();
  });

  it('renders the field error and marks the checkboxes invalid', () => {
    const field = render({ error: 'Select at least one integration' });

    expect(field.containsElement('div', 'Select at least one integration')).toBeTrue();
    expect(field.contains('is-invalid')).toBeTrue();
  });

  it('says the links cannot be changed later', () => {
    const field = render();

    expect(field.contains('cannot be changed later')).toBeTrue();
    expect(field.contains('create a new token and')).toBeTrue();
  });

  it('renders a loading indicator while loading', () => {
    const field = render({ loading: true, integrations: null });

    expect(field.contains('spinner-border')).toBeTrue();
    expect(field.containsTag('input')).toBeFalse();
  });

  it('renders the load error', () => {
    const field = render({ loadError: 'Server error', integrations: null });

    expect(field.containsElement('div', 'Server error')).toBeTrue();
    expect(field.containsTag('input')).toBeFalse();
  });

  it('says an integration is needed first when there is none', () => {
    const field = render({ integrations: [] });

    expect(field.containsElement('p', 'An integration is needed before a token can be created.')).toBeTrue();
  });

  it('renders no option nor message when the load ended without a list', () => {
    const field = render({ integrations: null });

    expect(field.containsTag('input')).toBeFalse();
    expect(field.containsTag('p')).toBeFalse();
  });
});
