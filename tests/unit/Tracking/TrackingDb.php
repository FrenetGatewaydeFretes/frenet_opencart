<?php
declare(strict_types=1);

namespace Frenet\Tests\Tracking;

/**
 * Answers the SQL of Frenet\Tracking\Store as MySQL would, keeping the rows of the tracking table in memory.
 */
final class TrackingDb extends \DB {
	/**
	 * @var array<int, array{frenet_tracking_code: string, frenet_tracking_url: string}>
	 */
	public $rows = [];

	/**
	 * @var bool
	 */
	public $table_exists = true;

	/**
	 * @var \Throwable|null
	 */
	public $failure;

	/**
	 * @var \Throwable|null
	 */
	public $create_failure;

	public function __construct() {
		parent::__construct([]);
	}

	/**
	 * @param string $sql
	 * @return \stdClass
	 */
	public function query($sql) {
		$this->queries[] = $sql;

		$rows = [];

		if (strpos($sql, 'CREATE TABLE IF NOT EXISTS `oc_frenet_order` (`order_id` INT(11) NOT NULL, `frenet_tracking_code` VARCHAR(50) NOT NULL, `frenet_tracking_url` VARCHAR(255) NOT NULL DEFAULT \'\', `date_modified` DATETIME NOT NULL, PRIMARY KEY (`order_id`))') === 0) {
			if ($this->create_failure) {
				throw $this->create_failure;
			}

			$this->table_exists = true;
		} elseif ($sql === 'DROP TABLE IF EXISTS `oc_frenet_order`') {
			$this->table_exists = false;
			$this->rows = [];
		} elseif ($this->failure) {
			throw $this->failure;
		} elseif (!$this->table_exists) {
			throw new \Exception("Error: Table 'opencart.oc_frenet_order' doesn't exist<br />Error No: 1146");
		} elseif (preg_match("/^SELECT `frenet_tracking_code`, `frenet_tracking_url` FROM `oc_frenet_order` WHERE `order_id` = '(\\d+)'$/", $sql, $match)) {
			$rows = isset($this->rows[(int)$match[1]]) ? [$this->rows[(int)$match[1]]] : [];
		} elseif (preg_match("/^DELETE FROM `oc_frenet_order` WHERE `order_id` = '(\\d+)'$/", $sql, $match)) {
			unset($this->rows[(int)$match[1]]);
		} elseif (preg_match("/^INSERT INTO `oc_frenet_order` SET `order_id` = '(\\d+)', (`frenet_tracking_code` = '((?:[^'\\\\]|\\\\.)*)', `frenet_tracking_url` = '((?:[^'\\\\]|\\\\.)*)', `date_modified` = NOW\\(\\)) ON DUPLICATE KEY UPDATE (.*)$/", $sql, $match)) {
			if ($match[5] !== $match[2]) {
				throw new \LogicException('The update does not set the inserted values: ' . $sql);
			}

			$this->rows[(int)$match[1]] = ['frenet_tracking_code' => stripslashes($match[3]), 'frenet_tracking_url' => stripslashes($match[4])];
		} else {
			throw new \LogicException('Unexpected SQL: ' . $sql);
		}

		$result = new \stdClass();
		$result->rows = $rows;
		$result->row = $rows[0] ?? [];
		$result->num_rows = count($rows);

		return $result;
	}
}
