<?php

if (!defined('JSON_UNESCAPED_SLASHES')) {
    define('JSON_UNESCAPED_SLASHES', 0);
}

if (!defined('JSON_UNESCAPED_UNICODE')) {
    define('JSON_UNESCAPED_UNICODE', 0);
}

class ColibrixGatewayUtil
{
    public static function hashEquals($known, $user)
    {
        $known = (string)$known;
        $user = (string)$user;

        if (function_exists('hash_equals')) {
            return hash_equals($known, $user);
        }

        if (strlen($known) !== strlen($user)) {
            return false;
        }

        $result = 0;
        for ($i = 0; $i < strlen($known); $i++) {
            $result |= ord($known[$i]) ^ ord($user[$i]);
        }

        return $result === 0;
    }

    public static function randomHex($bytes)
    {
        $bytes = (int)$bytes;

        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($bytes));
        }

        if (function_exists('openssl_random_pseudo_bytes')) {
            $strong = false;
            $random = openssl_random_pseudo_bytes($bytes, $strong);
            if ($random !== false && $strong) {
                return bin2hex($random);
            }
        }

        $fallback = '';
        for ($i = 0; $i < $bytes; $i++) {
            $fallback .= chr(mt_rand(0, 255));
        }

        return bin2hex($fallback);
    }

    public static function normalizePaymentStatus($status)
    {
        $status = strtolower(trim((string)$status));

        if ($status === 'settlement_in_progress') {
            return 'settlement in progress';
        }

        return $status;
    }

    public static function filterEmpty(array $value)
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $item = self::filterEmpty($item);
                if ($item === array()) {
                    unset($value[$key]);
                    continue;
                }

                $value[$key] = $item;
                continue;
            }

            if ($item === null || $item === '') {
                unset($value[$key]);
            }
        }

        return $value;
    }

    public static function encodeJson(array $data)
    {
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return is_string($encoded) ? $encoded : '';
    }

    public static function limit($value, $length)
    {
        $value = (string)$value;
        $length = (int)$length;

        if ($length <= 0 || strlen($value) <= $length) {
            return $value;
        }

        return substr($value, 0, $length);
    }

    public static function maskSecret($value)
    {
        $value = (string)$value;
        $length = strlen($value);

        if ($length <= 8) {
            return str_repeat('*', $length);
        }

        return substr($value, 0, 4) . str_repeat('*', $length - 8) . substr($value, -4);
    }

    public static function isAllowedRedirectUrl($url, $testMode)
    {
        $parts = parse_url((string)$url);

        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower((string)$parts['scheme']);
        if ($scheme === 'https') {
            return true;
        }

        return (bool)$testMode && $scheme === 'http';
    }

    public static function getUrlHost($url)
    {
        $host = parse_url((string)$url, PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }
}
