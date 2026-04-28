<?php
require_once DIR_SYSTEM . 'library/colibrix_gateway/admin_controller.php';

class ControllerExtensionPaymentColibrixGateway extends ControllerColibrixGatewayAdminPaymentBase
{
    protected $languageRoute = 'extension/payment/colibrix_gateway';
    protected $templateRoute = 'extension/payment/colibrix_gateway.twig';
}
