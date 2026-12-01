<?php

use PHPUnit\Framework\TestCase;

final class NotifyTest extends TestCase
{
    use Fixture;

    const APM_BODY = '{"tracking_id":"oc-order-1002","status":"success","uid":"uid-apm-1"}';
    const CARD_BODY = '{"uid":"uid-card-1","status":"success"}';

    public function callbackCases()
    {
        $all = self::general() + self::card() + self::apm();

        return array(
            'SCN-plugin-method-credentials-011-1 APM callback signed with the APM key' => array(
                $all, self::APM_BODY, 'apm-sig-key', 200, array(array(1002, 5)), 1,
            ),
            'SCN-plugin-method-credentials-011-2 APM callback signed with the Card key' => array(
                $all, self::APM_BODY, 'card-sig-key', 403, array(), 0,
            ),
            'SCN-plugin-method-credentials-011-3 Card callback signed with the Card key' => array(
                $all, self::CARD_BODY, 'card-sig-key', 200, array(array(1001, 5)), 1,
            ),
            'SCN-plugin-method-credentials-011-4 Card callback signed with the APM key' => array(
                $all, '{"tracking_id":"oc-order-1001","status":"success"}', 'apm-sig-key', 403, array(), 0,
            ),
            'SCN-plugin-method-credentials-011-5 APM callback for an order from before the update' => array(
                self::general() + self::card(), self::APM_BODY, 'card-sig-key', 403, array(), 0,
            ),
            'SCN-plugin-method-credentials-011-6 Callback without a signature' => array(
                $all, self::APM_BODY, null, 403, array(), 0,
            ),
            'SCN-plugin-method-credentials-012-1 Unknown tracking_id and uid' => array(
                $all, '{"tracking_id":"unknown-1","uid":"uid-unknown-1","status":"success"}', 'any', 200, array(), 0,
            ),
            'SCN-plugin-method-credentials-012-2 Order of another payment module' => array(
                $all, '{"tracking_id":"oc-order-1003","status":"success"}', 'card-sig-key', 200, array(), 0,
            ),
            'SCN-plugin-method-credentials-012-3 Body that is not JSON' => array(
                $all, 'not-json', 'apm-sig-key', 400, array(), 0,
            ),
        );
    }

    /**
     * @dataProvider callbackCases
     */
    public function testCallback(array $configuration, string $body, $key, int $expectedStatus, array $expectedHistory, int $expectedRecords): void
    {
        $controller = $this->createOrders($configuration);
        $this->send($controller, $body, $key === null ? '' : ($key === 'any' ? 'any' : hash('sha256', $body . $key)));

        $this->assertSame($expectedStatus, $this->status($controller));
        $this->assertSame($expectedHistory, TestState::$orderHistory);
        $this->assertCount($expectedRecords, TestDoubles::$webhookEvents);
    }

    public function replayCases()
    {
        return array(
            'SCN-plugin-method-credentials-011-7 Replayed callback' => array(self::APM_BODY, 'apm-sig-key'),
        );
    }

    /**
     * @dataProvider replayCases
     */
    public function testReplayedCallbackIsAppliedOnce(string $body, string $key): void
    {
        $controller = $this->createOrders(self::general() + self::card() + self::apm());
        $this->send($controller, $body, hash('sha256', $body . $key));
        $this->assertSame(200, $this->status($controller));

        $controller->response->headers = array();
        $this->send($controller, $body, hash('sha256', $body . $key));

        $this->assertSame(200, $this->status($controller));
        $this->assertSame(array(array(1002, 5)), TestState::$orderHistory);
        $this->assertCount(1, TestDoubles::$webhookEvents);
    }

    private function createOrders(array $configuration)
    {
        TestState::$orders[1001] = self::order(1001);
        TestState::$orders[1002] = self::order(1002);
        TestState::$orders[1003] = self::order(1003);
        TestDoubles::$payments[1001] = array('order_id' => 1001, 'payment_method' => 'card', 'tracking_id' => 'oc-order-1001', 'payment_uid' => 'uid-card-1', 'status' => 'new');
        TestDoubles::$payments[1002] = array('order_id' => 1002, 'payment_method' => 'apm', 'tracking_id' => 'oc-order-1002', 'status' => 'new');

        return $this->createCatalogController($configuration);
    }

    private function send($controller, $body, $signature)
    {
        TestDoubles::$rawBody = $body;
        $controller->request->server = $signature === '' ? array() : array('HTTP_X_SIGNATURE' => $signature);
        $controller->notify();
    }

    private function status($controller)
    {
        foreach ($controller->response->headers as $header) {
            if (preg_match('/^HTTP\/1\.1 (\d{3})/', $header, $matches)) {
                return (int) $matches[1];
            }
        }

        return 0;
    }
}
