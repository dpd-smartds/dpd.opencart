<?php
error_reporting(E_ALL);

ini_set('display_errors', 1);
ini_set('default_socket_timeout', 600);

$_SERVER['SERVER_PORT'] = null;

#Rq
require_once(__DIR__ . '/config.php');
require_once(DIR_SYSTEM . 'startup.php');
require DIR_SYSTEM . 'dpd/src/autoload.php';

#connect
$db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);


#params
$shipping_dpd_russian_number = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_russian_number'");
$shipping_dpd_russian_auth = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_russian_auth'");
$shipping_dpd_russian_currency = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_russian_currency'");
$shipping_dpd_test = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_test'");
$shipping_dpd_status_stock = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_status_stock'");
$shipping_dpd_status_ways = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_status_ways'");
$shipping_dpd_status_point_issue = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_status_point_issue'");
$shipping_dpd_status_ready_c_door = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_status_ready_c_door'");
$shipping_dpd_status_over_c_door = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_status_over_c_door'");
$shipping_dpd_status_issued_recipient = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_status_issued_recipient'");
$shipping_dpd_status_problem = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_status_problem'");
$shipping_dpd_status_refused = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_status_refused'");
$shipping_dpd_track_status_dpd = $db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE `key` = 'shipping_dpd_track_status_dpd'");


#opt
$options = array(
	'KLIENT_NUMBER'  	 => $shipping_dpd_russian_number->row['value'],
	'KLIENT_KEY'     	 => $shipping_dpd_russian_auth->row['value'],
	'KLIENT_CURRENCY' 	 => $shipping_dpd_russian_currency->row['value'],
	'IS_TEST'        	 => $shipping_dpd_test->row['value'] ? true : false,
    'STATUS_ORDER_CHECK' => 1,
    
    'DB' => [
        'DSN'      => 'mysql:host=' . DB_HOSTNAME . ';dbname=' . DB_DATABASE,
		'USERNAME' => DB_USERNAME,
		'PASSWORD' => DB_PASSWORD,
		'DRIVER'   => null,
		'PDO'      => null,
    ],
);

# + cnf
$config = new \Ipol\DPD\Config\Config($options);

// устанавливаем позицию импорта
$config->set('LOAD_EXTERNAL_DATA_STEP', 'LOAD_LOCATION_ALL');
$config->set('LOAD_EXTERNAL_DATA_POSITION', 0);

$loader = \Ipol\DPD\Agents::loadExternalData($config);

// выводим на чем остановились (можно записать куда-то и потом начать с этого же места)
echo $config->get('LOAD_EXTERNAL_DATA_STEP'), PHP_EOL;
echo $config->get('LOAD_EXTERNAL_DATA_POSITION'), PHP_EOL;