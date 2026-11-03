<?php
/**
 * Josra Checkout 1.2.0: nombre y apellidos a la vista en la dirección (Particular y Autónomo), copiados de
 * «Tus datos»; logos propios para los métodos de pago.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module)
{
    if (Configuration::get('JOSRACHECKOUT_ADDR_NAMES') === 'customer' || Configuration::get('JOSRACHECKOUT_ADDR_NAMES') === false) {
        Configuration::updateValue('JOSRACHECKOUT_ADDR_NAMES', 'sync');
    }
    foreach (['JOSRACHECKOUT_PAYMENT_LOGOS', 'JOSRACHECKOUT_PAYMENT_SEEN'] as $k) {
        if (Configuration::get($k) === false) {
            Configuration::updateValue($k, '{}');
        }
    }
    $dir = _PS_MODULE_DIR_ . 'josracheckout/img/pay/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    return true;
}
