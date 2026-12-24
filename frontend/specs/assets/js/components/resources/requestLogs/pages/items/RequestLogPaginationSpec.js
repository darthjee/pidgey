import React from 'react';
import RequestLogPagination from '../../../../../../../../assets/js/components/resources/requestLogs/pages/items/RequestLogPagination.jsx';
import { renderedOutput } from '../../../../../../../support/renderedOutput.js';

describe('RequestLogPagination', () => {
  const onPrevious = jasmine.createSpy('onPrevious');
  const onNext = jasmine.createSpy('onNext');

  const render = (pagination) => renderedOutput(React.createElement(RequestLogPagination, {
    pagination, onPrevious, onNext,
  }));

  it('renders nothing when there is a single page', () => {
    const pagination = {
      page: 1, perPage: 20, totalCount: 5, totalPages: 1,
    };

    expect(render(pagination).isEmpty()).toBeTrue();
  });

  it('renders nothing when there are no results', () => {
    const pagination = {
      page: 1, perPage: 20, totalCount: 0, totalPages: 0,
    };

    expect(render(pagination).isEmpty()).toBeTrue();
  });

  it('disables Previous on the first page', () => {
    const pagination = {
      page: 1, perPage: 20, totalCount: 57, totalPages: 3,
    };
    const output = render(pagination);

    expect(output.contains('disabled=""')).toBeTrue();
    expect(output.contains('Page 1 of 3 (57 entries total)')).toBeTrue();
  });

  it('disables Next on the last page', () => {
    const pagination = {
      page: 3, perPage: 20, totalCount: 57, totalPages: 3,
    };

    expect(render(pagination).contains('disabled=""')).toBeTrue();
  });

  it('enables both buttons on a middle page', () => {
    const pagination = {
      page: 2, perPage: 20, totalCount: 57, totalPages: 3,
    };

    expect(render(pagination).contains('disabled=""')).toBeFalse();
  });
});
