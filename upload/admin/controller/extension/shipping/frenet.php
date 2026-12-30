<?php
use Frenet\Config as FrenetConfig;
use Frenet\Log as FrenetLog;
use Frenet\Module;
use Frenet\Postcode;
use Frenet\Tracking;
use Frenet\Tracking\Store as TrackingStore;
use Frenet\VirtualPayment;

class ControllerExtensionShippingFrenet extends Controller {
	private const PANEL_URL = 'https://painel.frenet.com.br/';

	private const EVENTS = [
		'frenet_simulator' => [
			'catalog/view/product/product/after',
			'extension/shipping/frenet/addSimulator'
		],
		'frenet_tracking_order' => [
			'catalog/model/checkout/order/getOrder/after',
			'extension/shipping/frenet/addTrackingToOrder'
		],
		'frenet_tracking_account' => [
			'catalog/view/account/order_info/after',
			'extension/shipping/frenet/addTrackingInfo'
		],
		'frenet_tracking_delete' => [
			'catalog/model/checkout/order/deleteOrder/after',
			'extension/shipping/frenet/deleteTracking'
		],
		'frenet_tracking_history' => [
			'catalog/controller/api/order/history/before',
			'extension/shipping/frenet/restoreTrackingLink'
		],
		'frenet_tracking_admin_order' => [
			'admin/model/sale/order/getOrder/after',
			'extension/shipping/frenet/addTrackingToOrder'
		],
		'frenet_tracking_admin_panel' => [
			'admin/view/sale/order_info/after',
			'extension/shipping/frenet/addTrackingPanel'
		],
		'frenet_tracking_admin_save' => [
			'admin/controller/' . self::TRACKING_ROUTE . '/before',
			'extension/shipping/frenet/saveTracking'
		]
	];

	private const TRACKING_ROUTE = 'sale/order/frenet_tracking';

	private const ORDER_ROUTE = 'sale/order';

	private const HISTORY_MARKER = 'fa fa-comment-o';

	private const PANEL_START = '<div class="panel panel-default">';

	private const TOTAL_CODE = 'frenet';

	private const LEGACY_KEYS = [
		'shipping_frenet_contrato_codigo',
		'shipping_frenet_contrato_senha',
		'shipping_frenet_contrato_token'
	];

	private const FIELDS = [
		'shipping_frenet_status',
		'shipping_frenet_postcode',
		'shipping_frenet_delivery_time',
		'shipping_frenet_msg_prazo',
		'shipping_frenet_additional_days',
		'shipping_frenet_weight_class_id',
		'shipping_frenet_length_class_id',
		'shipping_frenet_minimum_height',
		'shipping_frenet_minimum_width',
		'shipping_frenet_minimum_length',
		'shipping_frenet_default_weight',
		'shipping_frenet_package_split',
		'shipping_frenet_package_max_weight',
		'shipping_frenet_max_unit_quantity',
		'shipping_frenet_timeout',
		'shipping_frenet_attempts',
		'shipping_frenet_simulator',
		'shipping_frenet_simulator_limit',
		'shipping_frenet_virtual_fee',
		'shipping_frenet_virtual_fee_amount',
		'shipping_frenet_virtual_fee_name',
		'shipping_frenet_debug',
		'shipping_frenet_tax_class_id',
		'shipping_frenet_geo_zone_id',
		'shipping_frenet_sort_order'
	];

	private const RANGES = [
		'shipping_frenet_timeout' => [
			'entry_timeout',
			FrenetConfig::TIMEOUT_MIN,
			FrenetConfig::TIMEOUT_MAX,
			FrenetConfig::TIMEOUT_DEFAULT
		],
		'shipping_frenet_attempts' => [
			'entry_attempts',
			FrenetConfig::ATTEMPTS_MIN,
			FrenetConfig::ATTEMPTS_MAX,
			FrenetConfig::ATTEMPTS_DEFAULT
		]
	];

	private const MINIMUMS = [
		'shipping_frenet_minimum_height' => ['entry_minimum_height', FrenetConfig::DEFAULT_HEIGHT],
		'shipping_frenet_minimum_width'  => ['entry_minimum_width', FrenetConfig::DEFAULT_WIDTH],
		'shipping_frenet_minimum_length' => ['entry_minimum_length', FrenetConfig::DEFAULT_LENGTH],
		'shipping_frenet_default_weight' => ['entry_default_weight', FrenetConfig::DEFAULT_WEIGHT],
		'shipping_frenet_package_max_weight' => ['entry_package_max_weight', FrenetConfig::PACKAGE_MAX_WEIGHT_DEFAULT]
	];

	/**
	 * @var array<string, string>
	 */
	private $error = [];

	public function index(): void {
		$this->load->language('extension/shipping/frenet');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$settings = $this->model_setting_setting->getSetting('shipping_frenet');

		$can_modify = $this->user->hasPermission('modify', 'extension/shipping/frenet');

		$data['migrated'] = $can_modify && $this->removeLegacySettings($settings);

		if ($can_modify) {
			$this->installFeatures();
		}

		$saved_token = (string)($settings['shipping_frenet_token'] ?? '');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate($saved_token)) {
			$token = trim((string)($this->request->post['shipping_frenet_token'] ?? ''));

			$values = ['shipping_frenet_token' => $token !== '' ? $token : $saved_token];

			foreach (self::FIELDS as $field) {
				$values[$field] = $this->request->post[$field] ?? '';
			}

			$values['shipping_frenet_postcode'] = Postcode::format((string)$values['shipping_frenet_postcode']);

			$adjusted = [];

			foreach (self::RANGES as $field => [$label, $min, $max, $default]) {
				$typed = trim((string)$values[$field]);
				$value = $typed !== '' ? max($min, min($max, (int)$typed)) : $default;

				if ($typed !== '' && (string)$value !== $typed) {
					$adjusted[] = sprintf(
						$this->language->get('text_adjusted'),
						$this->language->get($label),
						$value,
						$min,
						$max
					);
				}

				$values[$field] = $value;
			}

			$additional_days = max(0, (int)$values['shipping_frenet_additional_days']);
			$typed_days = trim((string)$values['shipping_frenet_additional_days']);

			if ($typed_days !== '' && (string)$additional_days !== $typed_days) {
				$adjusted[] = sprintf(
					$this->language->get('text_adjusted_min'),
					$this->language->get('entry_additional_days'),
					$additional_days
				);
			}

			$values['shipping_frenet_additional_days'] = $additional_days;

			$simulator_limit = trim((string)$values['shipping_frenet_simulator_limit']);

			$values['shipping_frenet_simulator_limit'] = $simulator_limit !== ''
				? (int)$simulator_limit
				: FrenetConfig::SIMULATOR_LIMIT_DEFAULT;

			foreach (self::MINIMUMS as $field => [$label, $default]) {
				$value = FrenetConfig::parsePositive($values[$field]);

				if ($value === null) {
					$adjusted[] = sprintf(
						$this->language->get('text_default_used'),
						$this->language->get($label),
						$this->formatNumber($default)
					);
					$value = $default;
				}

				$values[$field] = $this->formatNumber($value);
			}

			$max_quantity = trim((string)$values['shipping_frenet_max_unit_quantity']);

			if ($max_quantity !== '' && (!ctype_digit($max_quantity) || (int)$max_quantity < 1)) {
				$adjusted[] = sprintf(
					$this->language->get('text_integer_default_used'),
					$this->language->get('entry_max_unit_quantity'),
					FrenetConfig::MAX_UNIT_QUANTITY_DEFAULT
				);
			}

			$values['shipping_frenet_max_unit_quantity'] = ctype_digit($max_quantity) && (int)$max_quantity > 0
				? (int)$max_quantity
				: FrenetConfig::MAX_UNIT_QUANTITY_DEFAULT;

			if (
				!empty($values['shipping_frenet_package_split'])
				&& (float)$values['shipping_frenet_package_max_weight'] > FrenetConfig::CORREIOS_MAX_WEIGHT
			) {
				$adjusted[] = sprintf(
					$this->language->get('text_package_over_correios'),
					$this->formatNumber(FrenetConfig::CORREIOS_MAX_WEIGHT)
				);
			}

			$virtual_fee = FrenetConfig::parsePositive($values['shipping_frenet_virtual_fee_amount']);

			$values['shipping_frenet_virtual_fee'] = (int)!empty($values['shipping_frenet_virtual_fee']);
			$values['shipping_frenet_virtual_fee_amount'] = $virtual_fee !== null
				? $this->formatNumber($virtual_fee)
				: '';
			$values['shipping_frenet_virtual_fee_name'] = trim((string)$values['shipping_frenet_virtual_fee_name']);

			$this->model_setting_setting->editSetting('shipping_frenet', $values);

			if ($values['shipping_frenet_virtual_fee'] && $this->installTotal()) {
				$adjusted[] = $this->language->get('text_total_installed');
			}

			$virtual_payment_warning = $values['shipping_frenet_virtual_fee'] ? $this->getVirtualPaymentWarning() : '';

			if ($virtual_payment_warning !== '') {
				$adjusted[] = $virtual_payment_warning;
			}

			$this->session->data['success'] = implode(
				' ',
				array_merge([$this->language->get('text_success')], $adjusted)
			);

			$this->response->redirect($this->url->link(
				'marketplace/extension',
				'user_token=' . $this->session->data['user_token'] . '&type=shipping',
				true
			));
		}

		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['error_token'] = $this->error['token'] ?? '';
		$data['error_postcode'] = $this->error['postcode'] ?? '';
		$data['error_simulator_limit'] = $this->error['simulator_limit'] ?? '';
		$data['error_virtual_fee_amount'] = $this->error['virtual_fee_amount'] ?? '';

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link(
				'marketplace/extension',
				'user_token=' . $this->session->data['user_token'] . '&type=shipping',
				true
			)
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link(
				'extension/shipping/frenet',
				'user_token=' . $this->session->data['user_token'],
				true
			)
		];

		$data['action'] = $this->url->link(
			'extension/shipping/frenet',
			'user_token=' . $this->session->data['user_token'],
			true
		);

		$data['cancel'] = $this->url->link(
			'marketplace/extension',
			'user_token=' . $this->session->data['user_token'] . '&type=shipping',
			true
		);

		$data['token_saved'] = $saved_token !== '';
		$data['panel_url'] = self::PANEL_URL;
		$data['text_version'] = sprintf($this->language->get('text_version'), Module::VERSION);

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (self::FIELDS as $field) {
				$data[$field] = $this->request->post[$field] ?? '';
			}
		} else {
			foreach (self::FIELDS as $field) {
				$data[$field] = $this->config->get($field);
			}

			$frenet_config = new FrenetConfig($this->config);

			$data['shipping_frenet_delivery_time'] = $frenet_config->isDeliveryTimeShown();
			$data['shipping_frenet_additional_days'] = $frenet_config->getAdditionalDays();
			$data['shipping_frenet_simulator'] = $frenet_config->isSimulatorEnabled();
			$data['shipping_frenet_simulator_limit'] = $frenet_config->getSimulatorLimit();
			$data['shipping_frenet_timeout'] = $frenet_config->getTimeout();
			$data['shipping_frenet_attempts'] = $frenet_config->getAttempts();
			$data['shipping_frenet_minimum_height'] = $this->formatNumber($frenet_config->getMinimumHeight());
			$data['shipping_frenet_minimum_width'] = $this->formatNumber($frenet_config->getMinimumWidth());
			$data['shipping_frenet_minimum_length'] = $this->formatNumber($frenet_config->getMinimumLength());
			$data['shipping_frenet_default_weight'] = $this->formatNumber($frenet_config->getDefaultWeight());
			$data['shipping_frenet_package_split'] = $frenet_config->isPackageSplitEnabled();
			$data['shipping_frenet_package_max_weight'] = $this->formatNumber($frenet_config->getPackageMaxWeight());
			$data['shipping_frenet_max_unit_quantity'] = $frenet_config->getMaxUnitQuantity();
			$data['shipping_frenet_virtual_fee_name'] = $frenet_config->getVirtualFeeName();

			$virtual_fee = FrenetConfig::parsePositive($this->config->get('shipping_frenet_virtual_fee_amount'));

			$data['shipping_frenet_virtual_fee_amount'] = $virtual_fee !== null
				? $this->formatAmount($virtual_fee)
				: '';
		}

		$data['max_unit_quantity_default'] = FrenetConfig::MAX_UNIT_QUANTITY_DEFAULT;
		$data['timeout_min'] = FrenetConfig::TIMEOUT_MIN;
		$data['timeout_max'] = FrenetConfig::TIMEOUT_MAX;
		$data['attempts_min'] = FrenetConfig::ATTEMPTS_MIN;
		$data['attempts_max'] = FrenetConfig::ATTEMPTS_MAX;

		$this->load->model('localisation/weight_class');

		$data['weight_classes'] = $this->model_localisation_weight_class->getWeightClasses();

		if (!$data['shipping_frenet_weight_class_id']) {
			$data['shipping_frenet_weight_class_id'] = $this->findClassId(
				$data['weight_classes'],
				'weight_class_id',
				'kg'
			);
		}

		$this->load->model('localisation/length_class');

		$data['length_classes'] = $this->model_localisation_length_class->getLengthClasses();

		if (!$data['shipping_frenet_length_class_id']) {
			$data['shipping_frenet_length_class_id'] = $this->findClassId(
				$data['length_classes'],
				'length_class_id',
				'cm'
			);
		}

		$this->load->model('localisation/tax_class');

		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

		$this->load->model('localisation/geo_zone');

		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$saved_geo_zone_id = (int)$this->config->get('shipping_frenet_geo_zone_id');

		$geo_zone_ids = array_map('intval', array_column($data['geo_zones'], 'geo_zone_id'));

		$data['geo_zone_missing'] = $saved_geo_zone_id && !in_array($saved_geo_zone_id, $geo_zone_ids, true);

		$data['virtual_payment_warning'] = !empty($data['shipping_frenet_virtual_fee'])
			? $this->getVirtualPaymentWarning()
			: '';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->config->set('template_cache', false);

		$this->response->setOutput($this->load->view('extension/shipping/frenet', $data));
	}

	public function install(): void {
		$this->installFeatures();
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach (array_keys(self::EVENTS) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}

		$this->load->model('setting/extension');

		$this->model_setting_extension->uninstall('total', self::TOTAL_CODE);

		$this->load->model('extension/shipping/frenet');

		$this->model_extension_shipping_frenet->removePermissions('extension/total/' . self::TOTAL_CODE);
		$this->model_extension_shipping_frenet->dropSimulatorTable();
		$this->model_extension_shipping_frenet->dropTrackingTable();
	}

	/**
	 * Adds the saved tracking code and link to the order, as the admin/model/sale/order/getOrder/after event.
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
	 * Adds the Frenet tracking panel to an order with shipping or a saved code, as the order_info/after event.
	 *
	 * @param string $route
	 * @param array<string, mixed> $data
	 * @param string $output
	 * @return void
	 */
	public function addTrackingPanel(&$route = '', &$data = [], &$output = ''): void {
		$order_id = (int)($data['order_id'] ?? 0);
		$marker = $order_id ? strpos($output, self::HISTORY_MARKER) : false;
		$position = $marker !== false ? strrpos(substr($output, 0, $marker), self::PANEL_START) : false;

		if ($position === false) {
			return;
		}

		$tracking = $this->findTracking($order_id);

		if (trim((string)($data['shipping_method'] ?? '')) === '' && !$tracking) {
			return;
		}

		$panel = $this->renderTrackingPanel($order_id, $tracking, $data);

		$output = substr_replace($output, $panel, $position, 0);
	}

	/**
	 * Saves the tracking code and link of the order, as the event before the sale/order/frenet_tracking route.
	 *
	 * @param string $route
	 * @param array<string, mixed> $data
	 * @return bool
	 */
	public function saveTracking(&$route = '', &$data = []): bool {
		$this->load->language('extension/shipping/frenet');

		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$code = Tracking::fromPost($this->request->post[Tracking::CODE] ?? '');
		$url = Tracking::fromPost($this->request->post[Tracking::URL] ?? '');

		$json = [];

		if (
			$this->request->server['REQUEST_METHOD'] != 'POST'
			|| !$this->user->hasPermission('modify', self::ORDER_ROUTE)
		) {
			$json['error']['warning'] = $this->language->get('error_tracking_permission');
		}

		$this->load->model('sale/order');

		$order_info = $json ? [] : $this->model_sale_order->getOrder($order_id);

		if (!$json && !$order_info) {
			$json['error']['warning'] = $this->language->get('error_tracking_order');
		}

		foreach ($json ? [] : Tracking::validate($code, $url) as $field => $key) {
			$json['error'][$field] = sprintf(
				$this->language->get($key),
				$field === 'code' ? Tracking::CODE_MAX_LENGTH : Tracking::URL_MAX_LENGTH
			);
		}

		if (!$json) {
			try {
				$this->createTrackingStore()->save($order_id, $code, $url);

				$success_key = $code !== '' ? 'text_tracking_saved' : 'text_tracking_removed';

				$json = [
					'success'         => $this->language->get($success_key),
					'comment'         => $this->getTrackingComment($code, $url, (string)$order_info['language_code']),
					'order_status_id' => (int)$order_info['order_status_id']
				];
			} catch (\Throwable $exception) {
				$this->createLog()->error(
					'Tracking of order ' . $order_id . ' could not be saved: ' . $exception->getMessage()
				);

				$json['error']['warning'] = $this->language->get('error_tracking_save');
			}
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_tracking_warning');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput((string)json_encode($json));

		return true;
	}

	private function validate(string $saved_token): bool {
		if (!$this->user->hasPermission('modify', 'extension/shipping/frenet')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		if (Postcode::format((string)($this->request->post['shipping_frenet_postcode'] ?? '')) === null) {
			$this->error['postcode'] = $this->language->get('error_postcode');
		}

		$simulator_limit = trim((string)($this->request->post['shipping_frenet_simulator_limit'] ?? ''));

		if ($simulator_limit !== '' && !ctype_digit($simulator_limit)) {
			$this->error['simulator_limit'] = $this->language->get('error_simulator_limit_value');
		}

		$virtual_fee_amount = trim((string)($this->request->post['shipping_frenet_virtual_fee_amount'] ?? ''));

		if (
			(!empty($this->request->post['shipping_frenet_virtual_fee']) || $virtual_fee_amount !== '')
			&& FrenetConfig::parsePositive($virtual_fee_amount) === null
		) {
			$this->error['virtual_fee_amount'] = $this->language->get('error_virtual_fee_amount');
		}

		if (
			!empty($this->request->post['shipping_frenet_status'])
			&& $saved_token === ''
			&& trim((string)($this->request->post['shipping_frenet_token'] ?? '')) === ''
		) {
			$this->error['token'] = $this->language->get('error_token');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return bool
	 */
	private function removeLegacySettings(array $settings): bool {
		$legacy = array_intersect_key($settings, array_flip(self::LEGACY_KEYS));

		if (!$legacy) {
			return false;
		}

		$this->model_setting_setting->editSetting('shipping_frenet', array_diff_key($settings, $legacy));

		return true;
	}

	private function installFeatures(): void {
		$this->addEvents();

		$this->load->model('extension/shipping/frenet');

		$this->model_extension_shipping_frenet->createSimulatorTable();
		$this->model_extension_shipping_frenet->createTrackingTable();
	}

	/**
	 * @param int $order_id
	 * @param array<string, string> $tracking
	 * @param array<string, mixed> $order_data
	 * @return string
	 */
	private function renderTrackingPanel(int $order_id, array $tracking, array $order_data): string {
		$this->load->language('extension/shipping/frenet');

		$user_token = (string)($this->session->data['user_token'] ?? '');

		$data['frenet_tracking_code'] = $tracking[Tracking::CODE] ?? '';
		$data['frenet_tracking_url'] = $tracking[Tracking::URL] ?? '';
		$data['tracking_code_max_length'] = Tracking::CODE_MAX_LENGTH;
		$data['tracking_url_max_length'] = Tracking::URL_MAX_LENGTH;
		$data['tracking_can_modify'] = $this->user->hasPermission('modify', self::ORDER_ROUTE);
		$order_query = 'user_token=' . $user_token . '&order_id=' . $order_id;

		$data['tracking_action'] = str_replace(
			'&amp;',
			'&',
			$this->url->link(self::TRACKING_ROUTE, $order_query, true)
		);
		$data['tracking_history'] = str_replace(
			'&amp;',
			'&',
			$this->url->link(self::ORDER_ROUTE . '/history', $order_query, true)
		);
		$data['tracking_api'] = (string)($order_data['catalog'] ?? '') . 'index.php?route=api/order/history'
			. '&api_token=' . rawurlencode((string)($order_data['api_token'] ?? ''))
			. '&store_id=' . (int)($order_data['store_id'] ?? 0)
			. '&order_id=' . $order_id;

		$template_cache = $this->config->get('template_cache');

		$this->config->set('template_cache', false);

		$panel = $this->load->view('extension/shipping/frenet_tracking', $data);

		$this->config->set('template_cache', $template_cache);

		return $panel;
	}

	/**
	 * Comment of the order history for the saved code and link, or for their removal, in the language of the order.
	 *
	 * @param string $code
	 * @param string $url
	 * @param string $language_code
	 * @return string
	 */
	private function getTrackingComment(string $code, string $url, string $language_code): string {
		$language = new \Language($language_code);
		$language->load('extension/shipping/frenet');

		if ($code === '') {
			return $language->get('text_tracking_comment_removed');
		}

		$comment = sprintf($language->get('text_tracking_comment'), $code);

		if ($url !== '') {
			$comment .= "\n" . sprintf($language->get('text_tracking_comment_url'), $url);
		}

		return $comment;
	}

	/**
	 * Saved code and link of the order, empty when they cannot be read, so the order screens keep working.
	 *
	 * @param int $order_id
	 * @return array<string, string>
	 */
	private function findTracking(int $order_id): array {
		try {
			return $this->createTrackingStore()->find($order_id);
		} catch (\Throwable $exception) {
			$this->createLog()->error(
				'Tracking of order ' . $order_id . ' could not be read: ' . $exception->getMessage()
			);

			return [];
		}
	}

	private function createTrackingStore(): TrackingStore {
		return new TrackingStore($this->db, DB_PREFIX);
	}

	private function createLog(): FrenetLog {
		return new FrenetLog(new \Log(FrenetLog::FILENAME), (new FrenetConfig($this->config))->isDebug());
	}

	/**
	 * Installs the Frenet order total, which charges the fee on carts the core sends to checkout without shipping.
	 *
	 * @return bool
	 */
	private function installTotal(): bool {
		$this->load->model('setting/extension');

		if (in_array(self::TOTAL_CODE, $this->model_setting_extension->getInstalled('total'), true)) {
			return false;
		}

		$this->model_setting_extension->install('total', self::TOTAL_CODE);

		$this->load->model('user/user_group');

		$this->model_user_user_group->addPermission(
			$this->user->getGroupId(),
			'access',
			'extension/total/' . self::TOTAL_CODE
		);
		$this->model_user_user_group->addPermission(
			$this->user->getGroupId(),
			'modify',
			'extension/total/' . self::TOTAL_CODE
		);

		$this->load->controller('extension/total/' . self::TOTAL_CODE . '/install');

		return true;
	}

	/**
	 * Warning that no enabled payment method takes the orders without shipping that pay the fee, or an empty string.
	 *
	 * @return string
	 */
	private function getVirtualPaymentWarning(): string {
		$this->load->model('extension/shipping/frenet');

		return VirtualPayment::getWarning(
			$this->model_extension_shipping_frenet->getEnabledPayments(),
			$this->language->get('text_virtual_payment'),
			$this->language->get('text_virtual_payment_enabled')
		);
	}

	private function addEvents(): void {
		$this->load->model('setting/event');

		$codes = array_column($this->model_setting_event->getEvents(), 'code');

		foreach (self::EVENTS as $code => [$trigger, $action]) {
			if (!in_array($code, $codes, true)) {
				$this->model_setting_event->addEvent($code, $trigger, $action);
			}
		}
	}

	private function formatNumber(float $value): string {
		return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
	}

	/**
	 * Money typed in the admin with at least two decimals and the decimal point of the admin language, such as 4,90.
	 *
	 * @param float $value
	 * @return string
	 */
	private function formatAmount(float $value): string {
		$decimals = strlen((string)substr((string)strrchr($this->formatNumber($value), '.'), 1));

		return number_format($value, max(2, $decimals), (string)$this->language->get('decimal_point'), '');
	}

	/**
	 * @param array<int, array<string, mixed>> $classes
	 * @param string $id_key
	 * @param string $unit
	 * @return int
	 */
	private function findClassId(array $classes, string $id_key, string $unit): int {
		foreach ($classes as $class) {
			if (strtolower(trim($class['unit'])) === $unit) {
				return (int)$class[$id_key];
			}
		}

		return 0;
	}
}
