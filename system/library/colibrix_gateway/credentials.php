<?php

class ColibrixGatewayCredentials
{
    private static $keyInfixes = array(
        'card' => '',
        'apm' => 'apm_',
    );

    private $config;

    public function __construct($config)
    {
        $this->config = $config;
    }

    public function getMethodCredentials($method)
    {
        if (!isset(self::$keyInfixes[$method])) {
            return array('project_id' => 0, 'api_key' => '', 'signature_key' => '');
        }

        $base = 'colibrix_gateway_' . self::$keyInfixes[$method];

        return array(
            'project_id' => (int)trim((string)$this->config->get($base . 'project_id')),
            'api_key' => trim((string)$this->config->get($base . 'api_key')),
            'signature_key' => trim((string)$this->config->get($base . 'signature_key'))
        );
    }

    public function hasMethodCredentials($method)
    {
        $credentials = $this->getMethodCredentials($method);

        return $credentials['project_id'] > 0
            && $credentials['api_key'] !== ''
            && $credentials['signature_key'] !== ''
            && trim((string)$this->config->get('colibrix_gateway_api_base_url')) !== '';
    }

    public function isMethodEnabled($method)
    {
        return isset(self::$keyInfixes[$method])
            && (bool)$this->config->get('colibrix_gateway_' . $method . '_enabled');
    }

    public function isMethodAvailable($method)
    {
        return $this->isMethodEnabled($method) && $this->hasMethodCredentials($method);
    }
}
