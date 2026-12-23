<?php
declare(strict_types=1);

namespace Frenet;

/**
 * Virtual products fee of a cart: the fixed fee of the settings, charged once when the cart has a product that is not shipped.
 */
final class VirtualFee {
	/**
	 * @var Config
	 */
	private $config;

	/**
	 * @param Config $config
	 */
	public function __construct(Config $config) {
		$this->config = $config;
	}

	/**
	 * Fee charged on the cart: 0 when the fee is off, no product is virtual or shipped products go without a Frenet rate.
	 *
	 * @param array<int|string, array<string, mixed>> $products
	 * @param mixed $shipping_method
	 * @return float
	 */
	public function getAmount(array $products, $shipping_method = null): float {
		$fee = $this->config->getVirtualFee();

		if ($fee <= 0 || !$this->hasVirtualProduct($products)) {
			return 0.0;
		}

		if ($this->hasShippedProduct($products) && !self::isFrenetMethod($shipping_method)) {
			return 0.0;
		}

		return $fee;
	}

	/**
	 * Name of the fee shown to the buyer: the one of the settings, or the default of the store language when it is blank.
	 *
	 * @param string $default
	 * @return string
	 */
	public function getName(string $default): string {
		return $this->config->getVirtualFeeName() ?: $default;
	}

	/**
	 * Whether a product of the cart is not shipped.
	 *
	 * @param array<int|string, array<string, mixed>> $products
	 * @return bool
	 */
	private function hasVirtualProduct(array $products): bool {
		foreach ($products as $product) {
			if ((int)($product['quantity'] ?? 0) > 0 && !($product['shipping'] ?? true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a product of the cart is shipped.
	 *
	 * @param array<int|string, array<string, mixed>> $products
	 * @return bool
	 */
	private function hasShippedProduct(array $products): bool {
		foreach ($products as $product) {
			if ((int)($product['quantity'] ?? 0) > 0 && ($product['shipping'] ?? true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the shipping method of the session is a Frenet rate.
	 *
	 * @param mixed $shipping_method
	 * @return bool
	 */
	private static function isFrenetMethod($shipping_method): bool {
		return is_array($shipping_method) && strpos((string)($shipping_method['code'] ?? ''), 'frenet.') === 0;
	}
}
