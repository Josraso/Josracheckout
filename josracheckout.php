<?php
/**
 * Josra Checkout - compra en un paso
 *
 * Sustituye el checkout de PrestaShop (página "order") por una página de compra en un paso propia del
 * módulo, sin overrides. Usa los formularios, transportistas, pagos, condiciones y enganches nativos,
 * así que los módulos de transporte, pago, validación (DNI, NIF-IVA), RGPD o antispam siguen funcionando.
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/JcoConfig.php';
require_once dirname(__FILE__) . '/classes/JcoAdmin.php';

class Josracheckout extends Module
{
    public function __construct()
    {
        $this->name = 'josracheckout';
        $this->tab = 'checkout';
        $this->version = '1.2.4';
        $this->author = 'Josra';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '1.7.1.0', 'max' => '9.99.99'];

        parent::__construct();

        $this->displayName = $this->l('Josra - Compra en un paso');
        $this->description = $this->l('Checkout en una sola página (datos, dirección, envío, pago y resumen), compatible con los módulos de transporte, pago y validación.');
        $this->confirmUninstall = $this->l('¿Desinstalar? La tienda volverá al checkout de PrestaShop.');
    }

    public function install()
    {
        return parent::install()
            && JcoConfig::install()
            && $this->registerHook('actionDispatcher')
            && $this->registerHook('moduleRoutes');
    }

    public function uninstall()
    {
        return JcoConfig::uninstall() && parent::uninstall();
    }

    /** ¿El checkout propio está activo? */
    public static function isActive()
    {
        return (bool) JcoConfig::get('ENABLED') && Module::isEnabled('josracheckout');
    }

    /**
     * La página "order" de PrestaShop se manda a la del módulo (antes de que se ejecute su controlador).
     * Con ?native=1 se puede abrir el checkout de PrestaShop (para comparar o si algo falla).
     */
    public function hookActionDispatcher($params)
    {
        if (!self::isActive() || empty($params['controller_class'])) {
            return;
        }
        if (isset($params['controller_type']) && (int) $params['controller_type'] !== (int) Dispatcher::FC_FRONT) {
            return;
        }
        if (!in_array($params['controller_class'], ['OrderController', 'OrderOpcController'], true)) {
            return;
        }
        if ((JcoConfig::get('NATIVE_PARAM') && Tools::getIsset('native')) || Tools::getValue('ajax')) {
            return;
        }
        Tools::redirect($this->context->link->getModuleLink($this->name, 'checkout'));
    }

    /** Dirección bonita: /finalizar-compra */
    public function hookModuleRoutes()
    {
        $slug = trim((string) JcoConfig::get('SLUG'), '/ ');
        if ($slug === '' || !Validate::isRoutePattern($slug)) {
            return [];
        }

        return [
            'module-josracheckout-checkout' => [
                'controller' => 'checkout',
                'rule' => $slug,
                'keywords' => [],
                'params' => ['fc' => 'module', 'module' => $this->name],
            ],
        ];
    }

    public function getContent()
    {
        $admin = new JcoAdmin($this);

        return $admin->run();
    }

    /** Para las plantillas del back office */
    public function getPathUri()
    {
        return $this->_path;
    }
}
