<?php
/**
 * josracheckout 1.7.0: los regalos a elegir pasan a josra_giftproduct (fuera la opción de varios regalos con reglas
 * de carrito). Las reglas que usaba el checkout se avisan en la configuración para desactivarlas a mano.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_7_0($module)
{
    Configuration::deleteByName('JOSRACHECKOUT_GIFT_MULTI');

    return $module->getUpdater()->registerHooks();
}
