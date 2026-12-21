<?php
/**
 * Josra Checkout - página de compra en un paso
 *
 * Todo se hace con las clases del checkout de PrestaShop (CustomerForm, CustomerAddressForm, CheckoutSession,
 * DeliveryOptionsFinder, PaymentOptionsFinder, ConditionsToApproveFinder), así que se ejecutan los mismos
 * enganches que en el checkout normal y los módulos de transporte, pago y validación funcionan igual.
 *
 * Mientras el cliente no ha pagado, para calcular transporte, impuestos y pagos según su país/provincia se usa
 * una dirección provisional del carrito (alias "jco-tmp", sin cliente). Al pagar se crean el cliente y sus
 * direcciones reales con los formularios de PrestaShop y la provisional se descarta.
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;

class JosracheckoutCheckoutModuleFrontController extends ModuleFrontController
{
    const TMP_ALIAS = 'jco-tmp';

    /**
     * Módulos de pago que no devuelven ninguna opción mientras no haya un cliente identificado (PayPal oficial
     * 6.7: «if (false === $this->context->customer->isLogged(true)) return [];»). En el checkout normal el
     * cliente ya existe al llegar al pago, pero aquí se crea al pulsar «Pagar»: hasta entonces se muestra una
     * opción provisional con su nombre y, al pagar, se cambia por la de verdad del módulo.
     */
    const PAY_NEEDS_CUSTOMER = ['paypal' => 'PayPal'];

    public $ssl = true;

    /** @var CheckoutSession|null */
    protected $session;

    /** @var array errores por campo para pintar */
    protected $fieldErrors = [];

    /* ------------------------------------------------------------------ */
    /*  Página                                                             */
    /* ------------------------------------------------------------------ */

    public function getPageName()
    {
        // body id propio: con "checkout" el JS del núcleo intentaría manejar los pasos del checkout normal
        return 'module-josracheckout-checkout';
    }

    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();
        $page['page_name'] = 'module-josracheckout-checkout';
        $page['body_classes']['jco-checkout'] = true;
        if (JcoConfig::get('SIMPLE_HEADER')) {
            $page['body_classes']['jco-simple'] = true;
        }
        $page['meta']['robots'] = 'noindex';
        $page['meta']['title'] = $this->module->l('Finalizar compra', 'checkout');

        return $page;
    }

    public function getLayout()
    {
        $theme = $this->context->shop->theme;
        if ($theme && method_exists($theme, 'getLayoutRelativePathForPage')) {
            $layout = $theme->getLayoutRelativePathForPage('checkout');
            if ($layout) {
                return $layout;
            }
        }

        return 'layouts/layout-full-width.tpl';
    }

    public function getBreadcrumbLinks()
    {
        $b = parent::getBreadcrumbLinks();
        $b['links'][] = ['title' => $this->module->l('Finalizar compra', 'checkout'), 'url' => $this->context->link->getModuleLink('josracheckout', 'checkout')];

        return $b;
    }

    public function setMedia()
    {
        parent::setMedia();
        $this->registerStylesheet('jco-front', 'modules/josracheckout/views/css/front.css', ['media' => 'all', 'priority' => 160]);
        $this->registerJavascript('jco-front', 'modules/josracheckout/views/js/front.js', ['position' => 'bottom', 'priority' => 160]);
        $this->zipMedia();
    }

    /** Código postal → población y provincia (checkout y direcciones de «Mi cuenta») */
    protected function zipMedia()
    {
        if (!JcoConfig::get('ZIP_FILL')) {
            return;
        }
        $this->registerJavascript('jco-zip', 'modules/josracheckout/views/js/zip.js', ['position' => 'bottom', 'priority' => 170]);
        Media::addJsDef(['jcoZip' => [
            'url' => $this->context->link->getModuleLink('josracheckout', 'codigopostal', [], true),
            'pick' => $this->module->l('Elige tu población:', 'checkout'),
            'other' => $this->module->l('Otra: la escribo yo', 'checkout'),
            'wrong' => $this->module->l('El código postal %1$s es de %2$s. Elige esa provincia o revisa el código postal.', 'checkout'),
        ]]);
    }

    public function initContent()
    {
        parent::initContent();

        if (Tools::getValue('jco_action')) {
            $this->ajax((string) Tools::getValue('jco_action'));

            return;
        }

        $cart = $this->context->cart;
        if (!Validate::isLoadedObject($cart) || !$cart->nbProducts()) {
            Tools::redirect($this->context->link->getPageLink('cart', null, null, ['action' => 'show']));
        }

        $before = (int) $cart->id_address_delivery . '-' . (int) $cart->id_address_invoice;
        $this->prepareCart();
        $this->applyDefaultCarrier();
        // al recargar la página se recupera lo elegido (tipo de factura, «facturar a otra dirección», direcciones)
        $state = $this->loadState();
        if (!$state && $this->isKnown() && (int) $cart->id_address_invoice && (int) $cart->id_address_invoice !== (int) $cart->id_address_delivery
            && Customer::customerHasAddress((int) $this->context->customer->id, (int) $cart->id_address_invoice)) {
            // el carrito ya factura a otra dirección (p. ej. la del último pedido): se enseña así, con «Facturar a otra
            // dirección» marcado, para que lo que se ve sea lo que se cobra
            $state = ['invoice_other' => '1', 'invoice_mode' => (string) (int) $cart->id_address_invoice];
        }
        // la dirección de facturación del carrito siempre igual a lo que se enseña
        $this->syncInvoiceAddress($state);
        // si se han cambiado las direcciones en esta misma petición, los precios de los productos ya se calcularon
        // con la dirección anterior (ver «render» en ajax()): se vuelve a cargar la página una vez
        if ($before !== (int) $cart->id_address_delivery . '-' . (int) $cart->id_address_invoice && !Tools::getValue('jco_fresh')) {
            $this->context->cookie->write();
            $uri = (string) $_SERVER['REQUEST_URI'];
            Tools::redirect(Tools::getCurrentUrlProtocolPrefix() . Tools::getHttpHost() . $uri . (strpos($uri, '?') === false ? '?' : '&') . 'jco_fresh=1');
        }
        $this->context->cookie->jco_ts = time();
        $this->context->cookie->write();

        $this->context->smarty->assign($this->pageVars($state ? ['jco' => $state] : []));
        Media::addJsDef(['josracheckout' => $this->jsConfig()]);
        $this->setTemplate('module:josracheckout/views/templates/front/checkout.tpl');
    }

    protected function jsConfig()
    {
        return [
            'url' => $this->context->link->getModuleLink('josracheckout', 'checkout'),
            'token' => Tools::getToken(false),
            'remember' => (bool) JcoConfig::get('REMEMBER'),
            'paymentDefault' => (string) JcoConfig::get('PAYMENT_DEFAULT'),
            'namesSync' => JcoConfig::get('ADDR_NAMES') === 'sync',
            'photon' => $this->photonEnabled(),
            'photonCountries' => $this->photonCountries(),
            'lang' => $this->context->language->iso_code,
            // para sumar la comisión de módulos de pago que solo la enseñan como texto
            'locale' => (string) (!empty($this->context->language->locale) ? $this->context->language->locale
                : (!empty($this->context->language->language_code) ? $this->context->language->language_code : $this->context->language->iso_code)),
            'currency' => (string) $this->context->currency->iso_code,
            'feeLabel' => $this->module->l('Comisión del método de pago', 'checkout'),
            'idShop' => (int) $this->context->shop->id,
            'txt' => [
                'required' => $this->module->l('Este campo es obligatorio.', 'checkout'),
                'email' => $this->module->l('Revisa el email.', 'checkout'),
                'conditions' => $this->module->l('Tienes que aceptar las condiciones para continuar.', 'checkout'),
                'payment' => $this->module->l('Elige un método de pago.', 'checkout'),
                'payGone' => $this->module->l('El método de pago elegido ya no está disponible para este pedido. Elige otro.', 'checkout'),
                'payNoAction' => $this->module->l('Este método de pago no se puede completar desde esta página. Elige otro.', 'checkout'),
                'carrier' => $this->module->l('Elige cómo quieres recibir el pedido.', 'checkout'),
                'error' => $this->module->l('No se ha podido completar. Revisa los campos marcados.', 'checkout'),
                'network' => $this->module->l('Error de conexión. Inténtalo de nuevo.', 'checkout'),
                'processing' => $this->module->l('Procesando…', 'checkout'),
                'manual' => $this->module->l('No encuentro mi dirección: escribirla a mano', 'checkout'),
                'continueWith' => $this->module->l('Continuar con %s', 'checkout'),
                'captcha' => $this->module->l('Completa la verificación antispam.', 'checkout'),
                'noAddress' => $this->module->l('No hay ninguna otra dirección con eso.', 'checkout'),
                'addrSaved' => $this->module->l('Dirección guardada en tu cuenta.', 'checkout'),
                'newTab' => $this->module->l('Abrir en otra pestaña', 'checkout'),
                'missing' => $this->module->l('Faltan por rellenar: %s', 'checkout'),
                'secDelivery' => $this->module->l('dirección de entrega', 'checkout'),
                'secInvoice' => $this->module->l('dirección de facturación', 'checkout'),
                'fixThese' => $this->module->l('Revisa esto para poder continuar:', 'checkout'),
                'login' => $this->module->l('Iniciar sesión', 'checkout'),
                'show' => $this->module->l('Mostrar contraseña', 'checkout'),
                'hide' => $this->module->l('Ocultar contraseña', 'checkout'),
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Carrito y dirección provisional                                    */
    /* ------------------------------------------------------------------ */

    protected function isKnown()
    {
        return Validate::isLoadedObject($this->context->customer) && $this->context->customer->isLogged(true);
    }

    protected function isTmpAddress($id)
    {
        if (!$id) {
            return false;
        }
        $a = new Address((int) $id);

        return Validate::isLoadedObject($a) && $a->alias === self::TMP_ALIAS && !(int) $a->id_customer;
    }

    /** Países a los que se puede enviar */
    protected function countries()
    {
        $idLang = (int) $this->context->language->id;

        return Configuration::get('PS_RESTRICT_DELIVERED_COUNTRIES')
            ? Carrier::getDeliveredCountries($idLang, true, true)
            : Country::getCountries($idLang, true);
    }

    protected function defaultCountryId()
    {
        $countries = $this->countries();
        $ids = array_map('intval', array_column($countries, 'id_country'));
        foreach ([(int) $this->context->country->id, (int) Configuration::get('PS_COUNTRY_DEFAULT')] as $id) {
            if (in_array($id, $ids, true)) {
                return $id;
            }
        }

        return $ids ? $ids[0] : (int) Configuration::get('PS_COUNTRY_DEFAULT');
    }

    /** Crea o actualiza la dirección provisional con ese país y provincia */
    protected function tmpAddress($idCountry, $idState = 0, $postcode = '', $city = '')
    {
        $cart = $this->context->cart;
        $idCountry = (int) $idCountry ?: $this->defaultCountryId();
        $country = new Country($idCountry);
        $state = (int) $idState ? new State((int) $idState) : null;
        if (!$country->contains_states || !$state || (int) $state->id_country !== $idCountry) {
            $idState = 0;
        }
        $id = $this->isTmpAddress($cart->id_address_delivery) ? (int) $cart->id_address_delivery
            : ($this->isTmpAddress((int) $this->context->cookie->jco_tmp) ? (int) $this->context->cookie->jco_tmp : 0);

        $a = new Address($id ?: null);
        $a->id_customer = 0;
        $a->alias = self::TMP_ALIAS;
        $a->firstname = 'Checkout';
        $a->lastname = 'Checkout';
        $a->address1 = '-';
        // código postal y ciudad que ya ha escrito el cliente: algunos transportistas (MBE...) los necesitan para dar precio
        $postcode = trim((string) $postcode);
        $a->postcode = $postcode !== '' && Validate::isPostCode($postcode) && (!$country->need_zip_code || $country->checkZipCode($postcode)) ? $postcode : '';
        $city = trim((string) $city);
        $a->city = $city !== '' && Validate::isCityName($city) ? $city : '-';
        $a->id_country = $idCountry;
        $a->id_state = (int) $idState;
        // en los países que piden DNI (España...) PrestaShop no deja guardar la dirección sin él:
        // la provisional lleva uno de relleno válido (nunca llega a un pedido)
        $a->dni = Address::dniRequired($idCountry) ? '00000000T' : '';
        $a->deleted = 0;
        if (property_exists($a, 'active')) {
            $a->active = 1;
        }
        $a->id ? $a->update() : $a->add();

        $this->context->cookie->jco_tmp = (int) $a->id;
        $this->useDeliveryAddress((int) $a->id, true);

        return (int) $a->id;
    }

    /** Pone una dirección como la de entrega (y de facturación si se pide) y refresca lo que depende de ella */
    protected function useDeliveryAddress($idAddress, $alsoInvoice = false, $idInvoice = 0)
    {
        $cart = $this->context->cart;
        $old = (int) $cart->id_address_delivery;
        $carrierKey = $this->currentCarrierKey();
        if ($old !== (int) $idAddress) {
            $cart->updateAddressId($old, (int) $idAddress);
            $cart->id_address_delivery = (int) $idAddress;
        }
        if ($alsoInvoice) {
            $cart->id_address_invoice = (int) $idAddress;
        } elseif ($idInvoice) {
            $cart->id_address_invoice = (int) $idInvoice;
        }
        $cart->update();
        // un solo envío: todos los productos a esta dirección (al crear el cliente PrestaShop los deja a 0)
        if ($cart->id) {
            Db::getInstance()->update('cart_product', ['id_address_delivery' => (int) $idAddress], '`id_cart` = ' . (int) $cart->id);
            Db::getInstance()->update('customization', ['id_address_delivery' => (int) $idAddress], '`id_cart` = ' . (int) $cart->id);
        }
        $this->flushCaches();
        if ($carrierKey) {
            $cart->setDeliveryOption([(int) $idAddress => $carrierKey]);
            $cart->update();
        }
        $this->syncCountry();
        $this->fixDeliveryOption();
    }

    /**
     * Dirección de facturación del carrito según lo elegido en el checkout, para que el resumen muestre los mismos
     * impuestos que tendrá el pedido (vatchecker quita el IVA con el NIF-IVA de la dirección de facturación cuando
     * la tienda calcula los impuestos por ella). Una dirección de facturación nueva todavía no existe: hasta pagar
     * se usa la de entrega.
     */
    protected function syncInvoiceAddress(array $jco)
    {
        $cart = $this->context->cart;
        $other = !empty($jco['invoice_other']);
        $mode = isset($jco['invoice_mode']) ? (string) $jco['invoice_mode'] : 'new';
        $id = (int) $cart->id_address_delivery;
        if ($other && $mode !== 'new' && $this->isKnown()
            && Customer::customerHasAddress((int) $this->context->customer->id, (int) $mode)) {
            $id = (int) $mode;
        }
        if ($id && (int) $cart->id_address_invoice !== $id) {
            $cart->id_address_invoice = $id;
            $cart->update();
            $this->flushCaches();
        }
    }

    /** Claves del formulario que se recuerdan al recargar (solo lo elegido, nunca datos personales) */
    const STATE_KEYS = ['invoice_type', 'invoice_other', 'delivery_mode', 'invoice_mode'];

    protected function saveState(array $jco)
    {
        $state = ['cart' => (int) $this->context->cart->id];
        foreach (self::STATE_KEYS as $k) {
            if (isset($jco[$k]) && is_scalar($jco[$k])) {
                $state[$k] = Tools::substr(preg_replace('/[^a-z0-9_]/i', '', (string) $jco[$k]), 0, 20);
            }
        }
        $this->context->cookie->jco_state = json_encode($state);
        $this->context->cookie->write();
    }

    /** Lo elegido antes de recargar, si es de este carrito y las direcciones siguen siendo del cliente */
    protected function loadState()
    {
        $state = json_decode((string) $this->context->cookie->jco_state, true);
        if (!is_array($state) || (int) (isset($state['cart']) ? $state['cart'] : 0) !== (int) $this->context->cart->id) {
            return [];
        }
        unset($state['cart']);
        foreach (['delivery_mode', 'invoice_mode'] as $k) {
            if (isset($state[$k]) && $state[$k] !== 'new' && (!$this->isKnown()
                || !Customer::customerHasAddress((int) $this->context->customer->id, (int) $state[$k]))) {
                unset($state[$k]);
            }
        }
        // la entrega la manda siempre el carrito (es la que ya tiene puesta)
        unset($state['delivery_mode']);
        if (empty($state['invoice_other'])) {
            unset($state['invoice_other']);
        }

        return $state;
    }

    protected function currentCarrierKey()
    {
        $opt = $this->context->cart->getDeliveryOption(null, true);

        return $opt ? (string) reset($opt) : '';
    }

    protected function flushCaches()
    {
        if (method_exists('Cart', 'resetStaticCache')) {
            Cart::resetStaticCache();
        }
        if (method_exists('CartRule', 'resetStaticCache')) {
            CartRule::resetStaticCache();
        }
        Cache::clean('Address::*');
        Cache::clean('objectmodel_Address_*');
        // PrestaShop guarda durante la petición los transportistas por zona + carrito y el precio de envío por
        // carrito + dirección (Carrier::getAvailableCarrierList, Cart::getPackageShippingCost). Si se calcularon
        // antes de cambiar la dirección (cabecera, carrito lateral, dirección provisional sin código postal...)
        // seguían valiendo los viejos y salía «no hay transporte» hasta recargar.
        Cache::clean('Carrier::getAvailableCarrierList_*');
        Cache::clean('getPackageShippingCost_*');
        Cache::clean('Carrier::checkCarrierZone_*');
        // precios e impuestos: PrestaShop los guarda por país/provincia/CP pero no por NIF-IVA ni por dirección,
        // así que al cambiar entre dos direcciones del mismo país (una con NIF-IVA y otra sin él) seguían los
        // de la primera hasta recargar
        if (method_exists('Product', 'flushPriceCache')) {
            Product::flushPriceCache();
        }
        if (method_exists('Product', 'resetStaticCache')) {
            Product::resetStaticCache();
        }
        if (method_exists('TaxManagerFactory', 'resetStaticCache')) {
            TaxManagerFactory::resetStaticCache();
        }
        Cache::clean('Product::*');
        Cache::clean('Tax::*');
        if (Validate::isLoadedObject($this->context->cart)) {
            // los productos del carrito también se guardan en el propio objeto
            $this->context->cart->getProducts(true);
        }
    }

    /** País del contexto = el de la dirección de entrega (pagos e impuestos dependen de él) */
    /**
     * País del contexto (el que usa PrestaShop para filtrar los pagos por país) con la dirección de impuestos de la
     * tienda (PS_TAX_ADDRESS_TYPE: factura o entrega), igual que el checkout de PrestaShop. Si esa dirección aún
     * no está, se usa la de entrega.
     */
    protected function syncCountry()
    {
        $cart = $this->context->cart;
        $type = (string) Configuration::get('PS_TAX_ADDRESS_TYPE');
        $id = $type && isset($cart->{$type}) ? (int) $cart->{$type} : 0;
        if (!$id) {
            $id = (int) $cart->id_address_delivery;
        }
        if ($id) {
            $info = Address::getCountryAndState($id);
            if (!empty($info['id_country'])) {
                $this->context->country = new Country((int) $info['id_country'], (int) $this->context->language->id);
            }
        }
    }

    /** Si el transportista elegido ya no vale, PrestaShop elige otro */
    protected function fixDeliveryOption()
    {
        $cart = $this->context->cart;
        $cart->getDeliveryOptionList(null, true);
        $opt = $cart->getDeliveryOption(null, false, false);
        if ($opt) {
            $cart->setDeliveryOption($opt);
            $cart->update();
        }
    }

    protected function prepareCart()
    {
        // limpieza de provisionales viejas (de vez en cuando)
        if (mt_rand(1, 20) === 1) {
            Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'address` SET `deleted` = 1
                WHERE `alias` = \'' . pSQL(self::TMP_ALIAS) . '\' AND `id_customer` = 0 AND `deleted` = 0
                AND `date_upd` < DATE_SUB(NOW(), INTERVAL 3 DAY)');
        }

        $cart = $this->context->cart;
        $customer = $this->context->customer;
        $idDelivery = (int) $cart->id_address_delivery;

        if ($this->isKnown()) {
            $own = $idDelivery && Customer::customerHasAddress((int) $customer->id, $idDelivery);
            // la primera vez en este carrito se pone la dirección del último pedido (PrestaShop pone la primera)
            if ((int) $this->context->cookie->jco_addr_cart !== (int) $cart->id) {
                $this->context->cookie->jco_addr_cart = (int) $cart->id;
                list($lastD, $lastI) = $this->lastUsedAddresses();
                if ($lastD && $lastD !== $idDelivery) {
                    $this->useDeliveryAddress($lastD, $lastI === $lastD, $lastI !== $lastD ? $lastI : 0);

                    return;
                }
            }
            if (!$own && !$this->isTmpAddress($idDelivery)) {
                list($lastD) = $this->lastUsedAddresses();
                if ($lastD) {
                    $this->useDeliveryAddress($lastD, true);

                    return;
                }
                $this->tmpAddress($this->defaultCountryId());

                return;
            }
        } elseif (!$this->isTmpAddress($idDelivery)) {
            $this->tmpAddress($this->defaultCountryId());

            return;
        }
        // aunque la dirección no cambie, lo que calcularon antes la cabecera y otros módulos no vale aquí
        $this->flushCaches();
        $this->syncCountry();
        $this->fixDeliveryOption();
    }

    /* ------------------------------------------------------------------ */
    /*  Piezas del checkout de PrestaShop                                  */
    /* ------------------------------------------------------------------ */

    protected function session()
    {
        if (!$this->session) {
            $finder = new DeliveryOptionsFinder($this->context, $this->getTranslator(), $this->objectPresenter, new PriceFormatter());
            $this->session = new CheckoutSession($this->context, $finder);
        }

        return $this->session;
    }

    protected function guestAllowed()
    {
        return (bool) Configuration::get('PS_GUEST_CHECKOUT_ENABLED');
    }

    /* ------------------------------------------------------------------ */
    /*  Campos                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Aplica la configuración de campos a un formulario ya rellenado (fillWith).
     * Nunca se quita ni se hace opcional un campo que PrestaShop exige para ese país.
     *
     * $role: particular | autonomo | empresa (dirección que factura, o cliente) | none (solo entrega)
     * $hideNames: nombre y apellidos salen de «Tus datos» (dirección principal)
     *
     * @return array nombres a no pintar
     */
    protected function applyFieldConfig($form, $section, $role, $hideNames = false, $aliasDefault = '')
    {
        $cfg = JcoConfig::fields();
        $cfg = isset($cfg[$section]) ? $cfg[$section] : [];
        $hidden = [];
        $extra = JcoConfig::companyExtra();
        $biz = in_array($role, ['autonomo', 'empresa'], true);
        $none = $role === 'none';

        foreach ($cfg as $name => $c) {
            $field = $form->getField($name);
            if (!$field) {
                continue;
            }
            if ($name === 'alias') {
                // PrestaShop lo da por obligatorio, pero si se deja vacío se pone uno al guardar
                $field->setRequired(false);
            }
            $psRequired = $field->isRequired();
            $hide = !$c['active'];
            $keep = $name === 'alias';
            $isNames = $section === 'address' && $hideNames && in_array($name, ['firstname', 'lastname'], true);
            if ($isNames) {
                $hide = true;
            }
            if ($section === 'address') {
                $flag = !empty($c['company']);
                if ($name === 'company') {
                    // razón social: solo empresas
                    if ($role === 'empresa') {
                        $hide = false;
                        if (!$psRequired) {
                            $field->setRequired(true);
                            $psRequired = true;
                        }
                    } elseif ($flag || $none || $role === 'autonomo') {
                        $hide = true;
                    }
                } elseif ($name === 'vat_number') {
                    // empresa = razón social + CIF/NIF-IVA (como siempre); el autónomo lo pone si lo tiene
                    if ($role === 'empresa') {
                        $hide = false;
                        if (!$psRequired) {
                            $field->setRequired(true);
                            $psRequired = true;
                        }
                    } elseif ($role === 'autonomo') {
                        // el autónomo va con su NIF en el DNI: sin NIF-IVA (si lo rellenara, al importar podría
                        // tomarse por empresa). Solo si el país no tiene campo DNI, el NIF va aquí.
                        $hide = (bool) $form->getField('dni');
                    } elseif ($flag || $none) {
                        $hide = true;
                    }
                } elseif ($name === 'dni') {
                    if ($role === 'empresa' && $form->getField('vat_number')) {
                        // la empresa va con su CIF en el NIF-IVA; el DNI solo si PrestaShop lo exige en ese país
                        // (lleva el CIF por detrás, por si validardni u otro módulo lo pide)
                        $hide = true;
                        $keep = true;
                    } elseif ($biz) {
                        // NIF del autónomo (o CIF si el país no tiene campo NIF-IVA): obligatorio
                        $hide = false;
                        if (!$psRequired) {
                            $field->setRequired(true);
                            $psRequired = true;
                        }
                    } elseif ($none) {
                        // la dirección de solo entrega no lo pide (lleva el de la facturación, por si algún módulo lo exige)
                        $hide = true;
                        $keep = true;
                    }
                } elseif ($flag && !$biz) {
                    $hide = true;
                }
                if ($name === 'postcode') {
                    $country = $form->getFormatter()->getCountry();
                    if (!$country->need_zip_code && !$psRequired) {
                        $hide = true;
                    }
                }
                if ($name === 'id_state') {
                    $country = $form->getFormatter()->getCountry();
                    if ($country->contains_states) {
                        $field->setRequired(true);
                        $psRequired = true;
                    }
                }
            }
            if ($hide && (!$psRequired || $isNames)) {
                $hidden[] = $name;
                if (!$isNames) {
                    $field->setRequired(false);
                    if (!$keep) {
                        $field->setValue('');
                    }
                }
                continue;
            }
            if (!$psRequired && !empty($c['required'])) {
                $field->setRequired(true);
            }
        }
        // autónomo sin campo DNI en el formato del país: el NIF va en el NIF-IVA
        if ($section === 'address' && $role === 'autonomo' && !$form->getField('dni') && ($vat = $form->getField('vat_number'))) {
            $vat->setRequired(true);
        }
        // campos de otros módulos que van con la factura de autónomo o empresa (recargo de equivalencia...)
        if (!$biz && $extra) {
            $tpl = $form->getTemplateVariables();
            foreach (array_keys(isset($tpl['formFields']) ? (array) $tpl['formFields'] : []) as $key) {
                $field = $form->getField($key);
                if (!$field || $field->isRequired()) {
                    continue;
                }
                foreach ($extra as $name) {
                    // por nombre del campo, por su clave o por el módulo que lo añade («equivalencesurcharge_...»)
                    if ($key === $name || $field->getName() === $name || strpos((string) $key, $name . '_') === 0) {
                        $hidden[] = $key;
                        $field->setValue('');
                        break;
                    }
                }
            }
        }
        // alias: lo escribe el cliente (opcional); vacío, al guardar se pone uno según la dirección
        if ($section === 'address' && ($alias = $form->getField('alias'))) {
            if ($aliasDefault !== '' && trim((string) $alias->getValue()) === '') {
                $alias->setValue($aliasDefault);
            }
        }

        return $hidden;
    }

    /**
     * Campos listos para la plantilla: en el orden configurado, con los textos propios y sin los ocultos.
     * Los que no están en la configuración (de otros módulos) van detrás, en su orden.
     */
    protected function presentFields(array $formFields, $section, array $hidden, $prefix, array $skip = [], $role = 'particular')
    {
        $cfg = JcoConfig::fields();
        $cfg = isset($cfg[$section]) ? $cfg[$section] : [];
        $idLang = (int) $this->context->language->id;
        $out = [];
        $done = [];
        $errors = isset($this->fieldErrors[$prefix]) ? $this->fieldErrors[$prefix] : [];

        $add = function ($name, array $f) use (&$out, &$done, $cfg, $idLang, $prefix, $errors, $hidden, $skip, $role, $section) {
            if (isset($done[$name]) || in_array($name, $skip, true)) {
                return;
            }
            $done[$name] = true;
            if (in_array($name, $hidden, true)) {
                return;
            }
            if ($name === 'id_state') {
                // PrestaShop lo traduce como «Estado»; en el checkout se entiende mejor «Provincia»
                $f['label'] = $this->module->l('Provincia', 'checkout');
            }
            if (isset($cfg[$name])) {
                if ($t = JcoConfig::text($cfg[$name], 'label', $idLang)) {
                    $f['label'] = $t;
                }
                $f['help'] = JcoConfig::text($cfg[$name], 'help', $idLang);
            }
            if ($section === 'address') {
                if ($name === 'company' && $role === 'empresa') {
                    $f['label'] = $this->module->l('Razón social', 'checkout');
                } elseif ($name === 'dni' && $role === 'empresa') {
                    $f['label'] = $this->module->l('CIF', 'checkout');
                } elseif ($name === 'dni' && $role === 'autonomo') {
                    $f['label'] = $this->module->l('NIF', 'checkout');
                } elseif ($name === 'vat_number' && $role === 'empresa') {
                    $f['label'] = $this->module->l('CIF / NIF-IVA', 'checkout');
                } elseif ($name === 'vat_number' && $role === 'autonomo') {
                    $f['label'] = $this->module->l('NIF-IVA intracomunitario', 'checkout');
                    if (empty($f['help'])) {
                        $f['help'] = $this->module->l('Solo si haces operaciones intracomunitarias.', 'checkout');
                    }
                }
            }
            if ($section === 'address' && $name === 'alias') {
                if (!isset($cfg[$name]) || !JcoConfig::text($cfg[$name], 'label', $idLang)) {
                    $f['label'] = $this->module->l('Nombre de la dirección', 'checkout');
                }
                if (empty($f['help'])) {
                    $f['help'] = $this->module->l('Para reconocerla en tu cuenta. Ej.: Casa, Trabajo, Almacén.', 'checkout');
                }
            }
            if ($section === 'customer' && $name === 'password' && empty($f['help'])) {
                $f['help'] = $this->passwordHint();
            }
            // los campos de módulos van en el formulario como «modulo_campo», pero PrestaShop los lee
            // y da sus errores por su nombre real («customer_privacy», «psgdpr»...): se usa siempre ese
            $real = !empty($f['name']) ? (string) $f['name'] : $name;
            $f['input_name'] = $prefix . '[' . $real . ']';
            $f['input_id'] = 'jco-' . $prefix . '-' . $real;
            $f['key'] = $prefix . '.' . $real;
            if (!empty($errors[$real])) {
                $f['errors'] = (array) $errors[$real];
            }
            if (!isset($f['help'])) {
                $f['help'] = null;
            }
            $out[] = $f;
        };

        foreach (array_keys($cfg) as $name) {
            if (isset($formFields[$name])) {
                $add($name, $formFields[$name]);
            }
        }
        foreach ($formFields as $name => $f) {
            $add($name, $f);
        }

        return $out;
    }

    /** Formulario de cliente de PrestaShop (con los campos de los módulos: RGPD, newsletter, recargo...) */
    protected function buildCustomerForm(array $values, $createAccount, $role)
    {
        $form = $this->makeCustomerForm();
        $form->setGuestAllowed($this->guestAllowed() && !$createAccount);
        $form->fillWith($values);
        $hidden = $this->applyFieldConfig($form, 'customer', $role);

        return [$form, $hidden];
    }

    /** Formulario de dirección de PrestaShop para ese país */
    protected function buildAddressForm(array $values, $role, $hideNames = false, $aliasDefault = '')
    {
        $form = $this->makeAddressForm();
        if (empty($values['id_country'])) {
            $values['id_country'] = (int) $this->context->country->id;
        }
        $form->fillWith($values);
        $hidden = $this->applyFieldConfig($form, 'address', $role, $hideNames, $aliasDefault);

        return [$form, $hidden];
    }

    /** Tipos de factura que ofrece la tienda */
    protected function invoiceTypes()
    {
        $all = [
            'particular' => $this->module->l('Particular', 'checkout'),
            'autonomo' => $this->module->l('Autónomo', 'checkout'),
            'empresa' => $this->module->l('Empresa', 'checkout'),
        ];
        $on = array_intersect(array_keys($all), array_map('trim', explode(',', (string) JcoConfig::get('INVOICE_TYPES'))));
        if (!$on) {
            $on = ['particular'];
        }
        $out = [];
        foreach ($on as $id) {
            $out[$id] = $all[$id];
        }

        return $out;
    }

    protected function invoiceType(array $jco)
    {
        $types = array_keys($this->invoiceTypes());
        $t = isset($jco['invoice_type']) ? (string) $jco['invoice_type'] : '';
        if (in_array($t, $types, true)) {
            return $t;
        }
        // cliente que ya compró a nombre de una empresa
        if ($this->isKnown() && in_array('empresa', $types, true)) {
            $last = $this->lastUsedAddresses();
            $id = $last[1] ?: $last[0];
            if ($id) {
                $addr = new Address((int) $id);
                if (Validate::isLoadedObject($addr) && trim((string) $addr->company) !== '') {
                    return 'empresa';
                }
            }
        }
        $d = (string) JcoConfig::get('INVOICE_DEFAULT');

        return in_array($d, $types, true) ? $d : $types[0];
    }

    /**
     * Qué es cada formulario de dirección. El de «delivery» es siempre la entrega y el de «invoice» la facturación.
     * - una sola dirección: «delivery» vale para las dos y lleva los datos fiscales
     * - dos direcciones: los datos fiscales van en «invoice»; «delivery» solo es la entrega
     * main = la que se ve primero (sin repetir nombre si se usan los de «Tus datos")
     */
    protected function roles(array $jco)
    {
        $type = $this->invoiceType($jco);
        $biz = $type !== 'particular';
        $other = !empty($jco['invoice_other']);

        return [
            'type' => $type,
            'biz' => $biz,
            'other' => $other,
            'delivery' => $other ? 'none' : $type,
            'invoice' => $type,
            'main' => $other && $biz ? 'invoice' : 'delivery',
        ];
    }

    /** Dirección guardada que el cliente está editando en el checkout (0 = ninguna) */
    protected function editId($prefix, array $jco)
    {
        $id = isset($jco[$prefix . '_edit']) ? (int) $jco[$prefix . '_edit'] : 0;
        $mode = isset($jco[$prefix . '_mode']) ? (string) $jco[$prefix . '_mode'] : 'new';
        if (!$id || $mode !== 'new' || !$this->isKnown() || !Customer::customerHasAddress((int) $this->context->customer->id, $id)) {
            return 0;
        }

        return $id;
    }

    /** Valores de una dirección guardada para rellenar el formulario */
    protected function savedAddressValues($id)
    {
        $a = new Address((int) $id);
        $out = [];
        foreach (['alias', 'company', 'firstname', 'lastname', 'vat_number', 'dni', 'address1', 'address2', 'postcode', 'city',
            'id_country', 'id_state', 'phone', 'phone_mobile', 'other'] as $k) {
            if (property_exists($a, $k)) {
                $out[$k] = (string) $a->{$k};
            }
        }

        return $out;
    }

    /** Alias si el cliente no pone ninguno */
    protected function aliasDefault($prefix, array $roles)
    {
        if (!$roles['other']) {
            return $this->module->l('Mi dirección', 'checkout');
        }

        return $prefix === 'invoice' ? $this->module->l('Facturación', 'checkout') : $this->module->l('Entrega', 'checkout');
    }

    protected function hideNames($prefix, array $roles)
    {
        if ($roles['main'] !== $prefix) {
            return false;
        }
        $mode = (string) JcoConfig::get('ADDR_NAMES');
        if ($mode === 'customer') {
            return true;
        }
        // «sync»: a la vista (y copiados de «Tus datos») en Particular y Autónomo; en Empresa no
        return $mode === 'sync' && $roles['type'] === 'empresa';
    }

    /** Nombre y apellidos de «Tus datos» */
    protected function customerNames(array $posted)
    {
        if ($this->isKnown()) {
            return ['firstname' => $this->context->customer->firstname, 'lastname' => $this->context->customer->lastname];
        }
        $c = isset($posted['customer']) ? (array) $posted['customer'] : [];

        return [
            'firstname' => isset($c['firstname']) ? (string) $c['firstname'] : '',
            'lastname' => isset($c['lastname']) ? (string) $c['lastname'] : '',
        ];
    }

    /** Valores de una dirección listos para validar o guardar */
    protected function addressValues(array $values, $prefix, array $roles, array $names)
    {
        // la principal con los de «Tus datos»; la segunda empieza con ellos y el cliente los cambia si es otra persona
        foreach (['firstname', 'lastname'] as $k) {
            if ($this->hideNames($prefix, $roles) || !isset($values[$k]) || trim((string) $values[$k]) === '') {
                $values[$k] = $names[$k];
            }
        }
        // empresa: el DNI no se pide, pero lleva el CIF (sin el prefijo del país) por si algún módulo lo exige
        if ($roles[$prefix] === 'empresa' && (!isset($values['dni']) || trim((string) $values['dni']) === '') && !empty($values['vat_number'])) {
            $vat = Tools::strtoupper(preg_replace('/[\s.\-]/', '', (string) $values['vat_number']));
            $iso = !empty($values['id_country']) ? (string) Country::getIsoById((int) $values['id_country']) : '';
            if ($iso !== '' && strpos($vat, Tools::strtoupper($iso)) === 0 && Tools::strlen($vat) > 9) {
                $vat = Tools::substr($vat, 2);
            }
            $values['dni'] = $vat;
        }
        unset($values['id_address'], $values['token'], $values['id_customer']);

        return $values;
    }

    /** Reglas de contraseña de la tienda, en una línea */
    protected function passwordHint()
    {
        if (Configuration::hasKey('PS_SECURITY_PASSWORD_POLICY_MINIMUM_LENGTH')) {
            $min = (int) Configuration::get('PS_SECURITY_PASSWORD_POLICY_MINIMUM_LENGTH');
            $max = (int) Configuration::get('PS_SECURITY_PASSWORD_POLICY_MAXIMUM_LENGTH');
            $txt = $max ? sprintf($this->module->l('Entre %d y %d caracteres.', 'checkout'), $min, $max) : sprintf($this->module->l('Mínimo %d caracteres.', 'checkout'), $min);
            $score = (int) Configuration::get('PS_SECURITY_PASSWORD_POLICY_MINIMUM_SCORE');
            $names = [
                $this->module->l('muy débil', 'checkout'),
                $this->module->l('débil', 'checkout'),
                $this->module->l('media', 'checkout'),
                $this->module->l('fuerte', 'checkout'),
                $this->module->l('muy fuerte', 'checkout'),
            ];
            if ($score > 0 && isset($names[$score])) {
                $txt .= ' ' . sprintf($this->module->l('Seguridad mínima: %s (mezcla palabras, números y símbolos).', 'checkout'), $names[$score]);
            }

            return $txt;
        }

        return sprintf($this->module->l('Mínimo %d caracteres.', 'checkout'), defined('Validate::PASSWORD_LENGTH') ? Validate::PASSWORD_LENGTH : 5);
    }

    /**
     * Errores de la contraseña con las reglas de la tienda (las del formulario de cliente de PrestaShop;
     * en 1.7, que no las comprueba hasta guardar, la longitud mínima).
     */
    protected function passwordErrors(array $customerValues)
    {
        $pw = isset($customerValues['password']) ? (string) $customerValues['password'] : '';
        if ($pw === '') {
            return [$this->module->l('Escribe una contraseña para tu cuenta.', 'checkout')];
        }
        if (!method_exists('Validate', 'isAcceptablePasswordLength')) {
            $min = defined('Validate::PASSWORD_LENGTH') ? Validate::PASSWORD_LENGTH : 5;

            return Validate::isPasswd($pw, $min) ? [] : [sprintf($this->module->l('La contraseña debe tener al menos %d caracteres.', 'checkout'), $min)];
        }
        list($form) = $this->buildCustomerForm($customerValues, true, 'particular');
        $form->validate();
        $errors = $form->getErrors();

        return isset($errors['password']) ? array_values(array_unique(array_filter((array) $errors['password']))) : [];
    }

    /** ¿Ya hay una cuenta (no invitado) con ese email? */
    protected function emailHasAccount($email)
    {
        $email = trim((string) $email);

        return $email !== '' && Validate::isEmail($email) && (bool) Customer::customerExists($email, false, true);
    }

    protected function addressValuesFromTmp()
    {
        $id = (int) $this->context->cart->id_address_delivery;
        $info = $id ? Address::getCountryAndState($id) : null;

        return [
            'id_country' => $info && !empty($info['id_country']) ? (int) $info['id_country'] : $this->defaultCountryId(),
            'id_state' => $info && !empty($info['id_state']) ? (int) $info['id_state'] : 0,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Datos para las plantillas                                          */
    /* ------------------------------------------------------------------ */

    protected function pageVars(array $posted = [])
    {
        $jco = isset($posted['jco']) ? (array) $posted['jco'] : [];
        $vars = [
            'jco' => [
                'url' => $this->context->link->getModuleLink('josracheckout', 'checkout'),
                'token' => Tools::getToken(false),
                'simple_header' => (bool) JcoConfig::get('SIMPLE_HEADER'),
                'head' => JcoConfig::get('SIMPLE_HEADER') ? $this->simpleHeadVars() : [],
                'honeypot' => (bool) JcoConfig::get('HONEYPOT'),
                'colors' => [
                    'accent' => JcoConfig::get('COLOR_ACCENT'),
                    'accent_text' => JcoConfig::get('COLOR_ACCENT_TEXT'),
                    'ink' => JcoConfig::get('COLOR_INK'),
                ],
                'cart_url' => $this->context->link->getPageLink('cart', null, null, ['action' => 'show']),
                'skip_cart' => (bool) JcoConfig::get('SKIP_CART'),
            ],
        ];
        $vars['jco']['customer'] = $this->customerVars($posted);
        $vars['jco']['addresses'] = $this->addressVars($posted);
        $vars['jco']['delivery'] = $this->deliveryVars($jco);
        $vars['jco']['payment'] = $this->paymentVars();
        $vars['jco']['summary'] = $this->summaryVars();

        return $vars;
    }

    /** Datos de la cabecera y el pie simplificados (propios, no dependen del tema) */
    protected function simpleHeadVars()
    {
        $id_shop = (int) $this->context->shop->id;
        $logo = (string) Configuration::get('PS_LOGO', null, null, $id_shop);
        $logoUrl = '';
        if ($logo !== '' && file_exists(_PS_IMG_DIR_ . $logo)) {
            $logoUrl = $this->context->link->getMediaLink(_PS_IMG_ . $logo);
        }
        $links = [];
        foreach (['PS_CONDITIONS_CMS_ID'] as $key) {
            $idCms = (int) Configuration::get($key);
            if ($idCms) {
                $cms = new CMS($idCms, (int) $this->context->language->id, $id_shop);
                if (Validate::isLoadedObject($cms)) {
                    $links[] = ['title' => $cms->meta_title, 'url' => $this->context->link->getCMSLink($cms)];
                }
            }
        }
        $links[] = ['title' => $this->module->l('Contacto', 'checkout'), 'url' => $this->context->link->getPageLink('contact')];

        return [
            'name' => (string) Configuration::get('PS_SHOP_NAME', null, null, $id_shop),
            'logo' => $logoUrl,
            'home' => $this->context->link->getPageLink('index'),
            'phone' => (string) Configuration::get('PS_SHOP_PHONE', null, null, $id_shop),
            'email' => (string) Configuration::get('PS_SHOP_EMAIL', null, null, $id_shop),
            'links' => $links,
            'year' => date('Y'),
        ];
    }

    protected function customerVars(array $posted = [])
    {
        $jco = isset($posted['jco']) ? (array) $posted['jco'] : [];
        $known = $this->isKnown();
        $guest = $this->guestAllowed();
        $createAccount = !$guest || (isset($jco['create_account']) ? (bool) $jco['create_account'] : JcoConfig::get('GUEST_DEFAULT') === 'account');
        $role = $this->invoiceType($jco);
        $out = [
            'known' => $known,
            'guest_allowed' => $guest,
            'create_account' => $createAccount,
        ];
        if ($known) {
            $c = $this->context->customer;
            $out['firstname'] = $c->firstname;
            $out['lastname'] = $c->lastname;
            $out['email'] = $c->email;
            $out['is_guest'] = (bool) $c->is_guest;
            $out['logout_url'] = $this->context->link->getPageLink('index', true, null, 'mylogout');

            return $out;
        }

        list($form, $hidden) = $this->buildCustomerForm(isset($posted['customer']) ? (array) $posted['customer'] : [], $createAccount, $role);
        $tpl = $form->getTemplateVariables();
        $fields = $this->presentFields($tpl['formFields'], 'customer', $hidden, 'customer', ['password', 'new_password', 'id_customer']);
        $out['fields'] = $fields;
        $out['password'] = isset($tpl['formFields']['password']) ? $tpl['formFields']['password'] : null;
        if ($out['password']) {
            $out['password']['input_name'] = 'customer[password]';
            $out['password']['input_id'] = 'jco-customer-password';
            $out['password']['key'] = 'customer.password';
            $out['password']['value'] = '';
            $out['password']['help'] = $this->passwordHint();
            if (!empty($this->fieldErrors['customer']['password'])) {
                $out['password']['errors'] = (array) $this->fieldErrors['customer']['password'];
            }
        }
        $out['hook_create_account_form'] = isset($tpl['hook_create_account_form']) ? $tpl['hook_create_account_form'] : '';
        $out['login_url'] = $this->context->link->getPageLink('authentication', true);
        $out['password_url'] = $this->context->link->getPageLink('password', true);

        return $out;
    }

    protected function addressVars(array $posted = [])
    {
        $jco = isset($posted['jco']) ? (array) $posted['jco'] : [];
        $roles = $this->roles($jco);
        $names = $this->customerNames($posted);
        $known = $this->isKnown();
        $cart = $this->context->cart;
        $idLang = (int) $this->context->language->id;

        $saved = $known ? $this->savedAddresses() : [];
        $ids = array_column($saved, 'id');
        $last = $known ? $this->lastUsedAddresses() : [0, 0];
        $deliveryMode = isset($jco['delivery_mode']) ? (string) $jco['delivery_mode'] : '';
        if ($deliveryMode === '') {
            $deliveryMode = $saved && !$this->isTmpAddress($cart->id_address_delivery) ? (string) (int) $cart->id_address_delivery : 'new';
        }
        $invoiceOther = $roles['other'];
        $invoiceMode = isset($jco['invoice_mode']) ? (string) $jco['invoice_mode'] : '';
        if ($invoiceMode === '') {
            $invoiceMode = $last[1] && in_array($last[1], $ids, true) ? (string) $last[1] : ($saved ? (string) $saved[0]['id'] : 'new');
        }
        $pick = function ($mode) use ($saved) {
            foreach ($saved as $a) {
                if ((string) $a['id'] === (string) $mode) {
                    return $a;
                }
            }

            return null;
        };

        // formulario de entrega (nuevo): el país es el de la dirección provisional
        $dEdit = $this->editId('delivery', $jco);
        $iEdit = $this->editId('invoice', $jco);
        $dValues = isset($posted['delivery']) ? (array) $posted['delivery'] : [];
        if ($dEdit && isset($jco['delivery_load']) && (int) $jco['delivery_load'] === $dEdit) {
            // «Editar»: el formulario se abre con los datos de esa dirección
            $dValues = $this->savedAddressValues($dEdit);
        }
        $dValues = array_merge($this->addressValuesFromTmp(), $dValues);
        if ($known && empty($dValues['phone']) && $saved) {
            $last = new Address((int) $saved[0]['id']);
            $dValues['phone'] = $last->phone;
        }
        // nombre y apellidos empiezan con los de «Tus datos»: si es otra persona, se cambian
        foreach (['firstname', 'lastname'] as $k) {
            if (empty($dValues[$k])) {
                $dValues[$k] = $names[$k];
            }
        }
        // los datos fiscales van en la dirección que factura: la única o la de facturación aparte
        list($dForm, $dHidden) = $this->buildAddressForm($dValues, $roles['delivery'], $this->hideNames('delivery', $roles));
        $dTpl = $dForm->getTemplateVariables();

        $iValues = isset($posted['invoice']) ? (array) $posted['invoice'] : [];
        if ($iEdit && isset($jco['invoice_load']) && (int) $jco['invoice_load'] === $iEdit) {
            $iValues = $this->savedAddressValues($iEdit);
        }
        if (empty($iValues['id_country'])) {
            $iValues['id_country'] = $dValues['id_country'];
        }
        foreach (['firstname', 'lastname'] as $k) {
            if (empty($iValues[$k])) {
                $iValues[$k] = $roles['main'] !== 'invoice' && isset($dValues[$k]) && $dValues[$k] !== '' ? $dValues[$k] : $names[$k];
            }
        }
        list($iForm, $iHidden) = $this->buildAddressForm($iValues, $roles['invoice'], $this->hideNames('invoice', $roles));
        $iTpl = $iForm->getTemplateVariables();

        $types = [];
        foreach ($this->invoiceTypes() as $id => $name) {
            $types[] = ['id' => $id, 'name' => $name];
        }
        $notes = [
            'particular' => '',
            'autonomo' => $this->module->l('La factura sale a tu nombre, con tu NIF y tu domicilio fiscal.', 'checkout'),
            'empresa' => $this->module->l('La factura sale a nombre de la empresa (razón social y CIF), con su domicilio fiscal. Solo para sociedades: si eres autónomo, elige «Autónomo».', 'checkout'),
        ];

        return [
            'saved' => $saved,
            'saved_count' => count($saved),
            'saved_json' => json_encode(array_map(function ($a) {
                return ['id' => $a['id'], 'alias' => $a['alias'], 'html' => $a['formatted'], 'short' => $a['short'], 'text' => $a['text']];
            }, $saved)),
            'delivery_selected' => $pick($deliveryMode),
            'invoice_selected' => $pick($invoiceMode),
            'delivery_mode' => $deliveryMode,
            'invoice_mode' => $invoiceMode,
            'invoice_other' => $invoiceOther,
            'delivery_edit' => $dEdit,
            'invoice_edit' => $iEdit,
            'delivery_edit_alias' => $dEdit ? (string) (new Address($dEdit))->alias : '',
            'invoice_edit_alias' => $iEdit ? (string) (new Address($iEdit))->alias : '',
            'types' => $types,
            'type' => $roles['type'],
            'type_note' => $notes[$roles['type']],
            'biz' => $roles['biz'],
            'main' => $roles['main'],
            'delivery_fields' => $this->presentFields($dTpl['formFields'], 'address', $dHidden, 'delivery', ['token', 'id_address', 'id_customer'], $roles['delivery']),
            'invoice_fields' => $this->presentFields($iTpl['formFields'], 'address', $iHidden, 'invoice', ['token', 'id_address', 'id_customer'], $roles['invoice']),
            'photon' => $this->photonEnabled(),
        ];
    }

    /** @var array|null direcciones del cliente (una vez por petición) */
    protected $savedCache = null;

    /**
     * Direcciones guardadas del cliente: la última usada primero y luego las más recientes.
     * No se pintan todas: el cliente ve la elegida y busca entre las demás.
     */
    protected function savedAddresses()
    {
        if ($this->savedCache !== null) {
            return $this->savedCache;
        }
        $idLang = (int) $this->context->language->id;
        $last = $this->lastUsedAddresses();
        $rows = $this->context->customer->getAddresses($idLang);
        usort($rows, function ($a, $b) use ($last) {
            $ra = in_array((int) $a['id_address'], $last, true) ? 0 : 1;
            $rb = in_array((int) $b['id_address'], $last, true) ? 0 : 1;

            return $ra !== $rb ? $ra - $rb : (int) $b['id_address'] - (int) $a['id_address'];
        });
        $out = [];
        foreach ($rows as $a) {
            $obj = new Address((int) $a['id_address'], $idLang);
            $plain = AddressFormat::generateAddress($obj, [], "\n");
            $out[] = [
                'id' => (int) $a['id_address'],
                'alias' => $a['alias'],
                'formatted' => nl2br(htmlspecialchars($plain, ENT_QUOTES, 'UTF-8')),
                'short' => trim($obj->firstname . ' ' . $obj->lastname) . ' · ' . $obj->address1 . ', ' . trim($obj->postcode . ' ' . $obj->city),
                'text' => $a['alias'] . ' ' . str_replace("\n", ' ', $plain) . ' ' . $obj->company . ' ' . $obj->phone . ' ' . $obj->dni,
            ];
        }

        return $this->savedCache = $out;
    }

    /** Direcciones de entrega y facturación del último pedido (si siguen siendo del cliente) o la más reciente */
    protected function lastUsedAddresses()
    {
        $idCustomer = (int) $this->context->customer->id;
        $row = Db::getInstance()->getRow('SELECT `id_address_delivery`, `id_address_invoice` FROM `' . _DB_PREFIX_ . 'orders`
            WHERE `id_customer` = ' . $idCustomer . ' ORDER BY `date_add` DESC');
        $d = $row ? (int) $row['id_address_delivery'] : 0;
        $i = $row ? (int) $row['id_address_invoice'] : 0;
        $ok = function ($id) use ($idCustomer) {
            return $id && Customer::customerHasAddress($idCustomer, $id) && Address::isValid($id);
        };
        if (!$ok($d)) {
            $d = (int) Db::getInstance()->getValue('SELECT MAX(`id_address`) FROM `' . _DB_PREFIX_ . 'address`
                WHERE `id_customer` = ' . $idCustomer . ' AND `deleted` = 0 AND `active` = 1');
        }
        if (!$ok($i)) {
            $i = $d;
        }

        return [$d, $i];
    }

    protected function photonEnabled()
    {
        return (bool) JcoConfig::get('PHOTON');
    }

    protected function photonCountries()
    {
        $ids = JcoConfig::getJson('PHOTON_COUNTRIES');
        $out = [];
        foreach ($this->countries() as $c) {
            if (!$ids || in_array((int) $c['id_country'], $ids, true)) {
                $out[(int) $c['id_country']] = Tools::strtolower($c['iso_code']);
            }
        }

        return $out;
    }

    /** Orden configurado (id_reference de transportista / nombre de módulo) */
    /**
     * Transportista marcado al entrar (configurable). Solo mientras el cliente no haya elegido uno en este carrito;
     * si el configurado no llega a su zona, el primero de la lista que sí llegue.
     */
    protected function applyDefaultCarrier()
    {
        $mode = (string) JcoConfig::get('CARRIER_DEFAULT');
        $cart = $this->context->cart;
        if ($mode === '' || $mode === 'ps' || $cart->isVirtualCart()) {
            return;
        }
        if ((int) $this->context->cookie->jco_carrier_cart === (int) $cart->id) {
            return;
        }
        $idAddr = (int) $cart->id_address_delivery;
        $list = $cart->getDeliveryOptionList(null, true);
        if (empty($list[$idAddr]) || !is_array($list[$idAddr])) {
            return;
        }
        $order = $this->orderIndex('CARRIER_ORDER');
        $cands = [];
        foreach ($list[$idAddr] as $key => $opt) {
            $ref = 0;
            if (!empty($opt['carrier_list']) && is_array($opt['carrier_list'])) {
                $first = reset($opt['carrier_list']);
                if (!empty($first['instance']) && is_object($first['instance'])) {
                    $ref = (int) $first['instance']->id_reference;
                }
            }
            $cands[] = [
                'key' => (string) $key,
                'ref' => $ref,
                'price' => isset($opt['total_price_with_tax']) ? (float) $opt['total_price_with_tax'] : 0.0,
                'sort' => isset($order[(string) $ref]) ? $order[(string) $ref] : 1000 + count($cands),
            ];
        }
        if (!$cands) {
            return;
        }
        usort($cands, function ($a, $b) {
            return $a['sort'] - $b['sort'];
        });
        $target = $cands[0];
        if ($mode === 'cheapest') {
            foreach ($cands as $c) {
                if ($c['price'] < $target['price'] - 0.0001) {
                    $target = $c;
                }
            }
        } elseif ($mode !== 'first') {
            foreach ($cands as $c) {
                if ($c['ref'] === (int) $mode) {
                    $target = $c;
                    break;
                }
            }
        }
        if ($this->currentCarrierKey() !== $target['key']) {
            $cart->setDeliveryOption([$idAddr => $target['key']]);
            $cart->update();
            $this->flushCaches();
        }
    }

    protected function orderIndex($key)
    {
        return array_flip(array_map('strval', JcoConfig::getJson($key)));
    }

    protected function deliveryVars(array $jco = [])
    {
        $session = $this->session();
        $cart = $this->context->cart;
        $options = $session->getDeliveryOptions();
        if (!$options && !$cart->isVirtualCart()) {
            // red de seguridad: antes de decir «no hay transporte», se recalcula todo desde cero una vez
            $this->flushCaches();
            $cart->getDeliveryOptionList(null, true);
            $this->fixDeliveryOption();
            $options = $session->getDeliveryOptions();
        }
        $selected = $session->getSelectedDeliveryOption();
        $order = $this->orderIndex('CARRIER_ORDER');

        $list = [];
        $availableRefs = [];
        foreach ($options as $key => $opt) {
            $ref = isset($opt['id_reference']) ? (int) $opt['id_reference'] : (int) $opt['id'];
            $availableRefs[$ref] = true;
            $opt['key'] = (string) $key;
            $opt['sort'] = isset($order[(string) $ref]) ? $order[(string) $ref] : 1000 + count($list);
            $opt['is_free_price'] = $this->isFreeOption($cart, $key);
            // destino sin impuestos (Canarias, Ceuta, Melilla, fuera de la UE...): no decir «imp. incl.»
            $noTax = $opt['is_free_price'] ? null : $this->optionTaxFree($cart, $key);
            if ($noTax !== null) {
                $opt['price'] = Configuration::get('PS_TAX_DISPLAY')
                    ? sprintf($this->module->l('%s sin impuestos', 'checkout'), $this->price($noTax))
                    : $this->price($noTax);
                $opt['tax_free'] = true;
            }
            $list[] = $opt;
        }
        usort($list, function ($a, $b) {
            return $a['sort'] - $b['sort'];
        });

        $unavailable = [];
        if (JcoConfig::get('UNAVAILABLE') === 'show') {
            $all = Carrier::getCarriers((int) $this->context->language->id, true, false, false, null, Carrier::ALL_CARRIERS);
            foreach ($all as $c) {
                $ref = (int) $c['id_reference'];
                if (!isset($availableRefs[$ref])) {
                    $unavailable[] = [
                        'name' => $c['name'],
                        'sort' => isset($order[(string) $ref]) ? $order[(string) $ref] : 1000 + count($unavailable),
                        'logo' => file_exists(_PS_SHIP_IMG_DIR_ . (int) $c['id_carrier'] . '.jpg') ? _THEME_SHIP_DIR_ . (int) $c['id_carrier'] . '.jpg' : '',
                    ];
                }
            }
            usort($unavailable, function ($a, $b) {
                return $a['sort'] - $b['sort'];
            });
        }

        $gift = [
            'allowed' => (bool) Configuration::get('PS_GIFT_WRAPPING') && JcoConfig::get('SHOW_GIFTWRAP'),
            'is_gift' => (bool) $cart->gift,
            'message' => (string) $cart->gift_message,
            'price' => '',
        ];
        if ($gift['allowed']) {
            $p = $cart->getGiftWrappingPrice(!Product::getTaxCalculationMethod((int) $cart->id_customer));
            $gift['price'] = $p > 0 ? $this->price($p) : '';
        }

        // sin transportes en un país que pide código postal y todavía sin escribir: se pide, no se dice «no hay»
        $needsPostcode = false;
        if (!$list && $this->isTmpAddress($cart->id_address_delivery)) {
            $tmp = new Address((int) $cart->id_address_delivery);
            $c = new Country((int) $tmp->id_country);
            $needsPostcode = (bool) $c->need_zip_code && trim((string) $tmp->postcode) === '';
        }

        return [
            'id_address' => (int) $cart->id_address_delivery,
            'needs_postcode' => $needsPostcode,
            'options' => $list,
            'selected' => $selected,
            'unavailable' => $unavailable,
            'hook_before' => Hook::exec('displayBeforeCarrier', ['cart' => $cart]),
            'hook_after' => Hook::exec('displayAfterCarrier', ['cart' => $cart]),
            'needs_carrier' => (bool) $cart->isVirtualCart() === false,
            'recyclable_allowed' => (bool) Configuration::get('PS_RECYCLABLE_PACK'),
            'recyclable' => (bool) $cart->recyclable,
            'gift' => $gift,
            'message_allowed' => (bool) JcoConfig::get('SHOW_MESSAGE'),
            'message' => $session->getMessage(),
            'freebar' => $this->freebar(),
        ];
    }

    protected function price($amount)
    {
        return (new PriceFormatter())->format((float) $amount, $this->context->currency);
    }

    protected function isFreeOption(Cart $cart, $key)
    {
        $list = $cart->getDeliveryOptionList();
        $id = (int) $cart->id_address_delivery;
        if (!isset($list[$id][$key])) {
            return false;
        }

        return (float) $list[$id][$key]['total_price_with_tax'] <= 0;
    }

    /**
     * Precio del transporte si a esta dirección no se le cobra impuesto (con y sin impuestos iguales);
     * null si lleva impuestos o no se sabe.
     */
    protected function optionTaxFree(Cart $cart, $key)
    {
        $list = $cart->getDeliveryOptionList();
        $id = (int) $cart->id_address_delivery;
        if (!Configuration::get('PS_TAX') || !isset($list[$id][$key]['total_price_without_tax'])) {
            return null;
        }
        $incl = (float) $list[$id][$key]['total_price_with_tax'];
        $excl = (float) $list[$id][$key]['total_price_without_tax'];

        return ($excl > 0 && abs($incl - $excl) < 0.005) ? $excl : null;
    }

    /** ¿El carrito entero va sin impuestos con la dirección actual? */
    protected function cartTaxFree(Cart $cart)
    {
        if (!Configuration::get('PS_TAX') || !$cart->nbProducts()) {
            return false;
        }
        $incl = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $excl = (float) $cart->getOrderTotal(false, Cart::BOTH);

        return $excl > 0 && abs($incl - $excl) < 0.005;
    }

    /** Barra «te faltan X € para el envío gratis» */
    protected function freebar()
    {
        if (!JcoConfig::get('FREEBAR') || $this->context->cart->isVirtualCart()) {
            return null;
        }
        if (Module::isEnabled('dateofdelivery') && Configuration::get('DOD_FREE_ENABLED') && Configuration::get('DOD_FREEBAR_CHECKOUT')) {
            return null; // dateofdelivery ya pinta la suya (por zona)
        }
        $cart = $this->context->cart;
        $currency = $this->context->currency;
        $thresholds = [];
        $free = (float) Configuration::get('PS_SHIPPING_FREE_PRICE');
        if ($free > 0) {
            $thresholds[] = Tools::convertPrice($free, $currency);
        }
        $rows = Db::getInstance()->executeS('SELECT `minimum_amount`, `minimum_amount_currency` FROM `' . _DB_PREFIX_ . 'cart_rule`
            WHERE `active` = 1 AND `free_shipping` = 1 AND `code` = \'\' AND `minimum_amount` > 0 AND `quantity` > 0
            AND `date_from` <= NOW() AND `date_to` >= NOW() AND `id_customer` IN (0, ' . (int) $cart->id_customer . ')');
        foreach ((array) $rows as $r) {
            $from = new Currency((int) $r['minimum_amount_currency']);
            $thresholds[] = Validate::isLoadedObject($from) ? Tools::convertPriceFull((float) $r['minimum_amount'], $from, $currency) : (float) $r['minimum_amount'];
        }
        if (!$thresholds) {
            return null;
        }
        $target = min($thresholds);
        $total = (float) $cart->getOrderTotal(true, Cart::BOTH_WITHOUT_SHIPPING);
        $left = round($target - $total, 2);

        return [
            'reached' => $left <= 0,
            'left' => $left > 0 ? $this->price($left) : '',
            'pct' => max(0, min(100, (int) round($total / $target * 100))),
        ];
    }

    /**
     * CaixaBank no operativo (y la opción de ocultarlo activada): su forma de pago no se ofrece.
     * Si toca volver a probar (cada 15 minutos) y el carrito llega al importe mínimo, se prueba aquí.
     */
    protected function ccfAvailable(Cart $cart)
    {
        if (!JcoConfig::get('CCF_AUTOHIDE') || !JosraCcfStatus::isDown()) {
            return true;
        }
        if (!JosraCcfStatus::probeDue()) {
            return false;
        }
        $total = round((float) $cart->getOrderTotal(true, Cart::BOTH), 2);
        if (!JosraCcfStatus::failureMeansDown($total)) {
            return false; // importe bajo: una respuesta vacía no dice nada, se espera a otra prueba
        }
        JosraCcfStatus::claimProbe();
        $res = JosraCcfStatus::rateList($total);
        if ($res['state'] === 'ok') {
            JosraCcfStatus::markUp();

            return true;
        }

        return false;
    }

    protected function paymentVars()
    {
        $cart = $this->context->cart;
        $isFree = 0 == (float) $cart->getOrderTotal(true, Cart::BOTH);
        $finder = new PaymentOptionsFinder();
        $options = $finder->present($isFree);
        if (is_array($options) && isset($options['caixabankconsumerfinance']) && !$this->ccfAvailable($cart)) {
            unset($options['caixabankconsumerfinance']);
        }
        if (!$isFree) {
            $options = $this->addPendingCustomerOptions((array) $options);
        }
        // orden y pago marcado: los de la zona del cliente si tiene propios, si no los generales
        $zoneCfg = $this->paymentZoneConfig();
        $order = $zoneCfg ? array_flip(array_map('strval', (array) $zoneCfg['order'])) : $this->orderIndex('PAYMENT_ORDER');
        $default = $zoneCfg ? (string) $zoneCfg['default'] : (string) JcoConfig::get('PAYMENT_DEFAULT');
        $groups = [];
        $i = 0;
        foreach ((array) $options as $module => $moduleOptions) {
            $groups[] = ['module' => $module, 'sort' => isset($order[$module]) ? $order[$module] : 1000 + $i++, 'options' => $moduleOptions];
        }
        usort($groups, function ($a, $b) {
            return $a['sort'] - $b['sort'];
        });
        $flat = [];
        $logos = JcoConfig::getJson('PAYMENT_LOGOS');
        $seen = JcoConfig::getJson('PAYMENT_SEEN');
        $seenChanged = false;
        foreach ($groups as $g) {
            $idx = 0;
            foreach ($g['options'] as $opt) {
                $key = $g['module'] . '|' . $idx++;
                // nombre de la opción sin la comisión («(+3,57 € de comisión)»), para la pestaña Pago del módulo
                $label = trim(preg_replace('/\s*\([^)]*\)\s*$/u', '', strip_tags((string) $opt['call_to_action_text'])));
                if (!isset($seen[$key]) || $seen[$key] !== $label) {
                    $seen[$key] = $label;
                    $seenChanged = true;
                }
                // logo propio subido en la pestaña Pago
                if (!empty($logos[$key]['file']) && (!empty($logos[$key]['force']) || empty($opt['logo']))
                    && is_file(_PS_MODULE_DIR_ . 'josracheckout/img/pay/' . basename($logos[$key]['file']))) {
                    $opt['logo'] = $this->module->getPathUri() . 'img/pay/' . basename($logos[$key]['file']);
                }
                // clave estable (módulo|posición) para volver a marcar la misma opción cuando se repinta el bloque
                $opt['jco_key'] = $key;
                $flat[] = $opt;
            }
        }
        if ($seenChanged) {
            JcoConfig::setJson('PAYMENT_SEEN', $seen);
        }
        // «Ver más formas de pago»: las primeras N se ven, el resto se pliega (si solo sobraría una, se ven todas)
        $visible = (int) JcoConfig::get('PAYMENT_VISIBLE');
        $more = 0;
        if (!$isFree && $visible > 0 && count($flat) - $visible >= 2) {
            $more = count($flat) - $visible;
            foreach ($flat as $i => &$opt) {
                $opt['jco_more'] = $i >= $visible;
            }
            unset($opt);
        }
        $conditions = (new ConditionsToApproveFinder($this->context, $this->getTranslator()))->getConditionsToApproveForTemplate();

        return [
            'is_free' => $isFree,
            'options' => $flat,
            'default' => $default,
            'more' => $more,
            'conditions' => $conditions,
            'hook_top' => Hook::exec('displayPaymentTop'),
            'hook_before_confirmation' => Hook::exec('displayCheckoutBeforeConfirmation'),
            'hook_binaries' => Hook::exec('displayPaymentByBinaries'),
        ];
    }

    /**
     * Orden propio de la zona del cliente (pestaña Pago > «Orden para»), o null si su zona usa el general.
     * La zona sale de la misma dirección con la que se filtran los pagos (PS_TAX_ADDRESS_TYPE), con su provincia.
     */
    protected function paymentZoneConfig()
    {
        $zones = JcoConfig::getJson('PAYMENT_ZONES');
        if (!$zones) {
            return null;
        }
        $cart = $this->context->cart;
        $type = (string) Configuration::get('PS_TAX_ADDRESS_TYPE');
        $id = $type && isset($cart->{$type}) ? (int) $cart->{$type} : 0;
        if (!$id) {
            $id = (int) $cart->id_address_delivery;
        }
        $zone = $id ? (int) Address::getZoneById($id) : 0;
        if (!$zone && Validate::isLoadedObject($this->context->country)) {
            $zone = (int) $this->context->country->id_zone;
        }

        return $zone && isset($zones[$zone]) && is_array($zones[$zone]) ? $zones[$zone] + ['order' => [], 'default' => ''] : null;
    }

    /**
     * Opción provisional para los módulos de PAY_NEEDS_CUSTOMER cuando todavía no hay cliente: solo si el módulo
     * está activo, enganchado a paymentOptions y permitido por Pago > Preferencias (moneda, país, grupo y
     * transportista; lo filtra Hook::getHookModuleExecList) y no ha devuelto ya sus opciones.
     */
    protected function addPendingCustomerOptions(array $options)
    {
        if ($this->isKnown()) {
            return $options;
        }
        $hooked = [];
        foreach ((array) Hook::getHookModuleExecList('paymentOptions') as $row) {
            if (!empty($row['module'])) {
                $hooked[$row['module']] = true;
            }
        }
        $seen = JcoConfig::getJson('PAYMENT_SEEN');
        foreach (self::PAY_NEEDS_CUSTOMER as $module => $name) {
            if (!empty($options[$module]) || empty($hooked[$module]) || !Module::isEnabled($module)) {
                continue;
            }
            $label = !empty($seen[$module . '|0']) ? $seen[$module . '|0'] : sprintf($this->module->l('Pagar con %s', 'checkout'), $name);
            $logo = '';
            if (is_file(_PS_MODULE_DIR_ . $module . '/views/img/' . $module . '_logo.png')) {
                $logo = Media::getMediaPath(_PS_MODULE_DIR_ . $module . '/views/img/' . $module . '_logo.png');
            }
            $options[$module] = [[
                'id' => 'payment-option-jco-' . $module,
                'module_name' => $module,
                'binary' => false,
                'action' => '',
                'form' => '',
                'inputs' => [],
                'logo' => $logo,
                'additionalInformation' => '',
                'call_to_action_text' => $label,
                'jco_pending' => true,
            ]];
        }

        return $options;
    }

    protected function summaryVars()
    {
        $cart = $this->context->cart;
        // regalos a elegir (josra_giftproduct): antes de presentar el carrito, por si quita alguno que ya no vale
        $giftBlock = $this->giftproductBlock($cart);
        $presented = $this->cart_presenter->present($cart, true);

        // cupones aplicados, sacados del carrito (no solo de lo que pinta el tema), para poder quitarlos siempre
        $presentedAdded = isset($presented['vouchers']['added']) ? (array) $presented['vouchers']['added'] : [];
        $applied = [];
        foreach ((array) $cart->getCartRules(CartRule::FILTER_ACTION_ALL, false) as $r) {
            $id = (int) $r['id_cart_rule'];
            $applied[] = [
                'id' => $id,
                'name' => isset($r['name']) ? $r['name'] : (isset($r['obj']->name) ? $r['obj']->name : ''),
                'code' => isset($r['code']) ? $r['code'] : '',
                'amount' => isset($presentedAdded[$id]['reduction_formatted']) ? $presentedAdded[$id]['reduction_formatted'] : '',
            ];
        }

        return [
            'cart' => $presented,
            'applied' => $applied,
            'giftproduct' => $giftBlock,
            'weight' => $this->weightVars($cart),
            'tax_mode' => (string) JcoConfig::get('TAX_DISPLAY'),
            'tax_free' => $this->cartTaxFree($cart),
            'taxes' => JcoConfig::get('TAX_DISPLAY') === 'full' ? $this->taxBreakdown() : [],
            'hook_top' => Hook::exec('displayCheckoutSummaryTop'),
            'vouchers_allowed' => (bool) CartRule::isFeatureActive(),
            'errors' => isset($this->fieldErrors['summary']) ? $this->fieldErrors['summary'] : [],
        ];
    }

    /**
     * Pesos para «Tu pedido» según la configuración: el de cada línea (clave producto-combinación-personalización)
     * y el total del carrito, con la unidad de la tienda. Mismo cálculo que PrestaShop usa para el transporte.
     */
    protected function weightVars($cart)
    {
        $out = ['line' => (bool) JcoConfig::get('WEIGHT_LINE'), 'total' => (bool) JcoConfig::get('WEIGHT_TOTAL'), 'lines' => [], 'total_value' => ''];
        if (!$out['line'] && !$out['total']) {
            return $out;
        }
        $unit = (string) Configuration::get('PS_WEIGHT_UNIT');
        if ($out['line']) {
            foreach ($cart->getProducts() as $p) {
                // PrestaShop ya deja en 'weight' el peso de la unidad: producto + combinación + personalización
                $w = isset($p['weight']) ? (float) $p['weight'] : 0.0;
                $qty = isset($p['cart_quantity']) ? (int) $p['cart_quantity'] : (int) $p['quantity'];
                if ($w <= 0 || $qty <= 0) {
                    continue;
                }
                $key = (int) $p['id_product'] . '-' . (int) $p['id_product_attribute'] . '-' . (isset($p['id_customization']) ? (int) $p['id_customization'] : 0);
                $out['lines'][$key] = [
                    'value' => $this->formatWeight($w * $qty, $unit),
                    'unit' => $qty > 1 ? $this->formatWeight($w, $unit) : '',
                ];
            }
        }
        if ($out['total']) {
            $total = (float) $cart->getTotalWeight();
            $out['total_value'] = $total > 0 ? $this->formatWeight($total, $unit) : '';
        }

        return $out;
    }

    /** Peso con hasta 3 decimales, sin ceros de más y con el separador del idioma (1,25 kg) */
    protected function formatWeight($w, $unit)
    {
        $w = round((float) $w, 3);
        $txt = rtrim(rtrim(number_format($w, 3, '.', ''), '0'), '.');
        try {
            if (method_exists($this->context, 'getCurrentLocale') && $this->context->getCurrentLocale()) {
                $txt = $this->context->getCurrentLocale()->formatNumber($w);
            }
        } catch (Exception $e) {
            // se queda con el formato sencillo
        }

        return trim($txt . ' ' . $unit);
    }

    /**
     * Desglose de impuestos del carrito: base imponible y cada impuesto (IVA 21 %, IVA 10 %, recargo de equivalencia...).
     * Se calcula por producto y envío con las reglas de impuestos de la dirección, y se ajusta al total real
     * (descuentos, envoltorio...) para que cuadre siempre con lo que se cobra.
     */
    protected function taxBreakdown()
    {
        $cart = $this->context->cart;
        $idLang = (int) $this->context->language->id;
        $incl = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $excl = (float) $cart->getOrderTotal(false, Cart::BOTH);
        $total = max(0, $incl - $excl);
        $type = (string) Configuration::get('PS_TAX_ADDRESS_TYPE');
        $idAddr = $type && isset($cart->{$type}) ? (int) $cart->{$type} : (int) $cart->id_address_delivery;
        $raw = [];
        try {
            $address = Address::initialize($idAddr, true);
            $add = function ($idGroup, $base) use (&$raw, $address, $idLang) {
                if ($base <= 0 || !$idGroup) {
                    return;
                }
                $calc = TaxManagerFactory::getManager($address, (int) $idGroup)->getTaxCalculator();
                foreach ((array) $calc->getTaxesAmount($base) as $idTax => $amount) {
                    if (!isset($raw[$idTax])) {
                        $tax = new Tax((int) $idTax, $idLang);
                        $raw[$idTax] = ['name' => (string) $tax->name, 'rate' => (float) $tax->rate, 'amount' => 0.0];
                    }
                    $raw[$idTax]['amount'] += (float) $amount;
                }
            };
            foreach ($cart->getProducts() as $p) {
                $group = isset($p['id_tax_rules_group']) ? (int) $p['id_tax_rules_group'] : (int) Product::getIdTaxRulesGroupByIdProduct((int) $p['id_product']);
                $add($group, isset($p['total']) ? (float) $p['total'] : 0.0);
            }
            $ship = (float) $cart->getTotalShippingCost(null, false);
            if ($ship > 0 && $cart->id_carrier) {
                $carrier = new Carrier((int) $cart->id_carrier);
                if (Validate::isLoadedObject($carrier)) {
                    $add((int) $carrier->getIdTaxRulesGroup(), $ship);
                }
            }
        } catch (Exception $e) {
            $raw = [];
        }
        $sum = 0.0;
        foreach ($raw as $r) {
            $sum += $r['amount'];
        }
        $lines = [];
        if ($raw && $sum > 0) {
            uasort($raw, function ($a, $b) {
                return ($b['rate'] > $a['rate']) - ($b['rate'] < $a['rate']);
            });
            $factor = $total / $sum;
            foreach ($raw as $r) {
                $amount = $r['amount'] * $factor;
                if ($amount < 0.005) {
                    continue;
                }
                $label = $r['name'] !== '' ? $r['name'] : $this->module->l('Impuestos', 'checkout');
                if (strpos($label, '%') === false && $r['rate'] > 0) {
                    $label .= ' ' . rtrim(rtrim(number_format($r['rate'], 2, ',', ''), '0'), ',') . ' %';
                }
                $lines[] = ['label' => $label, 'value' => $this->price($amount)];
            }
        } elseif ($total > 0) {
            // las reglas de impuestos no dan nada pero el carrito sí cobra impuestos: se desglosa con los tipos
            // que ha usado el propio carrito (así el resumen siempre cuadra con lo que se cobra)
            $byRate = [];
            foreach ($cart->getProducts() as $p) {
                $amount = (float) (isset($p['total_wt']) ? $p['total_wt'] : 0) - (float) (isset($p['total']) ? $p['total'] : 0);
                if ($amount > 0) {
                    $key = sprintf('%.3f', isset($p['rate']) ? (float) $p['rate'] : 0);
                    $byRate[$key] = (isset($byRate[$key]) ? $byRate[$key] : 0) + $amount;
                }
            }
            $shipTax = (float) $cart->getOrderTotal(true, Cart::ONLY_SHIPPING) - (float) $cart->getOrderTotal(false, Cart::ONLY_SHIPPING);
            $shipExcl = (float) $cart->getOrderTotal(false, Cart::ONLY_SHIPPING);
            if ($shipTax > 0.004 && $shipExcl > 0) {
                $key = sprintf('%.3f', round($shipTax / $shipExcl * 100, 1));
                $byRate[$key] = (isset($byRate[$key]) ? $byRate[$key] : 0) + $shipTax;
            }
            $sumR = array_sum($byRate);
            if ($byRate && $sumR > 0) {
                krsort($byRate, SORT_NUMERIC);
                foreach ($byRate as $rate => $amount) {
                    $lines[] = [
                        'label' => $this->module->l('IVA', 'checkout') . ' ' . rtrim(rtrim(number_format((float) $rate, 2, ',', ''), '0'), ',') . ' %',
                        'value' => $this->price($amount * $total / $sumR),
                    ];
                }
            } else {
                $lines[] = ['label' => $this->module->l('IVA', 'checkout'), 'value' => $this->price($total)];
            }
        }
        $this->taxDebug($incl, $excl, $raw, $idAddr);

        return ['base' => $this->price($excl), 'lines' => $lines];
    }

    /**
     * Diagnóstico de impuestos: solo si existe el archivo modules/josracheckout/debug-impuestos.on (se crea por FTP).
     * Cada vez que se pinta el resumen apunta en modules/josracheckout/log/impuestos.log.php qué direcciones tiene el
     * carrito, qué decide vatchecker y qué impuestos salen. Borrar el .on para dejar de registrar.
     */
    protected function taxDebug($incl, $excl, array $raw, $idTaxAddr)
    {
        $dir = _PS_MODULE_DIR_ . 'josracheckout/';
        if (!is_file($dir . 'debug-impuestos.on')) {
            return;
        }
        try {
            $cart = $this->context->cart;
            $addr = function ($id) {
                $a = new Address((int) $id);

                return Validate::isLoadedObject($a) ? ['id' => (int) $a->id, 'alias' => $a->alias, 'country' => (int) $a->id_country,
                    'postcode' => $a->postcode, 'vat' => $a->vat_number, 'dni' => $a->dni, 'company' => $a->company] : ['id' => (int) $id];
            };
            $vat = null;
            $vc = Module::getInstanceByName('vatchecker');
            if ($vc && $vc->active && method_exists($vc, 'canOrderWithoutVat')) {
                $vat = [
                    'invoice' => (bool) $vc->canOrderWithoutVat(new Address((int) $cart->id_address_invoice)),
                    'delivery' => (bool) $vc->canOrderWithoutVat(new Address((int) $cart->id_address_delivery)),
                ];
            }
            $products = [];
            foreach ($cart->getProducts() as $p) {
                $products[] = ['id' => (int) $p['id_product'], 'rate' => isset($p['rate']) ? (float) $p['rate'] : null,
                    'total' => (float) $p['total'], 'total_wt' => (float) $p['total_wt']];
            }
            $carrier = new Carrier((int) $cart->id_carrier);
            $row = [
                'date' => date('Y-m-d H:i:s'),
                'action' => (string) Tools::getValue('jco_action', 'pagina'),
                'post' => array_intersect_key((array) Tools::getValue('jco', []), array_flip(['invoice_type', 'invoice_other', 'delivery_mode', 'invoice_mode'])),
                'cart' => (int) $cart->id,
                'tax_address_type' => (string) Configuration::get('PS_TAX_ADDRESS_TYPE'),
                'tax_address' => (int) $idTaxAddr,
                'delivery' => $addr($cart->id_address_delivery),
                'invoice' => $addr($cart->id_address_invoice),
                'vatchecker_sin_iva' => $vat,
                'productos' => $products,
                'envio' => ['carrier' => (int) $cart->id_carrier, 'tax_group' => Validate::isLoadedObject($carrier) ? (int) $carrier->getIdTaxRulesGroup() : 0,
                    'excl' => (float) $cart->getOrderTotal(false, Cart::ONLY_SHIPPING), 'incl' => (float) $cart->getOrderTotal(true, Cart::ONLY_SHIPPING)],
                'total' => ['excl' => (float) $excl, 'incl' => (float) $incl],
                'desglose_reglas' => array_values(array_map(function ($r) { return [$r['name'], round($r['amount'], 2)]; }, $raw)),
            ];
            // lleva direcciones de clientes: va en un .php que empieza por exit, así no se puede leer desde la web
            // (ni con nginx sirviendo estáticos); se lee por FTP
            if (!is_dir($dir . 'log')) {
                @mkdir($dir . 'log', 0755);
                @file_put_contents($dir . 'log/index.php', '<?php exit;');
            }
            $file = $dir . 'log/impuestos.log.php';
            if (!is_file($file) || filesize($file) > 5 * 1024 * 1024) {
                @file_put_contents($file, "<?php exit; ?>\n");
            }
            @file_put_contents($file, json_encode($row, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
        } catch (Exception $e) {
            // el diagnóstico nunca debe romper el checkout
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Regalos a elegir: los pinta josra_giftproduct (si está instalado)  */
    /* ------------------------------------------------------------------ */

    protected function giftproductBlock(Cart $cart)
    {
        if (!Module::isEnabled('josra_giftproduct')) {
            return '';
        }
        $m = Module::getInstanceByName('josra_giftproduct');
        if (!$m || !method_exists($m, 'renderChoiceBlock')) {
            return '';
        }
        // pone el carrito al día (regalos que ya no valen) antes de pintar
        if (method_exists($m, 'getManager')) {
            $m->getManager()->sync($cart);
        }

        return (string) $m->renderChoiceBlock($cart, 'checkout');
    }

    /* ------------------------------------------------------------------ */
    /*  AJAX                                                               */
    /* ------------------------------------------------------------------ */

    protected function respond(array $data)
    {
        // el token de PrestaShop cambia al crear el cliente o iniciar sesión
        $data['token'] = Tools::getToken(false);
        if (!empty($data['fieldErrors']) && $this->errorLabels) {
            // nombre de cada campo con error, también de los que no se ven (exigidos por PrestaShop o por un módulo)
            $data['labels'] = $this->errorLabels;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        exit(json_encode($data));
    }

    protected function fetchPartial($name, array $vars)
    {
        $this->context->smarty->assign($vars);

        return $this->context->smarty->fetch('module:josracheckout/views/templates/front/partials/' . $name . '.tpl');
    }

    /** Vuelve a pintar los bloques pedidos */
    protected function blocks(array $which, array $posted)
    {
        $vars = $this->pageVars($posted);
        $out = [];
        foreach ($which as $b) {
            $out[$b] = $this->fetchPartial($b, $vars);
        }

        return $out;
    }

    protected function posted()
    {
        return [
            'customer' => (array) Tools::getValue('customer', []),
            'delivery' => (array) Tools::getValue('delivery', []),
            'invoice' => (array) Tools::getValue('invoice', []),
            'jco' => (array) Tools::getValue('jco', []),
        ];
    }

    protected function ajax($action)
    {
        if (Tools::getValue('token') !== Tools::getToken(false)) {
            $this->respond(['ok' => false, 'reload' => true, 'error' => $this->module->l('La sesión ha caducado. Recarga la página.', 'checkout')]);
        }
        $cart = $this->context->cart;
        if (!Validate::isLoadedObject($cart) || !$cart->nbProducts()) {
            $this->respond(['ok' => false, 'redirect' => $this->context->link->getPageLink('cart', null, null, ['action' => 'show'])]);
        }
        $posted = $this->posted();
        $jco = $posted['jco'];
        $all = ['delivery', 'payment', 'summary'];
        if (in_array($action, ['address', 'invoice', 'fields', 'carrier'], true)) {
            $this->saveState($jco);
        }

        switch ($action) {
            case 'address':
                // cambio de país/provincia (o de dirección guardada) en la entrega
                $mode = isset($jco['delivery_mode']) ? (string) $jco['delivery_mode'] : 'new';
                if ($mode !== 'new' && $this->isKnown() && Customer::customerHasAddress((int) $this->context->customer->id, (int) $mode)) {
                    $this->useDeliveryAddress((int) $mode, empty($jco['invoice_other']));
                } else {
                    $this->tmpAddress(isset($posted['delivery']['id_country']) ? (int) $posted['delivery']['id_country'] : 0,
                        isset($posted['delivery']['id_state']) ? (int) $posted['delivery']['id_state'] : 0,
                        isset($posted['delivery']['postcode']) ? (string) $posted['delivery']['postcode'] : '',
                        isset($posted['delivery']['city']) ? (string) $posted['delivery']['city'] : '');
                }
                $this->syncInvoiceAddress($jco);
                $this->applyDefaultCarrier();
                // los bloques se piden en otra petición: ver «render»
                $this->respond(['ok' => true, 'refetch' => 1]);
                // no break
            case 'invoice':
                // cambio de la dirección de facturación: los impuestos (NIF-IVA intracomunitario, recargo...) y los
                // pagos pueden depender de ella, así que se pone ya en el carrito y se recalcula el resumen
                $this->syncInvoiceAddress($jco);
                $this->flushCaches();
                $this->fixDeliveryOption();
                $this->respond(['ok' => true, 'refetch' => 1]);
                // no break
            case 'render':
                /*
                 * Bloques pintados en una petición nueva, después de cambiar las direcciones. PrestaShop guarda en
                 * Product::priceCalculation() (variable estática, no se puede vaciar) la dirección de impuestos que
                 * tenía el carrito al empezar la petición: si en la misma petición se cambia la dirección, los
                 * productos seguían con el IVA de la anterior y el transporte con el de la nueva (el «1,71 €»).
                 */
                $this->applyDefaultCarrier();
                $allowed = ['customer', 'addresses', 'delivery', 'payment', 'summary'];
                $want = array_values(array_intersect($allowed, explode(',', (string) Tools::getValue('jco_blocks'))));
                $this->respond(['ok' => true, 'blocks' => $this->blocks($want ?: $all, $posted)]);
                // no break
            case 'fields':
                // solo volver a pintar los formularios (p. ej. «factura a empresa» o país de facturación)
                $this->respond(['ok' => true, 'blocks' => $this->blocks(['customer', 'addresses'], $posted)]);
                // no break
            case 'carrier':
                $opt = Tools::getValue('delivery_option');
                if (is_array($opt) && $opt) {
                    // siempre con la dirección de entrega actual del carrito
                    $this->session()->setDeliveryOption([(int) $cart->id_address_delivery => (string) reset($opt)]);
                    Hook::exec('actionCarrierProcess', ['cart' => $cart]);
                    // el cliente ya ha elegido: no se vuelve a poner el predeterminado
                    $this->context->cookie->jco_carrier_cart = (int) $cart->id;
                    $this->context->cookie->write();
                }
                $this->respond(['ok' => true, 'blocks' => $this->blocks(['payment', 'summary'], $posted), 'delivery_option' => $this->currentCarrierKey()]);
                // no break
            case 'summary':
                // otro módulo ha cambiado el carrito (p. ej. la comisión de su método de pago): se repinta el resumen
                $this->respond(['ok' => true, 'blocks' => $this->blocks(['summary'], $posted)]);
                // no break
            case 'giftwrap':
                $this->session()->setGift(!empty($jco['gift']), isset($jco['gift_message']) ? (string) $jco['gift_message'] : '');
                $this->session()->setRecyclable(!empty($jco['recyclable']));
                $this->respond(['ok' => true, 'blocks' => $this->blocks(['payment', 'summary'], $posted)]);
                // no break
            case 'cart':
                $this->updateCartLine();
                if (!$cart->nbProducts()) {
                    $this->respond(['ok' => true, 'redirect' => $this->context->link->getPageLink('cart', null, null, ['action' => 'show'])]);
                }
                $this->respond(['ok' => true, 'blocks' => $this->blocks($all, $posted)]);
                // no break
            case 'voucher':
                $this->voucher();
                $this->respond(['ok' => true, 'blocks' => $this->blocks($all, $posted)]);
                // no break
            case 'saveaddr':
                $this->saveAddressNow($posted);
                // no break
            case 'check':
                $this->checkFields($posted);
                // no break
            case 'login':
                $this->login();
                // no break
            case 'submit':
                $this->submit($posted);
        }
        $this->respond(['ok' => false]);
    }

    protected function updateCartLine()
    {
        $cart = $this->context->cart;
        $idProduct = (int) Tools::getValue('id_product');
        $idAttr = (int) Tools::getValue('id_product_attribute');
        $idCust = (int) Tools::getValue('id_customization');
        $op = (string) Tools::getValue('op');
        if (!$idProduct) {
            return;
        }
        if ($op === 'delete') {
            $cart->deleteProduct($idProduct, $idAttr, $idCust);
        } else {
            $r = $cart->updateQty(1, $idProduct, $idAttr, $idCust, $op === 'down' ? 'down' : 'up', (int) $cart->id_address_delivery);
            if ($r === false || $r === 0) {
                $this->fieldErrors['summary'][] = $this->module->l('No hay más unidades disponibles de este producto.', 'checkout');
            } elseif ($r < 0) {
                $this->fieldErrors['summary'][] = $this->module->l('Has llegado a la cantidad mínima de este producto.', 'checkout');
            }
        }
        CartRule::autoRemoveFromCart($this->context);
        CartRule::autoAddToCart($this->context);
        $this->flushCaches();
        $this->fixDeliveryOption();
    }

    protected function voucher()
    {
        $cart = $this->context->cart;
        if ($id = (int) Tools::getValue('delete_rule')) {
            $cart->removeCartRule($id);
            CartRule::autoAddToCart($this->context);
            $this->flushCaches();

            return;
        }
        $code = trim((string) Tools::getValue('code'));
        if ($code === '' || !Validate::isCleanHtml($code)) {
            $this->fieldErrors['summary'][] = $this->module->l('Escribe un código válido.', 'checkout');

            return;
        }
        $id = (int) CartRule::getIdByCode($code);
        $rule = $id ? new CartRule($id, (int) $this->context->language->id) : null;
        if (!$rule || !Validate::isLoadedObject($rule)) {
            $this->fieldErrors['summary'][] = $this->module->l('Este código no existe.', 'checkout');

            return;
        }
        $error = $rule->checkValidity($this->context, false, true);
        if ($error) {
            $this->fieldErrors['summary'][] = (string) $error;

            return;
        }
        $cart->addCartRule($id);
        CartRule::autoAddToCart($this->context);
        $this->flushCaches();
    }

    /**
     * Comprobación mientras se escribe (DNI/NIF/CIF, NIF-IVA, teléfono, código postal), con las mismas reglas
     * que al pagar: se valida el formulario de dirección de PrestaShop, así que mandan validardni y vatchecker.
     * También el email (¿ya tiene cuenta?) y la contraseña (reglas de la tienda).
     * Solo se devuelven los errores de los campos pedidos y que tengan algo escrito.
     */
    protected function checkFields(array $posted)
    {
        $jco = $posted['jco'];
        $which = (string) Tools::getValue('which');
        if ($which === 'customer') {
            $fields = (array) Tools::getValue('fields', []);
            $c = $posted['customer'];
            $out = [];
            $notes = [];
            $good = [];
            $createAccount = !$this->guestAllowed() || !empty($jco['create_account']);
            if (in_array('email', $fields, true)) {
                $email = isset($c['email']) ? trim((string) $c['email']) : '';
                $out['customer.email'] = [];
                if ($email !== '' && !Validate::isEmail($email)) {
                    $out['customer.email'] = [$this->module->l('Revisa el email.', 'checkout')];
                } elseif ($this->emailHasAccount($email)) {
                    if ($createAccount) {
                        $out['customer.email'] = [$this->module->l('Ya existe una cuenta con este email. Inicia sesión o usa otro email.', 'checkout')];
                    } else {
                        $notes['customer.email'] = $this->module->l('Ya tienes una cuenta con este email: inicia sesión y usa tus direcciones guardadas.', 'checkout');
                    }
                }
            }
            if (in_array('password', $fields, true)) {
                $pw = isset($c['password']) ? (string) $c['password'] : '';
                $out['customer.password'] = $pw === '' ? [] : $this->passwordErrors($c);
                if ($pw !== '' && !$out['customer.password']) {
                    $good['customer.password'] = $this->module->l('Contraseña válida.', 'checkout');
                }
            }
            $this->respond(['ok' => true, 'checks' => $out, 'notes' => $notes, 'good' => $good,
                'exists' => in_array('email', $fields, true) && $this->emailHasAccount(isset($c['email']) ? $c['email'] : '')]);
        }

        $which = $which === 'invoice' ? 'invoice' : 'delivery';
        $fields = array_intersect((array) Tools::getValue('fields', []), ['dni', 'vat_number', 'phone', 'phone_mobile', 'postcode', 'company']);
        $roles = $this->roles($jco);
        $values = $this->addressValues((array) $posted[$which], $which, $roles, $this->customerNames($posted));
        list($form) = $this->buildAddressForm($values, $roles[$which], $this->hideNames($which, $roles), $this->aliasDefault($which, $roles));
        $req = $which === 'invoice'
            ? ['saveAddress' => 'invoice', 'id_address' => null, 'use_same_address' => null]
            : ['saveAddress' => 'delivery', 'id_address' => null, 'use_same_address' => $roles['other'] ? null : '1'];
        $this->withRequest($req, function () use ($form) {
            return $form->validate();
        });
        $out = [];
        $errors = $form->getErrors();
        foreach ($fields as $name) {
            $field = $form->getField($name);
            if (!$field) {
                continue;
            }
            $msgs = isset($errors[$name]) ? array_values(array_filter((array) $errors[$name])) : [];
            $out[$which . '.' . $name] = trim((string) $field->getValue()) === '' ? [] : $msgs;
        }
        $this->respond(['ok' => true, 'checks' => $out]);
    }

    protected function login()
    {
        $form = $this->makeLoginForm();
        $form->fillWith([
            'email' => (string) Tools::getValue('email'),
            'password' => (string) Tools::getValue('password'),
            'back' => '',
        ]);
        if ($form->submit()) {
            $this->respond(['ok' => true, 'reload' => true]);
        }
        $errors = [];
        foreach ($form->getErrors() as $field => $msgs) {
            foreach ((array) $msgs as $m) {
                $errors[] = $m;
            }
        }
        foreach ((array) $this->errors as $m) {
            $errors[] = $m;
        }
        $this->respond(['ok' => false, 'errors' => $errors ?: [$this->module->l('Email o contraseña incorrectos.', 'checkout')]]);
    }

    /* ------------------------------------------------------------------ */
    /*  Pagar: validar todo, crear cliente y direcciones                    */
    /* ------------------------------------------------------------------ */

    /** Ejecuta $fn con parámetros de petición simulados (validardni mira saveAddress/id_address) */
    protected function withRequest(array $vars, callable $fn)
    {
        $backupPost = $_POST;
        $backupGet = $_GET;
        // validardni solo aplica sus reglas de checkout si la página es "order" o "checkout".
        // Se pone solo mientras se valida: fijo en el controlador, PrestaShop redirige a ?controller=checkout.
        $backupSelf = $this->php_self;
        $this->php_self = 'checkout';
        foreach ($vars as $k => $v) {
            if ($v === null) {
                unset($_POST[$k], $_GET[$k]);
            } else {
                $_POST[$k] = $v;
            }
        }
        try {
            return $fn();
        } finally {
            $_POST = $backupPost;
            $_GET = $backupGet;
            $this->php_self = $backupSelf;
        }
    }

    /** @var array nombre de los campos con error («delivery.dni» => «DNI») */
    protected $errorLabels = [];

    /** Deja en Parámetros avanzados > Registros por qué no se pudo completar (para saber qué campo o módulo lo frena) */
    /**
     * Campo por su nombre real o por su clave en el formulario (los de módulos van como «modulo_campo»).
     */
    protected function fieldByName($form, $name)
    {
        if ($f = $form->getField($name)) {
            return $f;
        }
        $tpl = $form->getTemplateVariables();
        foreach (array_keys(isset($tpl['formFields']) ? (array) $tpl['formFields'] : []) as $key) {
            $f = $form->getField($key);
            if ($f && ($f->getName() === $name || Tools::substr((string) $key, -Tools::strlen('_' . $name)) === '_' . $name)) {
                return $f;
            }
        }

        return null;
    }

    protected function failLog($stage, array $fieldErrors, array $general)
    {
        if (!class_exists('PrestaShopLogger')) {
            return;
        }
        $parts = [];
        foreach ($fieldErrors as $k => $msgs) {
            $parts[] = $k . (isset($this->errorLabels[$k]) ? ' «' . $this->errorLabels[$k] . '»' : '') . ': ' . implode(' ', (array) $msgs);
        }
        foreach ($general as $m) {
            $parts[] = '(general): ' . $m;
        }
        if (!$parts) {
            $parts[] = '(sin mensaje)';
        }
        try {
            PrestaShopLogger::addLog(Tools::substr('josracheckout [' . $stage . '] ' . implode(' | ', $parts), 0, 2000), 2, null, 'Cart', (int) $this->context->cart->id, true);
        } catch (Exception $e) {
            // sin registro
        }
    }

    protected function collectErrors($form, $prefix, array &$fieldErrors, array &$general)
    {
        foreach ($form->getErrors() as $field => $msgs) {
            $msgs = array_values(array_filter((array) $msgs));
            if (!$msgs) {
                continue;
            }
            if ($field === '' || $field === null) {
                $where = $prefix === 'customer' ? $this->module->l('Tus datos', 'checkout')
                    : ($prefix === 'invoice' ? $this->module->l('Dirección de facturación', 'checkout') : $this->module->l('Dirección de entrega', 'checkout'));
                foreach ($msgs as $m) {
                    $general[] = $where . ': ' . $m;
                }
            } else {
                $fieldErrors[$prefix . '.' . $field] = $msgs;
                $f = $this->fieldByName($form, $field);
                $label = $f ? trim(strip_tags((string) $f->getLabel())) : '';
                $this->errorLabels[$prefix . '.' . $field] = $label !== '' ? $label : $field;
            }
        }
    }

    /**
     * «Guardar dirección»: un cliente con direcciones guardadas que edita una o añade otra la guarda ya en su cuenta,
     * sin esperar a pagar. Se valida y se guarda igual que al pagar (formulario de PrestaShop: si la dirección ya tiene
     * pedidos, PrestaShop guarda una copia y los pedidos antiguos no cambian) y pasa a ser la elegida en el carrito.
     */
    protected function saveAddressNow(array $posted)
    {
        $which = (string) Tools::getValue('jco_which') === 'invoice' ? 'invoice' : 'delivery';
        if (!$this->isKnown() || !$this->savedAddresses()) {
            $this->respond(['ok' => false, 'errors' => [$this->module->l('Para guardar la dirección ahora tienes que haber iniciado sesión. Si no, se guarda al pagar.', 'checkout')]]);
        }
        $jco = $posted['jco'];
        $roles = $this->roles($jco);
        $invoiceOther = $roles['other'];
        if ($which === 'invoice' && !$invoiceOther) {
            $this->respond(['ok' => false, 'errors' => [$this->module->l('No hay una dirección de facturación aparte que guardar.', 'checkout')]]);
        }
        $names = $this->customerNames($posted);
        $values = $this->addressValues(isset($posted[$which]) ? (array) $posted[$which] : [], $which, $roles, $names);
        if ($which === 'delivery' && $invoiceOther && (!isset($values['dni']) || trim((string) $values['dni']) === '')) {
            // como al pagar: la de solo entrega lleva el DNI/NIF de la facturación
            $invoiceMode = isset($jco['invoice_mode']) ? (string) $jco['invoice_mode'] : 'new';
            if ($invoiceMode !== 'new' && Customer::customerHasAddress((int) $this->context->customer->id, (int) $invoiceMode)) {
                $values['dni'] = (string) (new Address((int) $invoiceMode))->dni;
            } elseif (!empty($posted['invoice']['dni'])) {
                $values['dni'] = (string) $posted['invoice']['dni'];
            }
        }
        $edit = $this->editId($which, $jco);
        $fieldErrors = [];
        $general = [];
        list($form) = $this->buildAddressForm(array_merge($values, ['token' => Tools::getToken(true, $this->context)]), $roles[$which], $this->hideNames($which, $roles), $this->aliasDefault($which, $roles));
        $ok = $this->withRequest(['saveAddress' => $which, 'id_address' => $edit ?: null, 'use_same_address' => $which === 'delivery' && !$invoiceOther ? '1' : null], function () use ($form) {
            return $form->submit();
        });
        if (!$ok || !$form->getAddress() || !$form->getAddress()->id) {
            $this->collectErrors($form, $which, $fieldErrors, $general);
            $this->failLog('guardar dirección (' . $which . ')', $fieldErrors, $general);
            $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors,
                'errors' => $general ?: ($fieldErrors ? [] : [$this->module->l('No se ha podido guardar la dirección.', 'checkout')])]);
        }
        $id = (int) $form->getAddress()->id;

        // pasa a ser la elegida (y el carrito la usa ya: transporte, impuestos y pagos)
        $jco[$which . '_mode'] = (string) $id;
        $jco[$which . '_edit'] = '';
        $this->savedCache = null;
        $this->saveState($jco);
        if ($which === 'delivery') {
            $tmp = $this->isTmpAddress($this->context->cart->id_address_delivery) ? (int) $this->context->cart->id_address_delivery : 0;
            $this->useDeliveryAddress($id, !$invoiceOther);
            if ($tmp) {
                Db::getInstance()->update('address', ['deleted' => 1], '`id_address` = ' . (int) $tmp . ' AND `id_customer` = 0');
                $this->context->cookie->jco_tmp = 0;
                $this->context->cookie->write();
            }
        }
        $this->syncInvoiceAddress($jco);
        $this->flushCaches();
        $this->fixDeliveryOption();

        // los bloques se piden en otra petición (ver «render»), con la dirección ya elegida
        $this->respond(['ok' => true, 'saved' => $id, 'which' => $which]);
    }

    /**
     * Campo trampa del antispam. Antes se llamaba jco[website] y el autocompletado de algunos navegadores (sobre todo
     * en el móvil) podía rellenarlo con una web guardada, y entonces el pedido se rechazaba. Ahora tiene un nombre que
     * los navegadores y gestores de contraseñas no rellenan; el viejo ya no cuenta.
     */
    public static function honeypotValue(array $jco)
    {
        return trim((string) (isset($jco['jco_hp']) ? $jco['jco_hp'] : ''));
    }

    protected function submit(array $posted)
    {
        $jco = $posted['jco'];
        $cart = $this->context->cart;
        $fieldErrors = [];
        $general = [];

        // antispam
        if (JcoConfig::get('HONEYPOT') && ($hp = self::honeypotValue($jco)) !== '') {
            $this->failLog('antispam: campo trampa relleno', [], ['valor: ' . Tools::substr($hp, 0, 80)]);
            $this->respond(['ok' => false, 'errors' => [$this->module->l('No se ha podido completar el pedido: el antispam ha visto relleno un campo oculto (a veces lo hace el autocompletado del navegador). Recarga la página y vuelve a pulsar «Pagar».', 'checkout')]]);
        }
        $min = (int) JcoConfig::get('MIN_SECONDS');
        $ts = (int) $this->context->cookie->jco_ts;
        if ($min > 0 && $ts && time() - $ts < $min && !$this->isKnown()) {
            $this->respond(['ok' => false, 'errors' => [$this->module->l('Has ido demasiado rápido. Espera un momento y vuelve a pulsar.', 'checkout')]]);
        }

        $known = $this->isKnown();
        $roles = $this->roles($jco);
        $createAccount = !$this->guestAllowed() || !empty($jco['create_account']);
        $invoiceOther = $roles['other'];
        $deliveryMode = isset($jco['delivery_mode']) ? (string) $jco['delivery_mode'] : 'new';
        $invoiceMode = isset($jco['invoice_mode']) ? (string) $jco['invoice_mode'] : 'new';
        $customerValues = $posted['customer'];

        if (!$cart->isVirtualCart() && !$this->currentCarrierKey()) {
            $general[] = $this->module->l('Elige cómo quieres recibir el pedido.', 'checkout');
        }

        $names = $this->customerNames($posted);

        // 1) validar el cliente
        $cForm = null;
        if (!$known) {
            if (!$createAccount) {
                $customerValues['password'] = '';
            }
            list($cForm) = $this->buildCustomerForm($customerValues, $createAccount, $roles['type']);
            if (!$cForm->validate()) {
                $this->collectErrors($cForm, 'customer', $fieldErrors, $general);
            }
            if ($createAccount && empty($fieldErrors['customer.password']) && ($pwErrors = $this->passwordErrors($customerValues))) {
                $fieldErrors['customer.password'] = $pwErrors;
            }
            // PrestaShop solo lo dice al crear la cuenta, y con un mensaje poco claro
            if ($createAccount && empty($fieldErrors['customer.email']) && $this->emailHasAccount(isset($customerValues['email']) ? $customerValues['email'] : '')) {
                $fieldErrors['customer.email'] = [$this->module->l('Ya existe una cuenta con este email. Inicia sesión o usa otro email.', 'checkout')];
            }
        }

        // 2) validar direcciones nuevas (sin guardar)
        $useSavedDelivery = $known && $deliveryMode !== 'new' && Customer::customerHasAddress((int) $this->context->customer->id, (int) $deliveryMode);
        $useSavedInvoice = $known && $invoiceOther && $invoiceMode !== 'new' && Customer::customerHasAddress((int) $this->context->customer->id, (int) $invoiceMode);
        $dValues = $this->addressValues($posted['delivery'], 'delivery', $roles, $names);
        $iValues = $this->addressValues($posted['invoice'], 'invoice', $roles, $names);
        // «Editar» una dirección guardada: se actualiza esa (PrestaShop hace una copia si ya tiene pedidos)
        $dEdit = $useSavedDelivery ? 0 : $this->editId('delivery', $jco);
        $iEdit = $useSavedInvoice || !$invoiceOther ? 0 : $this->editId('invoice', $jco);
        if ($invoiceOther && (!isset($dValues['dni']) || trim((string) $dValues['dni']) === '')) {
            // la de solo entrega lleva el DNI/NIF de la facturación (por si algún módulo lo pide)
            if ($useSavedInvoice) {
                $inv = new Address((int) $invoiceMode);
                $dValues['dni'] = (string) $inv->dni;
            } elseif (isset($iValues['dni'])) {
                $dValues['dni'] = (string) $iValues['dni'];
            }
        }
        if (!$useSavedDelivery) {
            list($dForm) = $this->buildAddressForm($dValues, $roles['delivery'], $this->hideNames('delivery', $roles), $this->aliasDefault('delivery', $roles));
            $ok = $this->withRequest(['saveAddress' => 'delivery', 'id_address' => $dEdit ?: null, 'use_same_address' => $invoiceOther ? null : '1'], function () use ($dForm) {
                return $dForm->validate();
            });
            if (!$ok) {
                $this->collectErrors($dForm, 'delivery', $fieldErrors, $general);
            }
        }
        if ($invoiceOther && !$useSavedInvoice) {
            list($iForm) = $this->buildAddressForm($iValues, $roles['invoice'], $this->hideNames('invoice', $roles), $this->aliasDefault('invoice', $roles));
            $ok = $this->withRequest(['saveAddress' => 'invoice', 'id_address' => $iEdit ?: null, 'use_same_address' => null], function () use ($iForm) {
                return $iForm->validate();
            });
            if (!$ok) {
                $this->collectErrors($iForm, 'invoice', $fieldErrors, $general);
            }
        }

        // 3) condiciones
        $conditions = (new ConditionsToApproveFinder($this->context, $this->getTranslator()))->getConditionsToApproveForTemplate();
        $accepted = (array) Tools::getValue('conditions_to_approve', []);
        foreach (array_keys($conditions) as $name) {
            if (empty($accepted[$name])) {
                $fieldErrors['conditions.' . $name] = [$this->module->l('Tienes que aceptar las condiciones para continuar.', 'checkout')];
            }
        }

        if ($fieldErrors || $general) {
            $this->failLog('validar', $fieldErrors, $general);
            $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors, 'errors' => $general]);
        }

        // lo que PrestaShop olvida al crear el cliente (dirección provisional y transportista elegido)
        $tmp = $this->isTmpAddress($cart->id_address_delivery) ? (int) $cart->id_address_delivery : 0;
        $carrierKey = $this->currentCarrierKey();

        // 4) crear el cliente (o invitado) y entrar
        if (!$known) {
            if (!$cForm->submit()) {
                $this->collectErrors($cForm, 'customer', $fieldErrors, $general);
                foreach ((array) $this->errors as $m) {
                    $general[] = $m;
                }
                $this->failLog('crear cliente', $fieldErrors, $general);
                $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors, 'errors' => $general ?: [$this->module->l('No se ha podido crear el cliente.', 'checkout')], 'captchaReset' => true]);
            }
        }

        // 5) guardar las direcciones con el formulario de PrestaShop (ya con el cliente en el contexto)
        $idDelivery = $useSavedDelivery ? (int) $deliveryMode : 0;
        $idInvoice = $useSavedInvoice ? (int) $invoiceMode : 0;
        if (!$idDelivery) {
            list($dForm) = $this->buildAddressForm(array_merge($dValues, ['token' => Tools::getToken(true, $this->context)]), $roles['delivery'], $this->hideNames('delivery', $roles), $this->aliasDefault('delivery', $roles));
            $ok = $this->withRequest(['saveAddress' => 'delivery', 'id_address' => $dEdit, 'use_same_address' => $invoiceOther ? null : '1'], function () use ($dForm) {
                return $dForm->submit();
            });
            if (!$ok || !$dForm->getAddress() || !$dForm->getAddress()->id) {
                $this->collectErrors($dForm, 'delivery', $fieldErrors, $general);
                $this->failLog('guardar dirección de entrega', $fieldErrors, $general);
                // sin recargar: el cliente ya existe y ha entrado; se repinta «Tus datos» y se corrige lo que falte
                $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors, 'blocks' => $known ? [] : $this->blocks(['customer'], $posted),
                    'errors' => $general ?: ($fieldErrors ? [] : [$this->module->l('No se ha podido guardar la dirección.', 'checkout')])]);
            }
            $idDelivery = (int) $dForm->getAddress()->id;
        }
        if ($invoiceOther && !$idInvoice) {
            list($iForm) = $this->buildAddressForm(array_merge($iValues, ['token' => Tools::getToken(true, $this->context)]), $roles['invoice'], $this->hideNames('invoice', $roles), $this->aliasDefault('invoice', $roles));
            $ok = $this->withRequest(['saveAddress' => 'invoice', 'id_address' => $iEdit, 'use_same_address' => null], function () use ($iForm) {
                return $iForm->submit();
            });
            if (!$ok || !$iForm->getAddress() || !$iForm->getAddress()->id) {
                $this->collectErrors($iForm, 'invoice', $fieldErrors, $general);
                $this->failLog('guardar dirección de facturación', $fieldErrors, $general);
                $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors, 'blocks' => $known ? [] : $this->blocks(['customer'], $posted),
                    'errors' => $general ?: ($fieldErrors ? [] : [$this->module->l('No se ha podido guardar la dirección de facturación.', 'checkout')])]);
            }
            $idInvoice = (int) $iForm->getAddress()->id;
        }

        // 6) carrito: direcciones reales, transportista, mensaje, regalo
        $cart = $this->context->cart;
        $cart->id_customer = (int) $this->context->customer->id;
        $cart->secure_key = $this->context->customer->secure_key;
        $this->useDeliveryAddress($idDelivery, !$invoiceOther, $invoiceOther ? $idInvoice : 0);
        if ($carrierKey) {
            $cart->setDeliveryOption([$idDelivery => $carrierKey]);
            $cart->update();
            $this->fixDeliveryOption();
        }
        if ($tmp) {
            Db::getInstance()->update('address', ['deleted' => 1], '`id_address` = ' . (int) $tmp . ' AND `id_customer` = 0');
            $this->context->cookie->jco_tmp = 0;
        }
        $session = $this->session();
        if (JcoConfig::get('SHOW_MESSAGE')) {
            $session->setMessage(isset($jco['message']) ? (string) $jco['message'] : '');
        }
        if (Configuration::get('PS_GIFT_WRAPPING') && JcoConfig::get('SHOW_GIFTWRAP')) {
            $session->setGift(!empty($jco['gift']), isset($jco['gift_message']) ? (string) $jco['gift_message'] : '');
        }
        if (Configuration::get('PS_RECYCLABLE_PACK')) {
            $session->setRecyclable(!empty($jco['recyclable']));
        }
        Hook::exec('actionCarrierProcess', ['cart' => $cart]);
        $this->context->cookie->write();

        // el módulo del transportista (puntos de recogida...) confirma que tiene lo que necesita, como en el checkout normal
        if (!$cart->isVirtualCart() && ($key = $this->currentCarrierKey())) {
            $opts = $this->session()->getDeliveryOptions();
            if (isset($opts[$key]) && !empty($opts[$key]['is_module']) && ($idModule = Module::getModuleIdByName($opts[$key]['external_module_name']))) {
                $complete = true;
                Hook::exec('actionValidateStepComplete', ['step_name' => 'delivery', 'request_params' => array_merge($_GET, $_POST), 'completed' => &$complete], $idModule);
                if (!$complete) {
                    $this->respond(['ok' => false, 'errors' => array_merge((array) $this->errors, [$this->module->l('Completa los datos del transportista elegido.', 'checkout')])]);
                }
            }
        }

        // comprobaciones finales de PrestaShop
        if (!$cart->isVirtualCart() && !$this->currentCarrierKey()) {
            $this->respond(['ok' => false, 'reload' => true, 'errors' => [$this->module->l('El transportista elegido no está disponible para esta dirección.', 'checkout')]]);
        }
        if (method_exists($cart, 'checkQuantities') && $cart->checkQuantities(true) !== true) {
            $this->respond(['ok' => false, 'reload' => true, 'errors' => [$this->module->l('Algún producto ya no tiene stock suficiente. Revisa el carrito.', 'checkout')]]);
        }

        // 7) comprobación final con lo guardado de verdad en la base de datos: el pago (o el banco, más tarde) crea
        // el pedido con el carrito tal como esté guardado, así que tiene que llevar direcciones reales del cliente
        $idCustomer = (int) $this->context->customer->id;
        $saved = Db::getInstance()->getRow('SELECT `id_address_delivery`, `id_address_invoice` FROM `' . _DB_PREFIX_ . 'cart` WHERE `id_cart` = ' . (int) $cart->id);
        $wantInvoice = $invoiceOther ? (int) $idInvoice : (int) $idDelivery;
        if (!$saved || (int) $saved['id_address_delivery'] !== (int) $idDelivery || (int) $saved['id_address_invoice'] !== $wantInvoice) {
            // el objeto del carrito no se guardó (validación de algún campo, otro módulo...): se escribe directamente
            Db::getInstance()->update('cart', ['id_address_delivery' => (int) $idDelivery, 'id_address_invoice' => $wantInvoice], '`id_cart` = ' . (int) $cart->id);
            $cart->id_address_delivery = (int) $idDelivery;
            $cart->id_address_invoice = $wantInvoice;
            PrestaShopLogger::addLog(sprintf('josracheckout: el carrito %d no había guardado sus direcciones (entrega %d, facturación %d); se han escrito directamente (entrega %d, facturación %d).',
                (int) $cart->id, $saved ? (int) $saved['id_address_delivery'] : 0, $saved ? (int) $saved['id_address_invoice'] : 0, (int) $idDelivery, $wantInvoice), 2, null, 'Cart', (int) $cart->id, true);
        }
        if (!Josracheckout::addressOf($idDelivery, $idCustomer) || !Josracheckout::addressOf($wantInvoice, $idCustomer)) {
            $this->failLog('direcciones finales', [], ['entrega ' . (int) $idDelivery . ', facturación ' . $wantInvoice . ' no son direcciones válidas del cliente ' . $idCustomer]);
            $this->respond(['ok' => false, 'reload' => true, 'errors' => [$this->module->l('No se han podido guardar tus direcciones. Recarga la página y vuelve a pulsar «Pagar».', 'checkout')]]);
        }

        // los pagos se vuelven a pintar: algunos módulos meten en su formulario datos del cliente o del carrito
        $this->respond(['ok' => true, 'blocks' => $this->blocks(['payment'], $posted)]);
    }
}
