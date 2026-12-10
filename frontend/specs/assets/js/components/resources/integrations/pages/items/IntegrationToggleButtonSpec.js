import IntegrationToggleButton from '../../../../../../../../assets/js/components/resources/integrations/pages/items/IntegrationToggleButton.jsx';

describe('IntegrationToggleButton', () => {
  const onEnable = () => 'enable';
  const onDisable = () => 'disable';

  it('disables an enabled integration', () => {
    const button = IntegrationToggleButton({ enabled: true, onEnable, onDisable });

    expect(button.props.onClick).toBe(onDisable);
    expect(button.props.children).toBe('Disable');
  });

  it('enables a disabled integration', () => {
    const button = IntegrationToggleButton({ enabled: false, onEnable, onDisable });

    expect(button.props.onClick).toBe(onEnable);
    expect(button.props.children).toBe('Enable');
  });
});
