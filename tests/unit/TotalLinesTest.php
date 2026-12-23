<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\TotalLines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TotalLinesTest extends TestCase {
	private const EXTENSIONS = [
		['extension_id' => '2', 'type' => 'total', 'code' => 'shipping'],
		['extension_id' => '3', 'type' => 'total', 'code' => 'sub_total'],
		['extension_id' => '4', 'type' => 'total', 'code' => 'tax'],
		['extension_id' => '5', 'type' => 'total', 'code' => 'total'],
		['extension_id' => '8', 'type' => 'total', 'code' => 'credit'],
		['extension_id' => '120', 'type' => 'total', 'code' => 'frenet']
	];

	/**
	 * @param array<string, mixed> $sort_orders
	 * @param string[] $order
	 */
	#[DataProvider('provideSortsTheTotalsAsTheCoreRunsThemCases')]
	public function testSortsTheTotalsAsTheCoreRunsThem(array $sort_orders, array $order): void {
		self::assertSame($order, TotalLines::sort(self::EXTENSIONS, $sort_orders));
	}

	/**
	 * @return iterable<string, array{array<string, mixed>, string[]}>
	 */
	public static function provideSortsTheTotalsAsTheCoreRunsThemCases(): iterable {
		$core = ['shipping' => '3', 'sub_total' => '1', 'tax' => '5', 'total' => '9', 'credit' => '7'];

		yield 'fee at the shipping position' => [$core + ['frenet' => '3'], ['sub_total', 'shipping', 'frenet', 'tax', 'credit', 'total']];
		yield 'fee at zero' => [$core + ['frenet' => '0'], ['frenet', 'sub_total', 'shipping', 'tax', 'credit', 'total']];
		yield 'fee at a negative position' => [$core + ['frenet' => '-1'], ['frenet', 'sub_total', 'shipping', 'tax', 'credit', 'total']];
		yield 'fee tied with the tax' => [$core + ['frenet' => '5'], ['sub_total', 'shipping', 'tax', 'frenet', 'credit', 'total']];
		yield 'fee tied with the total' => [$core + ['frenet' => '9'], ['sub_total', 'shipping', 'tax', 'credit', 'total', 'frenet']];
		yield 'fee at 10' => [$core + ['frenet' => '10'], ['sub_total', 'shipping', 'tax', 'credit', 'total', 'frenet']];
		yield 'fee at 11' => [$core + ['frenet' => '11'], ['sub_total', 'shipping', 'tax', 'credit', 'total', 'frenet']];
		yield 'fee at 12' => [$core + ['frenet' => '12'], ['sub_total', 'shipping', 'tax', 'credit', 'total', 'frenet']];
		yield 'fee at 13' => [$core + ['frenet' => '13'], ['sub_total', 'shipping', 'tax', 'credit', 'total', 'frenet']];
		yield 'tax at 11, total at 12 and fee at 13' => [['tax' => '11', 'total' => '12', 'frenet' => '13'] + $core, ['sub_total', 'shipping', 'credit', 'tax', 'total', 'frenet']];
		yield 'fee at 12 between the tax at 11 and the total at 13' => [['tax' => '11', 'total' => '13', 'frenet' => '12'] + $core, ['sub_total', 'shipping', 'credit', 'tax', 'frenet', 'total']];
		yield 'every line at 9' => [['tax' => '9', 'total' => '9', 'frenet' => '9'] + $core, ['sub_total', 'shipping', 'credit', 'tax', 'total', 'frenet']];
		yield 'fee without a position' => [$core, ['frenet', 'sub_total', 'shipping', 'tax', 'credit', 'total']];
	}

	public function testAddsTheFeeTaxToTheLineOfItsRate(): void {
		$totals = [
			['code' => 'sub_total', 'title' => 'Sub-total', 'value' => 50.0, 'sort_order' => '1'],
			['code' => 'tax', 'title' => 'ICMS', 'value' => 5.0, 'sort_order' => '5']
		];

		$totals = TotalLines::addTax($totals, 'ICMS', 0.49, '5');

		self::assertCount(2, $totals);
		self::assertEqualsWithDelta(5.49, $totals[1]['value'], 0.0001);
	}

	public function testAddsANewTaxLineWhenTheRateHadNone(): void {
		$totals = TotalLines::addTax([['code' => 'tax', 'title' => 'ICMS', 'value' => 5.0, 'sort_order' => '5']], 'ISS', 0.25, '5');

		self::assertSame(['code' => 'tax', 'title' => 'ISS', 'value' => 0.25, 'sort_order' => '5'], $totals[1]);
	}

	public function testAddsTheFeeToTheTotalLine(): void {
		$totals = [
			['code' => 'sub_total', 'title' => 'Sub-total', 'value' => 50.0, 'sort_order' => '1'],
			['code' => 'total', 'title' => 'Total', 'value' => 50.0, 'sort_order' => '9']
		];

		$totals = TotalLines::addToTotal($totals, 5.39);

		self::assertSame(50.0, $totals[0]['value']);
		self::assertEqualsWithDelta(55.39, $totals[1]['value'], 0.0001);
	}

	public function testLeavesTheTotalsWithoutATotalLine(): void {
		$totals = [['code' => 'sub_total', 'title' => 'Sub-total', 'value' => 50.0, 'sort_order' => '1']];

		self::assertSame($totals, TotalLines::addToTotal($totals, 4.9));
	}
}
