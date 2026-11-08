<?php
/**
 * Estado del servicio de financiación de CaixaBank (módulo caixabankconsumerfinance).
 *
 * CaixaBank no tiene un horario fijo: a ratos (noches, fines de semana) su API no responde.
 * Cuando se detecta, se marca «no operativo» en la configuración de la tienda y los módulos Josra que
 * lo usan (ficha de producto y checkout) dejan de mostrar CaixaBank y de llamar a su API. Cada 15 minutos,
 * como mucho, se vuelve a probar; en cuanto responde se quita la marca.
 *
 * La misma clase va en josrafichaproducto y josracheckout (comparten la marca). Debe ser idéntica en los dos.
 *
 * @author    Josra
 * @copyright Josra
 * @license   Uso privado
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

if (!class_exists('JosraCcfStatus', false)) {
    class JosraCcfStatus
    {
        const KEY_DOWN = 'JOSRA_CCF_DOWN';
        const KEY_PROBE = 'JOSRA_CCF_PROBE';
        const KEY_MIN = 'JOSRA_CCF_MIN';
        const RETRY = 900;
        /** sin importe mínimo aprendido: un fallo por debajo de esto no se toma como caída (puede ser «importe no financiable») */
        const MIN_GUESS = 200;

        /** El módulo de CaixaBank está instalado, activo y configurado */
        public static function present()
        {
            return Module::isEnabled('caixabankconsumerfinance') && Configuration::get('CCF_STORE_CODE');
        }

        public static function isDown()
        {
            return (int) Configuration::getGlobalValue(self::KEY_DOWN) > 0;
        }

        /** Hora en que se marcó como no operativo (0 si funciona) */
        public static function downSince()
        {
            return (int) Configuration::getGlobalValue(self::KEY_DOWN);
        }

        /** Toca volver a probar (marcado como caído y han pasado 15 minutos desde la última prueba) */
        public static function probeDue()
        {
            return self::isDown() && time() - (int) Configuration::getGlobalValue(self::KEY_PROBE) >= self::RETRY;
        }

        /** Se apunta la prueba antes de hacerla, para que no prueben a la vez varias visitas */
        public static function claimProbe()
        {
            Configuration::updateGlobalValue(self::KEY_PROBE, time());
        }

        public static function markDown($why)
        {
            if (!self::isDown()) {
                Configuration::updateGlobalValue(self::KEY_DOWN, time());
                PrestaShopLogger::addLog('CaixaBank no está operativo (' . Tools::substr((string) $why, 0, 200) . '): se oculta en la tienda hasta que vuelva a responder.', 2);
            }
            self::claimProbe();
        }

        public static function markUp()
        {
            if (self::isDown()) {
                Configuration::updateGlobalValue(self::KEY_DOWN, 0);
                PrestaShopLogger::addLog('CaixaBank vuelve a responder: se muestra otra vez en la tienda.', 1);
            }
        }

        /** Importe más bajo con el que CaixaBank ha dado tarifas (se aprende solo) */
        public static function minAmount()
        {
            return (float) Configuration::getGlobalValue(self::KEY_MIN);
        }

        public static function learnMin($amount)
        {
            $amount = (float) $amount;
            $min = self::minAmount();
            if ($amount > 0 && ($min <= 0 || $amount < $min)) {
                Configuration::updateGlobalValue(self::KEY_MIN, $amount);
            }
        }

        /** Un fallo con este importe indica que el servicio no funciona (y no que el importe no se financia) */
        public static function failureMeansDown($amount)
        {
            $min = self::minAmount();

            return (float) $amount >= ($min > 0 ? $min : self::MIN_GUESS);
        }

        /**
         * Pide a CaixaBank las tarifas de un importe con las clases de su propio módulo.
         *
         * @return array ['state' => ok|down|error|nomodule, 'list' => array|null, 'why' => string]
         */
        public static function rateList($amount)
        {
            if (!class_exists('FinonlineServices', false)) {
                Module::getInstanceByName('caixabankconsumerfinance');
            }
            if (!class_exists('FinonlineServices', false)) {
                return ['state' => 'nomodule', 'list' => null, 'why' => 'no se encuentran las clases del módulo de CaixaBank'];
            }
            $service = new FinonlineServices();
            if (method_exists($service, 'isFinonlineServiceAvailable')) {
                try {
                    if (!$service->isFinonlineServiceAvailable()) {
                        return ['state' => 'down', 'list' => null, 'why' => 'el módulo de CaixaBank indica que su servicio no está disponible'];
                    }
                } catch (\Throwable $e) {
                    return ['state' => 'down', 'list' => null, 'why' => $e->getMessage()];
                }
            }
            try {
                $list = $service->get_rate_list($amount);
            } catch (\Throwable $e) {
                return ['state' => 'error', 'list' => null, 'why' => $e->getMessage()];
            }
            if (!is_array($list)) {
                return ['state' => 'error', 'list' => null, 'why' => 'sin respuesta a la consulta de tarifas de ' . $amount . ' €'];
            }

            return ['state' => 'ok', 'list' => $list, 'why' => ''];
        }
    }
}
