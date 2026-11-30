<?php
/**
 * Copyright © Trunkrs. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Trunkrs\Carrier\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Removes role rules for the retired Trunkrs_Carrier::shipping ACL resource, which is
 * replaced by Trunkrs_Carrier::create_shipment.
 */
class RemoveLegacyAclRules implements DataPatchInterface
{
    /**
     * @var ModuleDataSetupInterface
     */
    private $moduleDataSetup;

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(ModuleDataSetupInterface $moduleDataSetup)
    {
        $this->moduleDataSetup = $moduleDataSetup;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->delete(
            $this->moduleDataSetup->getTable('authorization_rule'),
            ['resource_id = ?' => 'Trunkrs_Carrier::shipping']
        );

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
