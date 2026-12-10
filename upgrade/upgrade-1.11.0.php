<?php
/**
 * josracheckout 1.11.0: ocultar el transporte con y sin sesión, con texto propio.
 * La opción SHIPPING_PENDING de la 1.10.0 pasa a SHIP_HIDE_GUEST.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_11_0($module)
{
    $old = Configuration::get('JOSRACHECKOUT_SHIPPING_PENDING');
    if (Configuration::get('JOSRACHECKOUT_SHIP_HIDE_GUEST') === false) {
        Configuration::updateValue('JOSRACHECKOUT_SHIP_HIDE_GUEST', (int) $old);
    }
    foreach (['SHIP_HIDE_LOGGED' => 0, 'SHIP_TEXT_GUEST' => '{}', 'SHIP_TEXT_LOGGED' => '{}'] as $k => $v) {
        if (Configuration::get('JOSRACHECKOUT_' . $k) === false) {
            Configuration::updateValue('JOSRACHECKOUT_' . $k, $v);
        }
    }
    Configuration::deleteByName('JOSRACHECKOUT_SHIPPING_PENDING');

    return $module->registerOwnHooks() && $module->getUpdater()->registerHooks();
}
