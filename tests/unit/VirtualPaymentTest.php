<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\VirtualPayment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VirtualPaymentTest extends TestCase {
	private const WARNING = 'Pedidos só com produtos virtuais não podem ser finalizados: nenhuma forma de pagamento ativa os aceita%s. Ative uma em Extensões → Extensões → Pagamentos.';

	private const ENABLED = ' (ativas: %s)';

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
			'Pedidos só com produtos virtuais não podem ser finalizados: nenhuma forma de pagamento ativa os aceita (ativas: Pagamento na entrega, Pagamento grátis). Ative uma em Extensões → Extensões → Pagamentos.',
			VirtualPayment::getWarning(['cod' => 'Pagamento na entrega', 'free_checkout' => 'Pagamento grátis'], self::WARNING, self::ENABLED)
		);
	}

	public function testWarnsWithoutNamesWhenNoPaymentIsEnabled(): void {
		self::assertSame('Pedidos só com produtos virtuais não podem ser finalizados: nenhuma forma de pagamento ativa os aceita. Ative uma em Extensões → Extensões → Pagamentos.', VirtualPayment::getWarning([], self::WARNING, self::ENABLED));
	}

	public function testDoesNotWarnWhenAPaymentTakesTheOrder(): void {
		self::assertSame('', VirtualPayment::getWarning(['cod' => 'Pagamento na entrega', 'bank_transfer' => 'Depósito bancário'], self::WARNING, self::ENABLED));
	}
}
