<?php
use Frenet\Config as FrenetConfig;
use Frenet\Log as FrenetLog;
use Frenet\Postcode;
use Frenet\Simulator\ClientIp;
use Frenet\Simulator\Origin;
use Frenet\Simulator\Product;
use Frenet\Simulator\RateLimit;
use Frenet\Tracking;
use Frenet\Tracking\Store as TrackingStore;

class ControllerExtensionShippingFrenet extends Controller {
	private const PRODUCT_MARKER = 'id="button-cart"';

	private const BLOCK_END = '</div>';

	private const ACCOUNT_CONTENT = 'id="content"';

	private const ACCOUNT_TABLE_END = '</table>';

	private const ACCOUNT_BUTTONS = '<div class="buttons';

	private const TRACKING_FIELD = 'frenet_tracking';

	/**
	 * @var int
	 */
	private $sent_quotes = 0;

	/**
	 * Adds the shipping simulator below the add to cart button, as the catalog/view/product/product/after event.
	 *
	 * @param string $route
	 * @param array<string, mixed> $data
	 * @param string $output
	 * @return void
	 */
	public function addSimulator(&$route = '', &$data = [], &$output = ''): void {
		$product_id = (int)($data['product_id'] ?? 0);

		if (!$product_id || !$this->isSimulatorAvailable(new FrenetConfig($this->config))) {
			return;
		}

		$marker = strpos($output, self::PRODUCT_MARKER);
		$position = $marker !== false ? strpos($output, self::BLOCK_END, $marker) : false;

		if ($position === false) {
			return;
		}

		if (!$this->createProduct()->requiresShipping($product_id)) {
			return;
		}

		$this->load->language('extension/shipping/frenet');

		$template_cache = $this->config->get('template_cache');

		$this->config->set('template_cache', false);

		$simulator = $this->load->view(
			'extension/shipping/frenet_simulator',
			['autofill' => $this->customer->isLogged()]
		);

		$this->config->set('template_cache', $template_cache);

		$output = substr_replace($output, $simulator, $position + strlen(self::BLOCK_END), 0);
	}

	/**
	 * Adds the saved tracking code and link to the order, as the catalog/model/checkout/order/getOrder/after event.
	 *
	 * @param string $route
	 * @param array<int, mixed> $args
	 * @param mixed $output
	 * @return void
	 */
	public function addTrackingToOrder(&$route = '', &$args = [], &$output = null): void {
		if (!is_array($output) || !$output) {
			return;
		}

		$output = Tracking::addTo($output, $this->findTracking((int)($args[0] ?? 0)));
	}

	/**
	 * Shows the tracking code and link in the order of My account, as the catalog/view/account/order_info/after event.
	 *
	 * @param string $route
	 * @param array<string, mixed> $data
	 * @param string $output
	 * @return void
	 */
	public function addTrackingInfo(&$route = '', &$data = [], &$output = ''): void {
		$order_id = (int)($data['order_id'] ?? 0);
		$position = $order_id ? $this->findTrackingPosition($output) : false;

		if ($position === false) {
			return;
		}

		$tracking = $this->findTracking($order_id);

		if (!$tracking) {
			return;
		}

		$this->load->language('extension/shipping/frenet');

		$template_cache = $this->config->get('template_cache');

		$this->config->set('template_cache', false);

		$info = $this->load->view('extension/shipping/frenet_tracking', $tracking);

		$this->config->set('template_cache', $template_cache);

		$output = substr_replace($output, $info, $position, 0);
	}

	/**
	 * Removes the tracking code and link of a deleted order, as the event after deleteOrder() of checkout/order.
	 *
	 * @param string $route
	 * @param array<int, mixed> $args
	 * @param mixed $output
	 * @return void
	 */
	public function deleteTracking(&$route = '', &$args = [], &$output = null): void {
		$order_id = (int)($args[0] ?? 0);

		if ($order_id < 1) {
			return;
		}

		try {
			(new TrackingStore($this->db, DB_PREFIX))->save($order_id, '', '');
		} catch (\Throwable $exception) {
			$this->createLog()->error(
				'Tracking of deleted order ' . $order_id . ' could not be removed: ' . $exception->getMessage()
			);
		}
	}

	/**
	 * Unescapes the saved link in the history the tracking panel adds, as the event before the api/order/history route.
	 *
	 * @param string $route
	 * @param array<string, mixed> $data
	 * @return void
	 */
	public function restoreTrackingLink(&$route = '', &$data = []): void {
		$comment = $this->request->post['comment'] ?? null;

		if (!isset($this->request->post[self::TRACKING_FIELD]) || !is_string($comment)) {
			return;
		}

		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$tracking = $order_id > 0 ? $this->findTracking($order_id) : [];

		$this->request->post['comment'] = Tracking::restoreUrl($comment, $tracking[Tracking::URL] ?? '');
	}

	public function postcode(): void {
		$postcode = null;

		if ($this->isSimulatorAvailable(new FrenetConfig($this->config))) {
			$postcode = $this->getBuyerPostcode();
		}

		$this->response->addHeader('Cache-Control: no-store, private');

		$this->respond(['postcode' => (string)$postcode]);
	}

	public function quote(): void {
		$this->load->language('extension/shipping/frenet');

		$config = new FrenetConfig($this->config);

		if (!$this->isSimulatorAvailable($config)) {
			$this->respond(['disabled' => true]);

			return;
		}

		$store_urls = [$this->config->get('config_url'), $this->config->get('config_ssl')];

		if (Origin::isForeign($this->request->server, $store_urls)) {
			$this->response->addHeader($this->getProtocol() . ' 403 Forbidden');

			$this->respond(['error' => ['warning' => $this->language->get('error_unavailable')]]);

			return;
		}

		$log = new FrenetLog(new \Log(FrenetLog::FILENAME), $config->isDebug());

		$rate_limit = new RateLimit($this->db, DB_PREFIX, $log, $config->getSimulatorLimit());
		$client_ip = ClientIp::fromServer($this->request->server);
		$retry_after = $rate_limit->hit($client_ip);

		if ($retry_after) {
			$this->response->addHeader($this->getProtocol() . ' 429 Too Many Requests');
			$this->response->addHeader('Retry-After: ' . $retry_after);

			$this->respond(['error' => ['warning' => $this->language->get('error_simulator_limit')]]);

			return;
		}

		try {
			$json = $this->simulate();
		} catch (\Throwable $exception) {
			$log->error('Simulator quote failed: ' . $exception->getMessage());

			$json = ['error' => ['warning' => $this->language->get('error_unavailable')]];
		}

		$rate_limit->hit($client_ip, $this->sent_quotes - 1);

		$this->respond($json);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function simulate(): array {
		$typed = $this->request->post['postcode'] ?? '';
		$postcode = Postcode::getDigits(is_string($typed) ? $typed : '');
		$state = Postcode::getState($postcode);

		if ($state === '') {
			return ['error' => ['postcode' => $this->language->get('error_simulator_postcode')]];
		}

		$product_id = (int)($this->request->post['product_id'] ?? 0);
		$quantity = (int)($this->request->post['quantity'] ?? 1);
		$options = isset($this->request->post['option']) && is_array($this->request->post['option'])
			? $this->request->post['option']
			: [];

		if ($quantity < 1) {
			return ['error' => ['quantity' => $this->language->get('error_simulator_quantity')]];
		}

		$max_quantity = (new FrenetConfig($this->config))->getMaxUnitQuantity();

		if ($quantity > $max_quantity) {
			return ['error' => ['quantity' => sprintf($this->language->get('error_simulator_maximum'), $max_quantity)]];
		}

		$simulator = $this->createProduct();

		$product = $simulator->getProduct($product_id, $quantity, $options);

		if (!$product || !$product['shipping']) {
			return ['error' => ['warning' => $this->language->get('error_simulator_product')]];
		}

		$missing = $simulator->getMissingOptions($product_id, $options);

		if ($missing) {
			$errors = [];

			foreach ($missing as $product_option_id => $name) {
				$errors[$product_option_id] = sprintf(
					$this->language->get('error_simulator_option'),
					html_entity_decode($name, ENT_QUOTES, 'UTF-8')
				);
			}

			return ['error' => ['option' => $errors]];
		}

		if ($quantity < $product['minimum']) {
			return [
				'error' => [
					'quantity' => sprintf($this->language->get('error_simulator_minimum'), $product['minimum'])
				]
			];
		}

		$this->load->model('extension/shipping/frenet');

		$address = $this->model_extension_shipping_frenet->getPostcodeAddress($postcode, $state);

		$this->setTaxAddresses($address);

		$method = $this->model_extension_shipping_frenet->getProductQuote($address, $product);

		$this->sent_quotes = (int)($method['sent_quotes'] ?? 0);

		if (!$method) {
			return ['error' => ['warning' => $this->language->get('error_no_services')]];
		}

		if ($method['error']) {
			return ['error' => ['warning' => $method['error']]];
		}

		$rates = [];

		foreach ($method['quote'] as $rate) {
			$rates[] = [
				'title' => html_entity_decode((string)$rate['title'], ENT_QUOTES, 'UTF-8'),
				'text'  => html_entity_decode((string)$rate['text'], ENT_QUOTES, 'UTF-8')
			];
		}

		return ['quote' => $rates];
	}

	/**
	 * Sets the tax addresses as the cart shipping estimate of the core does, with the postcode as the shipping address.
	 *
	 * @param array<string, mixed> $address
	 * @return void
	 */
	private function setTaxAddresses(array $address): void {
		$this->tax->unsetRates();
		$this->tax->setShippingAddress($address['country_id'], $address['zone_id']);

		if (
			isset($this->session->data['payment_address']['country_id'])
			&& isset($this->session->data['payment_address']['zone_id'])
		) {
			$this->tax->setPaymentAddress(
				$this->session->data['payment_address']['country_id'],
				$this->session->data['payment_address']['zone_id']
			);
		} elseif ($this->config->get('config_tax_default') == 'payment') {
			$this->tax->setPaymentAddress(
				$this->config->get('config_country_id'),
				$this->config->get('config_zone_id')
			);
		}

		$this->tax->setStoreAddress($this->config->get('config_country_id'), $this->config->get('config_zone_id'));
	}

	/**
	 * @param array<string, mixed> $json
	 * @return void
	 */
	private function respond(array $json): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function getProtocol(): string {
		return (string)($this->request->server['SERVER_PROTOCOL'] ?? 'HTTP/1.1');
	}

	private function getBuyerPostcode(): ?string {
		$postcode = Postcode::format((string)($this->session->data['shipping_address']['postcode'] ?? ''));

		if ($postcode !== null || !$this->customer->isLogged()) {
			return $postcode;
		}

		$this->load->model('account/address');

		$address = $this->model_account_address->getAddress($this->customer->getAddressId());

		return Postcode::format((string)($address['postcode'] ?? ''));
	}

	/**
	 * Position after the order details table of the My account order page, or before its buttons in a changed theme.
	 *
	 * @param string $output
	 * @return false|int
	 */
	private function findTrackingPosition(string $output) {
		$content = strpos($output, self::ACCOUNT_CONTENT);
		$table_end = $content !== false ? strpos($output, self::ACCOUNT_TABLE_END, $content) : false;

		if ($table_end !== false) {
			return $table_end + strlen(self::ACCOUNT_TABLE_END);
		}

		return strrpos($output, self::ACCOUNT_BUTTONS);
	}

	/**
	 * Saved code and link of the order, empty when they cannot be read, so the order keeps loading.
	 *
	 * @param int $order_id
	 * @return array<string, string>
	 */
	private function findTracking(int $order_id): array {
		try {
			return (new TrackingStore($this->db, DB_PREFIX))->find($order_id);
		} catch (\Throwable $exception) {
			$this->createLog()->error(
				'Tracking of order ' . $order_id . ' could not be read: ' . $exception->getMessage()
			);

			return [];
		}
	}

	private function createLog(): FrenetLog {
		return new FrenetLog(new \Log(FrenetLog::FILENAME), (new FrenetConfig($this->config))->isDebug());
	}

	private function isSimulatorAvailable(FrenetConfig $config): bool {
		return $config->isEnabled() && $config->isSimulatorEnabled() && $config->getToken() !== '';
	}

	private function createProduct(): Product {
		return new Product(
			$this->db,
			DB_PREFIX,
			(int)$this->config->get('config_store_id'),
			(int)$this->config->get('config_language_id'),
			(int)$this->config->get('config_customer_group_id')
		);
	}
}
