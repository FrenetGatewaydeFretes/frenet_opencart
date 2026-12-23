<?php
declare(strict_types=1);

namespace Frenet;

/**
 * Payment of the orders of products without shipping, which OpenCart sends to checkout without the shipping step.
 */
final class VirtualPayment {
	/**
	 * Core payment methods that never take such an order with the fee: cash on delivery needs a shipped product and free checkout a zero total.
	 */
	public const UNAVAILABLE = ['cod', 'free_checkout'];

	/**
	 * Whether one of the enabled payment methods can take an order of products without shipping that costs more than zero.
	 *
	 * @param string[] $enabled
	 * @return bool
	 */
	public static function isAvailable(array $enabled): bool {
		return (bool)array_diff($enabled, self::UNAVAILABLE);
	}

	/**
	 * Admin warning when none of the enabled payment methods takes these orders, naming the enabled ones, or an empty string.
	 *
	 * @param array<string, string> $payments
	 * @param string $warning
	 * @param string $enabled
	 * @return string
	 */
	public static function getWarning(array $payments, string $warning, string $enabled): string {
		if (self::isAvailable(array_map('strval', array_keys($payments)))) {
			return '';
		}

		if (!$payments) {
			return $warning;
		}

		return $warning . ' ' . sprintf($enabled, implode(', ', $payments));
	}
}
