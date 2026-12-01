<?php

use PHPUnit\Framework\TestCase;

require_once DIR_ROOT . 'system/library/colibrix_gateway/credentials.php';

final class CredentialsTest extends TestCase
{
    use Fixture;

    public function credentialCases()
    {
        $empty = array('project_id' => 0, 'api_key' => '', 'signature_key' => '');

        return array(
            'SCN-plugin-method-credentials-002-1 Update of a configured shop' => array(
                self::general() + self::card(),
                array('project_id' => 101, 'api_key' => 'card-api-key', 'signature_key' => 'card-sig-key'),
                $empty,
            ),
            'SCN-plugin-method-credentials-002-2 Update of a shop without credentials' => array(
                self::general(),
                $empty,
                $empty,
            ),
            'OpenCart 3.0 reads the payment_ keys when the plain keys are empty' => array(
                array(
                    'payment_colibrix_gateway_api_base_url' => 'https://mapi.example',
                    'payment_colibrix_gateway_project_id' => '101',
                    'payment_colibrix_gateway_api_key' => 'card-api-key',
                    'payment_colibrix_gateway_signature_key' => 'card-sig-key',
                    'colibrix_gateway_apm_api_key' => '',
                ),
                array('project_id' => 101, 'api_key' => 'card-api-key', 'signature_key' => 'card-sig-key'),
                $empty,
            ),
            'Values with whitespace are trimmed' => array(
                self::general() + self::keys(array(
                    'colibrix_gateway_apm_project_id' => ' 202 ',
                    'colibrix_gateway_apm_api_key' => '  apm-api-key  ',
                    'colibrix_gateway_apm_signature_key' => "apm-sig-key\n",
                )),
                $empty,
                array('project_id' => 202, 'api_key' => 'apm-api-key', 'signature_key' => 'apm-sig-key'),
            ),
        );
    }

    /**
     * @dataProvider credentialCases
     */
    public function testMethodCredentials(array $configuration, array $expectedCard, array $expectedApm): void
    {
        $credentials = new ColibrixGatewayCredentials(createRegistry('catalog', $configuration)->get('config'));

        $this->assertSame($expectedCard, $credentials->getMethodCredentials('card'));
        $this->assertSame($expectedApm, $credentials->getMethodCredentials('apm'));
    }

    public function noCopyCases()
    {
        return array(
            'SCN-plugin-method-credentials-002-3 No copy into the APM fields' => array(self::general() + self::card()),
        );
    }

    /**
     * @dataProvider noCopyCases
     */
    public function testNoCopyIntoTheApmFields(array $configuration): void
    {
        $credentials = new ColibrixGatewayCredentials(createRegistry('catalog', $configuration)->get('config'));

        $apm = $credentials->getMethodCredentials('apm');

        $this->assertNotContains('card-api-key', $apm);
        $this->assertNotContains('card-sig-key', $apm);
        $this->assertNotSame(101, $apm['project_id']);
        $this->assertFalse($credentials->hasMethodCredentials('apm'));
        $this->assertTrue($credentials->hasMethodCredentials('card'));
        $this->assertSame(array('project_id' => 0, 'api_key' => '', 'signature_key' => ''), $credentials->getMethodCredentials('paypal'));
    }

    public function checkoutCases()
    {
        $apmWithoutSignature = self::keys(array('colibrix_gateway_apm_signature_key' => '')) + self::apm();
        $apmProjectZero = self::keys(array('colibrix_gateway_apm_project_id' => '0')) + self::apm();

        return array(
            'SCN-plugin-method-credentials-006-1 APM method credentials empty after the update' => array(
                self::general() + self::card(), array('card'),
            ),
            'SCN-plugin-method-credentials-006-2 Both method credentials complete' => array(
                self::general() + self::card() + self::apm(), array('card', 'apm'),
            ),
            'SCN-plugin-method-credentials-006-3 Incomplete APM method credentials' => array(
                self::general() + self::card() + $apmWithoutSignature, array('card'),
            ),
            'SCN-plugin-method-credentials-006-4 Only the APM method credentials complete' => array(
                self::general() + self::apm(), array('apm'),
            ),
            'SCN-plugin-method-credentials-006-5 Project ID zero' => array(
                self::general() + self::card() + $apmProjectZero, array('card'),
            ),
            'SCN-plugin-method-credentials-006-6 Disabled method with complete method credentials' => array(
                self::keys(array('colibrix_gateway_apm_enabled' => 0)) + self::general() + self::card() + self::apm(), array('card'),
            ),
            'No method with complete method credentials' => array(
                self::general(), array(),
            ),
        );
    }

    /**
     * @dataProvider checkoutCases
     */
    public function testCheckoutMethods(array $configuration, array $expectedMethods): void
    {
        TestState::$orders[1001] = self::order(1001);
        $controller = $this->createCatalogController($configuration);
        $controller->session->data['order_id'] = 1001;

        $controller->index();

        $methods = isset(TestState::$lastView['methods']) ? array_column(TestState::$lastView['methods'], 'code') : array();
        $this->assertSame($expectedMethods, $methods);

        $model = new \Opencart\Catalog\Model\Extension\ColibrixGateway\Payment\ColibrixGateway(createRegistry('catalog', $configuration));
        $this->assertSame($expectedMethods !== array(), $model->getMethods(array('country_id' => 1, 'zone_id' => 1)) !== array());
    }
}
