<?php
/**
 * Copyright © Trunkrs. All rights reserved.
 * See LICENSE.txt for license details.
 */

namespace Trunkrs\Carrier\Controller\Adminhtml\Config;

use Magento\Framework\Controller\Result\Json;

/**
 * Stores the Trunkrs integration details after the merchant connected the shop.
 * POST trunkrs/config/saveintegration (admin session + form key + Trunkrs_Carrier::config)
 */
class SaveIntegration extends AbstractConfigAction
{
    /**
     * @return Json
     */
    public function execute()
    {
        $accessToken = $this->getStringParam('accessToken', 8192);
        $integrationId = $this->getStringParam('integrationId', 255);
        $organizationId = $this->getStringParam('organizationId', 255);
        $organizationName = $this->getStringParam('organizationName', 255);

        if ($accessToken === null || $integrationId === null
            || $organizationId === null || $organizationName === null) {
            return $this->badRequest((string)__('Invalid Trunkrs integration details.'));
        }

        $details = json_encode([
            'integrationId' => $integrationId,
            'organizationId' => $organizationId,
            'organizationName' => $organizationName,
        ]);
        if ($details === false) {
            return $this->badRequest((string)__('Invalid Trunkrs integration details.'));
        }

        $this->saveValue('access_token', $accessToken);
        $this->saveValue('integration_details', $details);
        $this->saveValue('is_configured', 1);
        $this->cleanConfigCache();

        return $this->ok();
    }
}
