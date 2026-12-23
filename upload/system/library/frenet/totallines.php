<?php
declare(strict_types=1);

namespace Frenet;

/**
 * Order total lines that the core already built when it runs the virtual products fee after them, whatever their positions.
 */
final class TotalLines {
	/**
	 * Codes of the order totals in the order the core runs them: by position, and by the extension rows on a tie.
	 *
	 * @param array<int, array<string, mixed>> $extensions
	 * @param array<string, mixed> $sort_orders
	 * @return string[]
	 */
	public static function sort(array $extensions, array $sort_orders): array {
		$sort_order = [];

		foreach ($extensions as $key => $extension) {
			$sort_order[$key] = $sort_orders[(string)$extension['code']] ?? null;
		}

		array_multisort($sort_order, SORT_ASC, $extensions);

		return array_map('strval', array_column($extensions, 'code'));
	}

	/**
	 * Adds a tax of the fee to the line of its tax rate, or to a new line when the rate had none.
	 *
	 * @param array<int, array<string, mixed>> $totals
	 * @param string $title
	 * @param float $amount
	 * @param mixed $sort_order
	 * @return array<int, array<string, mixed>>
	 */
	public static function addTax(array $totals, string $title, float $amount, $sort_order): array {
		foreach ($totals as $key => $line) {
			if (($line['code'] ?? '') === 'tax' && ($line['title'] ?? '') === $title) {
				$totals[$key]['value'] = (float)$line['value'] + $amount;

				return $totals;
			}
		}

		$totals[] = [
			'code'       => 'tax',
			'title'      => $title,
			'value'      => $amount,
			'sort_order' => $sort_order
		];

		return $totals;
	}

	/**
	 * Adds the fee to the total line.
	 *
	 * @param array<int, array<string, mixed>> $totals
	 * @param float $amount
	 * @return array<int, array<string, mixed>>
	 */
	public static function addToTotal(array $totals, float $amount): array {
		foreach ($totals as $key => $line) {
			if (($line['code'] ?? '') === 'total') {
				$totals[$key]['value'] = max(0, (float)$line['value'] + $amount);
			}
		}

		return $totals;
	}
}
