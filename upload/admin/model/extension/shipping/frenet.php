<?php
use Frenet\Simulator\RateLimit;
use Frenet\Tracking\Store as TrackingStore;

class ModelExtensionShippingFrenet extends Model {
	/**
	 * Creates the table where the simulator counts the quotes of each IP, keyed by the hash of the IP.
	 *
	 * @return void
	 */
	public function createSimulatorTable(): void {
		RateLimit::createTable($this->db, DB_PREFIX);
	}

	/**
	 * @return void
	 */
	public function dropSimulatorTable(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . RateLimit::TABLE . "`");
	}

	/**
	 * Creates the table of the tracking code and link of the orders, keeping the rows it already has.
	 *
	 * @return void
	 */
	public function createTrackingTable(): void {
		TrackingStore::createTable($this->db, DB_PREFIX);
	}

	/**
	 * @return void
	 */
	public function dropTrackingTable(): void {
		TrackingStore::dropTable($this->db, DB_PREFIX);
	}

	/**
	 * Names of checkout payment methods by code, in the admin language: installed, enabled and with a catalog model.
	 *
	 * @return array<string, string>
	 */
	public function getEnabledPayments(): array {
		$this->load->model('setting/extension');

		$payments = [];

		foreach ($this->model_setting_extension->getInstalled('payment') as $code) {
			if (
				!$this->config->get('payment_' . $code . '_status')
				|| !is_file(DIR_CATALOG . 'model/extension/payment/' . $code . '.php')
			) {
				continue;
			}

			$language = new Language((string)$this->config->get('config_admin_language'));
			$language->load('extension/payment/' . $code);

			$name = trim(strip_tags((string)$language->get('heading_title')));

			$payments[(string)$code] = $name !== '' && $name !== 'heading_title' ? $name : (string)$code;
		}

		return $payments;
	}

	/**
	 * Removes a route from the access and modify permissions of every user group, leaving groups without them intact.
	 *
	 * @param string $route
	 * @return void
	 */
	public function removePermissions(string $route): void {
		$user_groups = $this->db->query(
			"SELECT `user_group_id`, `permission` FROM `" . DB_PREFIX . "user_group`"
		)->rows;

		foreach ($user_groups as $user_group) {
			$permission = json_decode((string)$user_group['permission'], true);

			if (!is_array($permission)) {
				continue;
			}

			$changed = false;

			foreach (['access', 'modify'] as $type) {
				if (
					isset($permission[$type])
					&& is_array($permission[$type])
					&& in_array($route, $permission[$type], true)
				) {
					$permission[$type] = array_values(array_diff($permission[$type], [$route]));
					$changed = true;
				}
			}

			if ($changed) {
				$this->db->query(
					"UPDATE `" . DB_PREFIX . "user_group`"
						. " SET `permission` = '" . $this->db->escape((string)json_encode($permission)) . "'"
						. " WHERE `user_group_id` = '" . (int)$user_group['user_group_id'] . "'"
				);
			}
		}
	}
}
