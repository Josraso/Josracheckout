<?php
/**
 * Josra Checkout - población y provincia de un código postal (JSON para el checkout y las direcciones de «Mi cuenta»)
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'josracheckout/classes/JcoZip.php';

class JosracheckoutCodigopostalModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function initContent()
    {
        $idCountry = (int) Tools::getValue('id_country');
        $zip = Tools::substr(trim((string) Tools::getValue('postcode')), 0, 20);
        $out = ['ok' => true, 'places' => [], 'states' => [], 'names' => []];
        if (JcoConfig::get('ZIP_FILL') && $idCountry > 0 && $zip !== '') {
            $l = JcoZip::lookup($idCountry, $zip);
            $out['places'] = array_slice($l['places'], 0, 40);
            $out['states'] = $l['states'];
            foreach ($l['states'] as $id) {
                $out['names'][$id] = State::getNameById($id);
            }
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, max-age=600');
        exit(json_encode($out));
    }
}
