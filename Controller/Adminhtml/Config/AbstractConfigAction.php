<?php
/**
 * Copyright © Trunkrs. All rights reserved.
 * See LICENSE.txt for license details.
 */

namespace Trunkrs\Carrier\Controller\Adminhtml\Config;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Config\Model\ResourceModel\Config;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * Base for the admin endpoints the Trunkrs settings page calls. They run in the admin
 * session, with form key validation and the ACL resource below.
 */
abstract class AbstractConfigAction extends Action implements HttpPostActionInterface
{
    const ADMIN_RESOURCE = 'Trunkrs_Carrier::config';

    /**
     * @var Config
     */
    protected $resourceConfig;

    /**
     * @var JsonFactory
     */
    protected $jsonFactory;

    /**
     * @var TypeListInterface
     */
    protected $cacheTypeList;

    /**
     * @param Context $context
     * @param Config $resourceConfig
     * @param JsonFactory $jsonFactory
     * @param TypeListInterface $cacheTypeList
     */
    public function __construct(
        Context $context,
        Config $resourceConfig,
        JsonFactory $jsonFactory,
        TypeListInterface $cacheTypeList
    ) {
        parent::__construct($context);
        $this->resourceConfig = $resourceConfig;
        $this->jsonFactory = $jsonFactory;
        $this->cacheTypeList = $cacheTypeList;
    }

    /**
     * @param string $field
     * @param mixed $value
     * @return void
     */
    protected function saveValue(string $field, $value): void
    {
        $this->resourceConfig->saveConfig(
            'carriers/trunkrsShipping/' . $field,
            $value,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
            0
        );
    }

    /**
     * @return void
     */
    protected function cleanConfigCache(): void
    {
        $this->cacheTypeList->cleanType('config');
    }

    /**
     * @param string $message
     * @return Json
     */
    protected function badRequest(string $message): Json
    {
        return $this->jsonFactory->create()
            ->setHttpResponseCode(400)
            ->setData(['success' => false, 'message' => $message]);
    }

    /**
     * @return Json
     */
    protected function ok(): Json
    {
        return $this->jsonFactory->create()->setData(['success' => true]);
    }

    /**
     * Reads a required, non-empty string parameter of bounded length.
     *
     * @param string $name
     * @param int $maxLength
     * @return string|null
     */
    protected function getStringParam(string $name, int $maxLength = 4096)
    {
        // POST body only, so secrets never end up in URLs or access logs.
        $value = $this->getRequest()->getPost($name);
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || strlen($value) > $maxLength) {
            return null;
        }

        return $value;
    }
}
