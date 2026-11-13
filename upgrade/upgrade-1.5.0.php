<?php
/**
 * josracheckout 1.5.0: crear cuenta y direcciones de «Mi cuenta» con el tipo de cliente (apagado hasta activarlo).
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_5_0($module)
{
    foreach (['ACCOUNT_REGISTER', 'ACCOUNT_ADDRESSES'] as $k) {
        if (Configuration::get('JOSRACHECKOUT_' . $k) === false) {
            Configuration::updateValue('JOSRACHECKOUT_' . $k, 0);
        }
    }
    if (!$module->isRegisteredInHook('actionDispatcher')) {
        $module->registerHook('actionDispatcher');
    }

    return $module->getUpdater()->registerHooks();
}
