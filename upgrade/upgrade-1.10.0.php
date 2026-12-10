<?php
/**
 * josracheckout 1.10.0: «A calcular según destino» en el transporte y saltar la página del carrito.
 * Registra los hooks nuevos (actionPresentCart y actionFrontControllerSetMedia) y deja las opciones apagadas.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_10_0($module)
{
    foreach (['SHIPPING_PENDING', 'SKIP_CART'] as $k) {
        if (Configuration::get('JOSRACHECKOUT_' . $k) === false) {
            Configuration::updateValue('JOSRACHECKOUT_' . $k, 0);
        }
    }

    return $module->registerOwnHooks() && $module->getUpdater()->registerHooks();
}
