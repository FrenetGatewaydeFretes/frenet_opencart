<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\VirtualPayment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VirtualPaymentTest extends TestCase {
	private const WARNING = 'Nenhuma forma de pagamento ativa aceita pedido só com produtos sem envio.';

	private const ENABLED = 'Ativas hoje: %s.';

	/**
	 * @param string[] $enabled
	 */
	#[DataProvider('provideTellsWhetherAPaymentTakesAnOrderWithoutShippingCases')]
	public function testTellsWhetherAPaymentTakesAnOrderWithoutShipping(array $enabled, bool $available): void {
		self::assertSame($available, VirtualPayment::isAvailable($enabled));
	}

	/**
	 * @return iterable<string, array{string[], bool}>
	 */
	public static function provideTellsWhetherAPaymentTakesAnOrderWithoutShippingCases(): iterable {
		yield 'no payment enabled' => [[], false];
		yield 'only cash on delivery' => [['cod'], false];
		yield 'only free checkout' => [['free_checkout'], false];
		yield 'cash on delivery and free checkout' => [['cod', 'free_checkout'], false];
		yield 'bank transfer' => [['bank_transfer'], true];
		yield 'cash on delivery and bank transfer' => [['cod', 'bank_transfer'], true];
		yield 'third-party gateway with free checkout' => [['free_checkout', 'mercadopago'], true];
	}

	public function testNamesTheEnabledPaymentsWhenNoneTakesTheOrder(): void {
		self::assertSame(
			self::WARNING . ' Ativas hoje: Pagamento na entrega, Pagamento grátis.',
			VirtualPayment::getWarning(['cod' => 'Pagamento na entrega', 'free_checkout' => 'Pagamento grátis'], self::WARNING, self::ENABLED)
		);
	}

	public function testWarnsWithoutNamesWhenNoPaymentIsEnabled(): void {
		self::assertSame(self::WARNING, VirtualPayment::getWarning([], self::WARNING, self::ENABLED));
	}

	public function testDoesNotWarnWhenAPaymentTakesTheOrder(): void {
		self::assertSame('', VirtualPayment::getWarning(['cod' => 'Pagamento na entrega', 'bank_transfer' => 'Depósito bancário'], self::WARNING, self::ENABLED));
	}
}
