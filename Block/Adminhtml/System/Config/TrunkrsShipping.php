<?php

namespace Trunkrs\Carrier\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Trunkrs\Carrier\Helper\Data;

class TrunkrsShipping extends Field
{
    const TRUNKRS_MAGE_SETTINGS = 'tr-mage-settings';
    /**
     * Template path
     *
     * @var string
     */
    protected $_template = 'Trunkrs_Carrier::system/config/trunkrs.phtml';

    /**
     * @var Data
     */
    private $helper;

    /**
     * @param Context $context
     * @param Data $helper
     */
    public function __construct(Context $context, Data $helper)
    {
        $this->helper = $helper;
        parent::__construct($context);
    }

    /**
     * Retrieves Magento platform details
     * @return array
     */
    public function getMagentoVersion(): array
    {
        $objectManager = ObjectManager::getInstance();
        $productMetadata = $objectManager->get('Magento\Framework\App\ProductMetadataInterface');

        return [
            'name' => $productMetadata->getName(),
            'edition' => $productMetadata->getEdition(),
            'version' => $productMetadata->getVersion()
        ];
    }

    /**
     * @return bool
     */
    public function getIsConfigured(): bool
    {
        return $this->helper->getIsConfigured();
    }

    /**
     * Whether the current admin user may connect the shop and change Trunkrs settings.
     * @return bool
     */
    public function getCanManage(): bool
    {
        return $this->_authorization->isAllowed('Trunkrs_Carrier::config');
    }

    /**
     * Admin URL (with secret key) that stores the integration details.
     * @return string
     */
    public function getSaveIntegrationUrl(): string
    {
        return $this->getUrl('trunkrs/config/saveintegration');
    }

    /**
     * Admin URL (with secret key) that toggles automatic shipment creation.
     * @return string
     */
    public function getDisableAutoShipmentUrl(): string
    {
        return $this->getUrl('trunkrs/config/disableautoshipment');
    }

    /**
     * @return string|null
     */
    public function getIntegrationDetails()
    {
        return $this->helper->getIntegrationDetails();
    }

    /**
     * @return bool
     */
    public function getDisableAutoShipment(): bool
    {
        return (bool)$this->helper->getDisableAutoShipmentCreation();
    }

    /**
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        return $this->_decorateRowHtml($element, $this->toHtml());
    }
}
