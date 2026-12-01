<?php
require_once DIR_SYSTEM . 'library/colibrix_gateway/admin_controller.php';

class ControllerPaymentColibrixGateway extends ControllerColibrixGatewayAdminPaymentBase
{
    protected $languageRoute = 'payment/colibrix_gateway';
    protected $templateRoute = 'payment/colibrix_gateway.tpl';
}
