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
        $this->version = '1.11.2';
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
     * Ocultar el transporte (sin sesión / con sesión, cada uno con su texto): en la ventana de producto añadido,
     * el carrito desplegable y la página del carrito, el importe del transporte se cambia por el texto y el total
     * (y los impuestos) se dan sin transporte. En el checkout (el del módulo y el de PrestaShop) no se toca.
     * En 1.7 el carrito presentado es un array; en 8 y 9, un CartLazyArray, que solo deja cambiar
     * 'subtotals' y 'totals' forzando offsetSet.
     */
    public function hookActionPresentCart($params)
    {
        if (!isset($params['presentedCart'])) {
            return;
        }
        $customer = $this->context->customer;
        $logged = $customer && $customer->isLogged();
        if (!JcoConfig::get($logged ? 'SHIP_HIDE_LOGGED' : 'SHIP_HIDE_GUEST')) {
            return;
        }
        $c = isset($this->context->controller) ? $this->context->controller : null;
        if (!($c instanceof FrontController) || $c instanceof OrderController
            || stripos(get_class($c), 'Josracheckout') === 0
            || (isset($c->php_self) && in_array($c->php_self, ['order', 'order-confirmation', 'history', 'order-detail'], true))) {
            return;
        }
        try {
            $presented = &$params['presentedCart'];
            if (!is_array($presented) && !($presented instanceof ArrayAccess)) {
                return;
            }
            if (!empty($presented['is_virtual'])) {
                return;
            }
            $subtotals = isset($presented['subtotals']) ? $presented['subtotals'] : null;
            if (!is_array($subtotals) || empty($subtotals['shipping']) || !is_array($subtotals['shipping'])) {
                return;
            }
            $cart = isset($params['cart']) && $params['cart'] instanceof Cart ? $params['cart'] : $this->context->cart;
            if (!Validate::isLoadedObject($cart)) {
                return;
            }
            // cupón de envío gratis de verdad (sin limitar transportista): «Gratis» es correcto
            foreach ((array) $cart->getCartRules() as $rule) {
                if (!empty($rule['free_shipping']) && empty($rule['carrier_restriction'])) {
                    return;
                }
            }
            $subtotals['shipping']['value'] = $this->shippingText($logged);
            $subtotals['shipping']['amount'] = 0;

            // total e impuestos sin el transporte, para que cuadren con lo que se ve
            $incl = (float) $cart->getOrderTotal(true, Cart::BOTH_WITHOUT_SHIPPING);
            $excl = (float) $cart->getOrderTotal(false, Cart::BOTH_WITHOUT_SHIPPING);
            if (!empty($subtotals['tax']) && is_array($subtotals['tax'])) {
                $subtotals['tax']['amount'] = $incl - $excl;
                $subtotals['tax']['value'] = $this->formatPrice($incl - $excl, $cart);
            }
            $totals = isset($presented['totals']) ? $presented['totals'] : null;
            if (is_array($totals)) {
                $withTax = isset($totals['total']['amount'], $totals['total_including_tax']['amount'])
                    && abs((float) $totals['total']['amount'] - (float) $totals['total_including_tax']['amount']) < 0.005;
                foreach (['total' => $withTax ? $incl : $excl, 'total_including_tax' => $incl, 'total_excluding_tax' => $excl] as $k => $amount) {
                    if (isset($totals[$k]) && is_array($totals[$k])) {
                        $totals[$k]['amount'] = $amount;
                        $totals[$k]['value'] = $this->formatPrice($amount, $cart);
                    }
                }
            }
            if (is_array($presented)) {
                $presented['subtotals'] = $subtotals;
                if (is_array($totals)) {
                    $presented['totals'] = $totals;
                }
            } elseif (method_exists($presented, 'offsetSet')) {
                $presented->offsetSet('subtotals', $subtotals, true);
                if (is_array($totals)) {
                    $presented->offsetSet('totals', $totals, true);
                }
            }
        } catch (Exception $e) {
            // nunca romper el carrito por esto
        } catch (Error $e) {
        }
    }

    /** Texto que sale en lugar del transporte, en el idioma del cliente */
    protected function shippingText($logged)
    {
        $texts = JcoConfig::getJson($logged ? 'SHIP_TEXT_LOGGED' : 'SHIP_TEXT_GUEST');
        $id = (int) $this->context->language->id;
        if (!empty($texts[$id])) {
            return (string) $texts[$id];
        }

        return $this->l('A determinar según destino');
    }

    protected function formatPrice($amount, $cart)
    {
        $currency = Currency::getCurrencyInstance((int) $cart->id_currency ?: (int) $this->context->currency->id);
        try {
            if (method_exists($this->context, 'getCurrentLocale') && $this->context->getCurrentLocale()) {
                return $this->context->getCurrentLocale()->formatPrice($amount, $currency->iso_code);
            }
        } catch (Exception $e) {
        }

        return Tools::displayPrice($amount, $currency);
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
