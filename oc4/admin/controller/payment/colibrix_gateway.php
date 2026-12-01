<?php
namespace Opencart\Admin\Controller\Extension\ColibrixGateway\Payment;

require_once DIR_EXTENSION . 'colibrix_gateway/system/library/colibrix_gateway/repository.php';
require_once DIR_EXTENSION . 'colibrix_gateway/system/library/colibrix_gateway/credentials.php';

class ColibrixGateway extends \Opencart\System\Engine\Controller {
    private const SECRET_MASK = '******';
    private const SECRET_KEYS = [
        'payment_colibrix_gateway_api_key',
        'payment_colibrix_gateway_signature_key',
        'payment_colibrix_gateway_apm_api_key',
        'payment_colibrix_gateway_apm_signature_key'
    ];

    private array $error = [];

    public function index(): void {
        $this->load->language('extension/colibrix_gateway/payment/colibrix_gateway');

        $this->document->setTitle($this->language->get('heading_title'));

        $data['breadcrumbs'] = [];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
        ];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_extension'),
            'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment')
        ];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link('extension/colibrix_gateway/payment/colibrix_gateway', 'user_token=' . $this->session->data['user_token'])
        ];

        $data['save'] = $this->url->link('extension/colibrix_gateway/payment/colibrix_gateway.save', 'user_token=' . $this->session->data['user_token']);
        $data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment');

        $this->load->model('localisation/order_status');
        $this->load->model('localisation/geo_zone');

        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

        foreach ($this->getDefaultSettings() as $key => $default) {
            $data[$key] = $this->config->get($key);

            if ($data[$key] === null || $data[$key] === '') {
                $data[$key] = $default;
            }
        }

        foreach (self::SECRET_KEYS as $key) {
            $data[$key] = trim((string)$data[$key]) !== '' ? self::SECRET_MASK : '';
        }

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/colibrix_gateway/payment/colibrix_gateway', $data));
    }

    public function save(): void {
        $this->load->language('extension/colibrix_gateway/payment/colibrix_gateway');

        $json = [];

        if (!$this->user->hasPermission('modify', 'extension/colibrix_gateway/payment/colibrix_gateway')) {
            $json['error']['warning'] = $this->language->get('error_permission');
        }

        $settings = $this->request->post;

        foreach ($this->getDefaultSettings() as $key => $default) {
            if (!isset($settings[$key])) {
                $settings[$key] = $default;
            }
        }

        foreach (self::SECRET_KEYS as $key) {
            $value = trim((string)$settings[$key]);
            $settings[$key] = $value === self::SECRET_MASK ? trim((string)$this->config->get($key)) : $value;
        }

        $apiBaseUrl = trim((string)$settings['payment_colibrix_gateway_api_base_url']);
        $projectId = (int)$settings['payment_colibrix_gateway_project_id'];
        $apmProjectId = (int)$settings['payment_colibrix_gateway_apm_project_id'];
        $enabled = !empty($settings['payment_colibrix_gateway_status']);
        $testMode = !empty($settings['payment_colibrix_gateway_test_mode']);

        if ($apiBaseUrl !== '' && !filter_var($apiBaseUrl, FILTER_VALIDATE_URL)) {
            $json['error']['api_base_url'] = $this->language->get('error_api_base_url');
        }

        if ($apiBaseUrl !== '' && !$testMode) {
            $scheme = parse_url($apiBaseUrl, PHP_URL_SCHEME);

            if (strtolower((string)$scheme) !== 'https') {
                $json['error']['api_base_url'] = $this->language->get('error_api_base_url_https');
            }
        }

        if ($projectId < 0) {
            $json['error']['project_id'] = $this->language->get('error_project_id');
        }

        if ($apmProjectId < 0) {
            $json['error']['apm_project_id'] = $this->language->get('error_project_id');
        }

        if ($enabled && empty($settings['payment_colibrix_gateway_card_enabled']) && empty($settings['payment_colibrix_gateway_apm_enabled'])) {
            $json['error']['warning'] = $this->language->get('error_method_required');
        }

        if ($json && empty($json['error']['warning'])) {
            $json['error']['warning'] = $this->language->get('error_form');
        }

        if (!$json) {
            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting('payment_colibrix_gateway', $settings);
            $json['success'] = implode(' ', array_merge([$this->language->get('text_success')], $this->getCredentialWarnings($settings)));
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    public function install(): void {
        $repository = new \ColibrixGatewayRepository($this->registry);
        $repository->install();

        $this->load->model('setting/setting');
        $this->model_setting_setting->editSetting('payment_colibrix_gateway', $this->getDefaultSettings());
    }

    public function uninstall(): void {
        $repository = new \ColibrixGatewayRepository($this->registry);
        $repository->uninstall();

        $this->load->model('setting/setting');
        $this->model_setting_setting->deleteSetting('payment_colibrix_gateway');
    }

    private function getCredentialWarnings(array $settings): array {
        $config = new \Opencart\System\Engine\Config();

        foreach ($settings as $key => $value) {
            $config->set($key, $value);
        }

        $credentials = new \ColibrixGatewayCredentials($config);
        $warnings = [];

        foreach (['card' => 'text_method_card', 'apm' => 'text_method_apm'] as $method => $labelKey) {
            if ($credentials->isMethodEnabled($method) && !$credentials->hasMethodCredentials($method)) {
                $warnings[] = sprintf($this->language->get('warning_method_credentials'), $this->language->get($labelKey));
            }
        }

        return $warnings;
    }

    private function getDefaultSettings(): array {
        return [
            'payment_colibrix_gateway_status' => 0,
            'payment_colibrix_gateway_card_enabled' => 1,
            'payment_colibrix_gateway_card_title' => 'Bank card',
            'payment_colibrix_gateway_card_description' => 'Visa, Mastercard and other cards supported by Colibrix Gateway.',
            'payment_colibrix_gateway_apm_enabled' => 1,
            'payment_colibrix_gateway_apm_title' => 'Alternative payment methods',
            'payment_colibrix_gateway_apm_description' => 'Alternative payment methods via Colibrix Gateway.',
            'payment_colibrix_gateway_api_base_url' => 'https://mapi.new.acq.mellifera.dev',
            'payment_colibrix_gateway_project_id' => '',
            'payment_colibrix_gateway_api_key' => '',
            'payment_colibrix_gateway_signature_key' => '',
            'payment_colibrix_gateway_apm_project_id' => '',
            'payment_colibrix_gateway_apm_api_key' => '',
            'payment_colibrix_gateway_apm_signature_key' => '',
            'payment_colibrix_gateway_test_mode' => 0,
            'payment_colibrix_gateway_debug_mode' => 0,
            'payment_colibrix_gateway_pending_status_id' => 1,
            'payment_colibrix_gateway_paid_status_id' => (int)$this->config->get('config_order_status_id') ?: 2,
            'payment_colibrix_gateway_failed_status_id' => 10,
            'payment_colibrix_gateway_geo_zone_id' => 0,
            'payment_colibrix_gateway_sort_order' => 0
        ];
    }
}
