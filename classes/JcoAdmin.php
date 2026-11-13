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
            'gifts' => $this->l('Regalos'),
            'addresses' => $this->l('Direcciones'),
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
        $out = $this->postProcess();
        $tab = $this->tab();

        $this->context->controller->addJqueryUI('ui.sortable');
        $this->context->controller->addCSS($this->module->getPathUri() . 'views/css/admin.css');
        $this->context->controller->addJS($this->module->getPathUri() . 'views/js/admin.js');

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
            case 'gifts':
                $out .= $this->renderGifts();
                break;
            case 'addresses':
                $out .= $this->renderForm('addresses');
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
                foreach (['FREEBAR', 'REMEMBER', 'SHOW_GIFTWRAP', 'SHOW_MESSAGE', 'NATIVE_PARAM'] as $k) {
                    JcoConfig::set($k, (int) (bool) Tools::getValue($k));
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
                JcoConfig::setJson('PAYMENT_ORDER', $order);
                JcoConfig::set('PAYMENT_DEFAULT', preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) Tools::getValue('PAYMENT_DEFAULT')));
                JcoConfig::set('CCF_AUTOHIDE', (int) (bool) Tools::getValue('CCF_AUTOHIDE'));
                $errors = array_merge($errors, $this->savePaymentLogos());
                break;

            case 'gifts':
                $ids = Tools::getValue('gift_rules');
                JcoConfig::setJson('GIFT_RULES', array_values(array_filter(array_map('intval', is_array($ids) ? $ids : []))));
                JcoConfig::set('GIFT_MULTI', (int) (bool) Tools::getValue('GIFT_MULTI'));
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
                    $this->select('TAX_DISPLAY', $this->l('Impuestos en el resumen'), [
                        'ps' => $this->l('Como PrestaShop (según «Mostrar impuestos» de la tienda)'),
                        'full' => $this->l('Desglose completo: base imponible, cada impuesto y total'),
                        'none' => $this->l('Sin desglose: solo el total con «IVA incluido»'),
                    ], $this->l('El desglose completo separa cada tipo (IVA 21 %, IVA 10 %...) y el recargo de equivalencia si se aplica.')),
                    ['type' => 'color', 'label' => $this->l('Color principal'), 'name' => 'COLOR_ACCENT', 'desc' => $this->l('Botón «Pagar», opción elegida y detalles.')],
                    ['type' => 'color', 'label' => $this->l('Texto sobre el color principal'), 'name' => 'COLOR_ACCENT_TEXT'],
                    ['type' => 'color', 'label' => $this->l('Color del texto'), 'name' => 'COLOR_INK'],
                    $this->sw('NATIVE_PARAM', $this->l('Permitir ?native=1'), $this->l('Abriendo la dirección del pedido de PrestaShop con ?native=1 se ve el checkout original (útil para comparar).')),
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
        $helper->tpl_vars = ['fields_value' => $values];

        return $helper->generateForm([['form' => $form]]);
    }

    /* ------------------------------------------------------------------ */
    /*  Pantallas propias (tablas ordenables con estilo nativo)            */
    /* ------------------------------------------------------------------ */

    protected function fetch($tpl, array $vars)
    {
        $vars['jco_action'] = $this->url(['jcotab' => $this->tab()]);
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

        return $this->fetch('payments.tpl', [
            'jco_items' => $this->ordered($mods, JcoConfig::getJson('PAYMENT_ORDER')),
            'jco_default' => (string) JcoConfig::get('PAYMENT_DEFAULT'),
            'jco_pay_options' => $options,
            'jco_ccf' => [
                'installed' => Module::isInstalled('caixabankconsumerfinance'),
                'on' => (int) JcoConfig::get('CCF_AUTOHIDE'),
                'down' => JosraCcfStatus::isDown(),
                'since' => JosraCcfStatus::downSince() ? date('d/m/Y H:i', JosraCcfStatus::downSince()) : '',
            ],
        ]);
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

    protected function renderGifts()
    {
        $idLang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS('SELECT cr.`id_cart_rule`, cr.`code`, cr.`active`, cr.`date_to`, cr.`minimum_amount`, cr.`gift_product`, cr.`gift_product_attribute`, crl.`name`
            FROM `' . _DB_PREFIX_ . 'cart_rule` cr
            LEFT JOIN `' . _DB_PREFIX_ . 'cart_rule_lang` crl ON (crl.`id_cart_rule` = cr.`id_cart_rule` AND crl.`id_lang` = ' . $idLang . ')
            WHERE cr.`gift_product` > 0 ORDER BY cr.`active` DESC, cr.`minimum_amount` ASC, cr.`id_cart_rule` DESC');
        $selected = JcoConfig::getJson('GIFT_RULES');
        $rules = [];
        foreach ((array) $rows as $r) {
            $r['product'] = Product::getProductName((int) $r['gift_product'], (int) $r['gift_product_attribute'] ?: null, $idLang);
            $r['selected'] = in_array((int) $r['id_cart_rule'], $selected, true);
            $r['expired'] = $r['date_to'] && strtotime($r['date_to']) < time();
            $r['edit'] = $this->context->link->getAdminLink('AdminCartRules', true, [], ['id_cart_rule' => (int) $r['id_cart_rule'], 'updatecart_rule' => 1]);
            $rules[] = $r;
        }

        return $this->fetch('gifts.tpl', [
            'jco_rules' => $rules,
            'jco_multi' => (int) JcoConfig::get('GIFT_MULTI'),
            'jco_new_rule' => $this->context->link->getAdminLink('AdminCartRules', true, [], ['addcart_rule' => 1]),
        ]);
    }
}
