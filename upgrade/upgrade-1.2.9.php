<?php
/**
 * Josra Checkout 1.2.9: seguro para que ningún pedido se guarde sin dirección de facturación.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_9($module)
{
    return $module->registerHook('actionObjectOrderAddBefore');
}
