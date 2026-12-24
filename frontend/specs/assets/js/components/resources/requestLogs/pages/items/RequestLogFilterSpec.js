import React from 'react';
import RequestLogFilter, {
  buildLoadEffect, renderFilter,
} from '../../../../../../../../assets/js/components/resources/requestLogs/pages/items/RequestLogFilter.jsx';
import IntegrationsClient from '../../../../../../../../assets/js/client/IntegrationsClient.js';
import ApiError from '../../../../../../../../assets/js/client/ApiError.js';
import loadFixture from '../../../../../../../support/loadFixture.js';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('RequestLogFilter', () => {
  it('renders nothing before the integrations load', () => {
    const noop = () => null;
    const output = renderedOutput(React.createElement(RequestLogFilter, { value: undefined, onChange: noop }));

    expect(output.isEmpty()).toBeTrue();
  });

  describe('buildLoadEffect', () => {
    it('stores the loaded integrations', async () => {
      const setState = jasmine.createSpy('setState');
      spyOn(IntegrationsClient, 'list').and.resolveTo(loadFixture('integrations/list').integrations);

      buildLoadEffect(setState)();
      await Promise.resolve();
      await Promise.resolve();

      expect(setState).toHaveBeenCalledWith({
        integrations: loadFixture('integrations/list').integrations, loading: false, loadError: null,
      });
    });

    it('stores the load error on failure', async () => {
      const setState = jasmine.createSpy('setState');
      spyOn(IntegrationsClient, 'list').and.rejectWith(new ApiError(500, 'Server error'));

      buildLoadEffect(setState)();
      await Promise.resolve();
      await Promise.resolve();

      expect(setState).toHaveBeenCalledWith({ integrations: null, loading: false, loadError: 'Server error' });
    });

    it('stays idle when the session ended', async () => {
      const setState = jasmine.createSpy('setState');
      spyOn(IntegrationsClient, 'list').and.resolveTo(undefined);

      buildLoadEffect(setState)();
      await Promise.resolve();
      await Promise.resolve();

      expect(setState).not.toHaveBeenCalled();
    });
  });

  describe('renderFilter', () => {
    const onChange = jasmine.createSpy('onChange');
    const noop = () => null;

    beforeEach(() => onChange.calls.reset());

    it('renders nothing while loading', () => {
      const state = { integrations: null, loading: true, loadError: null };

      expect(renderedOutput(renderFilter(state, undefined, noop)).isEmpty()).toBeTrue();
    });

    it('renders nothing on a load error', () => {
      const state = { integrations: null, loading: false, loadError: 'Server error' };

      expect(renderedOutput(renderFilter(state, undefined, noop)).isEmpty()).toBeTrue();
    });

    it('shows only "All integrations" when there is none', () => {
      const state = { integrations: [], loading: false, loadError: null };
      const output = renderedOutput(renderFilter(state, undefined, noop));

      expect(output.contains('All integrations')).toBeTrue();
      expect(output.containsTag('select')).toBeTrue();
    });

    it('lists every integration as "Name (slug)"', () => {
      const { integrations } = loadFixture('integrations/list');
      const state = { integrations, loading: false, loadError: null };
      const output = renderedOutput(renderFilter(state, undefined, noop));

      expect(output.containsInOrder('All integrations', 'Default (default)', 'Invoices (invoices)', 'Newsletter (newsletter)')).toBeTrue();
    });

    it('calls onChange with the selected integration id', () => {
      const { integrations } = loadFixture('integrations/list');
      const state = { integrations, loading: false, loadError: null };
      const element = renderFilter(state, undefined, onChange);

      element.props.onChange({ target: { value: '3' } });

      expect(onChange).toHaveBeenCalledWith('3');
    });

    it('calls onChange with undefined for "All integrations"', () => {
      const { integrations } = loadFixture('integrations/list');
      const state = { integrations, loading: false, loadError: null };
      const element = renderFilter(state, 3, onChange);

      element.props.onChange({ target: { value: '' } });

      expect(onChange).toHaveBeenCalledWith(undefined);
    });
  });
});
