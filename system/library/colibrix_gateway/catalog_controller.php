<?php

require_once DIR_SYSTEM . 'library/colibrix_gateway/api_client.php';
require_once DIR_SYSTEM . 'library/colibrix_gateway/credentials.php';
require_once DIR_SYSTEM . 'library/colibrix_gateway/payload_factory.php';
require_once DIR_SYSTEM . 'library/colibrix_gateway/repository.php';
require_once DIR_SYSTEM . 'library/colibrix_gateway/token_manager.php';
require_once DIR_SYSTEM . 'library/colibrix_gateway/util.php';

abstract class ControllerColibrixGatewayCatalogPaymentBase extends Controller
{
    private $repository;
    private $payloadFactory;
    private $tokenManager;
    private $apiClients = array();
    private $credentials;

    public function index()
    {
        $this->load->language($this->getLanguageRoute());

        if (!$this->getConfigValue('colibrix_gateway_status')) {
            return '';
        }

        $orderInfo = $this->getSessionOrderInfo();
        if (!$orderInfo) {
            return '';
        }

        $methods = array();
        foreach (array('card', 'apm') as $method) {
            if (!$this->getCredentials()->isMethodAvailable($method)) {
                continue;
            }

            $checkoutRequest = $this->getTokenManager()->buildCheckoutRequestData($orderInfo, $method);
            if (empty($checkoutRequest['token'])) {
                $this->log('error', 'Payment option hidden because checkout token could not be stored.', array(
                    'order_id' => (int)$orderInfo['order_id'],
                    'method' => $method
                ));
                continue;
            }

            $methods[] = array(
                'code' => $method,
                'title' => $this->getMethodTitle($method),
                'description' => $this->getMethodDescription($method),
                'expires' => $checkoutRequest['expires'],
                'nonce' => $checkoutRequest['nonce'],
                'token' => $checkoutRequest['token']
            );
        }

        if ($methods === array()) {
            return '';
        }

        $data = array(
            'action' => $this->urlLink($this->getRoute() . '/start'),
            'methods' => $methods,
            'text_redirecting' => $this->language->get('text_redirecting'),
            'button_confirm' => $this->language->get('button_confirm')
        );

        return $this->renderCatalogTemplate($data);
    }

    public function start()
    {
        $this->load->language($this->getLanguageRoute());

        if (!$this->isPostRequest()) {
            $this->redirectToCheckout($this->language->get('error_invalid_request'));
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

        if (!$this->getConfigValue('colibrix_gateway_status') || !$this->getCredentials()->isMethodAvailable($method)) {
            $this->redirectToCheckout($this->language->get('error_invalid_method'));
            return;
        }

        if (!$this->getTokenManager()->isValidCheckoutRequest($orderInfo, $method, $expires, $token, $nonce)) {
            $this->log('error', 'Checkout token verification failed.', array(
                'order_id' => (int)$orderInfo['order_id'],
                'method' => $method,
                'nonce_present' => $nonce !== ''
            ));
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
        $returnUrls = array(
            'success' => $this->buildReturnUrl($orderInfo, $method, 'success'),
            'failed' => $this->buildReturnUrl($orderInfo, $method, 'failed'),
            'cancel' => $this->buildReturnUrl($orderInfo, $method, 'cancel')
        );

        $payload = $this->getPayloadFactory()->buildPaymentPayload(
            $orderInfo,
            $method,
            $trackingId,
            html_entity_decode($this->urlLink($this->getRoute() . '/notify'), ENT_QUOTES, 'UTF-8'),
            $returnUrls,
            $this->getCurrentLanguageCode()
        );

        $this->addOrderHistoryIfChanged(
            (int)$orderInfo['order_id'],
            (int)$this->getConfigValue('colibrix_gateway_pending_status_id'),
            $this->language->get('text_pending_comment')
        );

        $this->getRepository()->savePayment(array(
            'order_id' => (int)$orderInfo['order_id'],
            'payment_method' => $method,
            'tracking_id' => $trackingId,
            'status' => 'new',
            'payload_json' => ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizePaymentPayloadForStorage($payload))
        ));

        $endpoint = $method === 'card' ? '/payment_page' : '/apm/payment';
        $apiResponse = $this->getApiClient($method)->post($endpoint, $payload);

        if (empty($apiResponse['success'])) {
            $this->log('error', 'Payment initialization failed.', array(
                'order_id' => (int)$orderInfo['order_id'],
                'method' => $method,
                'message' => isset($apiResponse['message']) ? (string)$apiResponse['message'] : 'Unknown error'
            ));
            $latestOrderInfo = $this->getOrderInfo((int)$orderInfo['order_id']);
            if ($latestOrderInfo && $this->isOrderAlreadySuccessful($latestOrderInfo)) {
                $this->response->redirect($this->buildReturnUrl($latestOrderInfo, $method, 'success'));
                return;
            }
            $this->addOrderHistoryIfChanged(
                (int)$orderInfo['order_id'],
                (int)$this->getConfigValue('colibrix_gateway_failed_status_id'),
                $this->language->get('text_failed_comment')
            );
            $this->getRepository()->savePayment(array(
                'order_id' => (int)$orderInfo['order_id'],
                'payment_method' => $method,
                'tracking_id' => $trackingId,
                'status' => 'failed',
                'payload_json' => ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizePaymentPayloadForStorage($payload)),
                'response_json' => ColibrixGatewayUtil::encodeJson(array(
                    'message' => isset($apiResponse['message']) ? (string)$apiResponse['message'] : 'Payment initialization failed.',
                    'status_code' => isset($apiResponse['status_code']) ? (int)$apiResponse['status_code'] : 0
                ))
            ));
            $this->redirectToCheckout($this->language->get('error_payment_init'));
            return;
        }

        $body = isset($apiResponse['body']) && is_array($apiResponse['body']) ? $apiResponse['body'] : array();
        $gatewayData = $this->getPayloadFactory()->normalizeGatewayResponse($body, $method);

        if (empty($gatewayData['redirect_url']) || !ColibrixGatewayUtil::isAllowedRedirectUrl($gatewayData['redirect_url'], $this->getConfigValue('colibrix_gateway_test_mode'))) {
            $this->log('error', 'Gateway response does not contain a valid redirect URL.', array(
                'order_id' => (int)$orderInfo['order_id'],
                'method' => $method,
                'redirect_url_host' => !empty($gatewayData['redirect_url']) ? ColibrixGatewayUtil::getUrlHost($gatewayData['redirect_url']) : ''
            ));
            $latestOrderInfo = $this->getOrderInfo((int)$orderInfo['order_id']);
            if ($latestOrderInfo && $this->isOrderAlreadySuccessful($latestOrderInfo)) {
                $this->response->redirect($this->buildReturnUrl($latestOrderInfo, $method, 'success'));
                return;
            }
            $this->addOrderHistoryIfChanged(
                (int)$orderInfo['order_id'],
                (int)$this->getConfigValue('colibrix_gateway_failed_status_id'),
                $this->language->get('text_failed_comment')
            );
            $this->getRepository()->savePayment(array(
                'order_id' => (int)$orderInfo['order_id'],
                'payment_method' => $method,
                'tracking_id' => $trackingId,
                'payment_uid' => isset($gatewayData['uid']) ? (string)$gatewayData['uid'] : '',
                'status' => 'failed',
                'payload_json' => ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizePaymentPayloadForStorage($payload)),
                'response_json' => ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizeGatewayResponseForStorage($body))
            ));
            $this->redirectToCheckout($this->language->get('error_payment_redirect'));
            return;
        }

        $effectiveApiStatus = $this->resolveStatusForStorage(
            $this->getOrderInfo((int)$orderInfo['order_id']) ?: $orderInfo,
            !empty($gatewayData['status']) ? $gatewayData['status'] : 'new'
        );

        $this->getRepository()->savePayment(array(
            'order_id' => (int)$orderInfo['order_id'],
            'payment_method' => $method,
            'tracking_id' => $trackingId,
            'payment_uid' => isset($gatewayData['uid']) ? (string)$gatewayData['uid'] : '',
            'status' => $effectiveApiStatus !== '' ? $effectiveApiStatus : 'new',
            'redirect_url_host' => ColibrixGatewayUtil::getUrlHost($gatewayData['redirect_url']),
            'payload_json' => ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizePaymentPayloadForStorage($payload)),
            'response_json' => ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizeGatewayResponseForStorage($body))
        ));

        $this->response->redirect((string)$gatewayData['redirect_url']);
    }

    public function complete()
    {
        $this->load->language($this->getLanguageRoute());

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

        if ($result === 'success') {
            $this->response->redirect($this->urlLink('checkout/success'));
            return;
        }

        if ($this->isOrderAlreadySuccessful($orderInfo)) {
            $this->response->redirect($this->urlLink('checkout/success'));
            return;
        }

        if ($result === 'cancel') {
            $this->markReturnFailure($orderInfo);
            $this->redirectToCheckout($this->language->get('error_payment_cancel'));
            return;
        }

        $this->markReturnFailure($orderInfo);
        $this->redirectToCheckout($this->language->get('error_payment_failed'));
    }

    public function notify()
    {
        $this->load->language($this->getLanguageRoute());

        $rawBody = $this->readRequestBody();
        $signature = $this->getRequestSignature();

        if (!is_string($rawBody) || $rawBody === '') {
            $this->respond(400, 'empty body');
            return;
        }

        if ($signature === '') {
            $this->log('error', 'Webhook signature verification failed (missing header).');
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
        $existing = $orderId > 0 ? $this->getRepository()->findPaymentByOrderId($orderId) : array();
        $method = !empty($existing['payment_method']) ? (string)$existing['payment_method'] : '';

        if (!$orderInfo || $method === '') {
            $this->log('debug', 'Webhook order not found.', $normalized);
            $this->respond(200, 'ok');
            return;
        }

        $credentials = $this->getCredentials()->getMethodCredentials($method);
        $expected = hash('sha256', $rawBody . $credentials['signature_key']);
        if ($credentials['signature_key'] === '' || !ColibrixGatewayUtil::hashEquals($expected, $signature)) {
            $this->log('error', 'Webhook signature verification failed.', array(
                'order_id' => $orderId,
                'method' => $method
            ));
            $this->respond(403, 'invalid signature');
            return;
        }

        $eventHash = hash('sha256', $rawBody);
        if (!$this->getRepository()->storeWebhookEvent($eventHash, $normalized, $orderId, $this->getPayloadFactory()->sanitizeWebhookPayloadForStorage($payload))) {
            $this->log('debug', 'Duplicate webhook ignored.', array(
                'order_id' => $orderId,
                'tracking_id' => isset($normalized['tracking_id']) ? $normalized['tracking_id'] : '',
                'uid' => isset($normalized['uid']) ? $normalized['uid'] : ''
            ));
            $this->respond(200, 'ok');
            return;
        }

        $effectiveStatus = $this->applyPaymentStatus($orderInfo, isset($normalized['status']) ? $normalized['status'] : '', isset($existing['status']) ? $existing['status'] : '');

        $this->getRepository()->savePayment(array(
            'order_id' => $orderId,
            'payment_method' => $method,
            'tracking_id' => !empty($normalized['tracking_id']) ? $normalized['tracking_id'] : (isset($existing['tracking_id']) ? $existing['tracking_id'] : ''),
            'payment_uid' => !empty($normalized['uid']) ? $normalized['uid'] : (isset($existing['payment_uid']) ? $existing['payment_uid'] : ''),
            'status' => $effectiveStatus !== '' ? $effectiveStatus : (isset($existing['status']) ? $existing['status'] : ''),
            'redirect_url_host' => isset($existing['redirect_url_host']) ? $existing['redirect_url_host'] : '',
            'payload_json' => isset($existing['payload_json']) ? $existing['payload_json'] : '',
            'response_json' => ColibrixGatewayUtil::encodeJson($this->getPayloadFactory()->sanitizeWebhookPayloadForStorage($payload))
        ));

        $this->respond(200, 'ok');
    }

    public function log($level, $message, array $context = array())
    {
        if ($level === 'debug' && !$this->getConfigValue('colibrix_gateway_debug_mode')) {
            return;
        }

        $suffix = $context ? ' ' . ColibrixGatewayUtil::encodeJson($context) : '';
        $this->log->write('[colibrix_gateway][' . $level . '] ' . $message . $suffix);
    }

    protected function getRepository()
    {
        if ($this->repository === null) {
            $this->repository = new ColibrixGatewayRepository($this->registry);
        }

        return $this->repository;
    }

    protected function getPayloadFactory()
    {
        if ($this->payloadFactory === null) {
            $this->payloadFactory = new ColibrixGatewayPayloadFactory($this->registry);
        }

        return $this->payloadFactory;
    }

    protected function getTokenManager()
    {
        if ($this->tokenManager === null) {
            $this->tokenManager = new ColibrixGatewayTokenManager($this->registry, $this->getRepository());
        }

        return $this->tokenManager;
    }

    protected function getApiClient($method)
    {
        if (!isset($this->apiClients[$method])) {
            $credentials = $this->getCredentials()->getMethodCredentials($method);
            $this->apiClients[$method] = new ColibrixGatewayApiClient(
                $this->getConfigValue('colibrix_gateway_api_base_url'),
                $credentials['api_key'],
                $credentials['signature_key'],
                $this->getConfigValue('colibrix_gateway_test_mode'),
                $this->getConfigValue('colibrix_gateway_debug_mode'),
                array($this, 'log'),
                'ColibrixGatewayOpenCart2/1.0.0'
            );
        }

        return $this->apiClients[$method];
    }

    protected function getCredentials()
    {
        if ($this->credentials === null) {
            $this->credentials = new ColibrixGatewayCredentials($this->config);
        }

        return $this->credentials;
    }

    protected function readRequestBody()
    {
        return file_get_contents('php://input');
    }

    private function getSessionOrderInfo()
    {
        if (empty($this->session->data['order_id'])) {
            return array();
        }

        return $this->getOrderInfo((int)$this->session->data['order_id']);
    }

    private function getOrderInfo($orderId)
    {
        if ((int)$orderId <= 0) {
            return array();
        }

        $this->load->model('checkout/order');
        $orderInfo = $this->model_checkout_order->getOrder((int)$orderId);

        return is_array($orderInfo) ? $orderInfo : array();
    }

    private function findOrderForWebhook(array $normalized)
    {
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

        return array();
    }

    private function applyPaymentStatus(array $orderInfo, $incomingStatus, $currentStatus)
    {
        $incomingStatus = ColibrixGatewayUtil::normalizePaymentStatus($incomingStatus);
        $currentStatus = ColibrixGatewayUtil::normalizePaymentStatus($currentStatus);
        $effectiveStatus = $this->resolvePaymentStatusTransition($orderInfo, $currentStatus, $incomingStatus);

        if ($effectiveStatus === '' || $effectiveStatus === $currentStatus) {
            if ($incomingStatus !== '' && $incomingStatus !== $currentStatus) {
                $this->log('debug', 'Ignored non-monotonic payment status transition.', array(
                    'order_id' => (int)$orderInfo['order_id'],
                    'current_status' => $currentStatus,
                    'incoming_status' => $incomingStatus
                ));
            }

            return $effectiveStatus;
        }

        if ($this->isPaymentStatusSuccessful($effectiveStatus)) {
            $this->addOrderHistoryIfChanged(
                (int)$orderInfo['order_id'],
                (int)$this->getConfigValue('colibrix_gateway_paid_status_id'),
                $this->language->get('text_paid_comment')
            );

            return $effectiveStatus;
        }

        if ($effectiveStatus === 'failed') {
            if ($this->isOrderPaid($orderInfo)) {
                $this->log('debug', 'Ignored failed webhook for already paid order.', array(
                    'order_id' => (int)$orderInfo['order_id']
                ));

                return $currentStatus;
            }

            $this->addOrderHistoryIfChanged(
                (int)$orderInfo['order_id'],
                (int)$this->getConfigValue('colibrix_gateway_failed_status_id'),
                $this->language->get('text_failed_comment')
            );

            return $effectiveStatus;
        }

        if (in_array($effectiveStatus, array('pending', 'new'), true)) {
            $this->addOrderHistoryIfChanged(
                (int)$orderInfo['order_id'],
                (int)$this->getConfigValue('colibrix_gateway_pending_status_id'),
                $this->language->get('text_pending_comment')
            );
        }

        return $effectiveStatus;
    }

    private function resolvePaymentStatusTransition(array $orderInfo, $currentStatus, $incomingStatus)
    {
        if ($incomingStatus === '') {
            return $currentStatus;
        }

        if ($this->isOrderPaid($orderInfo)) {
            if (!$this->isPaymentStatusSuccessful($incomingStatus)) {
                return $currentStatus;
            }

            if ($currentStatus !== '' && $this->getPaymentStatusRank($incomingStatus) < $this->getPaymentStatusRank($currentStatus)) {
                return $currentStatus;
            }

            return $incomingStatus;
        }

        if ($currentStatus === '') {
            return $incomingStatus;
        }

        if ($this->isPaymentStatusSuccessful($currentStatus)) {
            if (!$this->isPaymentStatusSuccessful($incomingStatus)) {
                return $currentStatus;
            }

            return $this->getPaymentStatusRank($incomingStatus) < $this->getPaymentStatusRank($currentStatus)
                ? $currentStatus
                : $incomingStatus;
        }

        if ($currentStatus === 'failed' && in_array($incomingStatus, array('new', 'pending'), true)) {
            return $currentStatus;
        }

        $currentRank = $this->getPaymentStatusRank($currentStatus);
        $incomingRank = $this->getPaymentStatusRank($incomingStatus);

        if ($currentRank > 0 && $incomingRank > 0 && $incomingRank < $currentRank) {
            return $currentStatus;
        }

        return $incomingStatus;
    }

    private function getPaymentStatusRank($status)
    {
        $ranks = array(
            'new' => 10,
            'pending' => 20,
            'settlement in progress' => 30,
            'success' => 40
        );

        return isset($ranks[$status]) ? $ranks[$status] : 0;
    }

    private function isPaymentStatusSuccessful($status)
    {
        return in_array($status, array('settlement in progress', 'success'), true);
    }

    private function isOrderPaid(array $orderInfo)
    {
        return isset($orderInfo['order_status_id'])
            && (int)$orderInfo['order_status_id'] === (int)$this->getConfigValue('colibrix_gateway_paid_status_id');
    }

    private function isOrderAlreadySuccessful(array $orderInfo)
    {
        if ($this->isOrderPaid($orderInfo)) {
            return true;
        }

        $payment = $this->getRepository()->findPaymentByOrderId((int)$orderInfo['order_id']);

        return !empty($payment['status']) && $this->isPaymentStatusSuccessful(ColibrixGatewayUtil::normalizePaymentStatus($payment['status']));
    }

    private function resolveStatusForStorage(array $orderInfo, $incomingStatus)
    {
        $payment = $this->getRepository()->findPaymentByOrderId((int)$orderInfo['order_id']);
        $currentStatus = isset($payment['status']) ? $payment['status'] : '';

        return $this->resolvePaymentStatusTransition($orderInfo, $currentStatus, $incomingStatus);
    }

    private function hasRecentActivePayment(array $orderInfo)
    {
        $payment = $this->getRepository()->findPaymentByOrderId((int)$orderInfo['order_id']);
        if (!$payment || empty($payment['status'])) {
            return false;
        }

        $status = ColibrixGatewayUtil::normalizePaymentStatus($payment['status']);
        if (!in_array($status, array('new', 'pending'), true)) {
            return false;
        }

        $updatedAt = !empty($payment['updated_at']) ? strtotime($payment['updated_at']) : 0;
        if ($updatedAt <= 0) {
            return true;
        }

        return $updatedAt >= (time() - ColibrixGatewayTokenManager::CHECKOUT_TOKEN_TTL);
    }

    private function markReturnFailure(array $orderInfo)
    {
        $latestOrderInfo = $this->getOrderInfo((int)$orderInfo['order_id']);
        if ($latestOrderInfo && $this->isOrderAlreadySuccessful($latestOrderInfo)) {
            return;
        }

        $existing = $this->getRepository()->findPaymentByOrderId((int)$orderInfo['order_id']);

        $this->addOrderHistoryIfChanged(
            (int)$orderInfo['order_id'],
            (int)$this->getConfigValue('colibrix_gateway_failed_status_id'),
            $this->language->get('text_failed_comment')
        );

        $this->getRepository()->savePayment(array(
            'order_id' => (int)$orderInfo['order_id'],
            'payment_method' => isset($existing['payment_method']) ? $existing['payment_method'] : '',
            'tracking_id' => isset($existing['tracking_id']) ? $existing['tracking_id'] : '',
            'payment_uid' => isset($existing['payment_uid']) ? $existing['payment_uid'] : '',
            'status' => 'failed',
            'redirect_url_host' => isset($existing['redirect_url_host']) ? $existing['redirect_url_host'] : '',
            'payload_json' => isset($existing['payload_json']) ? $existing['payload_json'] : '',
            'response_json' => isset($existing['response_json']) ? $existing['response_json'] : ''
        ));
    }

    private function addOrderHistoryIfChanged($orderId, $statusId, $comment)
    {
        if ((int)$statusId <= 0) {
            return;
        }

        $orderInfo = $this->getOrderInfo((int)$orderId);
        if ($orderInfo && isset($orderInfo['order_status_id']) && (int)$orderInfo['order_status_id'] === (int)$statusId) {
            return;
        }

        $this->load->model('checkout/order');
        $this->model_checkout_order->addOrderHistory((int)$orderId, (int)$statusId, (string)$comment, false);
    }

    private function buildReturnUrl(array $orderInfo, $method, $result)
    {
        $params = $this->getTokenManager()->buildReturnParams($orderInfo, $method, $result);

        return html_entity_decode(
            $this->urlLink($this->getRoute() . '/complete', http_build_query($params, '', '&')),
            ENT_QUOTES,
            'UTF-8'
        );
    }

    private function getMethodTitle($method)
    {
        if ($method === 'card') {
            $title = trim((string)$this->getConfigValue('colibrix_gateway_card_title'));
            return $title !== '' ? $title : $this->language->get('text_card_title');
        }

        $title = trim((string)$this->getConfigValue('colibrix_gateway_apm_title'));
        return $title !== '' ? $title : $this->language->get('text_apm_title');
    }

    private function getMethodDescription($method)
    {
        if ($method === 'card') {
            return trim((string)$this->getConfigValue('colibrix_gateway_card_description'));
        }

        return trim((string)$this->getConfigValue('colibrix_gateway_apm_description'));
    }

    private function getCurrentLanguageCode()
    {
        $code = $this->config->get('config_language');

        return $code ? (string)$code : 'english';
    }

    private function isPostRequest()
    {
        return isset($this->request->server['REQUEST_METHOD'])
            && strtoupper((string)$this->request->server['REQUEST_METHOD']) === 'POST';
    }

    private function getRequestSignature()
    {
        $headers = array('HTTP_X_SIGNATURE', 'X-Signature', 'X_SIGNATURE');
        foreach ($headers as $header) {
            if (!empty($this->request->server[$header])) {
                return trim((string)$this->request->server[$header]);
            }
        }

        return '';
    }

    private function redirectToCheckout($message)
    {
        if ((string)$message !== '') {
            $this->session->data['error'] = (string)$message;
        }

        $this->response->redirect($this->urlLink('checkout/checkout'));
    }

    private function respond($statusCode, $body)
    {
        $statusCode = (int)$statusCode;
        $messages = array(
            200 => 'OK',
            400 => 'Bad Request',
            403 => 'Forbidden'
        );
        $message = isset($messages[$statusCode]) ? $messages[$statusCode] : 'OK';

        $this->response->addHeader('HTTP/1.1 ' . $statusCode . ' ' . $message);
        $this->response->addHeader('Content-Type: text/plain; charset=utf-8');
        $this->response->setOutput((string)$body);
    }

    private function urlLink($route, $args = '')
    {
        return $this->url->link((string)$route, $args, true);
    }

    private function renderCatalogTemplate(array $data)
    {
        $template = $this->getTemplateRoute();

        if (defined('VERSION') && version_compare(VERSION, '2.2.0.0', '<')) {
            $theme = $this->config->get('config_template');

            if ($theme && file_exists(DIR_TEMPLATE . $theme . '/template/' . $template)) {
                return $this->load->view($theme . '/template/' . $template, $data);
            }

            return $this->load->view('default/template/' . $template, $data);
        }

        return $this->load->view(preg_replace('/\.(tpl|twig)$/', '', $template), $data);
    }

    protected function getRoute()
    {
        if (defined('VERSION') && version_compare(VERSION, '2.3.0.0', '>=')) {
            return 'extension/payment/colibrix_gateway';
        }

        return 'payment/colibrix_gateway';
    }

    protected function getLanguageRoute()
    {
        if (defined('VERSION') && version_compare(VERSION, '2.3.0.0', '>=')) {
            return 'extension/payment/colibrix_gateway';
        }

        return 'payment/colibrix_gateway';
    }

    protected function getTemplateRoute()
    {
        if (defined('VERSION') && version_compare(VERSION, '3.0.0.0', '>=')) {
            return 'extension/payment/colibrix_gateway.twig';
        }

        if (defined('VERSION') && version_compare(VERSION, '2.3.0.0', '>=')) {
            return 'extension/payment/colibrix_gateway.tpl';
        }

        return 'payment/colibrix_gateway.tpl';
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
