<?php

require_once DIR_SYSTEM . 'library/colibrix_gateway/credentials.php';
require_once DIR_SYSTEM . 'library/colibrix_gateway/util.php';

class ColibrixGatewayPayloadFactory
{
    private $registry;
    private $config;
    private $db;

    public function __construct($registry)
    {
        $this->registry = $registry;
        $this->config = $registry->get('config');
        $this->db = $registry->get('db');
    }

    public function buildPaymentPayload(array $orderInfo, $method, $trackingId, $notificationUrl, array $returnUrls, $languageCode)
    {
        $amount = $this->toMinorUnits((float)$orderInfo['total'], (string)$orderInfo['currency_code']);
        $customer = $this->buildCustomerPayload($orderInfo);
        $credentials = new ColibrixGatewayCredentials($this->config);
        $projectId = $credentials->getMethodCredentials($method)['project_id'];

        if ($method === 'card') {
            return ColibrixGatewayUtil::filterEmpty(array(
                'project_id' => $projectId,
                'transaction_type' => 'payment',
                'test' => (bool)$this->getConfigValue('colibrix_gateway_test_mode'),
                'notification_url' => (string)$notificationUrl,
                'payment_method' => array(
                    'main_type' => 'bank_card'
                ),
                'order' => array(
                    'amount' => $amount,
                    'currency' => (string)$orderInfo['currency_code'],
                    'description' => sprintf('Order #%d', (int)$orderInfo['order_id']),
                    'tracking_id' => (string)$trackingId
                ),
                'settings' => array(
                    'success_url' => isset($returnUrls['success']) ? $returnUrls['success'] : '',
                    'fail_url' => isset($returnUrls['failed']) ? $returnUrls['failed'] : '',
                    'cancel_url' => isset($returnUrls['cancel']) ? $returnUrls['cancel'] : '',
                    'language' => substr((string)$languageCode, 0, 2)
                ),
                'customer' => $customer
            ));
        }

        return ColibrixGatewayUtil::filterEmpty(array(
            'project_id' => $projectId,
            'transaction_type' => 'payment',
            'test' => (bool)$this->getConfigValue('colibrix_gateway_test_mode'),
            'notification_url' => (string)$notificationUrl,
            'method' => array(
                'type' => 'bank_transfer'
            ),
            'amount' => $amount,
            'currency' => (string)$orderInfo['currency_code'],
            'description' => sprintf('Order #%d', (int)$orderInfo['order_id']),
            'tracking_id' => (string)$trackingId,
            'return_url' => isset($returnUrls['success']) ? $returnUrls['success'] : '',
            'customer' => $customer
        ));
    }

    public function normalizeGatewayResponse(array $body, $method)
    {
        if ($method === 'card') {
            return array(
                'redirect_url' => isset($body['redirect_url']) ? (string)$body['redirect_url'] : '',
                'uid' => isset($body['uid']) ? (string)$body['uid'] : '',
                'status' => isset($body['status']) ? ColibrixGatewayUtil::normalizePaymentStatus($body['status']) : '',
                'message' => isset($body['message']) ? (string)$body['message'] : ''
            );
        }

        return array(
            'redirect_url' => isset($body['transaction']['form']['redirect_url']) ? (string)$body['transaction']['form']['redirect_url'] : '',
            'uid' => isset($body['transaction']['uid']) ? (string)$body['transaction']['uid'] : '',
            'status' => isset($body['transaction']['status']) ? ColibrixGatewayUtil::normalizePaymentStatus($body['transaction']['status']) : '',
            'message' => isset($body['message']) ? (string)$body['message'] : ''
        );
    }

    public function normalizeWebhookPayload(array $data)
    {
        $trackingId = '';
        $uid = '';
        $status = '';

        if (!empty($data['tracking_id'])) {
            $trackingId = (string)$data['tracking_id'];
        } elseif (!empty($data['order']['tracking_id'])) {
            $trackingId = (string)$data['order']['tracking_id'];
        } elseif (!empty($data['transaction']['tracking_id'])) {
            $trackingId = (string)$data['transaction']['tracking_id'];
        }

        if (!empty($data['uid'])) {
            $uid = (string)$data['uid'];
        } elseif (!empty($data['transaction']['uid'])) {
            $uid = (string)$data['transaction']['uid'];
        }

        if (!empty($data['status'])) {
            $status = (string)$data['status'];
        } elseif (!empty($data['transaction']['status'])) {
            $status = (string)$data['transaction']['status'];
        } elseif (!empty($data['payment']['status'])) {
            $status = (string)$data['payment']['status'];
        }

        return array(
            'tracking_id' => trim($trackingId),
            'uid' => trim($uid),
            'status' => ColibrixGatewayUtil::normalizePaymentStatus($status)
        );
    }

    public function buildTrackingId($orderId)
    {
        return 'oc-order-' . (int)$orderId;
    }

    public function extractOrderIdFromTrackingId($trackingId)
    {
        if (preg_match('/^\d+$/', (string)$trackingId)) {
            return (int)$trackingId;
        }

        if (preg_match('/^oc-order-(\d+)$/', (string)$trackingId, $matches)) {
            return (int)$matches[1];
        }

        return 0;
    }

    public function sanitizePaymentPayloadForStorage(array $payload)
    {
        $sanitized = array(
            'project_id' => isset($payload['project_id']) ? (int)$payload['project_id'] : null,
            'transaction_type' => isset($payload['transaction_type']) ? (string)$payload['transaction_type'] : null,
            'test' => isset($payload['test']) ? (bool)$payload['test'] : null
        );

        if (!empty($payload['payment_method']['main_type'])) {
            $sanitized['payment_method'] = array(
                'main_type' => (string)$payload['payment_method']['main_type']
            );
        } elseif (!empty($payload['method']['type'])) {
            $sanitized['method'] = array(
                'type' => (string)$payload['method']['type']
            );
        }

        if (isset($payload['order']) && is_array($payload['order'])) {
            $sanitized['order'] = array(
                'amount' => isset($payload['order']['amount']) ? (int)$payload['order']['amount'] : null,
                'currency' => isset($payload['order']['currency']) ? (string)$payload['order']['currency'] : null,
                'description' => isset($payload['order']['description']) ? (string)$payload['order']['description'] : null,
                'tracking_id' => isset($payload['order']['tracking_id']) ? (string)$payload['order']['tracking_id'] : null
            );
        } else {
            $sanitized['amount'] = isset($payload['amount']) ? (int)$payload['amount'] : null;
            $sanitized['currency'] = isset($payload['currency']) ? (string)$payload['currency'] : null;
            $sanitized['description'] = isset($payload['description']) ? (string)$payload['description'] : null;
            $sanitized['tracking_id'] = isset($payload['tracking_id']) ? (string)$payload['tracking_id'] : null;
        }

        return ColibrixGatewayUtil::filterEmpty($sanitized);
    }

    public function sanitizeGatewayResponseForStorage(array $body)
    {
        $sanitized = array(
            'uid' => '',
            'status' => '',
            'tracking_id' => '',
            'message' => '',
            'redirect_url_host' => ''
        );

        if (!empty($body['uid'])) {
            $sanitized['uid'] = (string)$body['uid'];
        } elseif (!empty($body['transaction']['uid'])) {
            $sanitized['uid'] = (string)$body['transaction']['uid'];
        }

        if (!empty($body['status'])) {
            $sanitized['status'] = ColibrixGatewayUtil::normalizePaymentStatus($body['status']);
        } elseif (!empty($body['transaction']['status'])) {
            $sanitized['status'] = ColibrixGatewayUtil::normalizePaymentStatus($body['transaction']['status']);
        }

        if (!empty($body['tracking_id'])) {
            $sanitized['tracking_id'] = (string)$body['tracking_id'];
        } elseif (!empty($body['order']['tracking_id'])) {
            $sanitized['tracking_id'] = (string)$body['order']['tracking_id'];
        } elseif (!empty($body['transaction']['tracking_id'])) {
            $sanitized['tracking_id'] = (string)$body['transaction']['tracking_id'];
        }

        if (!empty($body['message'])) {
            $sanitized['message'] = (string)$body['message'];
        }

        $redirectUrl = '';
        if (!empty($body['redirect_url'])) {
            $redirectUrl = (string)$body['redirect_url'];
        } elseif (!empty($body['transaction']['form']['redirect_url'])) {
            $redirectUrl = (string)$body['transaction']['form']['redirect_url'];
        }

        if ($redirectUrl !== '') {
            $sanitized['redirect_url_host'] = ColibrixGatewayUtil::getUrlHost($redirectUrl);
        }

        return ColibrixGatewayUtil::filterEmpty($sanitized);
    }

    public function sanitizeWebhookPayloadForStorage(array $payload)
    {
        $normalized = $this->normalizeWebhookPayload($payload);
        $sanitized = array(
            'tracking_id' => $normalized['tracking_id'],
            'uid' => $normalized['uid'],
            'status' => $normalized['status']
        );

        if (!empty($payload['message'])) {
            $sanitized['message'] = (string)$payload['message'];
        }

        if (!empty($payload['event'])) {
            $sanitized['event'] = (string)$payload['event'];
        } elseif (!empty($payload['event_type'])) {
            $sanitized['event'] = (string)$payload['event_type'];
        }

        return ColibrixGatewayUtil::filterEmpty($sanitized);
    }

    public function toMinorUnits($amount, $currencyCode)
    {
        $precision = 2;
        $query = $this->db->query("SELECT `decimal_place` FROM `" . DB_PREFIX . "currency` WHERE `code` = '" . $this->db->escape((string)$currencyCode) . "' LIMIT 1");

        if ($query->num_rows && isset($query->row['decimal_place'])) {
            $precision = (int)$query->row['decimal_place'];
        }

        if ($precision < 0) {
            $precision = 2;
        }

        return (int)round((float)$amount * pow(10, $precision));
    }

    private function buildCustomerPayload(array $orderInfo)
    {
        $firstName = isset($orderInfo['payment_firstname']) && $orderInfo['payment_firstname'] !== ''
            ? $orderInfo['payment_firstname']
            : (isset($orderInfo['firstname']) ? $orderInfo['firstname'] : '');
        $lastName = isset($orderInfo['payment_lastname']) && $orderInfo['payment_lastname'] !== ''
            ? $orderInfo['payment_lastname']
            : (isset($orderInfo['lastname']) ? $orderInfo['lastname'] : '');

        $address = trim((isset($orderInfo['payment_address_1']) ? $orderInfo['payment_address_1'] : '') . ' ' . (isset($orderInfo['payment_address_2']) ? $orderInfo['payment_address_2'] : ''));

        return ColibrixGatewayUtil::filterEmpty(array(
            'email' => isset($orderInfo['email']) ? (string)$orderInfo['email'] : '',
            'first_name' => (string)$firstName,
            'last_name' => (string)$lastName,
            'country' => isset($orderInfo['payment_iso_code_2']) ? (string)$orderInfo['payment_iso_code_2'] : '',
            'city' => isset($orderInfo['payment_city']) ? (string)$orderInfo['payment_city'] : '',
            'state' => isset($orderInfo['payment_zone_code']) ? (string)$orderInfo['payment_zone_code'] : '',
            'zip' => isset($orderInfo['payment_postcode']) ? (string)$orderInfo['payment_postcode'] : '',
            'address' => $address,
            'phone' => isset($orderInfo['telephone']) ? (string)$orderInfo['telephone'] : ''
        ));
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
