<?php

require_once DIR_SYSTEM . 'library/colibrix_gateway/repository.php';
require_once DIR_SYSTEM . 'library/colibrix_gateway/util.php';

class ColibrixGatewayTokenManager
{
    const CHECKOUT_TOKEN_TTL = 900;
    const RETURN_TOKEN_TTL = 86400;

    private $config;
    private $repository;

    public function __construct($registry, ColibrixGatewayRepository $repository)
    {
        $this->config = $registry->get('config');
        $this->repository = $repository;
    }

    public function buildCheckoutRequestData(array $orderInfo, $method)
    {
        $expires = time() + self::CHECKOUT_TOKEN_TTL;
        $nonce = ColibrixGatewayUtil::randomHex(16);
        $token = $this->generateSignedToken('checkout', array(
            (int)$orderInfo['order_id'],
            $this->getCustomerIdentity($orderInfo),
            (string)$method,
            (int)$expires,
            (string)$nonce
        ));

        if (!$this->repository->storeSingleUseToken('checkout', $token, $expires, (int)$orderInfo['order_id'])) {
            return array();
        }

        return array(
            'method' => (string)$method,
            'expires' => (int)$expires,
            'nonce' => (string)$nonce,
            'token' => (string)$token
        );
    }

    public function isValidCheckoutRequest(array $orderInfo, $method, $expires, $token, $nonce)
    {
        if ($nonce === '' || $token === '' || (int)$expires < time()) {
            return false;
        }

        $expected = $this->generateSignedToken('checkout', array(
            (int)$orderInfo['order_id'],
            $this->getCustomerIdentity($orderInfo),
            (string)$method,
            (int)$expires,
            (string)$nonce
        ));

        if (!ColibrixGatewayUtil::hashEquals($expected, (string)$token)) {
            return false;
        }

        return $this->repository->consumeSingleUseToken('checkout', $token);
    }

    public function buildReturnParams(array $orderInfo, $method, $result)
    {
        $expires = time() + self::RETURN_TOKEN_TTL;

        return array(
            'order_id' => (int)$orderInfo['order_id'],
            'method' => (string)$method,
            'result' => (string)$result,
            'expires' => (int)$expires,
            'token' => $this->generateSignedToken('return', array(
                (int)$orderInfo['order_id'],
                $this->getCustomerIdentity($orderInfo),
                (string)$method,
                (int)$expires
            ))
        );
    }

    public function isValidReturnRequest(array $orderInfo, $method, $expires, $token)
    {
        if ($token === '' || (int)$expires < time()) {
            return false;
        }

        $expected = $this->generateSignedToken('return', array(
            (int)$orderInfo['order_id'],
            $this->getCustomerIdentity($orderInfo),
            (string)$method,
            (int)$expires
        ));

        return ColibrixGatewayUtil::hashEquals($expected, (string)$token);
    }

    public function generateSignedToken($purpose, array $parts)
    {
        array_unshift($parts, (string)$purpose);

        return hash_hmac(
            'sha256',
            implode('|', array_map('strval', $parts)),
            trim((string)$this->getConfigValue('colibrix_gateway_signature_key'))
        );
    }

    private function getCustomerIdentity(array $orderInfo)
    {
        $customerId = isset($orderInfo['customer_id']) ? (int)$orderInfo['customer_id'] : 0;
        $email = isset($orderInfo['email']) ? strtolower(trim((string)$orderInfo['email'])) : '';

        return $customerId . ':' . $email;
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
