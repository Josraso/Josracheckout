<?php
/**
 * Josra Checkout - añadir o editar una dirección de «Mi cuenta» con el tipo de cliente
 *
 * Sustituye a la página de dirección de PrestaShop (si está activado en la configuración del módulo).
 * Borrar direcciones sigue siendo cosa de PrestaShop.
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'josracheckout/classes/JcoAccountPage.php';

class JosracheckoutDireccionModuleFrontController extends JcoAccountPage
{
    protected function mode()
    {
        return 'address';
    }

    protected function title()
    {
        return $this->editingId() ? $this->module->l('Editar dirección', 'direccion') : $this->module->l('Nueva dirección', 'direccion');
    }

    /** Dirección que se edita (0 = nueva); solo si es del cliente */
    protected function editingId()
    {
        $id = (int) Tools::getValue('id_address');
        if (!$id) {
            $jco = (array) Tools::getValue('jco', []);
            $id = isset($jco['id_address']) ? (int) $jco['id_address'] : 0;
        }
        if ($id && $this->isKnown() && Customer::customerHasAddress((int) $this->context->customer->id, $id)) {
            return $id;
        }

        return 0;
    }

    protected function checkPageAccess()
    {
        if (!JcoConfig::get('ACCOUNT_ADDRESSES')) {
            Tools::redirect($this->context->link->getPageLink('address', true, null, Tools::getValue('id_address') ? ['id_address' => (int) Tools::getValue('id_address')] : []));
        }
        if (!$this->isKnown()) {
            $here = $this->context->link->getModuleLink('josracheckout', 'direccion', Tools::getValue('id_address') ? ['id_address' => (int) Tools::getValue('id_address')] : [], true);
            Tools::redirect($this->context->link->getPageLink('authentication', true, null, ['back' => $here]));
        }
        if (Tools::getValue('id_address') && !$this->editingId()) {
            Tools::redirect($this->context->link->getPageLink('addresses', true));
        }
    }

    protected function initialPosted()
    {
        $id = $this->editingId();
        if ($id) {
            $values = $this->savedAddressValues($id);
            $type = $this->guessType($values);
            // la empresa lleva su CIF también en el DNI (por detrás): no se enseña
            return ['delivery' => $values, 'jco' => ['invoice_type' => $type, 'id_address' => $id]];
        }
        $c = $this->context->customer;

        return [
            'delivery' => ['id_country' => (int) $this->context->country->id, 'firstname' => $c->firstname, 'lastname' => $c->lastname],
            'jco' => [],
        ];
    }

    protected function accountVars(array $posted)
    {
        $jco = isset($posted['jco']) ? (array) $posted['jco'] : [];
        $id = $this->editingId();
        $type = $this->invoiceType($jco);
        $values = isset($posted['delivery']) ? (array) $posted['delivery'] : [];
        if (empty($values['id_country'])) {
            $values['id_country'] = (int) $this->context->country->id;
        }
        $c = $this->context->customer;
        $values = $this->fillNames($values, ['firstname' => $c->firstname, 'lastname' => $c->lastname], false);

        return array_merge($this->baseVars(), $this->typeVars($type), [
            'known' => true,
            'id_address' => $id,
            'intro' => $this->module->l('Elige si la dirección es de particular, autónomo o empresa: así las facturas salen con los datos correctos.', 'direccion'),
            'button' => $this->module->l('Guardar dirección', 'direccion'),
            'address_title' => $type === 'particular' ? $this->module->l('Dirección', 'direccion') : $this->module->l('Domicilio fiscal', 'direccion'),
            'address_sub' => $type === 'particular' ? '' : $this->module->l('Los datos que saldrán en la factura. Si solo es para recibir pedidos, elige «Particular».', 'direccion'),
            'address_fields' => $this->addressFields($values, $type, false, $id ? '' : $this->module->l('Mi dirección', 'direccion')),
            'addresses_url' => $this->context->link->getPageLink('addresses', true),
        ]);
    }

    protected function accountSubmit(array $posted)
    {
        $jco = $posted['jco'];
        $this->antispam($jco);
        $type = $this->invoiceType($jco);
        $id = $this->editingId();
        $fieldErrors = [];
        $general = [];
        $c = $this->context->customer;
        $values = $this->fillNames((array) $posted['delivery'], ['firstname' => $c->firstname, 'lastname' => $c->lastname], false);
        $values = $this->fiscalValues($values, $type);
        $idAddress = $this->saveAddressForm($values, $type, false, $id ? '' : $this->module->l('Mi dirección', 'direccion'), $id, $fieldErrors, $general);
        if (!$idAddress) {
            $this->failLog('dirección de Mi cuenta', $fieldErrors, $general);
            $this->respond(['ok' => false, 'fieldErrors' => $fieldErrors, 'errors' => $general]);
        }

        $this->respond(['ok' => true, 'redirect' => $this->backUrl($this->context->link->getPageLink('addresses', true))]);
    }
}
