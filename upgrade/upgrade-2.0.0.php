<?php
/**
 * kkiapay - PrestaShop payment module
 *
 * 2.0.0: server-side verification of every transaction, replay protection table,
 * secrets no longer sent to the storefront.
 *
 * @author    kkiapay <support.dev@kkiapay.me>
 * @copyright kkiapay
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Kkiapay $module
 */
function upgrade_module_2_0_0($module)
{
    Configuration::deleteByName('KKIAPAY_LIVE_MODE');
    $module->unregisterHook('actionValidateOrder');

    return $module->installDb() && $module->registerHook('displayHeader');
}
