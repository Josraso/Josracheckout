<?php
/**
 * Josra Checkout - configuración en el back office (dentro del módulo, en pestañas)
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JcoAdmin
{
    /** @var Josracheckout */
    protected $module;

    /** @var Context */
    protected $context;

    protected $tabs;

    public function __construct($module)
    {
        $this->module = $module;
        $this->context = Context::getContext();
        $this->tabs = [
            'general' => $this->l('General'),
            'fields' => $this->l('Campos'),
            'carriers' => $this->l('Transporte'),
            'payments' => $this->l('Pago'),
            'addresses' => $this->l('Direcciones'),
            'zip' => $this->l('Códigos postales'),
            'antispam' => $this->l('Antispam'),
        ];
    }

    protected function l($s)
    {
        return $this->module->l($s, 'JcoAdmin');
    }

    protected function tab()
    {
        $t = (string) Tools::getValue('jcotab', 'general');

        return isset($this->tabs[$t]) ? $t : 'general';
    }

    /** Enlace a la configuración (con "configure" para que en PS 9 salga la ruta de Symfony) */
    public function url(array $extra = [], $withToken = true)
    {
        $params = ['configure' => $this->module->name, 'tab_module' => $this->module->tab, 'module_name' => $this->module->name];
        $url = $this->context->link->getAdminLink('AdminModules', $withToken, [], $params);
        if (strpos($url, 'configure') === false) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($params)
                . ($withToken ? '&token=' . Tools::getAdminTokenLite('AdminModules') : '');
        }
        if ($extra) {
            $url .= '&' . http_build_query($extra);
        }

        return $url;
    }

    public function run()
    {
        $out = $this->postProcess() . $this->oldGiftRulesNotice();
        $tab = $this->tab();

        $this->context->controller->addJqueryUI('ui.sortable');
        $this->context->controller->addCSS($this->module->getPathUri() . 'views/css/admin.css?v=' . $this->module->version);
        $this->context->controller->addJS($this->module->getPathUri() . 'views/js/admin.js?v=' . $this->module->version);

        $links = [];
        foreach ($this->tabs as $k => $label) {
            $links[$k] = ['label' => $label, 'url' => $this->url(['jcotab' => $k]), 'active' => $k === $tab];
        }
        $this->context->smarty->assign([
            'jco_tabs' => $links,
            'jco_enabled' => (bool) JcoConfig::get('ENABLED'),
            'jco_front_url' => $this->context->link->getModuleLink($this->module->name, 'checkout'),
        ]);
        $out .= $this->context->smarty->fetch($this->module->getLocalPath() . 'views/templates/admin/tabs.tpl');

        switch ($tab) {
            case 'fields':
                $out .= $this->renderFields();
                break;
            case 'carriers':
                $out .= $this->renderCarriers();
                break;
            case 'payments':
                $out .= $this->renderPayments();
                break;
            case 'addresses':
                $out .= $this->renderForm('addresses');
                break;
            case 'zip':
                $out .= (int) Tools::getValue('zipc') ? $this->renderZipCountry((int) Tools::getValue('zipc')) : $this->renderZip();
                break;
            case 'antispam':
                $out .= $this->renderForm('antispam');
                break;
            default:
                $out .= $this->renderForm('general');
        }

        return $out;
    }

    /* ------------------------------------------------------------------ */
    /*  Guardar                                                            */
    /* ------------------------------------------------------------------ */

    protected function postProcess()
    {
        if ($this->tab() === 'zip' && ($zipOut = $this->postZip()) !== null) {
            return $zipOut;
        }
        if (!Tools::isSubmit('submitJco')) {
            return '';
        }
        $tab = $this->tab();
        $errors = [];

        switch ($tab) {
            case 'general':
                JcoConfig::set('ENABLED', (int) (bool) Tools::getValue('ENABLED'));
                $slug = trim(Tools::strtolower((string) Tools::getValue('SLUG')), '/ ');
                if ($slug !== '' && !preg_match('/^[a-z0-9\-]+$/', $slug)) {
                    $errors[] = $this->l('La dirección solo puede llevar letras minúsculas sin acentos, números y guiones.');
                } else {
                    JcoConfig::set('SLUG', $slug);
                }
                JcoConfig::set('SIMPLE_HEADER', (int) (bool) Tools::getValue('SIMPLE_HEADER'));
                JcoConfig::set('GUEST_DEFAULT', Tools::getValue('GUEST_DEFAULT') === 'account' ? 'account' : 'guest');
                $td = (string) Tools::getValue('TAX_DISPLAY');
                JcoConfig::set('TAX_DISPLAY', in_array($td, ['ps', 'full', 'none'], true) ? $td : 'ps');
                foreach (['FREEBAR', 'REMEMBER', 'SHOW_GIFTWRAP', 'SHOW_MESSAGE', 'WEIGHT_LINE', 'WEIGHT_TOTAL', 'SHIP_HIDE_GUEST', 'SHIP_HIDE_LOGGED', 'SKIP_CART', 'NATIVE_PARAM'] as $k) {
                    JcoConfig::set($k, (int) (bool) Tools::getValue($k));
                }
                foreach (['SHIP_TEXT_GUEST', 'SHIP_TEXT_LOGGED'] as $k) {
                    $texts = [];
                    foreach (Language::getLanguages(false) as $lang) {
                        $texts[(int) $lang['id_lang']] = trim(strip_tags((string) Tools::getValue($k . '_' . (int) $lang['id_lang'])));
                    }
                    JcoConfig::setJson($k, $texts);
                }
                foreach (['COLOR_ACCENT', 'COLOR_ACCENT_TEXT', 'COLOR_INK'] as $k) {
                    $c = trim((string) Tools::getValue($k));
                    if ($c === '' || preg_match('/^#[0-9a-fA-F]{3,8}$/', $c)) {
                        JcoConfig::set($k, $c);
                    } else {
                        $errors[] = sprintf($this->l('Color no válido: %s'), $c);
                    }
                }
                break;

            case 'fields':
                $posted = Tools::getValue('fields');
                $current = JcoConfig::fields();
                $langs = Language::getLanguages(false);
                $out = [];
                foreach ($current as $section => $fields) {
                    $order = isset($posted[$section]['__order']) ? explode(',', (string) $posted[$section]['__order']) : array_keys($fields);
                    $pos = 0;
                    foreach ($order as $name) {
                        if (!isset($fields[$name])) {
                            continue;
                        }
                        $p = isset($posted[$section][$name]) && is_array($posted[$section][$name]) ? $posted[$section][$name] : [];
                        $core = JcoConfig::isCore($section, $name);
                        $label = [];
                        $help = [];
                        foreach ($langs as $lang) {
                            $id = (int) $lang['id_lang'];
                            $label[$id] = isset($p['label'][$id]) ? trim(strip_tags((string) $p['label'][$id])) : '';
                            $help[$id] = isset($p['help'][$id]) ? trim(strip_tags((string) $p['help'][$id])) : '';
                        }
                        $out[$section][$name] = [
                            'pos' => $pos++,
                            'active' => $core ? 1 : (int) !empty($p['active']),
                            'required' => $core ? 1 : (int) !empty($p['required']),
                            'company' => $section === 'address' && !$core ? (int) !empty($p['company']) : 0,
                            'label' => $label,
                            'help' => $help,
                        ];
                    }
                    foreach ($fields as $name => $cfg) {
                        if (!isset($out[$section][$name])) {
                            $cfg['pos'] = $pos++;
                            $out[$section][$name] = $cfg;
                        }
                    }
                }
                JcoConfig::setJson('FIELDS', $out);
                break;

            case 'carriers':
                $order = array_values(array_filter(array_map('intval', explode(',', (string) Tools::getValue('carrier_order')))));
                JcoConfig::setJson('CARRIER_ORDER', $order);
                JcoConfig::set('UNAVAILABLE', Tools::getValue('UNAVAILABLE') === 'hide' ? 'hide' : 'show');
                $def = (string) Tools::getValue('CARRIER_DEFAULT');
                JcoConfig::set('CARRIER_DEFAULT', in_array($def, ['ps', 'first', 'cheapest'], true) ? $def : (string) (int) $def);
                break;

            case 'payments':
                $order = array_values(array_filter(array_map(function ($m) {
                    return preg_replace('/[^a-zA-Z0-9_\-]/', '', $m);
                }, explode(',', (string) Tools::getValue('payment_order')))));
                $def = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) Tools::getValue('PAYMENT_DEFAULT'));
                $pz = $this->paymentZoneParam();
                if ($pz) {
                    // orden propio de una zona; «Usar el orden general» lo quita
                    $zones = JcoConfig::getJson('PAYMENT_ZONES');
                    if (Tools::getValue('submitJco') === 'pzone_reset') {
                        unset($zones[$pz]);
                    } elseif (!isset($zones[$pz]) && $this->effectivePaymentOrder($order) === $this->effectivePaymentOrder(JcoConfig::getJson('PAYMENT_ORDER'))
                        && $def === (string) JcoConfig::get('PAYMENT_DEFAULT')) {
                        // igual que el general (p. ej. solo se ha subido un logo): sigue usando el general
                    } else {
                        $zones[$pz] = ['order' => $order, 'default' => $def];
                    }
                    JcoConfig::setJson('PAYMENT_ZONES', $zones);
                } else {
                    JcoConfig::setJson('PAYMENT_ORDER', $order);
                    JcoConfig::set('PAYMENT_DEFAULT', $def);
                }
                JcoConfig::set('PAYMENT_VISIBLE', max(0, min(20, (int) Tools::getValue('PAYMENT_VISIBLE'))));
                JcoConfig::set('CCF_AUTOHIDE', (int) (bool) Tools::getValue('CCF_AUTOHIDE'));
                $errors = array_merge($errors, $this->savePaymentLogos());
                break;

            case 'addresses':
                JcoConfig::set('ACCOUNT_REGISTER', (int) (bool) Tools::getValue('ACCOUNT_REGISTER'));
                JcoConfig::set('ACCOUNT_ADDRESSES', (int) (bool) Tools::getValue('ACCOUNT_ADDRESSES'));
                JcoConfig::set('PHOTON', (int) (bool) Tools::getValue('PHOTON'));
                $ids = Tools::getValue('PHOTON_COUNTRIES');
                JcoConfig::setJson('PHOTON_COUNTRIES', array_values(array_filter(array_map('intval', is_array($ids) ? $ids : []))));
                $an = (string) Tools::getValue('ADDR_NAMES');
                JcoConfig::set('ADDR_NAMES', in_array($an, ['sync', 'own', 'customer'], true) ? $an : 'sync');
                JcoConfig::set('COMPANY_EXTRA', preg_replace('/[^a-zA-Z0-9_,\s]/', '', (string) Tools::getValue('COMPANY_EXTRA')));
                $types = [];
                foreach (['particular', 'autonomo', 'empresa'] as $t) {
                    if (Tools::getValue('INVOICE_TYPES_' . $t)) {
                        $types[] = $t;
                    }
                }
                if (!$types) {
                    $types = ['particular'];
                    $errors[] = $this->l('Tiene que haber al menos un tipo de factura: se deja «Particular».');
                }
                JcoConfig::set('INVOICE_TYPES', implode(',', $types));
                $def = (string) Tools::getValue('INVOICE_DEFAULT');
                JcoConfig::set('INVOICE_DEFAULT', in_array($def, $types, true) ? $def : $types[0]);
                break;

            case 'zip':
                JcoConfig::set('ZIP_FILL', (int) (bool) Tools::getValue('ZIP_FILL'));
                JcoConfig::set('ZIP_CHECK', (int) (bool) Tools::getValue('ZIP_CHECK'));
                break;

            case 'antispam':
                JcoConfig::set('HONEYPOT', (int) (bool) Tools::getValue('HONEYPOT'));
                JcoConfig::set('MIN_SECONDS', max(0, min(60, (int) Tools::getValue('MIN_SECONDS'))));
                break;
        }

        if ($errors) {
            return $this->module->displayError(implode('<br>', $errors));
        }

        return $this->module->displayConfirmation($this->l('Configuración guardada.'));
    }

    /* ------------------------------------------------------------------ */
    /*  Formularios nativos                                                */
    /* ------------------------------------------------------------------ */

    protected function sw($name, $label, $desc = '')
    {
        return [
            'type' => 'switch', 'label' => $label, 'name' => $name, 'is_bool' => true, 'desc' => $desc,
            'values' => [
                ['id' => $name . '_on', 'value' => 1, 'label' => $this->l('Sí')],
                ['id' => $name . '_off', 'value' => 0, 'label' => $this->l('No')],
            ],
        ];
    }

    protected function select($name, $label, array $options, $desc = '')
    {
        $q = [];
        foreach ($options as $id => $n) {
            $q[] = ['id' => $id, 'name' => $n];
        }

        return ['type' => 'select', 'label' => $label, 'name' => $name, 'desc' => $desc,
            'options' => ['query' => $q, 'id' => 'id', 'name' => 'name']];
    }

    protected function renderForm($which)
    {
        $values = [];
        foreach (JcoConfig::defaults() as $k => $v) {
            $values[$k] = JcoConfig::get($k);
        }

        if ($which === 'general') {
            $guest = (bool) Configuration::get('PS_GUEST_CHECKOUT_ENABLED');
            $form = [
                'legend' => ['title' => $this->l('General'), 'icon' => 'icon-cogs'],
                'input' => [
                    $this->sw('ENABLED', $this->l('Usar la compra en un paso'), $this->l('Si lo desactivas, la tienda vuelve al instante al checkout de PrestaShop.')),
                    ['type' => 'text', 'label' => $this->l('Dirección de la página'), 'name' => 'SLUG', 'prefix' => '/', 'class' => 'fixed-width-xl',
                        'desc' => $this->l('Con las URL amigables activadas. Si la cambias, guarda también en Parámetros de la tienda > Tráfico y SEO para regenerar las rutas.')],
                    $this->sw('SIMPLE_HEADER', $this->l('Cabecera y pie simplificados'), $this->l('Cambia la cabecera y el pie de la tienda por unos mínimos (logo, compra segura, teléfono y volver al carrito), sin menú, para que el cliente no se distraiga.')),
                    $this->select('GUEST_DEFAULT', $this->l('Opción marcada por defecto'), [
                        'guest' => $this->l('Comprar como invitado'),
                        'account' => $this->l('Crear cuenta'),
                    ], $guest ? $this->l('El cliente puede cambiarla. La contraseña la escribe él.') : $this->l('La compra como invitado está desactivada en PrestaShop (Parámetros de la tienda > Ajustes de pedidos): siempre se pedirá crear cuenta.')),
                    $this->sw('FREEBAR', $this->l('Barra «Te faltan X € para el envío gratis»'), $this->l('Con el importe de envío gratis de PrestaShop y las reglas de carrito de envío gratis automáticas. Si dateofdelivery ya muestra su barra en el checkout, se usa la suya.')),
                    $this->sw('REMEMBER', $this->l('Recordar lo escrito'), $this->l('Si el cliente recarga o vuelve atrás, se recupera lo que había escrito (se guarda solo en su navegador; nunca la contraseña).')),
                    $this->sw('SHOW_GIFTWRAP', $this->l('Mostrar «Envolver para regalo»'), $this->l('Solo si está activado en Parámetros de la tienda > Ajustes de pedidos.')),
                    $this->sw('SHOW_MESSAGE', $this->l('Mostrar comentario del pedido')),
                    $this->sw('WEIGHT_LINE', $this->l('Peso en cada producto'), $this->l('En «Tu pedido», debajo de cada producto: el peso de la línea (y el de cada unidad si lleva más de una). Los productos sin peso no muestran nada.')),
                    $this->sw('WEIGHT_TOTAL', $this->l('Peso total del pedido'), sprintf($this->l('Una línea «Peso total» encima del total. Se usa el peso de cada producto y combinación, en la unidad de la tienda (%s).'), (string) Configuration::get('PS_WEIGHT_UNIT'))),
                    $this->sw('SHIP_HIDE_GUEST', $this->l('Ocultar el transporte sin iniciar sesión'), $this->l('En la ventana de producto añadido, el carrito desplegable y la página del carrito sale el texto de abajo en vez del importe, y el total va sin transporte. En el checkout se ve el precio real.')),
                    ['type' => 'text', 'lang' => true, 'label' => $this->l('Texto sin iniciar sesión'), 'name' => 'SHIP_TEXT_GUEST', 'desc' => $this->l('Vacío: «A determinar según destino».')],
                    $this->sw('SHIP_HIDE_LOGGED', $this->l('Ocultar el transporte con sesión iniciada'), $this->l('Lo mismo, para clientes que han iniciado sesión.')),
                    ['type' => 'text', 'lang' => true, 'label' => $this->l('Texto con sesión iniciada'), 'name' => 'SHIP_TEXT_LOGGED', 'desc' => $this->l('Vacío: «A determinar según destino».')],
                    $this->sw('SKIP_CART', $this->l('Saltar la página del carrito'), $this->l('Ir al carrito lleva directo al checkout, y en el carrito desplegable queda solo «Tramitar pedido».')),
                    $this->select('TAX_DISPLAY', $this->l('Impuestos en el resumen'), [
                        'ps' => $this->l('Como PrestaShop (según «Mostrar impuestos» de la tienda)'),
                        'full' => $this->l('Desglose completo: base imponible, cada impuesto y total'),
                        'none' => $this->l('Sin desglose: solo el total con «IVA incluido»'),
                    ], $this->l('El desglose completo separa cada tipo (IVA 21 %, IVA 10 %...) y el recargo de equivalencia si se aplica.')),
                    ['type' => 'color', 'label' => $this->l('Color principal'), 'name' => 'COLOR_ACCENT', 'desc' => $this->l('Botón «Pagar», opción elegida y detalles.')],
                    ['type' => 'color', 'label' => $this->l('Texto sobre el color principal'), 'name' => 'COLOR_ACCENT_TEXT'],
                    ['type' => 'color', 'label' => $this->l('Color del texto'), 'name' => 'COLOR_INK'],
                    $this->sw('NATIVE_PARAM', $this->l('Permitir ?native=1'), $this->l('Para pruebas: añadiendo ?native=1 a la dirección del pedido (o del carrito) se abre el checkout original de PrestaShop. Apagado, nadie puede saltarse este checkout.')),
                ],
                'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJco'],
            ];
        } elseif ($which === 'addresses') {
            $countries = [];
            foreach (Country::getCountries((int) $this->context->language->id, true) as $c) {
                $countries[] = ['id' => (int) $c['id_country'], 'name' => $c['name']];
            }
            $values['PHOTON_COUNTRIES[]'] = JcoConfig::getJson('PHOTON_COUNTRIES');
            $on = explode(',', (string) JcoConfig::get('INVOICE_TYPES'));
            foreach (['particular', 'autonomo', 'empresa'] as $t) {
                $values['INVOICE_TYPES_' . $t] = in_array($t, $on, true);
            }
            $typeNames = ['particular' => $this->l('Particular'), 'autonomo' => $this->l('Autónomo'), 'empresa' => $this->l('Empresa')];
            $typeQuery = [];
            foreach ($typeNames as $id => $n) {
                $typeQuery[] = ['id' => $id, 'name' => $n];
            }
            $form = [
                'legend' => ['title' => $this->l('Direcciones'), 'icon' => 'icon-map-marker'],
                'input' => [
                    $this->sw('PHOTON', $this->l('Buscador de direcciones'), $this->l('Mientras escribe la calle se sugieren direcciones (servicio gratuito Photon, de OpenStreetMap) y al elegir una se rellenan ciudad, provincia y código postal. Siempre se puede escribir a mano.')),
                    ['type' => 'select', 'label' => $this->l('Países donde se usa'), 'name' => 'PHOTON_COUNTRIES[]', 'multiple' => true, 'class' => 'chosen',
                        'desc' => $this->l('Vacío = en todos.'), 'options' => ['query' => $countries, 'id' => 'id', 'name' => 'name']],
                    $this->select('ADDR_NAMES', $this->l('Nombre y apellidos de la dirección'), [
                        'sync' => $this->l('A la vista y copiados de «Tus datos» (Particular y Autónomo)'),
                        'customer' => $this->l('Ocultos: los de «Tus datos»'),
                        'own' => $this->l('Campos propios en la dirección, sin copiar'),
                    ], $this->l('Recomendado el primero: en Particular y Autónomo el nombre sale en la dirección ya relleno con el de «Tus datos» mientras lo escribe (si lo cambia, se respeta). En Empresa no sale: va el de «Tus datos» como persona de contacto.')),
                    ['type' => 'checkbox', 'label' => $this->l('Tipos de factura'), 'name' => 'INVOICE_TYPES',
                        'desc' => $this->l('Particular: nombre y DNI/NIE. Autónomo: a su nombre con NIF obligatorio (y recargo de equivalencia). Empresa: razón social y CIF obligatorios. Con un solo tipo no se muestra el selector.'),
                        'values' => ['query' => $typeQuery, 'id' => 'id', 'name' => 'name']],
                    $this->select('INVOICE_DEFAULT', $this->l('Tipo marcado por defecto'), $typeNames, $this->l('A los clientes que ya compraron a nombre de una empresa se les marca «Empresa».')),
                    $this->sw('ACCOUNT_REGISTER', $this->l('Crear cuenta con tipo y dirección'), $this->l('La página «Crear cuenta» de la tienda se cambia por la del módulo: el cliente elige Particular, Autónomo o Empresa y pone sus datos y su dirección de facturación de una vez (la dirección es obligatoria). Funciona aunque la compra en un paso esté apagada. Si lo desactivas, vuelve al instante el registro de PrestaShop.')),
                    $this->sw('ACCOUNT_ADDRESSES', $this->l('Direcciones de «Mi cuenta» con tipo'), $this->l('Añadir y editar direcciones desde «Mi cuenta» con el mismo selector Particular / Autónomo / Empresa y los mismos campos que el checkout. Borrar sigue siendo de PrestaShop.')),
                    ['type' => 'text', 'label' => $this->l('Campos de módulos para autónomos y empresas'), 'name' => 'COMPANY_EXTRA',
                        'desc' => $this->l('Nombres de campos que añaden otros módulos y que solo deben salir con la factura de autónomo o empresa, separados por comas (p. ej. equivalencesurcharge del recargo de equivalencia).')],
                ],
                'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJco'],
            ];
        } elseif ($which === 'zip') {
            $form = [
                'legend' => ['title' => $this->l('Código postal, población y provincia'), 'icon' => 'icon-map-marker'],
                'input' => [
                    $this->sw('ZIP_FILL', $this->l('Rellenar con el código postal'), $this->l('Al escribir el código postal se pone la provincia y, si el país tiene el listado descargado, la población (si hay varias, se ofrece la lista). Siempre se puede escribir a mano. En el checkout y en las direcciones de «Mi cuenta» del módulo.')),
                    $this->sw('ZIP_CHECK', $this->l('Comprobar la provincia'), $this->l('No deja guardar una dirección cuya provincia no es la de su código postal, y dice cuál es. Solo en los países con provincias activadas y si el código postal está en las reglas (España) o en el listado. También en el checkout y en «Mi cuenta» de PrestaShop.')),
                ],
                'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJco'],
            ];
        } else {
            $pm = Module::isEnabled('pmcaptcha');
            $form = [
                'legend' => ['title' => $this->l('Antispam'), 'icon' => 'icon-shield'],
                'description' => $pm
                    ? $this->l('pmcaptcha (Cloudflare Turnstile) está activo: el checkout muestra su verificación al crear la cuenta o el invitado y al iniciar sesión, si la tienes activada para esos formularios en pmcaptcha.')
                    : $this->l('Si instalas pmcaptcha (Cloudflare Turnstile), el checkout lo usará también.'),
                'input' => [
                    $this->sw('HONEYPOT', $this->l('Campo trampa'), $this->l('Un campo invisible que solo rellenan los robots.')),
                    ['type' => 'text', 'label' => $this->l('Tiempo mínimo para completar'), 'name' => 'MIN_SECONDS', 'suffix' => $this->l('segundos'), 'class' => 'fixed-width-sm',
                        'desc' => $this->l('Un robot rellena el formulario en menos de un segundo. 0 = sin comprobar.')],
                ],
                'submit' => ['title' => $this->l('Guardar'), 'name' => 'submitJco'],
            ];
        }

        $helper = new HelperForm();
        $helper->module = $this->module;
        $helper->name_controller = $this->module->name;
        $helper->table = $this->module->name;
        $helper->identifier = 'id_configuration';
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->submit_action = 'submitJco';
        $helper->currentIndex = $this->url(['jcotab' => $this->tab()], false);
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        foreach (['SHIP_TEXT_GUEST', 'SHIP_TEXT_LOGGED'] as $k) {
            $texts = JcoConfig::getJson($k);
            // aquí llega el JSON guardado como texto: se cambia por el array por idioma que espera el formulario
            $values[$k] = [];
            foreach (Language::getLanguages(false) as $lang) {
                $id = (int) $lang['id_lang'];
                $values[$k][$id] = isset($texts[$id]) ? $texts[$id] : '';
            }
        }
        $languages = method_exists($this->context->controller, 'getLanguages') ? $this->context->controller->getLanguages() : Language::getLanguages(false);
        $helper->tpl_vars = ['fields_value' => $values, 'languages' => $languages, 'id_language' => (int) $this->context->language->id];

        return $helper->generateForm([['form' => $form]]);
    }

    /* ------------------------------------------------------------------ */
    /*  Pantallas propias (tablas ordenables con estilo nativo)            */
    /* ------------------------------------------------------------------ */

    protected function fetch($tpl, array $vars)
    {
        if (!isset($vars['jco_action'])) {
            $vars['jco_action'] = $this->url(['jcotab' => $this->tab()]);
        }
        $this->context->smarty->assign($vars);

        return $this->context->smarty->fetch($this->module->getLocalPath() . 'views/templates/admin/' . $tpl);
    }

    protected function fieldLabels()
    {
        return [
            'customer' => [
                'email' => $this->l('Email'),
                'firstname' => $this->l('Nombre'),
                'lastname' => $this->l('Apellidos'),
                'id_gender' => $this->l('Tratamiento (Sr./Sra.)'),
                'birthday' => $this->l('Fecha de nacimiento'),
                'company' => $this->l('Empresa (B2B)'),
                'siret' => $this->l('SIRET (B2B)'),
                'optin' => $this->l('Ofertas de colaboradores'),
            ],
            'address' => [
                'firstname' => $this->l('Nombre'),
                'lastname' => $this->l('Apellidos'),
                'company' => $this->l('Empresa'),
                'vat_number' => $this->l('NIF-IVA intracomunitario'),
                'dni' => $this->l('DNI / NIF / NIE'),
                'address1' => $this->l('Dirección'),
                'address2' => $this->l('Piso, puerta…'),
                'postcode' => $this->l('Código postal'),
                'city' => $this->l('Ciudad'),
                'id_country' => $this->l('País'),
                'id_state' => $this->l('Provincia'),
                'phone' => $this->l('Teléfono'),
                'phone_mobile' => $this->l('Móvil'),
                'other' => $this->l('Información adicional'),
                'alias' => $this->l('Nombre de la dirección (alias)'),
            ],
        ];
    }

    protected function renderFields()
    {
        $notes = [
            'customer' => [
                'birthday' => $this->l('Solo si está activado en Clientes > Ajustes.'),
                'optin' => $this->l('Solo si está activado en Clientes > Ajustes.'),
                'company' => $this->l('Solo con el modo B2B activado.'),
                'siret' => $this->l('Solo con el modo B2B activado.'),
            ],
            'address' => [
                'firstname' => $this->l('Con «Los de Tus datos» (pestaña Direcciones) no se muestra: se copia.'),
                'lastname' => $this->l('Con «Los de Tus datos» (pestaña Direcciones) no se muestra: se copia.'),
                'postcode' => $this->l('Solo sale en los países que lo piden (Internacional > Países).'),
                'id_state' => $this->l('Solo sale en los países con provincias, y entonces es obligatoria.'),
                'dni' => $this->l('Obligatorio en los países que piden número de identificación. Lo valida validardni.'),
                'vat_number' => $this->l('Lo valida vatchecker si está instalado.'),
                'other' => $this->l('Texto libre para indicaciones (portal, horario, llamar antes...).'),
                'alias' => $this->l('Para que el cliente distinga sus direcciones (Casa, Trabajo...). Si lo deja vacío: «Mi dirección», o «Entrega» / «Facturación» si son dos.'),
            ],
        ];

        return $this->fetch('fields.tpl', [
            'jco_fields' => JcoConfig::fields(),
            'jco_labels' => $this->fieldLabels(),
            'jco_notes' => $notes,
            'jco_catalog' => JcoConfig::catalog(),
            'jco_languages' => Language::getLanguages(false),
            'jco_default_lang' => (int) Configuration::get('PS_LANG_DEFAULT'),
            'jco_sections' => ['customer' => $this->l('Tus datos'), 'address' => $this->l('Dirección (entrega y facturación)')],
        ]);
    }

    protected function renderCarriers()
    {
        $carriers = Carrier::getCarriers((int) $this->context->language->id, true, false, false, null, Carrier::ALL_CARRIERS);
        $byRef = [];
        foreach ($carriers as $c) {
            $byRef[(int) $c['id_reference']] = ['id' => (int) $c['id_reference'], 'name' => $c['name'], 'delay' => isset($c['delay']) ? $c['delay'] : '',
                'module' => !empty($c['is_module']) ? $c['external_module_name'] : ''];
        }

        return $this->fetch('carriers.tpl', [
            'jco_items' => $this->ordered($byRef, JcoConfig::getJson('CARRIER_ORDER')),
            'jco_unavailable' => JcoConfig::get('UNAVAILABLE'),
            'jco_default' => (string) JcoConfig::get('CARRIER_DEFAULT'),
        ]);
    }

    protected function renderPayments()
    {
        $mods = [];
        foreach (PaymentModule::getInstalledPaymentModules() as $m) {
            $inst = Module::getInstanceByName($m['name']);
            $mods[$m['name']] = ['id' => $m['name'], 'name' => $inst ? $inst->displayName : $m['name'],
                'active' => $inst && $inst->active, 'module' => $m['name']];
        }

        $logos = JcoConfig::getJson('PAYMENT_LOGOS');
        $options = [];
        foreach (JcoConfig::getJson('PAYMENT_SEEN') as $key => $label) {
            list($module) = explode('|', $key);
            $file = !empty($logos[$key]['file']) ? basename($logos[$key]['file']) : '';
            $options[] = [
                'key' => $key,
                'module' => isset($mods[$module]) ? $mods[$module]['name'] : $module,
                'label' => $label,
                'logo' => $file && is_file($this->logoDir() . $file) ? $this->module->getPathUri() . 'img/pay/' . $file : '',
                'force' => !empty($logos[$key]['force']),
                'sort' => isset($mods[$module]) ? array_search($module, array_keys($mods), true) : 999,
            ];
        }
        usort($options, function ($a, $b) {
            return $a['sort'] === $b['sort'] ? strcmp($a['key'], $b['key']) : $a['sort'] - $b['sort'];
        });

        // zona que se está editando (0 = orden general)
        $pz = $this->paymentZoneParam();
        $zonesCfg = JcoConfig::getJson('PAYMENT_ZONES');
        $own = $pz && isset($zonesCfg[$pz]);
        $zones = [['id' => 0, 'name' => $this->l('General (todas las zonas sin orden propio)'), 'own' => false,
            'url' => $this->url(['jcotab' => 'payments'])]];
        $counts = $this->zoneCounts();
        foreach (Zone::getZones(true) as $z) {
            $idz = (int) $z['id_zone'];
            $zones[] = ['id' => $idz, 'name' => $z['name'], 'own' => isset($zonesCfg[$idz]),
                'countries' => isset($counts[$idz]) ? $counts[$idz]['c'] : 0,
                'states' => isset($counts[$idz]) ? $counts[$idz]['s'] : 0,
                'url' => $this->url(['jcotab' => 'payments', 'pzone' => (int) $z['id_zone']])];
        }

        return $this->fetch('payments.tpl', [
            'jco_action' => $this->url(['jcotab' => 'payments'] + ($pz ? ['pzone' => $pz] : [])),
            'jco_items' => $this->ordered($mods, $own && isset($zonesCfg[$pz]['order']) ? (array) $zonesCfg[$pz]['order'] : JcoConfig::getJson('PAYMENT_ORDER')),
            'jco_default' => $own ? (string) $zonesCfg[$pz]['default'] : (string) JcoConfig::get('PAYMENT_DEFAULT'),
            'jco_pzone' => $pz,
            'jco_pzone_own' => $own,
            'jco_zones' => $zones,
            'jco_pay_visible' => (int) JcoConfig::get('PAYMENT_VISIBLE'),
            'jco_pay_options' => $options,
            // PayPal oficial en modo «En contexto»: su opción no lleva dirección de pago y en esta página no se puede pagar
            'jco_paypal_ctx' => Module::isEnabled('paypal') && (int) Configuration::get('PAYPAL_EXPRESS_CHECKOUT_IN_CONTEXT'),
            'jco_ccf' => [
                'installed' => Module::isInstalled('caixabankconsumerfinance'),
                'on' => (int) JcoConfig::get('CCF_AUTOHIDE'),
                'down' => JosraCcfStatus::isDown(),
                'since' => JosraCcfStatus::downSince() ? date('d/m/Y H:i', JosraCcfStatus::downSince()) : '',
            ],
        ]);
    }

    /** Orden completo de los módulos de pago instalados según una lista guardada (para comparar órdenes) */
    protected function effectivePaymentOrder(array $order)
    {
        $mods = [];
        foreach (PaymentModule::getInstalledPaymentModules() as $m) {
            $mods[$m['name']] = $m['name'];
        }

        return array_values($this->ordered($mods, $order));
    }

    /** Zona elegida en «Orden para» de la pestaña Pago (0 = general o zona que no existe) */

    /**
     * Países y provincias activos de cada zona, para distinguir zonas con el mismo nombre en el desplegable.
     */
    private function zoneCounts()
    {
        $out = [];
        $rows = Db::getInstance()->executeS('SELECT id_zone, COUNT(*) n FROM `' . _DB_PREFIX_ . 'country` WHERE active = 1 GROUP BY id_zone');
        foreach ((array) $rows as $r) {
            $out[(int) $r['id_zone']] = ['c' => (int) $r['n'], 's' => 0];
        }
        $rows = Db::getInstance()->executeS('SELECT id_zone, COUNT(*) n FROM `' . _DB_PREFIX_ . 'state` WHERE active = 1 GROUP BY id_zone');
        foreach ((array) $rows as $r) {
            $idz = (int) $r['id_zone'];
            if (!isset($out[$idz])) {
                $out[$idz] = ['c' => 0, 's' => 0];
            }
            $out[$idz]['s'] = (int) $r['n'];
        }

        return $out;
    }
    protected function paymentZoneParam()
    {
        $id = (int) Tools::getValue('pzone');
        if ($id <= 0) {
            return 0;
        }
        $zone = new Zone($id);

        return Validate::isLoadedObject($zone) ? $id : 0;
    }

    protected function logoDir()
    {
        $dir = $this->module->getLocalPath() . 'img/pay/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
            @copy($this->module->getLocalPath() . 'index.php', $dir . 'index.php');
        }

        return $dir;
    }

    /** Logos propios de las opciones de pago (pestaña Pago) */
    protected function savePaymentLogos()
    {
        $errors = [];
        $logos = JcoConfig::getJson('PAYMENT_LOGOS');
        $seen = JcoConfig::getJson('PAYMENT_SEEN');
        $force = (array) Tools::getValue('logo_force', []);
        $del = (array) Tools::getValue('logo_del', []);
        $files = isset($_FILES['logo']) && is_array($_FILES['logo']['name']) ? $_FILES['logo'] : null;
        $dir = $this->logoDir();
        foreach (array_keys($seen) as $key) {
            $cur = isset($logos[$key]) ? $logos[$key] : ['file' => '', 'force' => 0];
            if (!empty($del[$key]) && !empty($cur['file'])) {
                @unlink($dir . basename($cur['file']));
                $cur['file'] = '';
            }
            if ($files && isset($files['tmp_name'][$key]) && $files['error'][$key] === UPLOAD_ERR_OK && is_uploaded_file($files['tmp_name'][$key])) {
                $info = @getimagesize($files['tmp_name'][$key]);
                $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif'];
                if (defined('IMAGETYPE_WEBP')) {
                    $types[IMAGETYPE_WEBP] = 'webp';
                }
                if (!$info || !isset($types[$info[2]]) || $files['size'][$key] > 1048576) {
                    $errors[] = sprintf($this->l('«%s»: tiene que ser una imagen png, jpg, gif o webp de menos de 1 MB.'), $files['name'][$key]);
                } else {
                    $name = preg_replace('/[^a-z0-9_]/', '_', Tools::strtolower($key)) . '_' . time() . '.' . $types[$info[2]];
                    if (move_uploaded_file($files['tmp_name'][$key], $dir . $name)) {
                        if (!empty($cur['file'])) {
                            @unlink($dir . basename($cur['file']));
                        }
                        $cur['file'] = $name;
                    }
                }
            }
            $cur['force'] = empty($force[$key]) ? 0 : 1;
            if (empty($cur['file'])) {
                unset($logos[$key]);
            } else {
                $logos[$key] = $cur;
            }
        }
        JcoConfig::setJson('PAYMENT_LOGOS', $logos);

        return $errors;
    }

    protected function ordered(array $items, array $order)
    {
        $out = [];
        foreach ($order as $id) {
            if (isset($items[$id])) {
                $out[] = $items[$id];
                unset($items[$id]);
            }
        }
        foreach ($items as $it) {
            $out[] = $it;
        }

        return $out;
    }

/* ------------------------------------------------------------------ */
    /*  Códigos postales                                                   */
    /* ------------------------------------------------------------------ */

    /** Acciones de la pestaña (null = ninguna, sigue con el guardado normal) */
    protected function postZip()
    {
        $id = (int) Tools::getValue('zip_country');
        $country = $id ? new Country($id, (int) $this->context->language->id) : null;
        $name = $country && Validate::isLoadedObject($country) ? $country->name : '';
        if (Tools::isSubmit('submitJcoZipDownload') && $name !== '') {
            $r = JcoZip::download($id);
            if ($r !== true) {
                return $this->module->displayError($name . ': ' . $r);
            }
            $m = JcoZip::meta($id);

            return $this->module->displayConfirmation(sprintf($this->l('%1$s: listado descargado con %2$s códigos postales.'), $name, number_format((int) $m['rows'], 0, ',', '.')));
        }
        if (Tools::isSubmit('submitJcoZipDelete') && $name !== '') {
            JcoZip::deleteList($id);

            return $this->module->displayConfirmation(sprintf($this->l('%s: listado borrado.'), $name));
        }
        if (Tools::isSubmit('submitJcoZipLinks') && $name !== '') {
            $links = Tools::getValue('link');
            $valid = array_map('intval', array_column(State::getStatesByIdCountry($id) ?: [], 'id_state'));
            foreach (is_array($links) ? $links : [] as $rkey => $idState) {
                $idState = (int) $idState;
                JcoZip::setLink($id, (string) $rkey, in_array($idState, $valid, true) ? $idState : 0);
            }

            return $this->module->displayConfirmation(sprintf($this->l('%s: enlaces guardados.'), $name));
        }
        if (Tools::isSubmit('submitJcoZipAuto') && $name !== '') {
            $n = JcoZip::autoLink($id);

            return $this->module->displayConfirmation(sprintf($this->l('%1$s: %2$d regiones enlazadas solas.'), $name, $n));
        }
        if (Tools::isSubmit('submitJcoZipLevel') && $name !== '') {
            JcoZip::setLevel($id, (int) Tools::getValue('zip_level'));
            JcoZip::autoLink($id);

            return $this->module->displayConfirmation(sprintf($this->l('%s: nivel de provincia cambiado.'), $name));
        }
        if (Tools::isSubmit('submitJcoZipCreate') && $name !== '') {
            $zone = (int) Tools::getValue('zip_zone');
            if (!$zone || !Validate::isLoadedObject(new Zone($zone))) {
                return $this->module->displayError($this->l('Elige la zona de las provincias nuevas.'));
            }
            list($created, $errors) = JcoZip::createMissingStates($id, $zone);
            $out = $created ? $this->module->displayConfirmation(sprintf($this->l('%1$s: %2$d provincias creadas y enlazadas.'), $name, $created)) : '';
            if ($errors) {
                $out .= $this->module->displayError(sprintf($this->l('No se pudieron crear: %s'), implode(', ', $errors)));
            }

            return $out !== '' ? $out : $this->module->displayConfirmation($this->l('No faltaba ninguna provincia.'));
        }
        if (Tools::isSubmit('submitJcoZipStates') && $name !== '') {
            $on = (int) (bool) Tools::getValue('contains_states');
            if ($on && !Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'state` WHERE `active` = 1 AND `id_country` = ' . $id)) {
                return $this->module->displayError(sprintf($this->l('%s no tiene provincias activas: créalas antes de activarlas en el país.'), $name));
            }
            $country->contains_states = $on;
            $country->update();
            if ($on) {
                $this->ensureStateInFormat($id);
            }

            return $this->module->displayConfirmation($on
                ? sprintf($this->l('%s: provincias activadas. Desde ahora la provincia es obligatoria en sus direcciones.'), $name)
                : sprintf($this->l('%s: provincias desactivadas.'), $name));
        }
        if (Tools::isSubmit('submitJcoZipFill') && $name !== '') {
            $r = JcoZip::addressesWithoutState($id, true);

            return $this->module->displayConfirmation(sprintf($this->l('%1$s: provincia puesta en %2$d direcciones de %3$d sin provincia.'), $name, $r['fixable'], $r['total']));
        }

        return null;
    }

    /** El formato de dirección del país tiene que llevar la provincia (si no, no se ve) */
    protected function ensureStateInFormat($idCountry)
    {
        $format = (string) AddressFormat::getAddressCountryFormat((int) $idCountry);
        if ($format === '' || strpos($format, 'State:name') !== false) {
            return;
        }
        $lines = explode("\n", str_replace("\r", '', $format));
        $pos = count($lines);
        foreach ($lines as $i => $line) {
            if (strpos($line, 'Country:name') !== false) {
                $pos = $i + 1;
            }
        }
        array_splice($lines, $pos, 0, ['State:name']);
        $af = new AddressFormat((int) $idCountry);
        if (Validate::isLoadedObject($af)) {
            $af->format = implode("\n", $lines);
            $af->update();
        }
    }

    /** Países activos y los que tienen pedidos, con el estado de sus provincias y su listado */
    protected function zipCountries()
    {
        $idLang = (int) $this->context->language->id;
        $p = _DB_PREFIX_;
        $orders = [];
        foreach (Db::getInstance()->executeS('SELECT a.`id_country`, COUNT(*) AS n FROM `' . $p . 'orders` o
            INNER JOIN `' . $p . 'address` a ON a.`id_address` = o.`id_address_delivery` GROUP BY a.`id_country`') ?: [] as $r) {
            $orders[(int) $r['id_country']] = (int) $r['n'];
        }
        $rows = Db::getInstance()->executeS('SELECT c.`id_country`, c.`iso_code`, c.`active`, c.`contains_states`, c.`id_zone`, cl.`name`, z.`name` AS zone,
                (SELECT COUNT(*) FROM `' . $p . 'state` s WHERE s.`id_country` = c.`id_country`) AS states,
                (SELECT COUNT(*) FROM `' . $p . 'state` s WHERE s.`id_country` = c.`id_country` AND s.`active` = 1) AS states_on
            FROM `' . $p . 'country` c
            INNER JOIN `' . $p . 'country_lang` cl ON cl.`id_country` = c.`id_country` AND cl.`id_lang` = ' . $idLang . '
            LEFT JOIN `' . $p . 'zone` z ON z.`id_zone` = c.`id_zone`') ?: [];
        $links = [];
        foreach (Db::getInstance()->executeS('SELECT `id_country`, `level`, COUNT(*) AS n, SUM(`id_state` > 0) AS linked FROM `' . $p . 'jco_zip_state` GROUP BY `id_country`, `level`') ?: [] as $r) {
            $links[(int) $r['id_country'] . '-' . (int) $r['level']] = (int) $r['linked'];
        }
        $meta = JcoZip::meta();
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id_country'];
            $n = isset($orders[$id]) ? $orders[$id] : 0;
            if (!$r['active'] && !$n) {
                continue;
            }
            $m = isset($meta[$id]) ? $meta[$id] : [];
            $level = JcoZip::level($id);
            $out[] = [
                'id' => $id, 'iso' => $r['iso_code'], 'name' => $r['name'], 'active' => (int) $r['active'], 'orders' => $n,
                'contains_states' => (int) $r['contains_states'], 'states' => (int) $r['states'], 'states_on' => (int) $r['states_on'],
                'zone' => (string) $r['zone'], 'rows' => isset($m['rows']) ? (int) $m['rows'] : 0,
                'date' => !empty($m['date']) ? date('d/m/Y', strtotime($m['date'])) : '', 'missing' => !empty($m['missing']),
                'rules' => $r['iso_code'] === 'ES', 'linked' => isset($links[$id . '-' . $level]) ? $links[$id . '-' . $level] : 0,
                'url' => $this->url(['jcotab' => 'zip', 'zipc' => $id]),
            ];
        }
        usort($out, function ($a, $b) {
            return $b['orders'] - $a['orders'] ?: strcmp($a['name'], $b['name']);
        });

        return $out;
    }

    protected function renderZip()
    {
        return $this->renderForm('zip') . $this->fetch('zip.tpl', [
            'jco_zip_mode' => 'list',
            'jco_zip_countries' => $this->zipCountries(),
        ]);
    }

    protected function renderZipCountry($id)
    {
        $idLang = (int) $this->context->language->id;
        $country = new Country($id, $idLang);
        if (!Validate::isLoadedObject($country)) {
            return $this->renderZip();
        }
        JcoZip::ensure();
        $regions = JcoZip::regions($id);
        $states = State::getStatesByIdCountry($id) ?: [];
        usort($states, function ($a, $b) {
            return strcmp(JcoZip::plain($a['name']), JcoZip::plain($b['name']));
        });
        $linkedStates = [];
        $unlinked = 0;
        foreach ($regions as $r) {
            if ($r['id_state']) {
                $linkedStates[$r['id_state']] = true;
            } else {
                ++$unlinked;
            }
        }
        $orphans = [];
        foreach ($states as $s) {
            if (!isset($linkedStates[(int) $s['id_state']])) {
                $orphans[] = $s['name'];
            }
        }
        $zones = Zone::getZones(false);
        $m = JcoZip::meta($id);
        $level = JcoZip::level($id);
        $levelInfo = [];
        if ($level) {
            foreach ([1, 2] as $l) {
                $levelInfo[$l] = (int) Db::getInstance()->getValue('SELECT COUNT(DISTINCT IF(`r' . $l . '_code` <> \'\', `r' . $l . '_code`, `r' . $l . '_name`)) FROM `' . _DB_PREFIX_ . 'jco_zip` WHERE `id_country` = ' . (int) $id . ' AND (`r' . $l . '_code` <> \'\' OR `r' . $l . '_name` <> \'\')');
            }
        }
        $zoneName = '';
        foreach ($zones as $z) {
            if ((int) $z['id_zone'] === (int) $country->id_zone) {
                $zoneName = $z['name'];
            }
        }

        return $this->fetch('zip.tpl', [
            'jco_zip_mode' => 'country',
            'jco_zip_back' => $this->url(['jcotab' => 'zip']),
            'jco_zip_c' => [
                'id' => $id, 'iso' => $country->iso_code, 'name' => $country->name, 'contains_states' => (int) $country->contains_states,
                'id_zone' => (int) $country->id_zone, 'zone' => $zoneName, 'rows' => isset($m['rows']) ? (int) $m['rows'] : 0,
                'date' => !empty($m['date']) ? date('d/m/Y H:i', strtotime($m['date'])) : '', 'missing' => !empty($m['missing']),
                'rules' => $country->iso_code === 'ES', 'level' => $level, 'levels' => $levelInfo,
            ],
            'jco_zip_regions' => $regions,
            'jco_zip_states' => $states,
            'jco_zip_unlinked' => $unlinked,
            'jco_zip_orphans' => implode(', ', $orphans),
            'jco_zip_n_states' => count($states),
            'jco_zip_n_regions' => count($regions),
            'jco_zip_zones' => $zones,
            'jco_zip_addr' => JcoZip::addressesWithoutState($id),
            'jco_zip_action' => $this->url(['jcotab' => 'zip', 'zipc' => $id]),
        ]);
    }

    /**
     * Hasta la 1.6 el checkout daba a elegir regalos con reglas de carrito. Desde la 1.7 los regalos a elegir son de
     * josra_giftproduct: se avisa de las reglas que usaba el checkout y siguen activas, para desactivarlas a mano
     * (si no tienen código, PrestaShop las aplicaría solas a todos los carritos).
     */
    protected function oldGiftRulesNotice()
    {
        $ids = array_map('intval', JcoConfig::getJson('GIFT_RULES'));
        if (Tools::isSubmit('submitJcoOldGiftsDone')) {
            JcoConfig::setJson('GIFT_RULES', []);

            return '';
        }
        if (!$ids) {
            return '';
        }
        $idLang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS('SELECT cr.`id_cart_rule`, cr.`code`, crl.`name` FROM `' . _DB_PREFIX_ . 'cart_rule` cr
            LEFT JOIN `' . _DB_PREFIX_ . 'cart_rule_lang` crl ON (crl.`id_cart_rule` = cr.`id_cart_rule` AND crl.`id_lang` = ' . $idLang . ')
            WHERE cr.`active` = 1 AND cr.`id_cart_rule` IN (' . implode(',', $ids) . ')') ?: [];
        if (!$rows) {
            JcoConfig::setJson('GIFT_RULES', []);

            return '';
        }
        $items = '';
        foreach ($rows as $r) {
            $url = $this->context->link->getAdminLink('AdminCartRules', true, [], ['id_cart_rule' => (int) $r['id_cart_rule'], 'updatecart_rule' => 1]);
            $items .= '<li><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">' . htmlspecialchars((string) $r['name'], ENT_QUOTES, 'UTF-8') . '</a> (#' . (int) $r['id_cart_rule'] . ') — '
                . ((string) $r['code'] === '' ? '<strong>' . $this->l('sin código: PrestaShop la aplicará sola a todos los carritos') . '</strong>'
                    : sprintf($this->l('con código %s'), htmlspecialchars((string) $r['code'], ENT_QUOTES, 'UTF-8'))) . '</li>';
        }

        return '<div class="alert alert-warning"><p><strong>' . $this->l('Regalos: el checkout ya no usa reglas de carrito.') . '</strong> '
            . $this->l('Los regalos a elegir por tramos se configuran ahora en el módulo «Producto de regalo automático» (josra_giftproduct) y el checkout los muestra en el resumen. Estas reglas de carrito las usaba el checkout y siguen activas: desactívalas en Catálogo > Descuentos si ya no las quieres.')
            . '</p><ul>' . $items . '</ul><form method="post" action="' . htmlspecialchars($this->url(['jcotab' => $this->tab()]), ENT_QUOTES, 'UTF-8') . '">'
            . '<button type="submit" name="submitJcoOldGiftsDone" class="btn btn-default">' . $this->l('Ya las he revisado: no avisar más') . '</button></form></div>';
    }
}
