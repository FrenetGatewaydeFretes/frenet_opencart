<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\Config;
use Frenet\VirtualFee;
use PHPUnit\Framework\TestCase;

final class VirtualFeeTest extends TestCase {
	private const SHIPPED = ['product_id' => 40, 'quantity' => '1', 'shipping' => '1'];

	private const NOT_SHIPPED = ['product_id' => 34, 'quantity' => '1', 'shipping' => '0'];

	private const FRENET_METHOD = ['code' => 'frenet.LOG_LGI', 'cost' => 73.01];

	public function testChargesTheFeeOnceForACartWithOnlyProductsThatAreNotShipped(): void {
		$fee = $this->createFee('1', '4,90');

		self::assertSame(4.9, $fee->getAmount([self::NOT_SHIPPED]));
		self::assertSame(4.9, $fee->getAmount([self::NOT_SHIPPED, ['quantity' => '3'] + self::NOT_SHIPPED]));
		self::assertSame(4.9, $fee->getAmount([self::NOT_SHIPPED], ['code' => 'flat.flat']));
	}

	public function testChargesTheFeeOnceForAMixedCartOnlyWithAFrenetRate(): void {
		$fee = $this->createFee('1', '4.90');
		$products = [self::SHIPPED, self::NOT_SHIPPED, ['quantity' => '3'] + self::NOT_SHIPPED];

		self::assertSame(4.9, $fee->getAmount($products, self::FRENET_METHOD));
		self::assertSame(0.0, $fee->getAmount($products));
		self::assertSame(0.0, $fee->getAmount($products, ['code' => 'flat.flat']));
		self::assertSame(0.0, $fee->getAmount($products, ['code' => 'xfrenet.LOG_LGI']));
		self::assertSame(0.0, $fee->getAmount($products, 'frenet.LOG_LGI'));
	}

	public function testDoesNotChargeTheFeeWhenEveryProductIsShipped(): void {
		$fee = $this->createFee('1', '4.90');

		self::assertSame(0.0, $fee->getAmount([self::SHIPPED]));
		self::assertSame(0.0, $fee->getAmount([self::SHIPPED], self::FRENET_METHOD));
		self::assertSame(0.0, $fee->getAmount([]));
		self::assertSame(0.0, $fee->getAmount([['quantity' => '0'] + self::NOT_SHIPPED]));
		self::assertSame(0.0, $fee->getAmount([['product_id' => 34, 'quantity' => '1']]));
	}

	public function testDoesNotChargeTheFeeWhenItIsOff(): void {
		self::assertSame(0.0, $this->createFee('0', '4.90')->getAmount([self::NOT_SHIPPED]));
		self::assertSame(0.0, $this->createFee('1', '0')->getAmount([self::NOT_SHIPPED]));
		self::assertSame(0.0, $this->createFee('0', '4.90')->getAmount([self::SHIPPED, self::NOT_SHIPPED], self::FRENET_METHOD));
	}

	public function testNamesTheFeeWithTheSettingsOrTheDefaultOfTheStoreLanguage(): void {
		self::assertSame('Taxa de ativação', $this->createFee('1', '4.90', ' Taxa de ativação ')->getName('Taxa de processamento do pedido'));
		self::assertSame('Taxa de processamento do pedido', $this->createFee('1', '4.90', '  ')->getName('Taxa de processamento do pedido'));
	}

	private function createFee(string $status, string $amount, string $name = ''): VirtualFee {
		$config = new \Config();
		$config->set('shipping_frenet_virtual_fee', $status);
		$config->set('shipping_frenet_virtual_fee_amount', $amount);
		$config->set('shipping_frenet_virtual_fee_name', $name);

		return new VirtualFee(new Config($config));
	}
}
