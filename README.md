<p align="center">
  <img src="https://static1.squarespace.com/static/5cb44d76523958d6ab569d39/t/5ce2788262f60d0001cc6580/1587470398362/?format=250w">
</p>
<p align="center">
  <a href="https://packagist.org/packages/trunkrs/magento-2-carrier-plugin"><img src="https://poser.pugx.org/trunkrs/magento-2-carrier-plugin/downloads" alt="Total Downloads"></a>
  <a href="https://packagist.org/packages/trunkrs/magento-2-carrier-plugin"><img src="https://poser.pugx.org/trunkrs/magento-2-carrier-plugin/v/stable" alt="Latest Stable Version"></a>
  <a href="https://packagist.org/packages/trunkrs/magento-2-carrier-plugin"><img src="https://poser.pugx.org/trunkrs/magento-2-carrier-plugin/license" alt="License"></a>
</p>

## Trunkrs Shipping Method Plugin for Magento 2

The official Trunkrs Shipping method plugin for Magento 2. 
This plugin allows you to integrate your Magento 2 webshop to [Trunkrs Shipping Portal](https://portal.trunkrs.app/) and start managing your shipments.

## TECHNICAL INFORMATION

Compatible with Magento 2.3.0 CE or later  
PHP Version 7.3 or later

## INSTALLATION

Run the following command: 
```bash
composer require trunkrs/magento-2-carrier-plugin
```

```bash
bin/magento setup:upgrade  
bin/magento setup:di:compile   # production mode only
bin/magento setup:static-content:deploy -f  
bin/magento cache:flush
```  

Always run the static content deploy after an upgrade: the Trunkrs settings page uses the bundled
JavaScript from `view/adminhtml/web/js`, and an old copy in `pub/static` will not work with a newer plugin.

Done.

## ADMIN PERMISSIONS (ACL)

The plugin adds two permissions under **System > Permissions > User Roles > Role Resources**:

| Resource | Location in the tree | Allows |
| --- | --- | --- |
| `Trunkrs_Carrier::create_shipment` | Sales > Operations > Orders > Actions > Ship | The order grid mass action "Trunkrs - create shipment & print packing slip" (the role also needs Ship) |
| `Trunkrs_Carrier::config` | Stores > Settings > Configuration > Delivery Methods Section | Connecting the shop to Trunkrs and changing the Trunkrs settings |

Roles with full access (such as Administrators) have both automatically. After upgrading to 2.4.5,
tick the matching resource for each custom role that should create Trunkrs shipments or manage the
Trunkrs connection.

## License
The Trunkrs Shipping method plugin for Magento 2 is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
