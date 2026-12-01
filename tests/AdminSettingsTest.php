<?php

use PHPUnit\Framework\TestCase;

final class AdminSettingsTest extends TestCase
{
    use Fixture;

    const APM_WARNING = 'APM is enabled, but its Project ID, API Key or Signature Key is empty. The method is not shown at checkout.';
    const SECRETS = array('colibrix_gateway_api_key', 'colibrix_gateway_signature_key', 'colibrix_gateway_apm_api_key', 'colibrix_gateway_apm_signature_key');

    public function layoutCases()
    {
        return array(
            'SCN-plugin-method-credentials-001-1 Settings page after the update' => array(
                array(
                    'tab-card' => array('colibrix_gateway_project_id', 'colibrix_gateway_api_key', 'colibrix_gateway_signature_key'),
                    'tab-apm' => array('colibrix_gateway_apm_project_id', 'colibrix_gateway_apm_api_key', 'colibrix_gateway_apm_signature_key'),
                ),
            ),
        );
    }

    /**
     * @dataProvider layoutCases
     */
    public function testLayout(array $expectedFields): void
    {
        $xpath = $this->renderPage(self::general() + self::card());

        foreach ($expectedFields as $tab => $fields) {
            foreach ($fields as $field) {
                $this->assertSame(1, $xpath->query("//div[@id='$tab']//input[@name='" . self::$prefix . "$field']")->length, $field);
            }
        }
        $gatewayNames = array();
        foreach ($xpath->query("//div[@id='tab-gateway']//*[@name]") as $node) {
            $gatewayNames[] = $node->getAttribute('name');
        }
        $this->assertContains(self::$prefix . 'colibrix_gateway_api_base_url', $gatewayNames);
        $this->assertSame(array(), array_filter($gatewayNames, function ($name) {
            return preg_match('/(project_id|api_key|signature_key)$/', $name) === 1;
        }));
    }

    public function labelCases()
    {
        return array(
            'SCN-plugin-method-credentials-001-2 Label of the APM section' => array('APM'),
        );
    }

    /**
     * @dataProvider labelCases
     */
    public function testApmLabel(string $expectedText): void
    {
        $label = trim($this->renderPage(self::general())->query("//*[@data-bs-target='#tab-apm']")->item(0)->textContent);

        $this->assertStringContainsString($expectedText, $label);
        $this->assertStringNotContainsString('Open Banking', $label);
    }

    public function secretHtmlCases()
    {
        return array(
            'SCN-plugin-method-credentials-004-1 Stored secrets' => array(
                self::general() + self::card() + self::apm(),
                array('******', '******', '******', '******'),
            ),
            'SCN-plugin-method-credentials-004-2 Empty secrets' => array(
                self::general() + self::card() + self::keys(array('colibrix_gateway_apm_api_key' => '', 'colibrix_gateway_apm_signature_key' => '')),
                array('******', '******', '', ''),
            ),
        );
    }

    /**
     * @dataProvider secretHtmlCases
     */
    public function testSecretsAreNotInTheHtml(array $configuration, array $expectedValues): void
    {
        $controller = $this->createAdminController($configuration);
        $controller->index();
        $html = $controller->response->output;

        foreach (array('card-api-key', 'card-sig-key', 'apm-api-key', 'apm-sig-key') as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $xpath = $this->xpath($html);
        foreach (self::SECRETS as $index => $field) {
            $input = $xpath->query("//input[@name='" . self::$prefix . "$field']")->item(0);
            $this->assertSame('password', $input->getAttribute('type'));
            $this->assertSame($expectedValues[$index], $input->getAttribute('value'));
        }
    }

    public function saveCases()
    {
        return array(
            'SCN-plugin-method-credentials-003-1 Save the APM method credentials' => array(
                self::general() + self::card(),
                array('colibrix_gateway_apm_project_id' => '202', 'colibrix_gateway_apm_api_key' => 'apm-api-key', 'colibrix_gateway_apm_signature_key' => 'apm-sig-key'),
                array('101', 'card-api-key', 'card-sig-key'),
                array('202', 'apm-api-key', 'apm-sig-key'),
            ),
            'SCN-plugin-method-credentials-003-2 Save the Card method credentials' => array(
                self::general() + self::card() + self::apm(),
                array('colibrix_gateway_project_id' => '303', 'colibrix_gateway_api_key' => 'card-api-key-2', 'colibrix_gateway_signature_key' => 'card-sig-key-2'),
                array('303', 'card-api-key-2', 'card-sig-key-2'),
                array('202', 'apm-api-key', 'apm-sig-key'),
            ),
            'SCN-plugin-method-credentials-005-1 Save with the mask' => array(
                self::general() + self::card() + self::apm(),
                array(),
                array('101', 'card-api-key', 'card-sig-key'),
                array('202', 'apm-api-key', 'apm-sig-key'),
            ),
            'SCN-plugin-method-credentials-005-2 Save with a new value' => array(
                self::general() + self::card() + self::apm(),
                array('colibrix_gateway_apm_signature_key' => 'apm-sig-key-2'),
                array('101', 'card-api-key', 'card-sig-key'),
                array('202', 'apm-api-key', 'apm-sig-key-2'),
            ),
            'SCN-plugin-method-credentials-005-3 Save with an empty field' => array(
                self::general() + self::card() + self::apm(),
                array('colibrix_gateway_apm_signature_key' => ''),
                array('101', 'card-api-key', 'card-sig-key'),
                array('202', 'apm-api-key', ''),
            ),
            'SCN-plugin-method-credentials-005-4 Save with whitespace around a value' => array(
                self::general() + self::card() + self::apm(),
                array('colibrix_gateway_apm_api_key' => '  apm-api-key  '),
                array('101', 'card-api-key', 'card-sig-key'),
                array('202', 'apm-api-key', 'apm-sig-key'),
            ),
        );
    }

    /**
     * @dataProvider saveCases
     */
    public function testSave(array $configuration, array $posted, array $expectedCard, array $expectedApm): void
    {
        $stored = $this->save($configuration, $posted);

        $this->assertSame($expectedCard, $this->storedCredentials($stored, 'colibrix_gateway_'));
        $this->assertSame($expectedApm, $this->storedCredentials($stored, 'colibrix_gateway_apm_'));
    }

    public function testNegativeApmProjectIdIsRejected(): void
    {
        $controller = $this->createAdminController(self::general() + self::card() + self::apm());
        $controller->request->post = $this->form(self::general() + self::card() + self::apm(), array('colibrix_gateway_apm_project_id' => '-1'));

        $controller->save();

        $this->assertSame(array(), TestState::$settings);
        $this->assertSame('Project ID must be a positive number.', json_decode($controller->response->output, true)['error']['apm_project_id']);
    }

    public function warningCases()
    {
        return array(
            'SCN-plugin-method-credentials-015-1 Save after the update with APM enabled' => array(
                self::general() + self::card(),
                array('colibrix_gateway_card_title' => 'Bank card 2'),
                array(self::APM_WARNING),
            ),
            'SCN-plugin-method-credentials-015-2 Save with APM disabled' => array(
                self::general() + self::card(),
                array('colibrix_gateway_apm_enabled' => '0'),
                array(),
            ),
            'SCN-plugin-method-credentials-015-3 Save with both methods complete' => array(
                self::general() + self::card() + self::apm(),
                array(),
                array(),
            ),
        );
    }

    /**
     * @dataProvider warningCases
     */
    public function testWarning(array $configuration, array $posted, array $expectedWarnings): void
    {
        $controller = $this->createAdminController($configuration);
        $stored = $this->save($configuration, $posted, $controller);

        $success = json_decode($controller->response->output, true)['success'];
        foreach ($expectedWarnings as $warning) {
            $this->assertStringContainsString($warning, $success);
        }
        if ($expectedWarnings === array()) {
            $this->assertStringNotContainsString('is enabled, but', $success);
        }
        if (isset($posted['colibrix_gateway_card_title'])) {
            $this->assertSame('Bank card 2', $stored[self::$prefix . 'colibrix_gateway_card_title']);
        }
    }

    private function save(array $configuration, array $posted, $controller = null)
    {
        $controller = $controller ?: $this->createAdminController($configuration);
        $controller->request->post = $this->form($configuration, $posted);

        $controller->save();

        $this->assertArrayHasKey('success', json_decode($controller->response->output, true));

        return TestState::$settings['payment_colibrix_gateway'];
    }

    private function form(array $configuration, array $posted)
    {
        $form = $configuration;
        foreach (self::SECRETS as $field) {
            $key = self::$prefix . $field;
            $form[$key] = empty($configuration[$key]) ? '' : '******';
        }

        return array_merge($form, self::keys($posted));
    }

    private function storedCredentials(array $stored, $infix)
    {
        return array(
            (string) $stored[self::$prefix . $infix . 'project_id'],
            (string) $stored[self::$prefix . $infix . 'api_key'],
            (string) $stored[self::$prefix . $infix . 'signature_key'],
        );
    }

    private function createAdminController(array $configuration)
    {
        $controller = new \Opencart\Admin\Controller\Extension\ColibrixGateway\Payment\ColibrixGateway(createRegistry('admin', $configuration));
        $controller->session->data['user_token'] = 'token';

        return $controller;
    }

    private function renderPage(array $configuration)
    {
        $controller = $this->createAdminController($configuration);
        $controller->index();

        return $this->xpath($controller->response->output);
    }

    private function xpath($html)
    {
        $document = new DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        return new DOMXPath($document);
    }
}
