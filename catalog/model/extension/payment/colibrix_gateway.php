<?php

class ModelExtensionPaymentColibrixGateway extends Model
{
    public function getMethod($address, $total)
    {
        $this->load->language('extension/payment/colibrix_gateway');

        if (!$this->isAvailable($address)) {
            return array();
        }

        return array(
            'code' => 'colibrix_gateway',
            'title' => $this->language->get('text_title'),
            'terms' => '',
            'sort_order' => (int)$this->getConfigValue('colibrix_gateway_sort_order')
        );
    }

    private function isAvailable($address)
    {
        if (!$this->getConfigValue('colibrix_gateway_status')) {
            return false;
        }

        if ((int)$this->getConfigValue('colibrix_gateway_project_id') <= 0
            || trim((string)$this->getConfigValue('colibrix_gateway_api_base_url')) === ''
            || trim((string)$this->getConfigValue('colibrix_gateway_api_key')) === ''
            || trim((string)$this->getConfigValue('colibrix_gateway_signature_key')) === '') {
            return false;
        }

        if (!$this->getConfigValue('colibrix_gateway_card_enabled') && !$this->getConfigValue('colibrix_gateway_apm_enabled')) {
            return false;
        }

        $geoZoneId = (int)$this->getConfigValue('colibrix_gateway_geo_zone_id');
        if ($geoZoneId <= 0) {
            return true;
        }

        $countryId = isset($address['country_id']) ? (int)$address['country_id'] : 0;
        $zoneId = isset($address['zone_id']) ? (int)$address['zone_id'] : 0;
        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = '" . $geoZoneId . "' AND `country_id` = '" . $countryId . "' AND (`zone_id` = '" . $zoneId . "' OR `zone_id` = '0') LIMIT 1");

        return (bool)$query->num_rows;
    }

    private function getConfigValue($key)
    {
        $value = $this->config->get($key);

        if (($value === null || $value === '') && defined('VERSION') && version_compare(VERSION, '3.0.0.0', '>=')) {
            $value = $this->config->get('payment_' . (string)$key);
        }

        return $value;
    }
}
