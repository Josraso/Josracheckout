<?php
/**
 * Josra Checkout - páginas de cuenta con el tipo de cliente (Particular / Autónomo / Empresa)
 *
 * - Registro: nombre, correo, contraseña y la dirección de facturación de una vez, con el tipo elegido.
 * - Direcciones de «Mi cuenta»: añadir y editar con el mismo formulario.
 *
 * Usan la misma lógica de campos que el checkout (heredan de su controlador): qué se pide en cada tipo, las
 * etiquetas (NIF, CIF, razón social…), la configuración de campos, las validaciones de PrestaShop y de los
 * módulos (validardni, vatchecker, recargo de equivalencia…) y el antispam.
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'josracheckout/controllers/front/checkout.php';

abstract class JcoAccountPage extends JosracheckoutCheckoutModuleFrontController
{
    /** 'register' o 'address' */
    abstract protected function mode();

    /** Título de la página */
    abstract protected function title();

    /* ------------------------------------------------------------------ */
    /*  Página: como una página normal de la tienda, no como el checkout   */
    /* ------------------------------------------------------------------ */

    public function getPageName()
    {
        return 'module-josracheckout-' . ($this->mode() === 'register' ? 'registro' : 'direccion');
    }

    public function getTemplateVarPage()
    {
        $page = FrontController::getTemplateVarPage();
        $page['page_name'] = $this->getPageName();
        $page['body_classes']['jco-account'] = true;
        $page['meta']['robots'] = 'noindex';
        $page['meta']['title'] = $this->title();

        return $page;
    }

    public function getLayout()
    {
        return FrontController::getLayout();
    }

    public function getBreadcrumbLinks()
    {
        $b = FrontController::getBreadcrumbLinks();
        if ($this->mode() === 'address') {
            $b['links'][] = ['title' => $this->module->l('Mi cuenta', 'JcoAccountPage'), 'url' => $this->context->link->getPageLink('my-account', true)];
            $b['links'][] = ['title' => $this->module->l('Direcciones', 'JcoAccountPage'), 'url' => $this->context->link->getPageLink('addresses', true)];
        }
        $b['links'][] = ['title' => $this->title(), 'url' => ''];

        return $b;
    }

    public function setMedia()
    {
        FrontController::setMedia();
        $this->registerStylesheet('jco-front', 'modules/josracheckout/views/css/front.css', ['media' => 'all', 'priority' => 160]);
        $this->registerJavascript('jco-account', 'modules/josracheckout/views/js/account.js', ['position' => 'bottom', 'priority' => 160]);
        $this->zipMedia();
    }

    public function initContent()
    {
        FrontController::initContent();

        $this->checkPageAccess();

        if (Tools::getValue('jco_action')) {
            $this->accountAjax((string) Tools::getValue('jco_action'));

            return;
        }

        $this->context->cookie->jco_acc_ts = time();
        $this->context->cookie->write();

        $this->context->smarty->assign(['jcoacc' => $this->accountVars($this->initialPosted())]);
        Media::addJsDef(['jcoAccount' => $this->accountJs()]);
        $this->setTemplate('module:josracheckout/views/templates/front/account.tpl');
    }

    /** Quién puede abrir la página (redirige si no toca) */
    abstract protected function checkPageAccess();

    /** Lo que se rellena al abrir la página */
    abstract protected function initialPosted();

    /** Guardar */
    abstract protected function accountSubmit(array $posted);

    /** Adónde se va al terminar ('back' de PrestaShop o una URL de la tienda) */
    protected function backUrl($default)
    {
        $back = (string) Tools::getValue('back');
        if ($back === '') {
            return $default;
        }
        $decoded = rawurldecode($back);
        if (preg_match('#^https?://#i', $decoded)) {
            return Tools::urlBelongsToShop($decoded) ? $decoded : $default;
        }
        // como PrestaShop: «back» es el nombre de una página (order, my-account…)
        if (preg_match('/^[a-z0-9\-_]+$/i', $back)) {
            return $this->context->link->getPageLink($back, true);
        }

        return $default;
    }

    protected function accountJs()
    {
        return [
            'url' => $this->context->link->getModuleLink('josracheckout', $this->mode() === 'register' ? 'registro' : 'direccion', [], true),
            'token' => Tools::getToken(false),
            'mode' => $this->mode(),
            'txt' => [
                'required' => $this->module->l('Este campo es obligatorio.', 'JcoAccountPage'),
                'error' => $this->module->l('Revisa los campos marcados.', 'JcoAccountPage'),
                'network' => $this->module->l('Error de conexión. Inténtalo de nuevo.', 'JcoAccountPage'),
                'captcha' => $this->module->l('Completa la verificación antispam.', 'JcoAccountPage'),
                'saving' => $this->module->l('Guardando…', 'JcoAccountPage'),
                'show' => $this->module->l('Mostrar contraseña', 'JcoAccountPage'),
                'hide' => $this->module->l('Ocultar contraseña', 'JcoAccountPage'),
                'fixThese' => $this->module->l('Revisa esto para poder continuar:', 'JcoAccountPage'),
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Peticiones de la página (repintar, comprobar, guardar)             */
    /* ------------------------------------------------------------------ */

    protected function accountAjax($action)
    {
        if (Tools::getValue('token') !== Tools::getToken(false)) {
            $this->respond(['ok' => false, 'reload' => true, 'errors' => [$this->module->l('La sesión ha caducado. Recarga la página.', 'JcoAccountPage')]]);
        }
        $posted = $this->posted();
        // la cuenta siempre se crea (no hay invitado aquí)
        $posted['jco']['create_account'] = '1';
        unset($posted['jco']['invoice_other']);

        switch ($action) {
            case 'fields':
                // cambio de tipo o de país: se vuelve a pintar el formulario con lo escrito
                $this->context->smarty->assign(['jcoacc' => $this->accountVars($posted)]);
                $this->respond(['ok' => true, 'html' => $this->context->smarty->fetch('module:josracheckout/views/templates/front/partials/account-form.tpl')]);
                // no break
            case 'check':
                $this->checkFields($posted);
                // no break
            case 'submit':
                $this->accountSubmit($posted);
        }
        $this->respond(['ok' => false]);
    }

    /* ------------------------------------------------------------------ */
    /*  Formularios                                                        */
    /* ------------------------------------------------------------------ */

    /** Tipo de cliente de una dirección guardada (para abrirla con el tipo bueno) */
    protected function guessType(array $values)
    {
        $types = array_keys($this->invoiceTypes());
        $t = 'particular';
        if (trim(isset($values['company']) ? (string) $values['company'] : '') !== '') {
            $t = 'empresa';
        } elseif (trim(isset($values['vat_number']) ? (string) $values['vat_number'] : '') !== '') {
            $t = 'autonomo';
        }

        return in_array($t, $types, true) ? $t : $types[0];
    }

    /** Tipos para el selector y el texto de ayuda del elegido */
    protected function typeVars($type)
    {
        $types = [];
        foreach ($this->invoiceTypes() as $id => $name) {
            $types[] = ['id' => $id, 'name' => $name];
        }
        $notes = [
            'particular' => '',
            'autonomo' => $this->module->l('Tus facturas saldrán a tu nombre, con tu NIF y tu domicilio fiscal.', 'JcoAccountPage'),
            'empresa' => $this->module->l('Tus facturas saldrán a nombre de la empresa (razón social y CIF), con su domicilio fiscal. Solo para sociedades: si eres autónomo, elige «Autónomo».', 'JcoAccountPage'),
        ];

        return ['types' => $types, 'type' => $type, 'type_note' => isset($notes[$type]) ? $notes[$type] : ''];
    }

    /** Campos de la dirección listos para la plantilla */
    protected function addressFields(array $values, $type, $hideNames, $aliasDefault)
    {
        list($form, $hidden) = $this->buildAddressForm($values, $type, $hideNames, $aliasDefault);
        $tpl = $form->getTemplateVariables();

        return $this->presentFields($tpl['formFields'], 'address', $hidden, 'delivery', ['token', 'id_address', 'id_customer'], $type);
    }

    /** Datos comunes de la página */
    abstract protected function accountVars(array $posted);

    /** Datos base de la plantilla */
    protected function baseVars()
    {
        return [
            'mode' => $this->mode(),
            'title' => $this->title(),
            'honeypot' => (bool) JcoConfig::get('HONEYPOT'),
            'colors' => [
                'accent' => JcoConfig::get('COLOR_ACCENT'),
                'accent_text' => JcoConfig::get('COLOR_ACCENT_TEXT'),
                'ink' => JcoConfig::get('COLOR_INK'),
            ],
            'back' => (string) Tools::getValue('back'),
            'photon' => $this->photonEnabled(),
        ];
    }

    /** Antispam como en el checkout (campo trampa y tiempo mínimo) */
    protected function antispam(array $jco)
    {
        if (JcoConfig::get('HONEYPOT') && trim((string) (isset($jco['website']) ? $jco['website'] : '')) !== '') {
            $this->respond(['ok' => false, 'errors' => [$this->module->l('No se ha podido guardar. Recarga la página e inténtalo de nuevo.', 'JcoAccountPage')]]);
        }
        $min = (int) JcoConfig::get('MIN_SECONDS');
        $ts = (int) $this->context->cookie->jco_acc_ts;
        if ($min > 0 && $ts && time() - $ts < $min) {
            $this->respond(['ok' => false, 'errors' => [$this->module->l('Has ido demasiado rápido. Espera un momento y vuelve a pulsar.', 'JcoAccountPage')]]);
        }
    }

    /**
     * Valida y guarda la dirección con el formulario de PrestaShop (ya con el cliente identificado).
     *
     * @return int id de la dirección guardada (0 si no se ha podido; los errores quedan en $fieldErrors/$general)
     */
    protected function saveAddressForm(array $values, $type, $hideNames, $aliasDefault, $idAddress, array &$fieldErrors, array &$general, $validateOnly = false)
    {
        if (!$validateOnly) {
            $values['token'] = Tools::getToken(true, $this->context);
        }
        list($form) = $this->buildAddressForm($values, $type, $hideNames, $aliasDefault);
        $req = ['saveAddress' => 'delivery', 'id_address' => $idAddress ? (string) (int) $idAddress : null, 'use_same_address' => '1'];
        $ok = $this->withRequest($req, function () use ($form, $validateOnly) {
            return $validateOnly ? $form->validate() : $form->submit();
        });
        if (!$ok || (!$validateOnly && (!$form->getAddress() || !$form->getAddress()->id))) {
            $this->collectErrors($form, 'delivery', $fieldErrors, $general);
            if (!$fieldErrors && !$general && !$validateOnly) {
                $general[] = $this->module->l('No se ha podido guardar la dirección.', 'JcoAccountPage');
            }

            return 0;
        }

        return $validateOnly ? 1 : (int) $form->getAddress()->id;
    }

    /** Nombre y apellidos de la dirección cuando no se piden (los de los datos del cliente) */
    protected function fillNames(array $values, array $names, $hideNames)
    {
        foreach (['firstname', 'lastname'] as $k) {
            if ($hideNames || !isset($values[$k]) || trim((string) $values[$k]) === '') {
                $values[$k] = $names[$k];
            }
        }

        return $values;
    }

    /** Empresa: el DNI lleva el CIF (sin prefijo de país) por si algún módulo lo exige; como en el checkout */
    protected function fiscalValues(array $values, $type)
    {
        $roles = ['delivery' => $type, 'other' => false, 'main' => 'delivery', 'type' => $type, 'biz' => $type !== 'particular', 'invoice' => $type];
        $names = [
            'firstname' => isset($values['firstname']) ? (string) $values['firstname'] : '',
            'lastname' => isset($values['lastname']) ? (string) $values['lastname'] : '',
        ];

        return $this->addressValues($values, 'delivery', $roles, $names);
    }
}
