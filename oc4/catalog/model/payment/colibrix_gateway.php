<?php
namespace Opencart\Catalog\Model\Extension\ColibrixGateway\Payment;

require_once DIR_EXTENSION . 'colibrix_gateway/system/library/colibrix_gateway/credentials.php';

class ColibrixGateway extends \Opencart\System\Engine\Model {
    public function getMethods(array $address = []): array {
        $this->load->language('extension/colibrix_gateway/payment/colibrix_gateway');

        if (!$this->isAvailable($address)) {
            return [];
        }

        $option_data['colibrix_gateway'] = [
            'code' => 'colibrix_gateway.colibrix_gateway',
            'name' => $this->language->get('heading_title')
        ];

        return [
            'code'       => 'colibrix_gateway',
            'name'       => $this->language->get('heading_title'),
            'option'     => $option_data,
            'sort_order' => (int)$this->config->get('payment_colibrix_gateway_sort_order')
        ];
    }

    private function isAvailable(array $address): bool {
        if (!$this->config->get('payment_colibrix_gateway_status')) {
            return false;
        }

        $credentials = new \ColibrixGatewayCredentials($this->config);

        if (!$credentials->isMethodAvailable('card') && !$credentials->isMethodAvailable('apm')) {
            return false;
        }

        if ($this->cart->hasSubscription()) {
            return false;
        }

        if (!$this->config->get('config_checkout_payment_address')) {
            return true;
        }

        $geoZoneId = (int)$this->config->get('payment_colibrix_gateway_geo_zone_id');

        if ($geoZoneId <= 0) {
            return true;
        }

        $countryId = isset($address['country_id']) ? (int)$address['country_id'] : 0;
        $zoneId = isset($address['zone_id']) ? (int)$address['zone_id'] : 0;

        $query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = '" . $geoZoneId . "' AND `country_id` = '" . $countryId . "' AND (`zone_id` = '" . $zoneId . "' OR `zone_id` = '0')");

        return (bool)$query->num_rows;
    }
}
