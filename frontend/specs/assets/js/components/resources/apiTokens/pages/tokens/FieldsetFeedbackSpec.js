import React from 'react';
import FieldsetFeedback from '../../../../../../../../assets/js/components/resources/apiTokens/pages/tokens/FieldsetFeedback.jsx';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('FieldsetFeedback', () => {
  const render = (props) => renderedOutput(React.createElement(FieldsetFeedback, props));

  it('renders the error', () => {
    expect(render({ error: 'Select one' }).containsElement('div', 'Select one')).toBeTrue();
  });

  it('renders nothing without an error', () => {
    expect(render({}).isEmpty()).toBeTrue();
  });
});
