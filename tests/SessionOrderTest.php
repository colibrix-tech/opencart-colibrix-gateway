<?php

use PHPUnit\Framework\TestCase;

final class SessionOrderTest extends TestCase
{
    use Fixture;

    public function startFailureCases()
    {
        return array(
            'SCN-plugin-method-credentials-016-1 MAPI rejects the payment start' => array(array('success' => false, 'status_code' => 400, 'message' => 'Payment API request failed.')),
        );
    }

    /**
     * @dataProvider startFailureCases
     */
    public function testStartFailureReleasesTheSessionOrder(array $response): void
    {
        TestState::$orders[1001] = self::order(1001, 0);
        TestDoubles::$response = $response;
        $controller = $this->createCatalogController(self::general() + self::card() + self::apm());
        $controller->session->data['order_id'] = 1001;
        $checkout = (new ColibrixGatewayTokenManager($controller->registryForTest(), new InMemoryRepository()))->buildCheckoutRequestData(self::order(1001, 0), 'apm');
        $controller->request->server['REQUEST_METHOD'] = 'POST';
        $controller->request->post = array('method' => 'apm', 'expires' => $checkout['expires'], 'nonce' => $checkout['nonce'], 'token' => $checkout['token']);

        $this->redirect(function () use ($controller) {
            $controller->start();
        });

        $this->assertSame(10, TestState::$orders[1001]['order_status_id']);
        $this->assertArrayNotHasKey('order_id', $controller->session->data);
        $this->assertNotEmpty($controller->session->data['error']);
    }

    public function returnCases()
    {
        return array(
            'SCN-plugin-method-credentials-016-2 Return with a failed payment' => array('failed', 1001, false),
            'SCN-plugin-method-credentials-016-2 Return with a cancelled payment' => array('cancel', 1001, false),
            'SCN-plugin-method-credentials-016-3 Return for an order that is not in the session' => array('failed', 1002, true),
        );
    }

    /**
     * @dataProvider returnCases
     */
    public function testFailedReturn(string $result, int $sessionOrderId, bool $sessionKept): void
    {
        TestState::$orders[1001] = self::order(1001, 1);
        $controller = $this->createCatalogController(self::general() + self::card() + self::apm());
        $controller->session->data['order_id'] = $sessionOrderId;
        $params = (new ColibrixGatewayTokenManager($controller->registryForTest(), new InMemoryRepository()))->buildReturnParams(self::order(1001, 1), 'apm', $result);
        $controller->request->get = $params + array('order_id' => 1001, 'method' => 'apm', 'result' => $result);

        $this->redirect(function () use ($controller) {
            $controller->complete();
        });

        $this->assertSame(10, TestState::$orders[1001]['order_status_id']);
        if ($sessionKept) {
            $this->assertSame($sessionOrderId, $controller->session->data['order_id']);
        } else {
            $this->assertArrayNotHasKey('order_id', $controller->session->data);
        }
    }

    private function redirect(callable $action): void
    {
        try {
            $action();
            $this->fail('The action did not redirect.');
        } catch (RedirectException $redirect) {
        }
    }
}
