<?php
namespace Opencart\Catalog\Controller\Extension\ColibrixGateway\Payment;

require_once DIR_EXTENSION . 'colibrix_gateway/system/library/colibrix_gateway/api_client.php';
require_once DIR_EXTENSION . 'colibrix_gateway/system/library/colibrix_gateway/payload_factory.php';
require_once DIR_EXTENSION . 'colibrix_gateway/system/library/colibrix_gateway/repository.php';
require_once DIR_EXTENSION . 'colibrix_gateway/system/library/colibrix_gateway/token_manager.php';
require_once DIR_EXTENSION . 'colibrix_gateway/system/library/colibrix_gateway/util.php';

class ColibrixGateway extends \Opencart\System\Engine\Controller {
    private ?\ColibrixGatewayRepository $repository = null;
    private ?\ColibrixGatewayPayloadFactory $payloadFactory = null;
    private ?\ColibrixGatewayTokenManager $tokenManager = null;
    private ?\ColibrixGatewayApiClient $apiClient = null;

    public function index(): string {
        $this->load->language('extension/colibrix_gateway/payment/colibrix_gateway');

        if (!$this->hasRequiredConfiguration()) {
            return '';
        }

        if (!isset($this->session->data['payment_method']) || $this->session->data['payment_method']['code'] !== 'colibrix_gateway.colibrix_gateway') {
            return '';
        }

        $orderInfo = $this->getSessionOrderInfo();

        if (!$orderInfo) {
            return '';
        }

        $methods = [];

        foreach (['card', 'apm'] as $method) {
            if (!$this->isMethodEnabled($method)) {
                continue;
            }

            $checkoutRequest = $this->getTokenManager()->buildCheckoutRequestData($orderInfo, $method);

            if (empty($checkoutRequest['token'])) {
                $this->log('error', 'Payment option hidden because checkout token could not be stored.', [
                    'order_id' => (int)$orderInfo['order_id'],
                    'method' => $method
                ]);

                continue;
            }

            $methods[] = [
                'code' => $method,
                'title' => $this->getMethodTitle($method),
                'description' => $this->getMethodDescription($method),
                'expires' => $checkoutRequest['expires'],
                'nonce' => $checkoutRequest['nonce'],
                'token' => $checkoutRequest['token']
            ];
        }

        if (!$methods) {
            return '';
        }

        $data['action'] = $this->url->link('extension/colibrix_gateway/payment/colibrix_gateway.start', 'language=' . $this->config->get('config_language'), true);
        $data['methods'] = $methods;
        $data['text_redirecting'] = $this->language->get('text_redirecting');

        return $this->load->view('extension/colibrix_gateway/payment/colibrix_gateway', $data);
    }

    public function start(): void {
        $this->load->language('extension/colibrix_gateway/payment/colibrix_gateway');

        if (!$this->isPostRequest()) {
            $this->redirectToCheckout($this->language->get('error_invalid_request'));
            return;
        }

        if (!isset($this->session->data['payment_method']) || $this->session->data['payment_method']['code'] !== 'colibrix_gateway.colibrix_gateway') {
            $this->redirectToCheckout($this->language->get('error_invalid_method'));
            return;
        }

        $orderInfo = $this->getSessionOrderInfo();

        if (!$orderInfo) {
            $this->redirectToCheckout($this->language->get('error_invalid_order'));
            return;
        }

        $method = isset($this->request->post['method']) ? (string)$this->request->post['method'] : '';
        $expires = isset($this->request->post['expires']) ? (int)$this->request->post['expires'] : 0;
        $nonce = isset($this->request->post['nonce']) ? (string)$this->request->post['nonce'] : '';
        $token = isset($this->request->post['token']) ? (string)$this->request->post['token'] : '';

        if (!$this->isMethodEnabled($method) || !$this->hasRequiredConfiguration()) {
            $this->redirectToCheckout($this->language->get('error_invalid_method'));
            return;
        }

        if (!$this->getTokenManager()->isValidCheckoutRequest($orderInfo, $method, $expires, $token, $nonce)) {
            $this->log('error', 'Checkout token verification failed.', [
                'order_id' => (int)$orderInfo['order_id'],
                'method' => $method
            ]);
            $this->redirectToCheckout($this->language->get('error_invalid_request'));
            return;
        }

        if ($this->isOrderAlreadySuccessful($orderInfo)) {
            $this->response->redirect($this->buildReturnUrl($orderInfo, $method, 'success'));
            return;
        }

        if ($this->hasRecentActivePayment($orderInfo)) {
            $this->redirectToCheckout($this->language->get('error_payment_in_progress'));
            return;
        }

        $trackingId = $this->getPayloadFactory()->buildTrackingId((int)$orderInfo['order_id']);
        $returnUrls = [
            'success' => $this->buildReturnUrl($orderInfo, $method, 'success'),
            'failed' => $this->buildReturnUrl($orderInfo, $method, 'failed'),
            'cancel' => $this->buildReturnUrl($orderInfo, $method, 'cancel')
        ];

        $payload = $this->getPayloadFactory()->buildPaymentPayload(
            $orderInfo,
            $method,
            $trackingId,
            html_entity_decode($this->url->link('extension/colibrix_gateway/payment/colibrix_gateway.notify', 'language=' . $this->config->get('config_language'), true), ENT_QUOTES, 'UTF-8'),
            $returnUrls,
            $this->getCurrentLanguageCode()
        );

        $this->addOrderHistoryIfChanged(
            (int)$orderInfo['order_id'],
            (int)$this->config->get('payment_colibrix_gateway_pending_status_id'),
            $this->language->get('text_pending_comment')
        );

        $this->getRepository()->savePayment([
            'order_id' => (int)$orderInfo['order_id'],
            'payment_method' => $method,
            'tracking_id' => $trackingId,
            'status' => 'new',
            'payload_json' => \ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizePaymentPayloadForStorage($payload))
        ]);

        $endpoint = $method === 'card' ? '/payment_page' : '/apm/payment';
        $apiResponse = $this->getApiClient()->post($endpoint, $payload);

        if (empty($apiResponse['success'])) {
            $this->handleStartFailure($orderInfo, $method, $trackingId, $payload, $apiResponse, $this->language->get('error_payment_init'));
            return;
        }

        $body = isset($apiResponse['body']) && is_array($apiResponse['body']) ? $apiResponse['body'] : [];
        $gatewayData = $this->getPayloadFactory()->normalizeGatewayResponse($body, $method);

        if (empty($gatewayData['redirect_url']) || !\ColibrixGatewayUtil::isAllowedRedirectUrl($gatewayData['redirect_url'], $this->config->get('payment_colibrix_gateway_test_mode'))) {
            $this->handleRedirectFailure($orderInfo, $method, $trackingId, $payload, $body);
            return;
        }

        $this->getRepository()->savePayment([
            'order_id' => (int)$orderInfo['order_id'],
            'payment_method' => $method,
            'tracking_id' => $trackingId,
            'payment_uid' => isset($gatewayData['uid']) ? (string)$gatewayData['uid'] : '',
            'status' => !empty($gatewayData['status']) ? $gatewayData['status'] : 'new',
            'redirect_url_host' => \ColibrixGatewayUtil::getUrlHost($gatewayData['redirect_url']),
            'payload_json' => \ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizePaymentPayloadForStorage($payload)),
            'response_json' => \ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizeGatewayResponseForStorage($body))
        ]);

        $this->response->redirect((string)$gatewayData['redirect_url']);
    }

    public function complete(): void {
        $this->load->language('extension/colibrix_gateway/payment/colibrix_gateway');

        $orderId = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
        $method = isset($this->request->get['method']) ? (string)$this->request->get['method'] : '';
        $result = isset($this->request->get['result']) ? (string)$this->request->get['result'] : '';
        $expires = isset($this->request->get['expires']) ? (int)$this->request->get['expires'] : 0;
        $token = isset($this->request->get['token']) ? (string)$this->request->get['token'] : '';

        $orderInfo = $this->getOrderInfo($orderId);

        if (!$orderInfo || !$this->getTokenManager()->isValidReturnRequest($orderInfo, $method, $expires, $token)) {
            $this->redirectToCheckout($this->language->get('error_return_invalid'));
            return;
        }

        if ($result === 'success' || $this->isOrderAlreadySuccessful($orderInfo)) {
            $this->response->redirect($this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true));
            return;
        }

        $this->markReturnFailure($orderInfo);
        $message = $result === 'cancel' ? $this->language->get('error_payment_cancel') : $this->language->get('error_payment_failed');
        $this->redirectToCheckout($message);
    }

    public function notify(): void {
        $this->load->language('extension/colibrix_gateway/payment/colibrix_gateway');

        $rawBody = file_get_contents('php://input');
        $signature = $this->getRequestSignature();

        if (!is_string($rawBody) || $rawBody === '') {
            $this->respond(400, 'empty body');
            return;
        }

        if (!$this->hasRequiredConfiguration()) {
            $this->respond(403, 'not configured');
            return;
        }

        $expected = hash('sha256', $rawBody . trim((string)$this->config->get('payment_colibrix_gateway_signature_key')));

        if ($signature === '' || !\ColibrixGatewayUtil::hashEquals($expected, $signature)) {
            $this->log('error', 'Webhook signature verification failed.');
            $this->respond(403, 'invalid signature');
            return;
        }

        $payload = json_decode($rawBody, true);

        if (!is_array($payload)) {
            $this->respond(400, 'invalid json');
            return;
        }

        $normalized = $this->getPayloadFactory()->normalizeWebhookPayload($payload);
        $orderInfo = $this->findOrderForWebhook($normalized);
        $orderId = $orderInfo ? (int)$orderInfo['order_id'] : 0;
        $eventHash = hash('sha256', $rawBody);

        if (!$this->getRepository()->storeWebhookEvent($eventHash, $normalized, $orderId, $this->getPayloadFactory()->sanitizeWebhookPayloadForStorage($payload))) {
            $this->respond(200, 'ok');
            return;
        }

        if (!$orderInfo) {
            $this->respond(200, 'ok');
            return;
        }

        $existing = $this->getRepository()->findPaymentByOrderId($orderId);
        $incomingStatus = isset($normalized['status']) ? $normalized['status'] : '';
        $effectiveStatus = $this->resolvePaymentStatusTransition($orderInfo, isset($existing['status']) ? $existing['status'] : '', $incomingStatus);

        if ($effectiveStatus !== '' && $effectiveStatus !== (isset($existing['status']) ? $existing['status'] : '')) {
            if ($this->isPaymentStatusSuccessful($effectiveStatus)) {
                $this->addOrderHistoryIfChanged($orderId, (int)$this->config->get('payment_colibrix_gateway_paid_status_id'), $this->language->get('text_paid_comment'));
            } elseif ($effectiveStatus === 'failed') {
                $this->addOrderHistoryIfChanged($orderId, (int)$this->config->get('payment_colibrix_gateway_failed_status_id'), $this->language->get('text_failed_comment'));
            } else {
                $this->addOrderHistoryIfChanged($orderId, (int)$this->config->get('payment_colibrix_gateway_pending_status_id'), $this->language->get('text_pending_comment'));
            }
        }

        $this->getRepository()->savePayment([
            'order_id' => $orderId,
            'payment_method' => isset($existing['payment_method']) ? $existing['payment_method'] : '',
            'tracking_id' => !empty($normalized['tracking_id']) ? $normalized['tracking_id'] : (isset($existing['tracking_id']) ? $existing['tracking_id'] : ''),
            'payment_uid' => !empty($normalized['uid']) ? $normalized['uid'] : (isset($existing['payment_uid']) ? $existing['payment_uid'] : ''),
            'status' => $effectiveStatus !== '' ? $effectiveStatus : (isset($existing['status']) ? $existing['status'] : ''),
            'redirect_url_host' => isset($existing['redirect_url_host']) ? $existing['redirect_url_host'] : '',
            'payload_json' => isset($existing['payload_json']) ? $existing['payload_json'] : '',
            'response_json' => \ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizeWebhookPayloadForStorage($payload))
        ]);

        $this->respond(200, 'ok');
    }

    public function log($level, $message, array $context = []): void {
        if ($level === 'debug' && !$this->config->get('payment_colibrix_gateway_debug_mode')) {
            return;
        }

        $suffix = $context ? ' ' . \ColibrixGatewayUtil::encodeJson($context) : '';
        $this->log->write('[colibrix_gateway][' . $level . '] ' . $message . $suffix);
    }

    private function handleStartFailure(array $orderInfo, string $method, string $trackingId, array $payload, array $apiResponse, string $message): void {
        $this->addOrderHistoryIfChanged((int)$orderInfo['order_id'], (int)$this->config->get('payment_colibrix_gateway_failed_status_id'), $this->language->get('text_failed_comment'));

        $this->getRepository()->savePayment([
            'order_id' => (int)$orderInfo['order_id'],
            'payment_method' => $method,
            'tracking_id' => $trackingId,
            'status' => 'failed',
            'payload_json' => \ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizePaymentPayloadForStorage($payload)),
            'response_json' => \ColibrixGatewayUtil::encodeJson([
                'message' => isset($apiResponse['message']) ? (string)$apiResponse['message'] : 'Payment initialization failed.',
                'status_code' => isset($apiResponse['status_code']) ? (int)$apiResponse['status_code'] : 0
            ])
        ]);

        $this->redirectToCheckout($message);
    }

    private function handleRedirectFailure(array $orderInfo, string $method, string $trackingId, array $payload, array $body): void {
        $this->addOrderHistoryIfChanged((int)$orderInfo['order_id'], (int)$this->config->get('payment_colibrix_gateway_failed_status_id'), $this->language->get('text_failed_comment'));

        $this->getRepository()->savePayment([
            'order_id' => (int)$orderInfo['order_id'],
            'payment_method' => $method,
            'tracking_id' => $trackingId,
            'status' => 'failed',
            'payload_json' => \ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizePaymentPayloadForStorage($payload)),
            'response_json' => \ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizeGatewayResponseForStorage($body))
        ]);

        $this->redirectToCheckout($this->language->get('error_payment_redirect'));
    }

    private function getRepository(): \ColibrixGatewayRepository {
        if ($this->repository === null) {
            $this->repository = new \ColibrixGatewayRepository($this->registry);
        }

        return $this->repository;
    }

    private function getPayloadFactory(): \ColibrixGatewayPayloadFactory {
        if ($this->payloadFactory === null) {
            $this->payloadFactory = new \ColibrixGatewayPayloadFactory($this->registry);
        }

        return $this->payloadFactory;
    }

    private function getTokenManager(): \ColibrixGatewayTokenManager {
        if ($this->tokenManager === null) {
            $this->tokenManager = new \ColibrixGatewayTokenManager($this->registry, $this->getRepository());
        }

        return $this->tokenManager;
    }

    private function getApiClient(): \ColibrixGatewayApiClient {
        if ($this->apiClient === null) {
            $this->apiClient = new \ColibrixGatewayApiClient(
                $this->config->get('payment_colibrix_gateway_api_base_url'),
                $this->config->get('payment_colibrix_gateway_api_key'),
                $this->config->get('payment_colibrix_gateway_signature_key'),
                $this->config->get('payment_colibrix_gateway_test_mode'),
                $this->config->get('payment_colibrix_gateway_debug_mode'),
                [$this, 'log'],
                'ColibrixGatewayOpenCart4/1.0.0'
            );
        }

        return $this->apiClient;
    }

    private function getSessionOrderInfo(): array {
        if (empty($this->session->data['order_id'])) {
            return [];
        }

        return $this->getOrderInfo((int)$this->session->data['order_id']);
    }

    private function getOrderInfo(int $orderId): array {
        if ($orderId <= 0) {
            return [];
        }

        $this->load->model('checkout/order');
        $orderInfo = $this->model_checkout_order->getOrder($orderId);

        return is_array($orderInfo) ? $orderInfo : [];
    }

    private function findOrderForWebhook(array $normalized): array {
        if (!empty($normalized['tracking_id'])) {
            $orderId = $this->getPayloadFactory()->extractOrderIdFromTrackingId($normalized['tracking_id']);

            if ($orderId > 0) {
                $orderInfo = $this->getOrderInfo($orderId);

                if ($orderInfo) {
                    return $orderInfo;
                }
            }

            $payment = $this->getRepository()->findPaymentByTrackingId($normalized['tracking_id']);

            if (!empty($payment['order_id'])) {
                return $this->getOrderInfo((int)$payment['order_id']);
            }
        }

        if (!empty($normalized['uid'])) {
            $payment = $this->getRepository()->findPaymentByUid($normalized['uid']);

            if (!empty($payment['order_id'])) {
                return $this->getOrderInfo((int)$payment['order_id']);
            }
        }

        return [];
    }

    private function resolvePaymentStatusTransition(array $orderInfo, string $currentStatus, string $incomingStatus): string {
        $incomingStatus = \ColibrixGatewayUtil::normalizePaymentStatus($incomingStatus);
        $currentStatus = \ColibrixGatewayUtil::normalizePaymentStatus($currentStatus);

        if ($incomingStatus === '') {
            return $currentStatus;
        }

        if ($this->isOrderPaid($orderInfo) && !$this->isPaymentStatusSuccessful($incomingStatus)) {
            return $currentStatus;
        }

        if ($currentStatus !== '' && $this->getPaymentStatusRank($incomingStatus) < $this->getPaymentStatusRank($currentStatus)) {
            return $currentStatus;
        }

        return $incomingStatus;
    }

    private function getPaymentStatusRank(string $status): int {
        $ranks = [
            'new' => 10,
            'pending' => 20,
            'settlement in progress' => 30,
            'success' => 40,
            'failed' => 50
        ];

        return $ranks[$status] ?? 0;
    }

    private function isPaymentStatusSuccessful(string $status): bool {
        return in_array($status, ['settlement in progress', 'success'], true);
    }

    private function isOrderPaid(array $orderInfo): bool {
        return isset($orderInfo['order_status_id']) && (int)$orderInfo['order_status_id'] === (int)$this->config->get('payment_colibrix_gateway_paid_status_id');
    }

    private function isOrderAlreadySuccessful(array $orderInfo): bool {
        if ($this->isOrderPaid($orderInfo)) {
            return true;
        }

        $payment = $this->getRepository()->findPaymentByOrderId((int)$orderInfo['order_id']);

        return !empty($payment['status']) && $this->isPaymentStatusSuccessful(\ColibrixGatewayUtil::normalizePaymentStatus($payment['status']));
    }

    private function hasRecentActivePayment(array $orderInfo): bool {
        $payment = $this->getRepository()->findPaymentByOrderId((int)$orderInfo['order_id']);

        if (!$payment || empty($payment['status'])) {
            return false;
        }

        $status = \ColibrixGatewayUtil::normalizePaymentStatus($payment['status']);

        if (!in_array($status, ['new', 'pending'], true)) {
            return false;
        }

        $updatedAt = !empty($payment['updated_at']) ? strtotime($payment['updated_at']) : 0;

        return $updatedAt <= 0 || $updatedAt >= (time() - \ColibrixGatewayTokenManager::CHECKOUT_TOKEN_TTL);
    }

    private function markReturnFailure(array $orderInfo): void {
        $existing = $this->getRepository()->findPaymentByOrderId((int)$orderInfo['order_id']);

        $this->addOrderHistoryIfChanged((int)$orderInfo['order_id'], (int)$this->config->get('payment_colibrix_gateway_failed_status_id'), $this->language->get('text_failed_comment'));

        $this->getRepository()->savePayment([
            'order_id' => (int)$orderInfo['order_id'],
            'payment_method' => isset($existing['payment_method']) ? $existing['payment_method'] : '',
            'tracking_id' => isset($existing['tracking_id']) ? $existing['tracking_id'] : '',
            'payment_uid' => isset($existing['payment_uid']) ? $existing['payment_uid'] : '',
            'status' => 'failed',
            'redirect_url_host' => isset($existing['redirect_url_host']) ? $existing['redirect_url_host'] : '',
            'payload_json' => isset($existing['payload_json']) ? $existing['payload_json'] : '',
            'response_json' => isset($existing['response_json']) ? $existing['response_json'] : ''
        ]);
    }

    private function addOrderHistoryIfChanged(int $orderId, int $statusId, string $comment): void {
        if ($statusId <= 0) {
            return;
        }

        $orderInfo = $this->getOrderInfo($orderId);

        if ($orderInfo && isset($orderInfo['order_status_id']) && (int)$orderInfo['order_status_id'] === $statusId) {
            return;
        }

        $this->load->model('checkout/order');
        $this->model_checkout_order->addHistory($orderId, $statusId, $comment, false);
    }

    private function buildReturnUrl(array $orderInfo, string $method, string $result): string {
        $params = $this->getTokenManager()->buildReturnParams($orderInfo, $method, $result);
        $params['language'] = $this->config->get('config_language');

        return html_entity_decode(
            $this->url->link('extension/colibrix_gateway/payment/colibrix_gateway.complete', http_build_query($params, '', '&'), true),
            ENT_QUOTES,
            'UTF-8'
        );
    }

    private function hasRequiredConfiguration(): bool {
        return (bool)$this->config->get('payment_colibrix_gateway_status')
            && (int)$this->config->get('payment_colibrix_gateway_project_id') > 0
            && trim((string)$this->config->get('payment_colibrix_gateway_api_base_url')) !== ''
            && trim((string)$this->config->get('payment_colibrix_gateway_api_key')) !== ''
            && trim((string)$this->config->get('payment_colibrix_gateway_signature_key')) !== '';
    }

    private function isMethodEnabled(string $method): bool {
        if ($method === 'card') {
            return (bool)$this->config->get('payment_colibrix_gateway_card_enabled');
        }

        if ($method === 'apm') {
            return (bool)$this->config->get('payment_colibrix_gateway_apm_enabled');
        }

        return false;
    }

    private function getMethodTitle(string $method): string {
        if ($method === 'card') {
            $title = trim((string)$this->config->get('payment_colibrix_gateway_card_title'));
            return $title !== '' ? $title : $this->language->get('text_card_title');
        }

        $title = trim((string)$this->config->get('payment_colibrix_gateway_apm_title'));
        return $title !== '' ? $title : $this->language->get('text_apm_title');
    }

    private function getMethodDescription(string $method): string {
        if ($method === 'card') {
            return trim((string)$this->config->get('payment_colibrix_gateway_card_description'));
        }

        return trim((string)$this->config->get('payment_colibrix_gateway_apm_description'));
    }

    private function getCurrentLanguageCode(): string {
        $code = $this->config->get('config_language');
        return $code ? (string)$code : 'en-gb';
    }

    private function getRequestSignature(): string {
        $headers = ['HTTP_X_SIGNATURE', 'X-Signature', 'X_SIGNATURE'];

        foreach ($headers as $header) {
            if (!empty($this->request->server[$header])) {
                return trim((string)$this->request->server[$header]);
            }
        }

        return '';
    }

    private function isPostRequest(): bool {
        return isset($this->request->server['REQUEST_METHOD']) && strtoupper((string)$this->request->server['REQUEST_METHOD']) === 'POST';
    }

    private function redirectToCheckout(string $message): void {
        if ($message !== '') {
            $this->session->data['error'] = $message;
        }

        $this->response->redirect($this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'), true));
    }

    private function respond(int $statusCode, string $body): void {
        $messages = [
            200 => 'OK',
            400 => 'Bad Request',
            403 => 'Forbidden'
        ];

        $this->response->addHeader('HTTP/1.1 ' . $statusCode . ' ' . ($messages[$statusCode] ?? 'OK'));
        $this->response->addHeader('Content-Type: text/plain; charset=utf-8');
        $this->response->setOutput($body);
    }
}
