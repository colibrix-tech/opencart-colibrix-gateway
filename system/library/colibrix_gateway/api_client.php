<?php

require_once DIR_SYSTEM . 'library/colibrix_gateway/util.php';

class ColibrixGatewayApiClient
{
    const CONNECT_TIMEOUT = 10;
    const REQUEST_TIMEOUT = 30;

    private $baseUrl;
    private $apiKey;
    private $signatureKey;
    private $testMode;
    private $debugMode;
    private $logger;
    private $userAgent;

    public function __construct($baseUrl, $apiKey, $signatureKey, $testMode, $debugMode, $logger, $userAgent)
    {
        $this->baseUrl = rtrim(trim((string)$baseUrl), '/');
        $this->apiKey = trim((string)$apiKey);
        $this->signatureKey = trim((string)$signatureKey);
        $this->testMode = (bool)$testMode;
        $this->debugMode = (bool)$debugMode;
        $this->logger = $logger;
        $this->userAgent = (string)$userAgent;
    }

    public function post($path, array $payload)
    {
        $json = ColibrixGatewayUtil::encodeJson($payload);
        if ($json === '') {
            return array(
                'success' => false,
                'message' => 'Unable to encode request payload.'
            );
        }

        if (!function_exists('curl_init')) {
            return array(
                'success' => false,
                'message' => 'cURL extension is required for Colibrix Gateway requests.'
            );
        }

        if (!$this->isAllowedBaseUrl()) {
            return array(
                'success' => false,
                'message' => 'API Base URL must be HTTPS outside test mode.'
            );
        }

        $url = $this->buildUrl($path);
        $signature = hash('sha256', $json . $this->signatureKey);
        $headers = $this->buildHeaders($signature);

        $this->log('debug', 'API POST request', $this->buildSafeRequestLogContext($url, $payload, $signature));

        $curlResult = $this->executePostRequest($url, $json, $headers);
        if (!empty($curlResult['error'])) {
            return array(
                'success' => false,
                'message' => (string)$curlResult['error']
            );
        }

        $responseBody = isset($curlResult['body']) ? (string)$curlResult['body'] : '';
        $statusCode = isset($curlResult['status_code']) ? (int)$curlResult['status_code'] : 0;
        $decodedBody = $this->decodeBody($responseBody);

        $this->log('debug', 'API POST response', $this->buildSafeResponseLogContext($url, $statusCode, $decodedBody));

        if ($statusCode < 200 || $statusCode > 299) {
            return array(
                'success' => false,
                'message' => $this->resolveErrorMessage($decodedBody),
                'status_code' => $statusCode,
                'body' => $decodedBody,
                'raw_body' => $responseBody
            );
        }

        return array(
            'success' => true,
            'status_code' => $statusCode,
            'body' => $decodedBody,
            'raw_body' => $responseBody
        );
    }

    private function isAllowedBaseUrl()
    {
        $parts = parse_url($this->baseUrl);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower((string)$parts['scheme']);
        if ($scheme === 'https') {
            return true;
        }

        return $this->testMode && $scheme === 'http';
    }

    private function buildUrl($path)
    {
        return $this->baseUrl . '/' . ltrim((string)$path, '/');
    }

    private function buildHeaders($signature)
    {
        return array(
            'Content-Type: application/json',
            'Accept: application/json',
            'X-API-KEY: ' . $this->apiKey,
            'X-Signature: ' . (string)$signature
        );
    }

    private function executePostRequest($url, $json, array $headers)
    {
        $ch = curl_init((string)$url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, (string)$json);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::REQUEST_TIMEOUT);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_USERAGENT, $this->userAgent);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false) {
            return array(
                'error' => $curlError !== '' ? $curlError : 'Unknown API transport error.'
            );
        }

        return array(
            'error' => '',
            'body' => (string)$responseBody,
            'status_code' => $statusCode
        );
    }

    private function decodeBody($responseBody)
    {
        $decoded = json_decode((string)$responseBody, true);

        return is_array($decoded) ? $decoded : array();
    }

    private function resolveErrorMessage(array $decodedBody)
    {
        if (!empty($decodedBody['message'])) {
            return (string)$decodedBody['message'];
        }

        return 'Payment API request failed.';
    }

    private function log($level, $message, array $context)
    {
        if ($level === 'debug' && !$this->debugMode) {
            return;
        }

        if (is_callable($this->logger)) {
            call_user_func($this->logger, $level, $message, $context);
        }
    }

    private function buildSafeRequestLogContext($url, array $payload, $signature)
    {
        $context = array(
            'url' => (string)$url,
            'project_id' => isset($payload['project_id']) ? (int)$payload['project_id'] : 0,
            'transaction_type' => isset($payload['transaction_type']) ? (string)$payload['transaction_type'] : '',
            'test' => !empty($payload['test']),
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-KEY' => ColibrixGatewayUtil::maskSecret($this->apiKey),
                'X-Signature' => ColibrixGatewayUtil::maskSecret($signature)
            )
        );

        if (!empty($payload['payment_method']['main_type'])) {
            $context['payment_method'] = (string)$payload['payment_method']['main_type'];
        } elseif (!empty($payload['method']['type'])) {
            $context['payment_method'] = (string)$payload['method']['type'];
        }

        if (!empty($payload['order']['tracking_id'])) {
            $context['tracking_id'] = (string)$payload['order']['tracking_id'];
            $context['amount'] = isset($payload['order']['amount']) ? (int)$payload['order']['amount'] : 0;
            $context['currency'] = isset($payload['order']['currency']) ? (string)$payload['order']['currency'] : '';
        } else {
            $context['tracking_id'] = isset($payload['tracking_id']) ? (string)$payload['tracking_id'] : '';
            $context['amount'] = isset($payload['amount']) ? (int)$payload['amount'] : 0;
            $context['currency'] = isset($payload['currency']) ? (string)$payload['currency'] : '';
        }

        return $context;
    }

    private function buildSafeResponseLogContext($url, $statusCode, array $body)
    {
        $context = array(
            'url' => (string)$url,
            'status_code' => (int)$statusCode
        );

        if (!empty($body['uid'])) {
            $context['uid'] = (string)$body['uid'];
        } elseif (!empty($body['transaction']['uid'])) {
            $context['uid'] = (string)$body['transaction']['uid'];
        }

        if (!empty($body['status'])) {
            $context['status'] = (string)$body['status'];
        } elseif (!empty($body['transaction']['status'])) {
            $context['status'] = (string)$body['transaction']['status'];
        }

        if (!empty($body['tracking_id'])) {
            $context['tracking_id'] = (string)$body['tracking_id'];
        } elseif (!empty($body['order']['tracking_id'])) {
            $context['tracking_id'] = (string)$body['order']['tracking_id'];
        } elseif (!empty($body['transaction']['tracking_id'])) {
            $context['tracking_id'] = (string)$body['transaction']['tracking_id'];
        }

        $redirectUrl = '';
        if (!empty($body['redirect_url'])) {
            $redirectUrl = (string)$body['redirect_url'];
        } elseif (!empty($body['transaction']['form']['redirect_url'])) {
            $redirectUrl = (string)$body['transaction']['form']['redirect_url'];
        }

        if ($redirectUrl !== '') {
            $host = ColibrixGatewayUtil::getUrlHost($redirectUrl);
            if ($host !== '') {
                $context['redirect_url_host'] = $host;
            }
        }

        return $context;
    }
}
