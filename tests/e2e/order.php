<?php
declare(strict_types=1);

$application = ($_GET['app'] ?? '') === 'admin' ? 'admin' : 'catalog';

require __DIR__ . ($application === 'admin' ? '/admin/config.php' : '/config.php');
require_once DIR_SYSTEM . 'startup.php';

$registry = new Registry();
$config = new Config();
$config->set('config_language_id', 1);
$config->set('config_language', 'en-gb');
$registry->set('config', $config);

$db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);
$registry->set('db', $db);

$event = new Event($registry);
$registry->set('event', $event);
$registry->set('load', new Loader($registry));

header('Content-Type: application/json');

$action = (string)($_GET['action'] ?? 'order');

if ($action === 'allow_api_ip') {
	$ip = $db->escape((string)$_SERVER['REMOTE_ADDR']);

	$db->query("INSERT INTO `" . DB_PREFIX . "api_ip` (`api_id`, `ip`) SELECT `api_id`, '" . $ip . "' FROM `" . DB_PREFIX . "api` WHERE NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "api_ip` WHERE `ip` = '" . $ip . "')");

	echo json_encode(['ip' => $_SERVER['REMOTE_ADDR']]);

	exit;
}

if ($action === 'deny_api_ip') {
	$db->query("DELETE FROM `" . DB_PREFIX . "api_ip` WHERE `ip` = '" . $db->escape((string)$_SERVER['REMOTE_ADDR']) . "'");

	echo json_encode(['ip' => $_SERVER['REMOTE_ADDR']]);

	exit;
}

if ($action === 'fraud') {
	$processing = (int)json_decode((string)$db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `key` = 'config_processing_status'")->row['value'], true)[0];
	$denied = (int)$db->query("SELECT `order_status_id` FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` <> '" . $processing . "' ORDER BY `order_status_id` DESC LIMIT 1")->row['order_status_id'];
	$ip = $db->escape((string)$_SERVER['REMOTE_ADDR']);

	$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "fraud_ip` (`ip` varchar(40) NOT NULL, `date_added` datetime NOT NULL, PRIMARY KEY (`ip`))");
	$db->query("INSERT IGNORE INTO `" . DB_PREFIX . "fraud_ip` SET `ip` = '" . $ip . "', `date_added` = NOW()");
	$db->query("INSERT INTO `" . DB_PREFIX . "extension` SET `type` = 'fraud', `code` = 'ip'");
	$db->query("INSERT INTO `" . DB_PREFIX . "setting` (`store_id`, `code`, `key`, `value`, `serialized`) VALUES (0, 'fraud_ip', 'fraud_ip_status', '1', 0), (0, 'fraud_ip', 'fraud_ip_order_status_id', '" . $denied . "', 0)");
	$db->query("UPDATE `" . DB_PREFIX . "order` SET `order_status_id` = '" . $processing . "' WHERE `order_id` = '" . (int)($_GET['order_id'] ?? 0) . "'");

	echo json_encode(['processing' => $processing, 'denied' => $denied]);

	exit;
}

if ($action === 'user') {
	$name = preg_replace('/[^a-z0-9-]/', '', (string)($_GET['name'] ?? ''));
	$permission = ['access' => ['sale/order']];

	if (!empty($_GET['modify'])) {
		$permission['modify'] = ['sale/order'];
	}

	$db->query("INSERT INTO `" . DB_PREFIX . "user_group` SET `name` = '" . $name . "', `permission` = '" . $db->escape((string)json_encode($permission)) . "'");
	$db->query("INSERT INTO `" . DB_PREFIX . "user` SET `user_group_id` = '" . (int)$db->getLastId() . "', `username` = '" . $name . "', `salt` = 'e2e', `password` = SHA1(CONCAT('e2e', SHA1(CONCAT('e2e', SHA1('" . $name . "'))))), `firstname` = 'E2E', `lastname` = '" . $name . "', `email` = '" . $name . "@example.com', `image` = '', `code` = '', `ip` = '', `status` = '1', `date_added` = NOW()");

	echo json_encode(['username' => $name]);

	exit;
}

if ($action === 'shipping') {
	$db->query("UPDATE `" . DB_PREFIX . "order` SET `shipping_method` = '" . $db->escape((string)($_GET['method'] ?? '')) . "', `shipping_code` = '" . $db->escape((string)($_GET['code'] ?? '')) . "' WHERE `order_id` = '" . (int)($_GET['order_id'] ?? 0) . "'");

	echo json_encode(['order_id' => (int)($_GET['order_id'] ?? 0)]);

	exit;
}

if ($action === 'find') {
	$row = $db->query("SELECT MAX(`order_id`) AS `order_id` FROM `" . DB_PREFIX . "order` WHERE `email` = '" . $db->escape((string)($_GET['email'] ?? '')) . "' AND `order_status_id` > 0")->row;

	echo json_encode(['order_id' => (int)($row['order_id'] ?? 0)]);

	exit;
}

foreach ($db->query("SELECT * FROM `" . DB_PREFIX . "event` WHERE `status` = '1'")->rows as $row) {
	if (strpos($row['trigger'], $application . '/') === 0) {
		$event->register(substr($row['trigger'], strlen($application) + 1), new Action($row['action']));
	}
}

$order_id = (int)($_GET['order_id'] ?? 0);
$model = $application === 'admin' ? 'sale/order' : 'checkout/order';

$registry->get('load')->model($model);

$order = $registry->get('model_' . str_replace('/', '_', $model))->getOrder($order_id);
$table = (bool)$db->query("SHOW TABLES LIKE '" . DB_PREFIX . "frenet_order'")->num_rows;
$history = $db->query("SELECT `order_status_id`, `notify`, `comment` FROM `" . DB_PREFIX . "order_history` WHERE `order_id` = '" . $order_id . "' ORDER BY `order_history_id` DESC LIMIT 1")->row;

echo json_encode([
	'order'          => is_array($order) ? array_intersect_key($order, array_flip(['order_id', 'order_status_id', 'shipping_method', 'shipping_code', 'frenet_tracking_code', 'frenet_tracking_url'])) : $order,
	'keys'           => is_array($order) ? array_values(array_intersect(array_keys($order), ['frenet_tracking_code', 'frenet_tracking_url'])) : [],
	'last_history'   => $history,
	'affiliate_tracking' => $db->query("SELECT `tracking` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row['tracking'] ?? null,
	'table'          => $table,
	'row'            => $table && $db->query("SELECT 1 FROM `" . DB_PREFIX . "frenet_order` WHERE `order_id` = '" . $order_id . "'")->num_rows,
	'tracking_events' => (int)$db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "event` WHERE `code` LIKE 'frenet\\_tracking\\_%'")->row['total']
]);
