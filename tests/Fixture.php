<?php

trait Fixture
{
    private static $prefix = 'payment_';

    protected function setUp(): void
    {
        TestState::reset();
        TestDoubles::reset();
    }

    private static function general()
    {
        return self::keys(array(
            'colibrix_gateway_status' => 1,
            'colibrix_gateway_api_base_url' => 'https://mapi.example',
            'colibrix_gateway_card_enabled' => 1,
            'colibrix_gateway_card_title' => 'Bank card',
            'colibrix_gateway_apm_enabled' => 1,
            'colibrix_gateway_apm_title' => 'Alternative payment methods',
            'colibrix_gateway_pending_status_id' => 1,
            'colibrix_gateway_paid_status_id' => 5,
            'colibrix_gateway_failed_status_id' => 10,
        ));
    }

    private static function card()
    {
        return self::keys(array(
            'colibrix_gateway_project_id' => '101',
            'colibrix_gateway_api_key' => 'card-api-key',
            'colibrix_gateway_signature_key' => 'card-sig-key',
        ));
    }

    private static function apm()
    {
        return self::keys(array(
            'colibrix_gateway_apm_project_id' => '202',
            'colibrix_gateway_apm_api_key' => 'apm-api-key',
            'colibrix_gateway_apm_signature_key' => 'apm-sig-key',
        ));
    }

    private static function keys(array $values)
    {
        $result = array();
        foreach ($values as $key => $value) {
            $result[self::$prefix . $key] = $value;
        }

        return $result;
    }

    private static function order($orderId, $statusId = 1)
    {
        return array(
            'order_id' => $orderId,
            'customer_id' => 7,
            'email' => 'shopper@example.com',
            'total' => 25.00,
            'currency_code' => 'EUR',
            'order_status_id' => $statusId,
            'firstname' => 'Jo',
            'lastname' => 'Doe',
            'telephone' => '',
            'payment_firstname' => 'Jo',
            'payment_lastname' => 'Doe',
            'payment_address_1' => '',
            'payment_address_2' => '',
            'payment_city' => '',
            'payment_postcode' => '',
            'payment_iso_code_2' => '',
            'payment_zone_code' => '',
        );
    }

    private function createCatalogController(array $configuration)
    {
        $controller = new TestCatalogController(createRegistry('catalog', $configuration));
        $controller->session->data['payment_method'] = array('code' => 'colibrix_gateway.colibrix_gateway');

        return $controller;
    }
}
