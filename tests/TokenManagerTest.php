<?php

use PHPUnit\Framework\TestCase;

final class TokenManagerTest extends TestCase
{
    use Fixture;

    public function returnLinkCases()
    {
        $cardKeyChanged = self::keys(array('colibrix_gateway_signature_key' => 'card-sig-key-2')) + self::card();

        return array(
            'SCN-plugin-method-credentials-013-1 APM return link' => array(self::card(), 'apm', 0, true),
            'SCN-plugin-method-credentials-013-2 Card key change does not break an APM return link' => array($cardKeyChanged, 'apm', 0, true),
            'SCN-plugin-method-credentials-013-3 Link with a changed method' => array(self::card(), 'card', 0, false),
            'SCN-plugin-method-credentials-013-4 Expired link' => array(self::card(), 'apm', -(ColibrixGatewayTokenManager::RETURN_TOKEN_TTL + 1), false),
        );
    }

    /**
     * @dataProvider returnLinkCases
     */
    public function testReturnLink(array $cardOnOpen, string $openMethod, int $shiftExpires, bool $expectedValid): void
    {
        $order = self::order(1002);
        $params = $this->createTokenManager(self::general() + self::card() + self::apm())->buildReturnParams($order, 'apm', 'success');
        $expires = $params['expires'] + $shiftExpires;
        $token = $shiftExpires === 0 ? $params['token'] : hash_hmac('sha256', "return|1002|7:shopper@example.com|apm|$expires", 'apm-sig-key');

        $this->assertSame('apm', $params['method']);
        $this->assertSame(hash_hmac('sha256', 'return|1002|7:shopper@example.com|apm|' . $params['expires'], 'apm-sig-key'), $params['token']);
        $this->assertSame(
            $expectedValid,
            $this->createTokenManager(self::general() + $cardOnOpen + self::apm())->isValidReturnRequest($order, $openMethod, $expires, $token)
        );
    }

    public function testNoTokenWithoutSignatureKey(): void
    {
        $tokenManager = $this->createTokenManager(self::general() + self::card());

        $this->assertSame('', $tokenManager->generateSignedToken('return', array(1002), 'apm'));
        $this->assertFalse($tokenManager->isValidReturnRequest(self::order(1002), 'apm', time() + 60, hash_hmac('sha256', 'return', '')));
    }

    private function createTokenManager(array $configuration)
    {
        return new ColibrixGatewayTokenManager(createRegistry('catalog', $configuration), new InMemoryRepository());
    }
}
