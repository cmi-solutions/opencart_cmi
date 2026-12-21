<?php
/**
 * CMI payment extension for OpenCart 4: offers "Card payment (CMI)" at the checkout.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */
namespace Opencart\Catalog\Model\Extension\Cmi\Payment;

require_once DIR_EXTENSION . 'cmi/system/library/cmi/autoload.php';

class Cmi extends \Opencart\System\Engine\Model
{
    public function getMethods(array $address = array()): array
    {
        $this->load->language('extension/cmi/payment/cmi', '', 'en-gb');
        $this->load->language('extension/cmi/payment/cmi');
        $settings = new \Cmi\Settings($this->config);

        if (!$settings->isEnabled() || !$settings->isPaymentConfigured() || $this->cart->hasSubscription()) {
            return array();
        }
        $total = (float) $this->cart->getTotal();
        if ($total <= 0 || ((float) $this->config->get('payment_cmi_total') > 0 && (float) $this->config->get('payment_cmi_total') > $total)) {
            return array();
        }
        $geoZoneId = (int) $this->config->get('payment_cmi_geo_zone_id');
        if ($geoZoneId && $this->config->get('config_checkout_payment_address') && $address) {
            $this->load->model('localisation/geo_zone');
            if (!$this->model_localisation_geo_zone->getGeoZone($geoZoneId, (int) $address['country_id'], (int) $address['zone_id'])) {
                return array();
            }
        }
        if (!$this->currencySupported()) {
            return array();
        }

        $titles = $this->config->get('payment_cmi_title');
        $languageId = (int) $this->config->get('config_language_id');
        $title = is_array($titles) && isset($titles[$languageId]) && trim((string) $titles[$languageId]) !== '' ? trim((string) $titles[$languageId]) : $this->language->get('text_title');

        return array(
            'code' => 'cmi',
            'name' => $title,
            'option' => array('cmi' => array('code' => 'cmi.cmi', 'name' => $title)),
            'sort_order' => $this->config->get('payment_cmi_sort_order'),
        );
    }

    /** MAD, or a currency with a rate to MAD (OpenCart's rates or the extension's own). */
    private function currencySupported(): bool
    {
        $code = isset($this->session->data['currency']) ? (string) $this->session->data['currency'] : (string) $this->config->get('config_currency');
        if (strtoupper($code) === 'MAD') {
            return true;
        }
        $settings = new \Cmi\Settings($this->config);
        $db = $this->db;
        $request = new \Cmi\PaymentRequest($settings, new \Cmi\Repository($this->db, DB_PREFIX), static function (string $currency) use ($db) {
            $query = $db->query("SELECT `value` FROM `" . DB_PREFIX . "currency` WHERE `code` = '" . $db->escape($currency) . "' LIMIT 1");

            return $query->num_rows ? (float) $query->row['value'] : null;
        });

        return $request->rate(strtoupper($code), (float) $this->currency->getValue($code)) > 0;
    }
}
