<?php
declare(strict_types=1);

namespace Frenet;

/**
 * Payment of the orders of products without shipping, which OpenCart sends to checkout without the shipping step.
 */
final class VirtualPayment {
	/**
	 * Core payment methods that never take such an order: cash on delivery needs shipping, free checkout a zero total.
	 */
	public const UNAVAILABLE = ['cod', 'free_checkout'];

	/**
	 * Whether an enabled payment method can take an order of products without shipping that costs more than zero.
	 *
	 * @param string[] $enabled
	 * @return bool
	 */
	public static function isAvailable(array $enabled): bool {
		return (bool)array_diff($enabled, self::UNAVAILABLE);
	}

	/**
	 * Admin warning if no enabled payment method takes these orders, with the enabled ones in its %s, or empty string.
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

		return sprintf($warning, $payments ? sprintf($enabled, implode(', ', $payments)) : '');
	}
}
