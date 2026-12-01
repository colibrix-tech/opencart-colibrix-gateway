<?php

require_once DIR_ROOT . 'oc4/admin/controller/payment/colibrix_gateway.php';
require_once DIR_ROOT . 'oc4/catalog/controller/payment/colibrix_gateway.php';
require_once DIR_ROOT . 'oc4/catalog/model/payment/colibrix_gateway.php';

final class TestDoubles
{
    public static $payments = array();
    public static $savedPayments = array();
    public static $webhookEvents = array();
    public static $requests = array();
    public static $response = array('success' => true, 'body' => array());
    public static $rawBody = '';

    public static function reset()
    {
        self::$payments = array();
        self::$savedPayments = array();
        self::$webhookEvents = array();
        self::$requests = array();
        self::$response = array('success' => true, 'body' => array());
        self::$rawBody = '';
    }
}

class InMemoryRepository extends ColibrixGatewayRepository
{
    public function __construct()
    {
    }

    public function savePayment(array $data)
    {
        TestDoubles::$savedPayments[] = $data;
        $orderId = (int) $data['order_id'];
        $existing = isset(TestDoubles::$payments[$orderId]) ? TestDoubles::$payments[$orderId] : array();
        TestDoubles::$payments[$orderId] = array_merge($existing, array_filter($data, function ($value) {
            return $value !== '';
        }));

        return true;
    }

    public function findPaymentByOrderId($orderId)
    {
        return isset(TestDoubles::$payments[(int) $orderId]) ? TestDoubles::$payments[(int) $orderId] : array();
    }

    public function findPaymentByUid($uid)
    {
        return $this->findBy('payment_uid', (string) $uid);
    }

    public function findPaymentByTrackingId($trackingId)
    {
        return $this->findBy('tracking_id', (string) $trackingId);
    }

    public function storeSingleUseToken($purpose, $token, $expires, $orderId)
    {
        return true;
    }

    public function consumeSingleUseToken($purpose, $token)
    {
        return true;
    }

    public function storeWebhookEvent($eventHash, array $normalized, $orderId, array $payload)
    {
        if (isset(TestDoubles::$webhookEvents[$eventHash])) {
            return false;
        }
        TestDoubles::$webhookEvents[$eventHash] = (int) $orderId;

        return true;
    }

    private function findBy($field, $value)
    {
        foreach (TestDoubles::$payments as $payment) {
            if (isset($payment[$field]) && $payment[$field] === $value) {
                return $payment;
            }
        }

        return array();
    }
}

class RecordingApiClient extends ColibrixGatewayApiClient
{
    private $client;

    public function __construct(ColibrixGatewayApiClient $client)
    {
        $this->client = $client;
    }

    public function post($path, array $payload)
    {
        $json = ColibrixGatewayUtil::encodeJson($payload);
        TestDoubles::$requests[] = array(
            'url' => $this->callClient('buildUrl', array($path)),
            'body' => $json,
            'headers' => $this->callClient('buildHeaders', array(hash('sha256', $json . $this->readClient('signatureKey')))),
        );

        return TestDoubles::$response;
    }

    private function callClient($method, array $arguments)
    {
        $reflection = new ReflectionMethod('ColibrixGatewayApiClient', $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($this->client, $arguments);
    }

    private function readClient($property)
    {
        $reflection = new ReflectionProperty('ColibrixGatewayApiClient', $property);
        $reflection->setAccessible(true);

        return $reflection->getValue($this->client);
    }
}

class TestCatalogController extends \Opencart\Catalog\Controller\Extension\ColibrixGateway\Payment\ColibrixGateway
{
    private $testRepository;

    protected function getRepository(): ColibrixGatewayRepository
    {
        if ($this->testRepository === null) {
            $this->testRepository = new InMemoryRepository();
        }

        return $this->testRepository;
    }

    protected function getApiClient(string $method): ColibrixGatewayApiClient
    {
        return new RecordingApiClient(parent::getApiClient($method));
    }

    protected function readRequestBody(): string
    {
        return TestDoubles::$rawBody;
    }

    public function registryForTest()
    {
        return $this->registry;
    }
}
