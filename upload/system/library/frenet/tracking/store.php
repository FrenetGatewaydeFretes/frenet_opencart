<?php
declare(strict_types=1);

namespace Frenet\Tracking;

use Frenet\Tracking;

/**
 * Keeps the tracking code and link of each order in a table of its own, apart from the order table of the core.
 */
final class Store {
	/**
	 * @var string
	 */
	public const TABLE = 'frenet_order';

	/**
	 * @var \DB
	 */
	private $db;

	/**
	 * @var string
	 */
	private $prefix;

	/**
	 * @var string
	 */
	private $table;

	/**
	 * @param \DB $db
	 * @param string $prefix
	 */
	public function __construct(\DB $db, string $prefix) {
		$this->db = $db;
		$this->prefix = $prefix;
		$this->table = '`' . $prefix . self::TABLE . '`';
	}

	/**
	 * Creates the table of the tracking code and link of the orders, keeping the rows it already has.
	 *
	 * @param \DB $db
	 * @param string $prefix
	 * @return void
	 */
	public static function createTable(\DB $db, string $prefix): void {
		$db->query(
			"CREATE TABLE IF NOT EXISTS `" . $prefix . self::TABLE . "` (`order_id` INT(11) NOT NULL,"
				. " `" . Tracking::CODE . "` VARCHAR(" . Tracking::CODE_MAX_LENGTH . ") NOT NULL,"
				. " `" . Tracking::URL . "` VARCHAR(" . Tracking::URL_MAX_LENGTH . ") NOT NULL DEFAULT '',"
				. " `date_modified` DATETIME NOT NULL, PRIMARY KEY (`order_id`)) ENGINE=InnoDB"
		);
	}

	/**
	 * @param \DB $db
	 * @param string $prefix
	 * @return void
	 */
	public static function dropTable(\DB $db, string $prefix): void {
		$db->query("DROP TABLE IF EXISTS `" . $prefix . self::TABLE . "`");
	}

	/**
	 * Saved code and link of the order, empty without a code; creates the table if an update came before the admin ran.
	 *
	 * @param int $order_id
	 * @return array<string, string>
	 * @throws \Throwable
	 */
	public function find(int $order_id): array {
		if ($order_id < 1) {
			return [];
		}

		try {
			$row = $this->read($order_id);
		} catch (\Throwable $exception) {
			$this->createAfter($exception);

			$row = $this->read($order_id);
		}

		if (!$row || (string)$row[Tracking::CODE] === '') {
			return [];
		}

		return [
			Tracking::CODE => (string)$row[Tracking::CODE],
			Tracking::URL  => (string)$row[Tracking::URL]
		];
	}

	/**
	 * Saves the code and link of the order, or removes both when the code is empty.
	 *
	 * @param int $order_id
	 * @param string $code
	 * @param string $url
	 * @return void
	 * @throws \Throwable
	 */
	public function save(int $order_id, string $code, string $url): void {
		try {
			$this->write($order_id, $code, $url);
		} catch (\Throwable $exception) {
			$this->createAfter($exception);
			$this->write($order_id, $code, $url);
		}
	}

	/**
	 * @param int $order_id
	 * @return array<string, mixed>
	 */
	private function read(int $order_id): array {
		return $this->db->query(
			"SELECT `" . Tracking::CODE . "`, `" . Tracking::URL . "` FROM " . $this->table
				. " WHERE `order_id` = '" . $order_id . "'"
		)->row;
	}

	/**
	 * @param int $order_id
	 * @param string $code
	 * @param string $url
	 * @return void
	 */
	private function write(int $order_id, string $code, string $url): void {
		if ($code === '') {
			$this->db->query("DELETE FROM " . $this->table . " WHERE `order_id` = '" . $order_id . "'");

			return;
		}

		$values = "`" . Tracking::CODE . "` = '" . $this->db->escape($code) . "',"
			. " `" . Tracking::URL . "` = '" . $this->db->escape($url) . "',"
			. " `date_modified` = NOW()";

		$this->db->query(
			"INSERT INTO " . $this->table . " SET `order_id` = '" . $order_id . "', " . $values
				. " ON DUPLICATE KEY UPDATE " . $values
		);
	}

	/**
	 * Creates the table after a failed query, throwing the failure of the query when the table cannot be created.
	 *
	 * @param \Throwable $exception
	 * @return void
	 * @throws \Throwable
	 */
	private function createAfter(\Throwable $exception): void {
		try {
			self::createTable($this->db, $this->prefix);
		} catch (\Throwable $ignored) {
			throw $exception;
		}
	}
}
