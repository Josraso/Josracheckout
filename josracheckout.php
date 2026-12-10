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

require_once dirname(__FILE__) . '/classes/JosracheckoutUpdater.php';
require_once dirname(__FILE__) . '/classes/JcoConfig.php';
require_once dirname(__FILE__) . '/classes/JcoAdmin.php';
require_once dirname(__FILE__) . '/classes/JosraCcfStatus.php';
require_once dirname(__FILE__) . '/classes/JcoZip.php';

class Josracheckout extends Module
{
    public function __construct()
    {
        $this->name = 'josracheckout';
        $this->tab = 'checkout';
        $this->version = '1.10.0';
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
            && JcoZip::ensure()
            && $this->registerHook('actionDispatcher')
            && $this->registerHook('actionValidateCustomerAddressForm')
            && $this->registerHook('moduleRoutes')
            && $this->registerHook('actionObjectOrderAddBefore')
            && $this->registerOwnHooks()
            && $this->getUpdater()->registerHooks();
    }

    public function uninstall()
    {
        // Aviso al servidor de actualizaciones (no impide desinstalar si no responde)
        $this->getUpdater()->notifyUninstall();

        Configuration::deleteByName('JOSRACHECKOUT_UPD_TS');
        Configuration::deleteByName('JOSRACHECKOUT_UPD_INFO');
        Configuration::deleteByName('JOSRACHECKOUT_UPD_SU');
        Configuration::deleteByName('JOSRACHECKOUT_UPD_LT');

        JcoZip::uninstallTables();

        return JcoConfig::uninstall() && parent::uninstall();
    }

    public function getUpdater()
    {
        return new JosracheckoutUpdater($this);
    }

    /** Aviso diario al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /** ¿El checkout propio está activo? */
    public static function isActive()
    {
        return (bool) JcoConfig::get('ENABLED') && Module::isEnabled('josracheckout');
    }

    /**
     * Antes de que PrestaShop ejecute su controlador:
     * - la página "order" se manda a la del módulo (con ?native=1 se puede abrir el checkout de PrestaShop);
     * - «Crear cuenta» y las direcciones de «Mi cuenta», a las del módulo si están activadas
     *   (independientes de la compra en un paso).
     */
    /** Hooks añadidos en versiones nuevas: se registran al instalar, al actualizar y al abrir la configuración */
    public function registerOwnHooks()
    {
        $ok = true;
        foreach (['actionPresentCart', 'actionFrontControllerSetMedia'] as $hook) {
            if (!$this->isRegisteredInHook($hook)) {
                $ok = $this->registerHook($hook) && $ok;
            }
        }

        return $ok;
    }

    /**
     * «A calcular según destino»: mientras el carrito no tiene dirección de entrega, el transporte a 0 no se
     * enseña como «Gratis» (PrestaShop lo calcula con el país por defecto). Solo cambia el texto.
     * En 1.7 el carrito presentado es un array; en 8 y 9, un CartLazyArray, que solo deja cambiar
     * 'subtotals' forzando offsetSet.
     */
    public function hookActionPresentCart($params)
    {
        if (!JcoConfig::get('SHIPPING_PENDING') || !isset($params['presentedCart'])) {
            return;
        }
        try {
            $presented = &$params['presentedCart'];
            if (!is_array($presented) && !($presented instanceof ArrayAccess)) {
                return;
            }
            if (!empty($presented['is_virtual']) || !empty($presented['id_address_delivery'])) {
                return;
            }
            $subtotals = isset($presented['subtotals']) ? $presented['subtotals'] : null;
            if (!is_array($subtotals) || empty($subtotals['shipping']) || !is_array($subtotals['shipping'])) {
                return;
            }
            if (isset($subtotals['shipping']['amount']) && (float) $subtotals['shipping']['amount'] != 0) {
                return;
            }
            // cupón de envío gratis de verdad (sin limitar transportista): «Gratis» es correcto
            $cart = isset($params['cart']) && $params['cart'] instanceof Cart ? $params['cart'] : $this->context->cart;
            if (Validate::isLoadedObject($cart)) {
                foreach ((array) $cart->getCartRules() as $rule) {
                    if (!empty($rule['free_shipping']) && empty($rule['carrier_restriction'])) {
                        return;
                    }
                }
            }
            $subtotals['shipping']['value'] = $this->l('A calcular según destino');
            if (is_array($presented)) {
                $presented['subtotals'] = $subtotals;
            } elseif (method_exists($presented, 'offsetSet')) {
                $presented->offsetSet('subtotals', $subtotals, true);
            }
        } catch (Exception $e) {
            // nunca romper el carrito por un texto
        } catch (Error $e) {
        }
    }

    /** «Saltar la página del carrito»: script que quita el botón «Carrito» del carrito desplegable */
    public function hookActionFrontControllerSetMedia($params)
    {
        if (!JcoConfig::get('SKIP_CART') || !self::isActive() || !isset($this->context->controller)) {
            return;
        }
        $c = $this->context->controller;
        if (!method_exists($c, 'registerJavascript')) {
            return;
        }
        $link = $this->context->link;
        Media::addJsDef(['jcoSkipCart' => [
            'cart' => $link->getPageLink('cart', true),
            'order' => [$link->getPageLink('order', true), $link->getModuleLink($this->name, 'checkout', [], true)],
        ]]);
        $c->registerJavascript('jco-skipcart', 'modules/' . $this->name . '/views/js/skipcart.js', ['position' => 'bottom', 'priority' => 200]);
    }

    public function hookActionDispatcher($params)
    {
        if (empty($params['controller_class']) || !Module::isEnabled($this->name)) {
            return;
        }
        if (isset($params['controller_type']) && (int) $params['controller_type'] !== (int) Dispatcher::FC_FRONT) {
            return;
        }
        $class = $params['controller_class'];
        if (in_array($class, ['OrderController', 'OrderOpcController'], true)) {
            if (!self::isActive() || (JcoConfig::get('NATIVE_PARAM') && Tools::getIsset('native')) || Tools::getValue('ajax')) {
                return;
            }
            Tools::redirect($this->context->link->getModuleLink($this->name, 'checkout'));
        }

        // «Saltar la página del carrito»: abrir el carrito (no añadir, cambiar ni quitar) lleva a la compra en un paso
        if ($class === 'CartController' && JcoConfig::get('SKIP_CART') && self::isActive()
            && $_SERVER['REQUEST_METHOD'] === 'GET'
            && !Tools::getValue('ajax') && !Tools::getIsset('add') && !Tools::getIsset('update') && !Tools::getIsset('delete')
            && in_array((string) Tools::getValue('action', 'show'), ['', 'show'], true)
            && !(JcoConfig::get('NATIVE_PARAM') && Tools::getIsset('native'))
            && Validate::isLoadedObject($this->context->cart) && $this->context->cart->nbProducts()) {
            Tools::redirect($this->context->link->getModuleLink($this->name, 'checkout'));
        }

        // solo al abrir la página (los envíos de formularios y las peticiones AJAX siguen yendo a PrestaShop)
        if ($_SERVER['REQUEST_METHOD'] !== 'GET' || Tools::getValue('ajax')
            || (JcoConfig::get('NATIVE_PARAM') && Tools::getIsset('native'))) {
            return;
        }
        $back = (string) Tools::getValue('back');
        if (JcoConfig::get('ACCOUNT_REGISTER')
            && ($class === 'RegistrationController' || ($class === 'AuthController' && Tools::getValue('create_account')))) {
            $customer = $this->context->customer;
            if (!$customer || !$customer->isLogged() || $customer->is_guest) {
                Tools::redirect($this->context->link->getModuleLink($this->name, 'registro', $back !== '' ? ['back' => $back] : [], true));
            }
        }
        if (JcoConfig::get('ACCOUNT_ADDRESSES') && $class === 'AddressController' && !Tools::getIsset('delete')) {
            $q = [];
            if ((int) Tools::getValue('id_address')) {
                $q['id_address'] = (int) Tools::getValue('id_address');
            }
            if ($back !== '') {
                $q['back'] = $back;
            }
            Tools::redirect($this->context->link->getModuleLink($this->name, 'direccion', $q, true));
        }
    }

    /**
     * Seguro final: ningún pedido se guarda sin dirección de facturación (venga del checkout, de un pago que avisa
     * más tarde o de cualquier módulo). Solo actúa si la de facturación no existe (0, borrada de la base de datos,
     * de otro cliente o la provisional del checkout); entonces pone la de entrega, si esa sí es del cliente, que es
     * lo mismo que hace PrestaShop con «usar la misma dirección». Si la de entrega tampoco vale, no toca nada.
     * Cada corrección queda en Parámetros avanzados > Registros para poder revisarla.
     */
    public function hookActionObjectOrderAddBefore($params)
    {
        $order = isset($params['object']) ? $params['object'] : null;
        if (!($order instanceof Order)) {
            return;
        }
        $idCustomer = (int) $order->id_customer;
        $inv = (int) $order->id_address_invoice;
        $del = (int) $order->id_address_delivery;
        if (self::addressOf($inv, $idCustomer)) {
            return;
        }
        if (self::addressOf($del, $idCustomer)) {
            $order->id_address_invoice = $del;
            if ((int) $order->id_cart) {
                Db::getInstance()->update('cart', ['id_address_invoice' => $del], '`id_cart` = ' . (int) $order->id_cart);
            }
            PrestaShopLogger::addLog(sprintf('josracheckout: el pedido del carrito %d llegaba sin dirección de facturación válida (%d); se ha puesto la de entrega (%d). Revise que la factura sea correcta.',
                (int) $order->id_cart, $inv, $del), 2, null, 'Cart', (int) $order->id_cart, true);

            return;
        }
        PrestaShopLogger::addLog(sprintf('josracheckout: el pedido del carrito %d llega sin direcciones válidas (entrega %d, facturación %d) y no se ha podido corregir. Revíselo a mano.',
            (int) $order->id_cart, $del, $inv), 3, null, 'Cart', (int) $order->id_cart, true);
    }

    /**
     * Direcciones (checkout, «Mi cuenta» y el checkout de PrestaShop): la provincia tiene que ser la del código postal.
     * Solo se comprueba si el código postal está en las reglas (España) o en el listado descargado y enlazado.
     */
    public function hookActionValidateCustomerAddressForm($params)
    {
        if (empty($params['form']) || !JcoConfig::get('ZIP_CHECK')) {
            return true;
        }
        $form = $params['form'];
        $fCountry = $form->getField('id_country');
        $fState = $form->getField('id_state');
        $fZip = $form->getField('postcode');
        if (!$fCountry || !$fState || !$fZip) {
            return true;
        }
        $idCountry = (int) $fCountry->getValue();
        $zip = trim((string) $fZip->getValue());
        $idState = (int) $fState->getValue();
        if (!$idCountry || $zip === '' || !$idState || !Country::containsStates($idCountry)) {
            return true;
        }
        $l = JcoZip::lookup($idCountry, $zip);
        if (!$l['states'] || in_array($idState, $l['states'], true)) {
            return true;
        }
        $names = array_map(function ($id) {
            return State::getNameById($id);
        }, $l['states']);
        $fState->addError(sprintf($this->l('El código postal %1$s es de %2$s. Elige esa provincia o revisa el código postal.'), $zip, implode(' / ', $names)));

        return false;
    }

    /** ¿Es una dirección real de ese cliente? (existe, es suya y no es la provisional del checkout) */
    public static function addressOf($idAddress, $idCustomer)
    {
        if ((int) $idAddress <= 0 || (int) $idCustomer <= 0) {
            return false;
        }
        $row = Db::getInstance()->getRow('SELECT `id_customer`, `alias` FROM `' . _DB_PREFIX_ . 'address` WHERE `id_address` = ' . (int) $idAddress);

        return $row && (int) $row['id_customer'] === (int) $idCustomer && (string) $row['alias'] !== 'jco-tmp';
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
        $updater = $this->getUpdater();
        $output = $updater->processRequest();
        // por si se ha actualizado subiendo los archivos sin pasar por el upgrade
        JcoZip::ensure();
        if (!$this->isRegisteredInHook('actionValidateCustomerAddressForm')) {
            $this->registerHook('actionValidateCustomerAddressForm');
        }
        $this->registerOwnHooks();

        $admin = new JcoAdmin($this);
        $formularios = $admin->run();

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $formularios
            : $output . $formularios . $panel;
    }

    /** Para las plantillas del back office */
    public function getPathUri()
    {
        return $this->_path;
    }
}
