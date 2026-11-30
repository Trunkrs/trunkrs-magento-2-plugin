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
 * Removes the carriers/trunkrsShipping/trunkrs_token setting, which is no longer used:
 * the settings page now saves through admin controllers.
 */
class RemoveLegacyMagentoToken implements DataPatchInterface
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
        $connection->startSetup();
        $connection->delete(
            $this->moduleDataSetup->getTable('core_config_data'),
            ['path = ?' => 'carriers/trunkrsShipping/trunkrs_token']
        );
        $connection->endSetup();

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [TrunkrsData::class];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
