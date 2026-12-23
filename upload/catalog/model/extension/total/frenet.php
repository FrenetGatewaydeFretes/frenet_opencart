<?php
use Frenet\Config as FrenetConfig;
use Frenet\GeoZone;
use Frenet\TotalLines;
use Frenet\VirtualFee;

class ModelExtensionTotalFrenet extends Model {
	/**
	 * Adds the virtual products fee to a cart without shipped products, which the core sends to checkout without the shipping step.
	 *
	 * @param array<string, mixed> $total
	 * @return void
	 */
	public function getTotal(array $total): void {
		if ($this->cart->hasShipping()) {
			return;
		}

		$config = new FrenetConfig($this->config);

		if (!$config->isEnabled()) {
			return;
		}

		$virtual_fee = new VirtualFee($config);
		$fee = $virtual_fee->getAmount($this->cart->getProducts());

		if ($fee <= 0 || !$this->inGeoZone($config->getGeoZoneId()) || $this->hasFreeShippingCoupon()) {
			return;
		}

		$this->load->language('extension/total/frenet');

		$total['totals'][] = [
			'code'       => 'frenet',
			'title'      => $virtual_fee->getName($this->language->get('text_frenet_virtual_fee')),
			'value'      => $fee,
			'sort_order' => $this->config->get('total_frenet_sort_order')
		];

		$taxes = [];

		foreach ($this->tax->getRates($fee, $config->getTaxClassId()) as $tax_rate) {
			$taxes[$tax_rate['tax_rate_id']] = ($taxes[$tax_rate['tax_rate_id']] ?? 0) + $tax_rate['amount'];
		}

		foreach ($taxes as $tax_rate_id => $amount) {
			$total['taxes'][$tax_rate_id] = ($total['taxes'][$tax_rate_id] ?? 0) + $amount;
		}

		$total['total'] += $fee;

		$this->addToEarlierLines($total, $fee, $taxes);
	}

	/**
	 * Adds the fee and its taxes to the tax and total lines that the core built before this total, at any of their positions.
	 *
	 * @param array<string, mixed> $total
	 * @param float $fee
	 * @param array<int|string, float> $taxes
	 * @return void
	 */
	private function addToEarlierLines(array $total, float $fee, array $taxes): void {
		$order = $this->getTotalOrder();
		$earlier = array_slice($order, 0, (int)array_search('frenet', $order, true));
		$tax_amount = 0.0;

		if (in_array('tax', $order, true)) {
			foreach ($taxes as $tax_rate_id => $amount) {
				if ($amount <= 0) {
					continue;
				}

				$tax_amount += $amount;

				if (in_array('tax', $earlier, true)) {
					$total['totals'] = TotalLines::addTax($total['totals'], (string)$this->tax->getRateName($tax_rate_id), (float)$amount, $this->config->get('total_tax_sort_order'));
					$total['total'] += $amount;
				}
			}
		}

		if (in_array('total', $earlier, true)) {
			$total['totals'] = TotalLines::addToTotal($total['totals'], $fee + $tax_amount);
		}
	}

	/**
	 * Codes of the enabled order totals in the order the core runs them.
	 *
	 * @return string[]
	 */
	private function getTotalOrder(): array {
		$this->load->model('setting/extension');

		$extensions = $this->model_setting_extension->getExtensions('total');
		$sort_orders = [];

		foreach ($extensions as $extension) {
			$sort_orders[$extension['code']] = $this->config->get('total_' . $extension['code'] . '_sort_order');
		}

		$order = [];

		foreach (TotalLines::sort($extensions, $sort_orders) as $code) {
			if ($code === 'frenet' || $this->config->get('total_' . $code . '_status')) {
				$order[] = $code;
			}
		}

		return $order;
	}

	/**
	 * Whether the coupon of the session gives free shipping, which waives the fee as it waives the Frenet rate that carries it.
	 *
	 * @return bool
	 */
	private function hasFreeShippingCoupon(): bool {
		if (empty($this->session->data['coupon']) || !$this->config->get('total_coupon_status')) {
			return false;
		}

		$this->load->model('extension/total/coupon');

		return !empty($this->model_extension_total_coupon->getCoupon($this->session->data['coupon'])['shipping']);
	}

	/**
	 * Whether the payment address, or the store address before the buyer gives one, is in the Frenet geo zone.
	 *
	 * @param int $geo_zone_id
	 * @return bool
	 */
	private function inGeoZone(int $geo_zone_id): bool {
		if (!$geo_zone_id) {
			return true;
		}

		$address = $this->session->data['payment_address'] ?? [
			'country_id' => $this->config->get('config_country_id'),
			'zone_id'    => $this->config->get('config_zone_id')
		];

		return (new GeoZone($this->db, DB_PREFIX))->contains($geo_zone_id, (array)$address);
	}
}
