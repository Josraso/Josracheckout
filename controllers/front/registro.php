<?php
/**
 * Josra Checkout - crear cuenta con el tipo de cliente y la dirección de facturación de una vez
 *
 * Sustituye a la página «Crear cuenta» de PrestaShop (si está activado en la configuración del módulo).
 * Pide Particular / Autónomo / Empresa, los datos de la cuenta y la dirección de facturación, y crea el
 * cliente y su dirección con los formularios de PrestaShop (mismos enganches y validaciones de los módulos).
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'josracheckout/classes/JcoAccountPage.php';

class JosracheckoutRegistroModuleFrontController extends JcoAccountPage
{
    protected function mode()
    {
        return 'register';
    }

    protected function title()
    {
        return $this->isAccount() ? $this->module->l('Completa tu dirección', 'registro') : $this->module->l('Crear cuenta', 'registro');
    }

    /** ¿Ya tiene cuenta y ha entrado? (el invitado no cuenta) */
    protected function isAccount()
    {
        return $this->isKnown() && !$this->context->customer->is_guest;
    }

    protected function checkPageAccess()
    {
        if (!JcoConfig::get('ACCOUNT_REGISTER')) {
            Tools::redirect($this->nativeRegisterUrl());
        }
        if ($this->isAccount() && Customer::getAddressesTotalById((int) $this->context->customer->id) > 0) {
            Tools::redirect($this->backUrl($this->context->link->getPageLink('my-account', true)));
        }
    }

    /** Registro de PrestaShop (si el del módulo está apagado) */
    protected function nativeRegisterUrl()
    {
        $page = version_compare(_PS_VERSION_, '8.0.0', '>=') ? 'registration' : 'authentication';

        return $this->context->link->getPageLink($page, true, null, $page === 'authentication' ? ['create_account' => 1] : []);
    }

    protected function initialPosted()
    {
        return [
            'customer' => [],
            'delivery' => ['id_country' => (int) $this->context->country->id],
            'jco' => ['create_account' => '1'],
        ];
    }

    protected function accountVars(array $posted)
    {
        $jco = isset($posted['jco']) ? (array) $posted['jco'] : [];
        unset($jco['invoice_other']);
        $type = $this->invoiceType($jco);
        $known = $this->isAccount();
        $names = $this->customerNames($posted);

        $vars = array_merge($this->baseVars(), $this->typeVars($type), [
            'known' => $known,
            'intro' => $known
                ? $this->module->l('Tu cuenta ya está creada. Para terminar, pon tu dirección de facturación.', 'registro')
                : $this->module->l('Elige si eres particular, autónomo o empresa: así tus facturas saldrán siempre con los datos correctos.', 'registro'),
            'button' => $known ? $this->module->l('Guardar dirección', 'registro') : $this->module->l('Crear cuenta', 'registro'),
        ]);

        if (!$known) {
            list($form, $hidden) = $this->buildCustomerForm(isset($posted['customer']) ? (array) $posted['customer'] : [], true, $type);
            $tpl = $form->getTemplateVariables();
            $vars['customer_fields'] = $this->presentFields($tpl['formFields'], 'customer', $hidden, 'customer', ['password', 'new_password', 'id_customer']);
            $pw = isset($tpl['formFields']['password']) ? $tpl['formFields']['password'] : null;
            if ($pw) {
                $pw['input_name'] = 'customer[password]';
                $pw['input_id'] = 'jco-customer-password';
                $pw['key'] = 'customer.password';
                $pw['value'] = '';
                $pw['help'] = $this->passwordHint();
                if (!empty($this->fieldErrors['customer']['password'])) {
                    $pw['errors'] = (array) $this->fieldErrors['customer']['password'];
                }
            }
            $vars['password'] = $pw;
            $vars['hook_create_account_form'] = isset($tpl['hook_create_account_form']) ? $tpl['hook_create_account_form'] : '';
            $vars['login_url'] = $this->context->link->getPageLink('authentication', true, null, Tools::getValue('back') ? ['back' => (string) Tools::getValue('back')] : []);
        }

        $values = isset($posted['delivery']) ? (array) $posted['delivery'] : [];
        if (empty($values['id_country'])) {
            $values['id_country'] = (int) $this->context->country->id;
        }
        // en el alta el nombre de la dirección es el de la cuenta: no se pide dos veces
        $hideNames = true;
        $values = $this->fillNames($values, $names, true);
        $vars['address_title'] = $type === 'particular'
            ? $this->module->l('Tu dirección', 'registro')
            : $this->module->l('Domicilio fiscal', 'registro');
        $vars['address_sub'] = $type === 'particular'
            ? $this->module->l('La de tus facturas. Al comprar podrás enviar a otra.', 'registro')
            : $this->module->l('El que saldrá en tus facturas. Al comprar podrás enviar a otra dirección (almacén, obra…).', 'registro');
        $vars['address_fields'] = $this->addressFields($values, $type, $hideNames, $this->module->l('Mi dirección', 'registro'));

        return $vars;
    }

    protected function accountSubmit(array $posted)
    {
        $jco = $posted['jco'];
        $this->antispam($jco);
        $known = $this->isAccount();
        $roles = $this->roles($jco);
        $type = $roles['type'];
        $names = $this->customerNames($posted);
        $fieldErrors = [];
        $general = [];

        // 1) la cuenta
        $cForm = null;
        if (!$known) {
            $cValues = (array) $posted['customer'];
            list($cForm) = $this->buildCustomerForm($cValues, true, $type);
            if (!$cForm->validate()) {
                $this->collectErrors($cForm, 'customer', $fieldErrors, $general);
            }
            if (empty($fieldErrors['customer.password']) && ($pwErrors = $this->passwordErrors($cValues))) {
                $fieldErrors['customer.password'] = $pwErrors;
            }
            if (empty($fieldErrors['customer.email']) && $this->emailHasAccount(isset($cValues['email']) ? $cValues['email'] : '')) {
                $fieldErrors['customer.email'] = [$this->module->l('Ya existe una cuenta con este email. Inicia sesión o recupera tu contraseña.', 'registro')];
            }
        }

        // 2) la dirección (solo validar: se guarda con el cliente ya creado)
        $hideNames = true;
        $values = $this->fillNames($this->addressValues((array) $posted['delivery'], 'delivery', $roles, $names), $names, true);
        $this->saveAddressForm($values, $type, $hideNames, $this->module->l('Mi dirección', 'registro'), 0, $fieldErrors, $general, true);

        // 3) antispam de otros módulos (pmcaptcha…), como en el registro de PrestaShop
        if (!$known && !$fieldErrors && !$general) {
            $hook = Hook::exec('actionSubmitAccountBefore', [], null, true);
            $okHook = true;
            foreach ((array) $hook as $r) {
                $okHook = $okHook && $r;
            }
            if (!$okHook) {
                $general = array_merge($general, (array) $this->errors);
                if (!$general) {
                    $general[] = $this->module->l('No se ha podido comprobar que no eres un robot. Vuelve a intentarlo.', 'registro');
                }
            }
        }

        if ($fieldErrors || $general) {
            $this->failLog('registro', $fieldErrors, $general);
            $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors, 'errors' => $general, 'captchaReset' => true]);
        }

        // 4) crear la cuenta (entra sola)
        if (!$known) {
            if (!$cForm->submit()) {
                $this->collectErrors($cForm, 'customer', $fieldErrors, $general);
                $general = array_merge($general, (array) $this->errors);
                $this->failLog('registro: crear cliente', $fieldErrors, $general);
                $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors, 'captchaReset' => true,
                    'errors' => $general ?: ($fieldErrors ? [] : [$this->module->l('No se ha podido crear la cuenta.', 'registro')])]);
            }
        }

        // 5) guardar la dirección
        $idAddress = $this->saveAddressForm($values, $type, $hideNames, $this->module->l('Mi dirección', 'registro'), 0, $fieldErrors, $general);
        if (!$idAddress) {
            $this->failLog('registro: guardar dirección', $fieldErrors, $general);
            // la cuenta ya está creada: se repinta sin «Tus datos» para corregir solo la dirección
            $this->context->smarty->assign(['jcoacc' => $this->accountVars($posted)]);
            $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors, 'errors' => $general,
                'html' => $this->context->smarty->fetch('module:josracheckout/views/templates/front/partials/account-form.tpl')]);
        }

        $this->respond(['ok' => true, 'redirect' => $this->backUrl($this->context->link->getPageLink('my-account', true))]);
    }
}
