<?php
/**
 * Josra Checkout - códigos postales: población y provincia a partir del código postal
 *
 * - España va con reglas propias (las dos primeras cifras son la provincia; Baleares y Canarias, por isla),
 *   sin descargar nada.
 * - El resto de países, con el listado de códigos postales de GeoNames (geonames.org, licencia CC BY 4.0),
 *   que se descarga país por país desde la configuración y se guarda en la tabla jco_zip.
 * - Cada región del listado (o de las reglas de España) se enlaza con una provincia de la tienda (jco_zip_state):
 *   se enlazan solas por código o por nombre y se pueden corregir a mano.
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JcoZip
{
    const URL = 'https://download.geonames.org/export/zip/%s.zip';

    /** Nivel de región que hace de provincia, por país (1 = región, 2 = provincia/departamento). España: 0 = reglas */
    protected static $defaultLevels = ['IT' => 2, 'FR' => 2, 'BE' => 2, 'GB' => 2];

    /** Nombres alternativos (normalizados) para enlazar regiones del listado con provincias de la tienda */
    protected static $aliases = [
        'azores' => ['acores', 'açores'],
        'bavaria' => ['bayern'],
        'lower saxony' => ['niedersachsen'],
        'saxony' => ['sachsen'],
        'saxony anhalt' => ['sachsen anhalt'],
        'thuringia' => ['thuringen'],
        'land berlin' => ['berlin'],
        'mecklenburg western pomerania' => ['mecklenburg vorpommern'],
        'north rhine westphalia' => ['nordrhein westfalen'],
        'rhineland palatinate' => ['rheinland pfalz'],
        'lower austria' => ['niederosterreich'],
        'upper austria' => ['oberosterreich'],
        'styria' => ['steiermark'],
        'carinthia' => ['karnten'],
        'tyrol' => ['tirol'],
        'vienna' => ['wien'],
    ];

    /* ------------------------------------------------------------------ */
    /*  Tablas                                                             */
    /* ------------------------------------------------------------------ */

    public static function installTables()
    {
        $db = Db::getInstance();

        return $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'jco_zip` (
                `id_country` INT UNSIGNED NOT NULL,
                `zip` VARCHAR(16) NOT NULL,
                `place` VARCHAR(180) NOT NULL,
                `r1_code` VARCHAR(20) NOT NULL DEFAULT \'\',
                `r1_name` VARCHAR(120) NOT NULL DEFAULT \'\',
                `r2_code` VARCHAR(20) NOT NULL DEFAULT \'\',
                `r2_name` VARCHAR(120) NOT NULL DEFAULT \'\',
                KEY `country_zip` (`id_country`, `zip`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4')
            && $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'jco_zip_state` (
                `id_country` INT UNSIGNED NOT NULL,
                `level` TINYINT UNSIGNED NOT NULL,
                `rkey` VARCHAR(40) NOT NULL,
                `id_state` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_country`, `level`, `rkey`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');
    }

    /** Tablas creadas y España enlazada con las provincias de la tienda (instalación, actualización y autorreparación) */
    public static function ensure()
    {
        if (!self::tablesExist() && !self::installTables()) {
            return false;
        }
        $es = (int) Country::getByIso('ES');
        if ($es && !Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'jco_zip_state` WHERE `id_country` = ' . $es . ' AND `level` = 0')) {
            self::autoLink($es);
        }

        return true;
    }

    public static function uninstallTables()
    {
        $db = Db::getInstance();
        $db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'jco_zip`');
        $db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'jco_zip_state`');
        Configuration::deleteByName('JOSRACHECKOUT_ZIP_META');

        return true;
    }

    public static function tablesExist()
    {
        return (bool) Db::getInstance()->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . 'jco_zip_state') . '\'');
    }

    /* ------------------------------------------------------------------ */
    /*  Datos de cada país (filas descargadas, fecha, nivel)               */
    /* ------------------------------------------------------------------ */

    public static function meta($idCountry = null)
    {
        $all = json_decode((string) Configuration::getGlobalValue('JOSRACHECKOUT_ZIP_META'), true);
        $all = is_array($all) ? $all : [];
        if ($idCountry === null) {
            return $all;
        }

        return isset($all[(int) $idCountry]) ? $all[(int) $idCountry] : [];
    }

    protected static function setMeta($idCountry, array $data)
    {
        $all = self::meta();
        $all[(int) $idCountry] = array_merge(isset($all[(int) $idCountry]) ? $all[(int) $idCountry] : [], $data);
        Configuration::updateGlobalValue('JOSRACHECKOUT_ZIP_META', json_encode($all));
    }

    protected static function iso($idCountry)
    {
        return Tools::strtoupper((string) Country::getIsoById((int) $idCountry));
    }

    /** Nivel de región que hace de provincia en ese país (0 = reglas de España) */
    public static function level($idCountry)
    {
        $iso = self::iso($idCountry);
        if ($iso === 'ES') {
            return 0;
        }
        $m = self::meta($idCountry);
        if (!empty($m['level'])) {
            return (int) $m['level'];
        }

        return isset(self::$defaultLevels[$iso]) ? self::$defaultLevels[$iso] : 1;
    }

    public static function setLevel($idCountry, $level)
    {
        self::setMeta($idCountry, ['level' => (int) $level === 2 ? 2 : 1]);
    }

    /* ------------------------------------------------------------------ */
    /*  España: provincia (o isla) por el código postal                    */
    /* ------------------------------------------------------------------ */

    /** Regiones de España: clave => [nombre, nombres con los que se busca la provincia de la tienda] */
    public static function spainRegions()
    {
        $p = [
            '01' => ['Álava', ['alava', 'araba']], '02' => ['Albacete', ['albacete']], '03' => ['Alicante', ['alicante', 'alacant']],
            '04' => ['Almería', ['almeria']], '05' => ['Ávila', ['avila']], '06' => ['Badajoz', ['badajoz']],
            '07-MALLORCA' => ['Baleares: Mallorca', ['mallorca']], '07-MENORCA' => ['Baleares: Menorca (077..)', ['menorca']],
            '07-IBIZA' => ['Baleares: Ibiza (078..)', ['ibiza', 'eivissa']], '07-FORMENTERA' => ['Baleares: Formentera (0786., 0787.)', ['formentera']],
            '08' => ['Barcelona', ['barcelona']], '09' => ['Burgos', ['burgos']], '10' => ['Cáceres', ['caceres']], '11' => ['Cádiz', ['cadiz']],
            '12' => ['Castellón', ['castellon', 'castello']], '13' => ['Ciudad Real', ['ciudad real']], '14' => ['Córdoba', ['cordoba']],
            '15' => ['A Coruña', ['coruna', 'a coruna', 'la coruna']], '16' => ['Cuenca', ['cuenca']], '17' => ['Girona', ['girona', 'gerona']],
            '18' => ['Granada', ['granada']], '19' => ['Guadalajara', ['guadalajara']], '20' => ['Gipuzkoa', ['gipuzkoa', 'guipuzcoa']],
            '21' => ['Huelva', ['huelva']], '22' => ['Huesca', ['huesca']], '23' => ['Jaén', ['jaen']], '24' => ['León', ['leon']],
            '25' => ['Lleida', ['lleida', 'lerida']], '26' => ['La Rioja', ['rioja']], '27' => ['Lugo', ['lugo']], '28' => ['Madrid', ['madrid']],
            '29' => ['Málaga', ['malaga']], '30' => ['Murcia', ['murcia']], '31' => ['Navarra', ['navarra', 'nafarroa']], '32' => ['Ourense', ['ourense', 'orense']],
            '33' => ['Asturias', ['asturias']], '34' => ['Palencia', ['palencia']],
            '35-GRANCANARIA' => ['Las Palmas: Gran Canaria', ['gran canaria']], '35-LANZAROTE' => ['Las Palmas: Lanzarote (355..)', ['lanzarote']],
            '35-FUERTEVENTURA' => ['Las Palmas: Fuerteventura (356..)', ['fuerteventura']],
            '36' => ['Pontevedra', ['pontevedra']], '37' => ['Salamanca', ['salamanca']],
            '38-TENERIFE' => ['Santa Cruz de Tenerife: Tenerife', ['tenerife']], '38-LAPALMA' => ['Santa Cruz de Tenerife: La Palma (387..)', ['la palma']],
            '38-GOMERA' => ['Santa Cruz de Tenerife: La Gomera (388..)', ['gomera']], '38-HIERRO' => ['Santa Cruz de Tenerife: El Hierro (389..)', ['hierro']],
            '39' => ['Cantabria', ['cantabria']], '40' => ['Segovia', ['segovia']], '41' => ['Sevilla', ['sevilla']], '42' => ['Soria', ['soria']],
            '43' => ['Tarragona', ['tarragona']], '44' => ['Teruel', ['teruel']], '45' => ['Toledo', ['toledo']], '46' => ['Valencia', ['valencia']],
            '47' => ['Valladolid', ['valladolid']], '48' => ['Bizkaia', ['bizkaia', 'vizcaya']], '49' => ['Zamora', ['zamora']],
            '50' => ['Zaragoza', ['zaragoza']], '51' => ['Ceuta', ['ceuta']], '52' => ['Melilla', ['melilla']],
        ];

        return $p;
    }

    /** Si en la tienda Baleares o Canarias son una provincia (sin islas), se enlazan con esta */
    protected static $spainFallback = [
        '07' => ['baleares', 'illes balears', 'islas baleares', 'balears'],
        '35' => ['las palmas', 'palmas'],
        '38' => ['santa cruz de tenerife'],
    ];

    /** Clave de región de un código postal español (o '' si no es un código postal español válido) */
    public static function spainKey($zip)
    {
        $z = preg_replace('/\s+/', '', (string) $zip);
        if (!preg_match('/^(\d{2})\d{3}$/', $z, $m)) {
            return '';
        }
        $p = $m[1];
        if ($p === '07') {
            $p3 = substr($z, 0, 3);
            $p4 = substr($z, 0, 4);
            if ($p3 === '077') {
                return '07-MENORCA';
            }
            if ($p3 === '078') {
                return in_array($p4, ['0786', '0787'], true) ? '07-FORMENTERA' : '07-IBIZA';
            }

            return '07-MALLORCA';
        }
        if ($p === '35') {
            $p3 = substr($z, 0, 3);

            return $p3 === '355' ? '35-LANZAROTE' : ($p3 === '356' ? '35-FUERTEVENTURA' : '35-GRANCANARIA');
        }
        if ($p === '38') {
            $p3 = substr($z, 0, 3);

            return $p3 === '387' ? '38-LAPALMA' : ($p3 === '388' ? '38-GOMERA' : ($p3 === '389' ? '38-HIERRO' : '38-TENERIFE'));
        }
        $n = (int) $p;

        return $n >= 1 && $n <= 52 ? $p : '';
    }

    /* ------------------------------------------------------------------ */
    /*  Búsqueda                                                           */
    /* ------------------------------------------------------------------ */

    /** Código postal para comparar: mayúsculas, sin espacios ni guiones */
    public static function normalize($zip)
    {
        return Tools::substr(preg_replace('/[^A-Z0-9]/', '', Tools::strtoupper((string) $zip)), 0, 16);
    }

    protected static function rkeySql($level)
    {
        $l = (int) $level === 2 ? 2 : 1;

        return 'IF(`r' . $l . '_code` <> \'\', `r' . $l . '_code`, `r' . $l . '_name`)';
    }

    /**
     * Poblaciones y provincias de la tienda que corresponden a un código postal.
     *
     * @return array ['places' => [...], 'states' => [id_state...], 'found' => bool]
     */
    public static function lookup($idCountry, $zip)
    {
        $idCountry = (int) $idCountry;
        $out = ['places' => [], 'states' => [], 'found' => false];
        $n = self::normalize($zip);
        if ($idCountry <= 0 || Tools::strlen($n) < 2 || !self::tablesExist()) {
            return $out;
        }
        $db = Db::getInstance();
        $level = self::level($idCountry);

        // filas del listado: el código exacto o, en los países con listados recortados (Reino Unido, Países Bajos...),
        // la primera parte del código
        $rows = $db->executeS('SELECT `zip`, `place`, ' . ($level ? self::rkeySql($level) : '\'\'') . ' AS `rkey` FROM `' . _DB_PREFIX_ . 'jco_zip`
            WHERE `id_country` = ' . $idCountry . ' AND `zip` = \'' . pSQL($n) . '\' LIMIT 200') ?: [];
        if (!$rows && Tools::strlen($n) > 2) {
            $prefixes = [];
            for ($i = Tools::strlen($n) - 1; $i >= 2; --$i) {
                $prefixes[] = '\'' . pSQL(Tools::substr($n, 0, $i)) . '\'';
            }
            $rows = $db->executeS('SELECT `zip`, `place`, ' . ($level ? self::rkeySql($level) : '\'\'') . ' AS `rkey` FROM `' . _DB_PREFIX_ . 'jco_zip`
                WHERE `id_country` = ' . $idCountry . ' AND `zip` IN (' . implode(',', $prefixes) . ') ORDER BY LENGTH(`zip`) DESC LIMIT 200') ?: [];
            if ($rows) {
                $len = Tools::strlen($rows[0]['zip']);
                $rows = array_values(array_filter($rows, function ($r) use ($len) {
                    return Tools::strlen($r['zip']) === $len;
                }));
            }
        }
        // código completo que no está en el listado (nuevo, o el listado no trae todos): los del mismo largo que empiezan
        // igual, quitando una o dos cifras del final; solo vale si todos son de la misma población o de la misma región
        $near = false;
        if (!$rows) {
            for ($i = Tools::strlen($n) - 1; $i >= max(3, Tools::strlen($n) - 2); --$i) {
                $rows = $db->executeS('SELECT `zip`, `place`, ' . ($level ? self::rkeySql($level) : '\'\'') . ' AS `rkey` FROM `' . _DB_PREFIX_ . 'jco_zip`
                    WHERE `id_country` = ' . $idCountry . ' AND `zip` LIKE \'' . pSQL(Tools::substr($n, 0, $i)) . '%\'
                    AND LENGTH(`zip`) = ' . (int) Tools::strlen($n) . ' LIMIT 500') ?: [];
                if ($rows) {
                    $near = true;
                    break;
                }
            }
        }
        $places = [];
        $rkeys = [];
        foreach ($rows as $r) {
            $p = trim((string) $r['place']);
            if ($p !== '') {
                $places[Tools::strtolower($p)] = $p;
            }
            if ((string) $r['rkey'] !== '') {
                $rkeys[(string) $r['rkey']] = true;
            }
        }
        if ($near) {
            $places = count($places) === 1 ? $places : [];
            $rkeys = count($rkeys) === 1 ? $rkeys : [];
        }
        if ($level === 0) {
            $k = self::spainKey($zip);
            $rkeys = $k !== '' ? [$k => true] : [];
        }
        $out['places'] = array_values($places);
        sort($out['places'], SORT_LOCALE_STRING);
        $out['found'] = ($rows && !$near) || ($level === 0 && $rkeys);

        if ($rkeys) {
            $keys = array_map(function ($k) {
                return '\'' . pSQL($k) . '\'';
            }, array_keys($rkeys));
            $states = $db->executeS('SELECT DISTINCT zs.`id_state` FROM `' . _DB_PREFIX_ . 'jco_zip_state` zs
                INNER JOIN `' . _DB_PREFIX_ . 'state` s ON s.`id_state` = zs.`id_state` AND s.`active` = 1 AND s.`id_country` = ' . $idCountry . '
                WHERE zs.`id_country` = ' . $idCountry . ' AND zs.`level` = ' . (int) $level . ' AND zs.`rkey` IN (' . implode(',', $keys) . ')') ?: [];
            $out['states'] = array_map('intval', array_column($states, 'id_state'));
        }

        return $out;
    }

    /* ------------------------------------------------------------------ */
    /*  Regiones y enlace con las provincias de la tienda                  */
    /* ------------------------------------------------------------------ */

    /**
     * Regiones del país (del listado o de las reglas de España) con su provincia enlazada.
     *
     * @return array lista de ['rkey', 'code', 'name', 'zips', 'id_state']
     */
    public static function regions($idCountry)
    {
        $idCountry = (int) $idCountry;
        $level = self::level($idCountry);
        $db = Db::getInstance();
        $links = [];
        foreach ($db->executeS('SELECT `rkey`, `id_state` FROM `' . _DB_PREFIX_ . 'jco_zip_state` WHERE `id_country` = ' . $idCountry . ' AND `level` = ' . (int) $level) ?: [] as $r) {
            $links[$r['rkey']] = (int) $r['id_state'];
        }
        $out = [];
        if ($level === 0) {
            $counts = [];
            foreach ($db->executeS('SELECT `zip` FROM `' . _DB_PREFIX_ . 'jco_zip` WHERE `id_country` = ' . $idCountry) ?: [] as $r) {
                $k = self::spainKey($r['zip']);
                $counts[$k] = isset($counts[$k]) ? $counts[$k] + 1 : 1;
            }
            foreach (self::spainRegions() as $k => $info) {
                $out[] = ['rkey' => $k, 'code' => substr($k, 0, 2), 'name' => $info[0], 'zips' => isset($counts[$k]) ? $counts[$k] : 0,
                    'id_state' => isset($links[$k]) ? $links[$k] : 0];
            }

            return $out;
        }
        $l = $level === 2 ? 2 : 1;
        $rows = $db->executeS('SELECT ' . self::rkeySql($l) . ' AS `rkey`, MAX(`r' . $l . '_code`) AS `code`, MIN(`r' . $l . '_name`) AS `name`, COUNT(DISTINCT `zip`) AS `zips`
            FROM `' . _DB_PREFIX_ . 'jco_zip` WHERE `id_country` = ' . $idCountry . '
            GROUP BY `rkey` HAVING `rkey` <> \'\' ORDER BY `name`') ?: [];
        foreach ($rows as $r) {
            $out[] = ['rkey' => (string) $r['rkey'], 'code' => (string) $r['code'], 'name' => (string) $r['name'], 'zips' => (int) $r['zips'],
                'id_state' => isset($links[$r['rkey']]) ? $links[$r['rkey']] : 0];
        }

        return $out;
    }

    public static function setLink($idCountry, $rkey, $idState)
    {
        $idCountry = (int) $idCountry;

        return Db::getInstance()->execute('INSERT INTO `' . _DB_PREFIX_ . 'jco_zip_state` (`id_country`, `level`, `rkey`, `id_state`)
            VALUES (' . $idCountry . ', ' . (int) self::level($idCountry) . ', \'' . pSQL(Tools::substr((string) $rkey, 0, 40)) . '\', ' . (int) $idState . ')
            ON DUPLICATE KEY UPDATE `id_state` = VALUES(`id_state`)');
    }

    /** Texto sin acentos, en minúsculas y con espacios simples */
    public static function plain($s)
    {
        $s = Tools::strtolower((string) $s);
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ß' => 'ss', 'ł' => 'l', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
            'ą' => 'a', 'ę' => 'e', 'ć' => 'c', 'ń' => 'n', 'č' => 'c', 'š' => 's', 'ž' => 'z', 'ř' => 'r', 'ý' => 'y', 'ě' => 'e', 'ů' => 'u', 'ő' => 'o', 'ű' => 'u']);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);

        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /** Código de provincia comparable: sin el prefijo del país y sin ceros a la izquierda */
    protected static function plainCode($code, $iso)
    {
        $c = preg_replace('/[^A-Z0-9]/', '', Tools::strtoupper((string) $code));
        if ($iso !== '' && strpos($c, $iso) === 0 && Tools::strlen($c) > Tools::strlen($iso)) {
            $c = Tools::substr($c, Tools::strlen($iso));
        }
        $c = ltrim($c, '0');

        return $c;
    }

    /** ¿Contiene el texto la palabra o palabras dadas (enteras)? */
    protected static function hasWords($text, $words)
    {
        return $words !== '' && preg_match('/(^| )' . preg_quote($words, '/') . '( |$)/', $text);
    }

    /**
     * Enlaza solas las regiones que aún no tienen provincia: por código (DE-BW con BW, AT-1 con 01...) o por nombre.
     *
     * @return int regiones enlazadas ahora
     */
    public static function autoLink($idCountry)
    {
        $idCountry = (int) $idCountry;
        $iso = self::iso($idCountry);
        $states = Db::getInstance()->executeS('SELECT `id_state`, `name`, `iso_code` FROM `' . _DB_PREFIX_ . 'state` WHERE `id_country` = ' . $idCountry) ?: [];
        if (!$states) {
            return 0;
        }
        foreach ($states as &$s) {
            $s['plain'] = self::plain($s['name']);
            $s['code'] = self::plainCode($s['iso_code'], $iso);
        }
        unset($s);
        $done = 0;
        foreach (self::regions($idCountry) as $r) {
            if ($r['id_state']) {
                continue;
            }
            $found = 0;
            if ($iso === 'ES') {
                $variants = self::spainRegions()[$r['rkey']][1];
                foreach ($variants as $v) {
                    $hits = array_values(array_filter($states, function ($s) use ($v) {
                        return self::hasWords($s['plain'], $v);
                    }));
                    if ($hits) {
                        // el nombre más corto («Valencia» antes que «Comunidad Valenciana…»)
                        usort($hits, function ($a, $b) {
                            return Tools::strlen($a['plain']) - Tools::strlen($b['plain']);
                        });
                        $found = (int) $hits[0]['id_state'];
                        break;
                    }
                }
                $p2 = substr($r['rkey'], 0, 2);
                if (!$found && strpos($r['rkey'], '-') !== false && isset(self::$spainFallback[$p2])) {
                    foreach (self::$spainFallback[$p2] as $v) {
                        foreach ($states as $s) {
                            if (self::hasWords($s['plain'], $v)) {
                                $found = (int) $s['id_state'];
                                break 2;
                            }
                        }
                    }
                }
            } else {
                $code = self::plainCode($r['code'], $iso);
                if ($code !== '') {
                    foreach ($states as $s) {
                        if ($s['code'] !== '' && $s['code'] === $code) {
                            $found = (int) $s['id_state'];
                            break;
                        }
                    }
                }
                if (!$found) {
                    $names = [self::plain($r['name'])];
                    foreach ($names as $nm) {
                        if (isset(self::$aliases[$nm])) {
                            foreach (self::$aliases[$nm] as $a) {
                                $names[] = self::plain($a);
                            }
                        }
                    }
                    foreach ($states as $s) {
                        if (in_array($s['plain'], $names, true)) {
                            $found = (int) $s['id_state'];
                            break;
                        }
                    }
                    // «Province de Liège» y «Liège»: solo si una única provincia de la tienda cuadra
                    if (!$found) {
                        $hits = array_values(array_filter($states, function ($s) use ($names) {
                            foreach ($names as $nm) {
                                if (Tools::strlen($s['plain']) >= 4 && (self::hasWords($nm, $s['plain']) || self::hasWords($s['plain'], $nm))) {
                                    return true;
                                }
                            }

                            return false;
                        }));
                        if (count($hits) === 1) {
                            $found = (int) $hits[0]['id_state'];
                        }
                    }
                }
            }
            if ($found) {
                self::setLink($idCountry, $r['rkey'], $found);
                ++$done;
            }
        }

        return $done;
    }

    /**
     * Crea en la tienda las provincias de las regiones sin enlazar (con la zona indicada) y las enlaza.
     *
     * @return array [creadas, errores]
     */
    public static function createMissingStates($idCountry, $idZone)
    {
        $idCountry = (int) $idCountry;
        $iso = self::iso($idCountry);
        $used = [];
        foreach (Db::getInstance()->executeS('SELECT `iso_code` FROM `' . _DB_PREFIX_ . 'state` WHERE `id_country` = ' . $idCountry) ?: [] as $r) {
            $used[Tools::strtoupper($r['iso_code'])] = true;
        }
        $created = 0;
        $errors = [];
        foreach (self::regions($idCountry) as $r) {
            if ($r['id_state']) {
                continue;
            }
            $name = trim(preg_replace('/[<>={}]+/', ' ', $r['name']));
            $name = Tools::substr($name !== '' ? $name : $r['rkey'], 0, 80);
            $code = preg_replace('/[^A-Z0-9]/', '', Tools::strtoupper($r['code']));
            // código como los de PrestaShop (AG, CA, 75...): es lo que reciben los transportistas (MBE lo manda en cada
            // presupuesto); con el país delante solo si ya lo usa otra provincia
            $isoCode = '';
            if ($code !== '' && Tools::strlen($code) <= 4) {
                $isoCode = !isset($used[$code]) ? $code : (!isset($used[$iso . '-' . $code]) ? $iso . '-' . $code : '');
            }
            if ($isoCode === '') {
                $base = Tools::substr(preg_replace('/[^A-Z]/', '', Tools::strtoupper(self::plain($name))), 0, 3) ?: 'X';
                for ($i = 0; $i < 1000; ++$i) {
                    $try = $iso . '-' . ($i ? Tools::substr($base, 0, 4 - Tools::strlen((string) $i)) . $i : $base);
                    if (!isset($used[$try])) {
                        $isoCode = $try;
                        break;
                    }
                }
            }
            $state = new State();
            $state->id_country = $idCountry;
            $state->id_zone = (int) $idZone;
            $state->name = $name;
            $state->iso_code = $isoCode;
            $state->active = 1;
            if (property_exists($state, 'tax_behavior')) {
                $state->tax_behavior = 0;
            }
            try {
                $ok = $state->add();
            } catch (Exception $e) {
                $ok = false;
            }
            if ($ok) {
                $used[$isoCode] = true;
                self::setLink($idCountry, $r['rkey'], (int) $state->id);
                ++$created;
            } else {
                $errors[] = $name;
            }
        }

        return [$created, $errors];
    }

    /** Direcciones del país sin provincia y a cuántas se les puede poner por su código postal */
    public static function addressesWithoutState($idCountry, $apply = false)
    {
        $idCountry = (int) $idCountry;
        $rows = Db::getInstance()->executeS('SELECT `id_address`, `postcode` FROM `' . _DB_PREFIX_ . 'address`
            WHERE `id_country` = ' . $idCountry . ' AND `id_state` = 0 AND `deleted` = 0') ?: [];
        $cache = [];
        $fixable = 0;
        foreach ($rows as $r) {
            $n = self::normalize($r['postcode']);
            if (!isset($cache[$n])) {
                $l = self::lookup($idCountry, $r['postcode']);
                $cache[$n] = count($l['states']) === 1 ? $l['states'][0] : 0;
            }
            if ($cache[$n]) {
                ++$fixable;
                if ($apply) {
                    Db::getInstance()->update('address', ['id_state' => (int) $cache[$n]], '`id_address` = ' . (int) $r['id_address'] . ' AND `id_state` = 0');
                }
            }
        }

        return ['total' => count($rows), 'fixable' => $fixable];
    }

    /* ------------------------------------------------------------------ */
    /*  Descarga del listado (GeoNames)                                    */
    /* ------------------------------------------------------------------ */

    /**
     * Descarga el listado de códigos postales del país y lo guarda (sustituye al anterior).
     *
     * @return true|string motivo del fallo
     */
    public static function download($idCountry)
    {
        $idCountry = (int) $idCountry;
        $iso = self::iso($idCountry);
        if (!preg_match('/^[A-Z]{2}$/', $iso)) {
            return 'País no válido.';
        }
        if (!class_exists('ZipArchive')) {
            return 'Falta la extensión zip de PHP en el servidor.';
        }
        @set_time_limit(300);
        $dir = _PS_CACHE_DIR_ . 'josracheckout/';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return 'No se puede crear la carpeta ' . $dir . ' (permisos).';
        }
        $file = $dir . 'zip-' . $iso . '.zip';
        list($code, $error) = self::fetch(sprintf(self::URL, $iso), $file);
        if ($code === 404) {
            @unlink($file);
            self::setMeta($idCountry, ['missing' => 1, 'date' => date('Y-m-d H:i:s')]);

            return 'GeoNames no tiene listado de códigos postales de este país.';
        }
        if ($code !== 200) {
            @unlink($file);

            return 'No se pudo descargar el listado de GeoNames (' . ($error !== '' ? $error : 'respuesta ' . $code) . '). Inténtalo más tarde.';
        }
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            @unlink($file);

            return 'El archivo descargado de GeoNames está dañado. Inténtalo otra vez.';
        }
        $data = $zip->getFromName($iso . '.txt');
        $zip->close();
        @unlink($file);
        if ($data === false || $data === '') {
            return 'El archivo de GeoNames no trae el listado de ' . $iso . '.';
        }

        $db = Db::getInstance();
        $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'jco_zip` WHERE `id_country` = ' . $idCountry);
        $seen = [];
        $batch = [];
        $rows = 0;
        $flush = function () use (&$batch, $db) {
            if ($batch) {
                $db->execute('INSERT INTO `' . _DB_PREFIX_ . 'jco_zip` (`id_country`, `zip`, `place`, `r1_name`, `r1_code`, `r2_name`, `r2_code`) VALUES ' . implode(',', $batch));
                $batch = [];
            }
        };
        foreach (explode("\n", $data) as $line) {
            $f = explode("\t", rtrim($line, "\r"));
            if (count($f) < 7 || Tools::strtoupper($f[0]) !== $iso) {
                continue;
            }
            $zipN = self::normalize($f[1]);
            $place = trim($f[2]);
            if ($zipN === '') {
                continue;
            }
            $k = $zipN . '|' . Tools::strtolower($place);
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $batch[] = '(' . $idCountry . ', \'' . pSQL($zipN) . '\', \'' . pSQL(Tools::substr($place, 0, 180)) . '\', \''
                . pSQL(Tools::substr(trim($f[3]), 0, 120)) . '\', \'' . pSQL(Tools::substr(trim($f[4]), 0, 20)) . '\', \''
                . pSQL(Tools::substr(trim($f[5]), 0, 120)) . '\', \'' . pSQL(Tools::substr(trim($f[6]), 0, 20)) . '\')';
            ++$rows;
            if (count($batch) >= 500) {
                $flush();
            }
        }
        $flush();
        unset($data, $seen);
        if (!$rows) {
            return 'El listado de GeoNames de ' . $iso . ' está vacío.';
        }
        self::setMeta($idCountry, ['rows' => $rows, 'date' => date('Y-m-d H:i:s'), 'missing' => 0]);
        self::autoLink($idCountry);

        return true;
    }

    public static function deleteList($idCountry)
    {
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'jco_zip` WHERE `id_country` = ' . (int) $idCountry);
        $all = self::meta();
        unset($all[(int) $idCountry]['rows'], $all[(int) $idCountry]['date'], $all[(int) $idCountry]['missing']);
        Configuration::updateGlobalValue('JOSRACHECKOUT_ZIP_META', json_encode($all));
    }

    /** @return array [código HTTP, error] */
    protected static function fetch($url, $file)
    {
        if (function_exists('curl_init')) {
            $fp = @fopen($file, 'wb');
            if (!$fp) {
                return [0, 'no se puede escribir en ' . dirname($file)];
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_FILE => $fp, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 180, CURLOPT_USERAGENT => 'josracheckout']);
            $ok = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = $ok ? '' : curl_error($ch);
            curl_close($ch);
            fclose($fp);

            return [$code, $err];
        }
        $ctx = stream_context_create(['http' => ['timeout' => 180, 'ignore_errors' => true, 'user_agent' => 'josracheckout']]);
        $data = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $h) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                    $code = (int) $m[1];
                }
            }
        }
        if ($data === false) {
            return [$code, 'sin conexión con geonames.org'];
        }
        file_put_contents($file, $data);

        return [$code, ''];
    }
}
