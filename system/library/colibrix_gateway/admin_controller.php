<?php

require_once DIR_SYSTEM . 'library/colibrix_gateway/repository.php';
require_once DIR_SYSTEM . 'library/colibrix_gateway/credentials.php';

abstract class ControllerColibrixGatewayAdminPaymentBase extends Controller
{
    protected $languageRoute = 'payment/colibrix_gateway';
    protected $templateRoute = 'payment/colibrix_gateway.tpl';

    const SECRET_MASK = '******';

    private $error = array();

    public function index()
    {
        $this->load->language($this->languageRoute);
        $this->document->setTitle($this->language->get('heading_title'));

        $this->load->model('setting/setting');

        $requestMethod = isset($this->request->server['REQUEST_METHOD']) ? $this->request->server['REQUEST_METHOD'] : '';
     
        if (($requestMethod === 'POST') && $this->validate()) {
            $settings = $this->withStoredSecrets($this->request->post);
            $this->saveSettings($settings);
            $this->session->data['success'] = implode(' ', array_merge(array($this->language->get('text_success')), $this->getCredentialWarnings($settings)));
            $this->response->redirect($this->url->link($this->getExtensionListRoute(), $this->tokenQuery() . $this->extensionTypeQuery(), 'SSL'));
            return;
        }

        $data = $this->buildViewData();
        $this->response->setOutput($this->load->view($this->getTemplateRoute(), $data));
    }

    public function install()
    {
        $this->load->model('setting/setting');
        $repository = new ColibrixGatewayRepository($this->registry);
        $repository->install();

        $settings = $this->getDefaultSettings();
        foreach ($settings as $key => $value) {
            $existing = $this->getConfigValue($key);
            if ($existing !== null && $existing !== '') {
                $settings[$key] = $existing;
            }
        }

        $this->saveSettings($settings);
    }

    public function uninstall()
    {
        $repository = new ColibrixGatewayRepository($this->registry);
        $repository->uninstall();

        $this->load->model('setting/setting');
        $this->model_setting_setting->deleteSetting('colibrix_gateway');
        $this->model_setting_setting->deleteSetting('payment_colibrix_gateway');
    }

    protected function buildViewData()
    {
        $this->load->model('localisation/order_status');
        $this->load->model('localisation/geo_zone');

        $data = array();

        foreach ($this->getLanguageKeys() as $key) {
            $data[$key] = $this->language->get($key);
        }

        $data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
        $data['error_api_base_url'] = isset($this->error['api_base_url']) ? $this->error['api_base_url'] : '';
        $data['error_project_id'] = isset($this->error['project_id']) ? $this->error['project_id'] : '';
        $data['error_apm_project_id'] = isset($this->error['apm_project_id']) ? $this->error['apm_project_id'] : '';

        $data['breadcrumbs'] = array(
            array(
                'text' => $this->language->get('text_home'),
                'href' => $this->url->link('common/dashboard', $this->tokenQuery(), 'SSL')
            ),
            array(
                'text' => $this->language->get('text_payment'),
                'href' => $this->url->link($this->getExtensionListRoute(), $this->tokenQuery() . $this->extensionTypeQuery(), 'SSL')
            ),
            array(
                'text' => $this->language->get('heading_title'),
                'href' => $this->url->link($this->getRoute(), $this->tokenQuery(), 'SSL')
            )
        );

        $data['action'] = $this->url->link($this->getRoute(), $this->tokenQuery(), 'SSL');
        $data['cancel'] = $this->url->link($this->getExtensionListRoute(), $this->tokenQuery() . $this->extensionTypeQuery(), 'SSL');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        foreach ($this->getDefaultSettings() as $key => $default) {
            if (isset($this->request->post[$key])) {
                $data[$key] = $this->request->post[$key];
            } else {
                $configValue = $this->getConfigValue($key);
                $data[$key] = ($configValue !== null && $configValue !== '') ? $configValue : $default;
            }
        }

        foreach ($this->getSecretKeys() as $key) {
            $data[$key] = trim((string)$data[$key]) !== '' ? self::SECRET_MASK : '';
        }

        return $data;
    }

    protected function validate()
    {
        if (!$this->user->hasPermission('modify', $this->getPermissionRoute())) {
            $this->error['warning'] = $this->language->get('error_permission');
        }

        $apiBaseUrl = isset($this->request->post['colibrix_gateway_api_base_url'])
            ? trim((string)$this->request->post['colibrix_gateway_api_base_url'])
            : '';
        $projectId = isset($this->request->post['colibrix_gateway_project_id'])
            ? (int)$this->request->post['colibrix_gateway_project_id']
            : 0;
        $apmProjectId = isset($this->request->post['colibrix_gateway_apm_project_id'])
            ? (int)$this->request->post['colibrix_gateway_apm_project_id']
            : 0;
        $enabled = !empty($this->request->post['colibrix_gateway_status']);
        $testMode = !empty($this->request->post['colibrix_gateway_test_mode']);

        if ($apiBaseUrl !== '' && !filter_var($apiBaseUrl, FILTER_VALIDATE_URL)) {
            $this->error['api_base_url'] = $this->language->get('error_api_base_url');
        }

        if ($apiBaseUrl !== '' && !$testMode) {
            $scheme = parse_url($apiBaseUrl, PHP_URL_SCHEME);
            if (strtolower((string)$scheme) !== 'https') {
                $this->error['api_base_url'] = $this->language->get('error_api_base_url_https');
            }
        }

        if ($projectId < 0) {
            $this->error['project_id'] = $this->language->get('error_project_id');
        }

        if ($apmProjectId < 0) {
            $this->error['apm_project_id'] = $this->language->get('error_project_id');
        }

        if ($enabled
            && empty($this->request->post['colibrix_gateway_card_enabled'])
            && empty($this->request->post['colibrix_gateway_apm_enabled'])) {
            $this->error['warning'] = $this->language->get('error_method_required');
        }

        if ($this->error && empty($this->error['warning'])) {
            $this->error['warning'] = $this->language->get('error_form');
        }

        return !$this->error;
    }

    protected function getDefaultSettings()
    {
        return array(
            'colibrix_gateway_status' => 0,
            'colibrix_gateway_card_enabled' => 1,
            'colibrix_gateway_card_title' => 'Bank card',
            'colibrix_gateway_card_description' => 'Visa, Mastercard and other cards supported by Colibrix Gateway.',
            'colibrix_gateway_apm_enabled' => 1,
            'colibrix_gateway_apm_title' => 'Alternative payment methods',
            'colibrix_gateway_apm_description' => 'Alternative payment methods via Colibrix Gateway.',
            'colibrix_gateway_api_base_url' => 'https://mapi.new.acq.mellifera.dev',
            'colibrix_gateway_project_id' => '',
            'colibrix_gateway_api_key' => '',
            'colibrix_gateway_signature_key' => '',
            'colibrix_gateway_apm_project_id' => '',
            'colibrix_gateway_apm_api_key' => '',
            'colibrix_gateway_apm_signature_key' => '',
            'colibrix_gateway_test_mode' => 0,
            'colibrix_gateway_debug_mode' => 0,
            'colibrix_gateway_pending_status_id' => 1,
            'colibrix_gateway_paid_status_id' => $this->getDefaultPaidStatusId(),
            'colibrix_gateway_failed_status_id' => 10,
            'colibrix_gateway_geo_zone_id' => 0,
            'colibrix_gateway_sort_order' => 0
        );
    }

    protected function getSecretKeys()
    {
        return array(
            'colibrix_gateway_api_key',
            'colibrix_gateway_signature_key',
            'colibrix_gateway_apm_api_key',
            'colibrix_gateway_apm_signature_key'
        );
    }

    protected function withStoredSecrets(array $settings)
    {
        foreach ($this->getSecretKeys() as $key) {
            $value = isset($settings[$key]) ? trim((string)$settings[$key]) : '';
            $settings[$key] = $value === self::SECRET_MASK ? trim((string)$this->getConfigValue($key)) : $value;
        }

        return $settings;
    }

    protected function getCredentialWarnings(array $settings)
    {
        $config = new Config();
        foreach ($settings as $key => $value) {
            $config->set($key, $value);
        }

        $credentials = new ColibrixGatewayCredentials($config);
        $warnings = array();
        foreach (array('card' => 'text_method_card', 'apm' => 'text_method_apm') as $method => $labelKey) {
            if ($credentials->isMethodEnabled($method) && !$credentials->hasMethodCredentials($method)) {
                $warnings[] = sprintf($this->language->get('warning_method_credentials'), $this->language->get($labelKey));
            }
        }

        return $warnings;
    }

    protected function getDefaultPaidStatusId()
    {
        $statusId = (int)$this->config->get('config_order_status_id');

        return $statusId > 0 ? $statusId : 2;
    }

    protected function getLanguageKeys()
    {
        return array(
            'heading_title',
            'text_edit',
            'text_enabled',
            'text_disabled',
            'text_all_zones',
            'text_none',
            'text_home',
            'text_payment',
            'tab_general',
            'tab_card',
            'tab_apm',
            'tab_gateway',
            'tab_statuses',
            'entry_status',
            'entry_card_enabled',
            'entry_card_title',
            'entry_card_description',
            'entry_apm_enabled',
            'entry_apm_title',
            'entry_apm_description',
            'entry_api_base_url',
            'entry_project_id',
            'entry_api_key',
            'entry_signature_key',
            'entry_test_mode',
            'entry_debug_mode',
            'entry_pending_status',
            'entry_paid_status',
            'entry_failed_status',
            'entry_geo_zone',
            'entry_sort_order',
            'help_api_base_url',
            'help_debug_mode',
            'button_save',
            'button_cancel'
        );
    }

    protected function tokenQuery()
    {
        $tokenKey = $this->getAdminTokenKey();

        return $tokenKey . '=' . (isset($this->session->data[$tokenKey]) ? $this->session->data[$tokenKey] : '');
    }

    private function getTemplateRoute()
    {
        if (defined('VERSION') && version_compare(VERSION, '2.2.0.0', '<')) {
            return $this->templateRoute;
        }

        return preg_replace('/\.(tpl|twig)$/', '', $this->templateRoute);
    }

    protected function getRoute()
    {
        if (defined('VERSION') && version_compare(VERSION, '2.3.0.0', '>=')) {
            return 'extension/payment/colibrix_gateway';
        }

        return 'payment/colibrix_gateway';
    }

    protected function getExtensionListRoute()
    {
        if (defined('VERSION') && version_compare(VERSION, '3.0.0.0', '>=')) {
            return 'marketplace/extension';
        }

        if (defined('VERSION') && version_compare(VERSION, '2.3.0.0', '>=')) {
            return 'extension/extension';
        }

        return 'extension/payment';
    }

    protected function extensionTypeQuery()
    {
        if (defined('VERSION') && version_compare(VERSION, '2.3.0.0', '>=')) {
            return '&type=payment';
        }

        return '';
    }

    protected function getPermissionRoute()
    {
        if (defined('VERSION') && version_compare(VERSION, '2.3.0.0', '>=')) {
            return 'extension/payment/colibrix_gateway';
        }

        return 'payment/colibrix_gateway';
    }

    private function getAdminTokenKey()
    {
        if (defined('VERSION') && version_compare(VERSION, '3.0.0.0', '>=')) {
            return 'user_token';
        }

        return 'token';
    }

    protected function getConfigValue($key)
    {
        $value = $this->config->get($key);

        if (($value === null || $value === '') && $this->usesOpenCart3PaymentSettings()) {
            $value = $this->config->get($this->getOpenCart3SettingKey($key));
        }

        return $value;
    }

    private function prepareSettingsForSave(array $settings)
    {
        if (!$this->usesOpenCart3PaymentSettings()) {
            return array($settings, array());
        }

        $paymentSettings = array();

        foreach ($settings as $key => $value) {
            if (strpos((string)$key, 'colibrix_gateway_') === 0) {
                $paymentSettings[$this->getOpenCart3SettingKey($key)] = $value;
            }
        }

        return array($settings, $paymentSettings);
    }

    private function usesOpenCart3PaymentSettings()
    {
        return defined('VERSION') && version_compare(VERSION, '3.0.0.0', '>=');
    }

    private function getOpenCart3SettingKey($key)
    {
        return 'payment_' . (string)$key;
    }

    private function saveSettings(array $settings)
    {
        list($baseSettings, $paymentSettings) = $this->prepareSettingsForSave($settings);

        $this->model_setting_setting->editSetting('colibrix_gateway', $baseSettings);

        if ($paymentSettings) {
            $this->model_setting_setting->editSetting('payment_colibrix_gateway', $paymentSettings);
        }
    }
}
