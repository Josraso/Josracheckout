<?php
/**
 * josracheckout 1.6.0: población y provincia a partir del código postal (tablas, enganche y opciones).
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_6_0($module)
{
    require_once _PS_MODULE_DIR_ . 'josracheckout/classes/JcoZip.php';
    foreach (['ZIP_FILL' => 1, 'ZIP_CHECK' => 1] as $k => $v) {
        if (Configuration::get('JOSRACHECKOUT_' . $k) === false) {
            Configuration::updateValue('JOSRACHECKOUT_' . $k, $v);
        }
    }
    // tablas y España (va con reglas) enlazada ya con las provincias de la tienda
    if (!JcoZip::ensure()) {
        return false;
    }
    if (!$module->isRegisteredInHook('actionValidateCustomerAddressForm')) {
        $module->registerHook('actionValidateCustomerAddressForm');
    }

    return $module->getUpdater()->registerHooks();
}
