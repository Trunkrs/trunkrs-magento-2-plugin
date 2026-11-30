<?php
/**
 * Copyright © Trunkrs. All rights reserved.
 * See LICENSE.txt for license details.
 */

namespace Trunkrs\Carrier\Controller\Adminhtml\Config;

use Magento\Framework\Controller\Result\Json;

/**
 * Toggles automatic Trunkrs shipment creation.
 * POST trunkrs/config/disableautoshipment (admin session + form key + Trunkrs_Carrier::config)
 */
class DisableAutoShipment extends AbstractConfigAction
{
    /**
     * @return Json
     */
    public function execute()
    {
        $value = $this->getRequest()->getPost('disableAutoShipment');
        $allowed = ['1' => 1, 'true' => 1, '0' => 0, 'false' => 0];

        if (!is_string($value) || !array_key_exists($value, $allowed)) {
            return $this->badRequest((string)__('Invalid value for disableAutoShipment.'));
        }

        $this->saveValue('disable_auto_shipment', $allowed[$value]);
        $this->cleanConfigCache();

        return $this->ok();
    }
}
