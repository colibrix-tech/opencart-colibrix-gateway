<?php

use PHPUnit\Framework\TestCase;

final class PaymentStartTest extends TestCase
{
    use Fixture;

    public function requestCases()
    {
        $apmSameAsCard = self::keys(array(
            'colibrix_gateway_apm_project_id' => '101',
            'colibrix_gateway_apm_api_key' => 'card-api-key',
            'colibrix_gateway_apm_signature_key' => 'card-sig-key',
        ));

        return array(
            'SCN-plugin-method-credentials-008-1 Card payment with both method credentials stored' => array(
                self::general() + self::card() + self::apm(), 'card', '/payment_page', 'card-api-key', 101, 'card-sig-key', array('apm-api-key', 'apm-sig-key', '"project_id":202'),
            ),
            'SCN-plugin-method-credentials-008-2 Card payment with the APM method credentials empty' => array(
                self::general() + self::card(), 'card', '/payment_page', 'card-api-key', 101, 'card-sig-key', array(),
            ),
            'SCN-plugin-method-credentials-009-1 APM payment with both method credentials stored' => array(
                self::general() + self::card() + self::apm(), 'apm', '/apm/payment', 'apm-api-key', 202, 'apm-sig-key', array('card-api-key', 'card-sig-key', '"project_id":101'),
            ),
            'SCN-plugin-method-credentials-009-2 APM payment with the same values in both method credentials' => array(
                self::general() + self::card() + $apmSameAsCard, 'apm', '/apm/payment', 'card-api-key', 101, 'card-sig-key', array(),
            ),
        );
    }

    /**
     * @dataProvider requestCases
     */
    public function testPaymentRequest(array $configuration, string $method, string $path, string $apiKey, int $projectId, string $signatureKey, array $forbidden): void
    {
        $controller = $this->startPayment($configuration, $method, 1001);

        $this->assertCount(1, TestDoubles::$requests);
        $request = TestDoubles::$requests[0];
        $this->assertSame('https://mapi.example' . $path, $request['url']);
        $this->assertContains('X-API-KEY: ' . $apiKey, $request['headers']);
        $this->assertContains('X-Signature: ' . hash('sha256', $request['body'] . $signatureKey), $request['headers']);
        $this->assertSame($projectId, json_decode($request['body'], true)['project_id']);
        foreach ($forbidden as $value) {
            $this->assertStringNotContainsString($value, $request['body'] . implode("\n", $request['headers']));
        }
    }

    public function incompleteCases()
    {
        return array(
            'SCN-plugin-method-credentials-007-1 Direct start of an APM payment' => array(self::general() + self::card(), 'apm'),
        );
    }

    /**
     * @dataProvider incompleteCases
     */
    public function testNoRequestForIncompleteMethodCredentials(array $configuration, string $method): void
    {
        $controller = $this->startPayment($configuration, $method, 1001);

        $this->assertSame(array(), TestDoubles::$requests);
        $this->assertSame(array(), TestDoubles::$savedPayments);
        $this->assertNotEmpty($controller->session->data['error']);
    }

    private function startPayment(array $configuration, $method, $orderId)
    {
        TestState::$orders[$orderId] = self::order($orderId);
        TestDoubles::$response = array('success' => true, 'body' => array('redirect_url' => 'https://pay.example/1', 'uid' => 'uid-1', 'status' => 'new', 'transaction' => array('uid' => 'uid-1', 'status' => 'new', 'form' => array('redirect_url' => 'https://pay.example/1'))));
        $controller = $this->createCatalogController($configuration);
        $controller->session->data['order_id'] = $orderId;
        $tokenManager = new ColibrixGatewayTokenManager($controller->registryForTest(), new InMemoryRepository());
        $checkout = $tokenManager->buildCheckoutRequestData(self::order($orderId), $method);
        $controller->request->server['REQUEST_METHOD'] = 'POST';
        $controller->request->post = array(
            'method' => $method,
            'expires' => isset($checkout['expires']) ? $checkout['expires'] : time() + 900,
            'nonce' => isset($checkout['nonce']) ? $checkout['nonce'] : 'nonce',
            'token' => isset($checkout['token']) ? $checkout['token'] : 'token',
        );

        try {
            $controller->start();
            $this->fail('The start action did not redirect.');
        } catch (RedirectException $redirect) {
        }

        return $controller;
    }
}
