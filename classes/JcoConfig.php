<?php
/**
 * Josra Checkout - configuración
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JcoConfig
{
    const PREFIX = 'JOSRACHECKOUT_';

    /** Opciones simples y su valor por defecto */
    public static function defaults()
    {
        return [
            'ENABLED' => 0,
            'SLUG' => 'finalizar-compra',
            'SIMPLE_HEADER' => 1,
            'GUEST_DEFAULT' => 'guest',
            'ADDR_NAMES' => 'sync',
            'FREEBAR' => 1,
            'REMEMBER' => 1,
            'SHOW_GIFTWRAP' => 1,
            'SHOW_MESSAGE' => 1,
            'WEIGHT_LINE' => 0,
            'WEIGHT_TOTAL' => 0,
            'SHIP_HIDE_GUEST' => 0,
            'SHIP_HIDE_LOGGED' => 0,
            'SHIP_TEXT_GUEST' => '{}',
            'SHIP_TEXT_LOGGED' => '{}',
            'SKIP_CART' => 0,
            'UNAVAILABLE' => 'show',
            'PHOTON' => 0,
            'PHOTON_COUNTRIES' => '[]',
            'HONEYPOT' => 1,
            'MIN_SECONDS' => 3,
            'GIFT_RULES' => '[]',
            'CARRIER_ORDER' => '[]',
            'PAYMENT_ORDER' => '[]',
            'FIELDS' => '',
            'COMPANY_EXTRA' => 'equivalencesurcharge',
            'INVOICE_TYPES' => 'particular,autonomo,empresa',
            'INVOICE_DEFAULT' => 'particular',
            'CARRIER_DEFAULT' => 'ps',
            'TAX_DISPLAY' => 'ps',
            'PAYMENT_DEFAULT' => '',
            // orden y pago marcado propios por zona: {id_zone: {order: [...], default: '...'}}
            'PAYMENT_ZONES' => '{}',
            // formas de pago visibles de entrada (0 = todas); el resto, en «Ver más formas de pago»
            'PAYMENT_VISIBLE' => 0,
            'CCF_AUTOHIDE' => 1,
            'PAYMENT_LOGOS' => '{}',
            'PAYMENT_SEEN' => '{}',
            'COLOR_ACCENT' => '#f6b800',
            'COLOR_ACCENT_TEXT' => '#1b1b1f',
            'COLOR_INK' => '#1b1b1f',
            'NATIVE_PARAM' => 1,
            'ACCOUNT_REGISTER' => 0,
            'ACCOUNT_ADDRESSES' => 0,
            'ZIP_FILL' => 1,
            'ZIP_CHECK' => 1,
        ];
    }

    public static function get($key)
    {
        $d = self::defaults();
        $v = Configuration::get(self::PREFIX . $key);

        return $v === false || $v === null ? (isset($d[$key]) ? $d[$key] : false) : $v;
    }

    public static function set($key, $value)
    {
        return Configuration::updateValue(self::PREFIX . $key, $value);
    }

    public static function getJson($key)
    {
        $v = json_decode((string) self::get($key), true);

        return is_array($v) ? $v : [];
    }

    public static function setJson($key, array $value)
    {
        return self::set($key, json_encode($value));
    }

    public static function install()
    {
        foreach (self::defaults() as $k => $v) {
            if (Configuration::get(self::PREFIX . $k) === false) {
                Configuration::updateValue(self::PREFIX . $k, $v);
            }
        }
        if (!self::getJson('FIELDS')) {
            self::setJson('FIELDS', self::defaultFields());
        }

        return true;
    }

    public static function uninstall()
    {
        foreach (array_keys(self::defaults()) as $k) {
            Configuration::deleteByName(self::PREFIX . $k);
        }

        return true;
    }

    /* ------------------------------------------------------------------ */
    /*  Campos                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Campos que se pueden configurar.
     * core = PrestaShop lo exige siempre (no se puede desactivar ni hacer opcional).
     */
    public static function catalog()
    {
        return [
            'customer' => [
                'email' => ['core' => true],
                'firstname' => ['core' => true],
                'lastname' => ['core' => true],
                'id_gender' => [],
                'birthday' => [],
                'company' => [],
                'siret' => [],
                'optin' => [],
            ],
            'address' => [
                'firstname' => ['core' => true],
                'lastname' => ['core' => true],
                'company' => [],
                'vat_number' => [],
                'dni' => [],
                'address1' => ['core' => true],
                'address2' => [],
                'postcode' => [],
                'city' => ['core' => true],
                'id_country' => ['core' => true],
                'id_state' => [],
                'phone' => [],
                'phone_mobile' => [],
                'other' => [],
                'alias' => [],
            ],
        ];
    }

    /** Configuración inicial de los campos (orden incluido) */
    public static function defaultFields()
    {
        $off = ['id_gender', 'birthday', 'siret', 'phone_mobile', 'other'];
        $company = ['company', 'vat_number'];
        $required = ['phone'];
        $out = [];
        foreach (self::catalog() as $section => $fields) {
            $pos = 0;
            foreach ($fields as $name => $meta) {
                $isOff = in_array($name, $off, true) || ($section === 'customer' && $name === 'company');
                $out[$section][$name] = [
                    'pos' => $pos++,
                    'active' => $isOff ? 0 : 1,
                    'required' => !empty($meta['core']) || ($section === 'address' && in_array($name, $required, true)) ? 1 : 0,
                    'company' => $section === 'address' && in_array($name, $company, true) ? 1 : 0,
                    'label' => [],
                    'help' => [],
                ];
            }
        }

        return $out;
    }

    /** Campos guardados, completados con los del catálogo que falten */
    public static function fields()
    {
        $saved = self::getJson('FIELDS');
        $def = self::defaultFields();
        foreach ($def as $section => $fields) {
            foreach ($fields as $name => $cfg) {
                if (!isset($saved[$section][$name]) || !is_array($saved[$section][$name])) {
                    $cfg['pos'] = 1000 + $cfg['pos'];
                    $saved[$section][$name] = $cfg;
                } else {
                    $saved[$section][$name] = array_merge($cfg, $saved[$section][$name]);
                }
            }
            uasort($saved[$section], function ($a, $b) {
                return (int) $a['pos'] - (int) $b['pos'];
            });
        }

        return $saved;
    }

    public static function isCore($section, $name)
    {
        $c = self::catalog();

        return !empty($c[$section][$name]['core']);
    }

    /** Campos de módulos que solo salen en la factura de autónomo o empresa */
    public static function companyExtra()
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) self::get('COMPANY_EXTRA')))));
    }

    /** Texto traducido de un campo (o null para usar el de PrestaShop) */
    public static function text(array $cfg, $what, $idLang)
    {
        if (!empty($cfg[$what][$idLang])) {
            return (string) $cfg[$what][$idLang];
        }

        return null;
    }
}
