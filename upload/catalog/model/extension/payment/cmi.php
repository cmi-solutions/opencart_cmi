<?php
/**
 * CMI payment extension for OpenCart.
 *
 * @author  CMI
 * @license GPL-3.0-or-later
 */
class ModelExtensionPaymentCmi extends Model
{
    /** CMI at checkout: configured, within the geo zone and minimum total, and the currency can be charged in MAD. */
    public function getMethod($address, $total)
    {
        $this->load->language('extension/payment/cmi');
        $settings = new \Cmi\Settings($this->config);
        if (!$settings->isEnabled() || !$settings->isPaymentConfigured()) {
            return array();
        }

        $status = true;
        if ((float) $this->config->get('payment_cmi_total') > 0 && (float) $this->config->get('payment_cmi_total') > $total) {
            $status = false;
        } elseif ($this->config->get('payment_cmi_geo_zone_id')) {
            $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = '" . (int) $this->config->get('payment_cmi_geo_zone_id') . "' AND `country_id` = '" . (int) $address['country_id'] . "' AND (`zone_id` = '" . (int) $address['zone_id'] . "' OR `zone_id` = '0')");
            $status = (bool) $query->num_rows;
        }
        if ($status && !$this->currencySupported()) {
            // No usable MAD rate for this currency: CMI would charge a wrong amount.
            $status = false;
        }
        if (!$status) {
            return array();
        }

        $titles = $this->config->get('payment_cmi_title');
        $languageId = (int) $this->config->get('config_language_id');
        $title = is_array($titles) && isset($titles[$languageId]) && trim((string) $titles[$languageId]) !== '' ? trim((string) $titles[$languageId]) : $this->language->get('text_title');

        return array(
            'code' => 'cmi',
            'title' => $title,
            'terms' => '',
            'sort_order' => $this->config->get('payment_cmi_sort_order'),
        );
    }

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
