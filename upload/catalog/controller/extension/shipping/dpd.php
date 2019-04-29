<?php
class ControllerExtensionShippingDpd extends Controller {
	
	# Подключение
	public function getOpencartConfig (){
		require DIR_SYSTEM . 'dpd/src/autoload.php';
		 
		$options = array(
			'KLIENT_NUMBER'   => $this->config->get('shipping_dpd_russian_number'),
			'KLIENT_KEY'      => $this->config->get('shipping_dpd_russian_auth'),
			'KLIENT_CURRENCY' => $this->config->get('shipping_dpd_russian_currency'),
			'API_DEF_COUNTRY' => $this->config->get('shipping_dpd_account_default') ? $this->config->get('shipping_dpd_account_default') : 'RU',
			'IS_TEST'         => $this->config->get('shipping_dpd_test') ? true : false,
			'KLIENT_NUMBER_KZ' => $this->config->get('shipping_dpd_kazahstan_number'),
			'KLIENT_KEY_KZ'   => $this->config->get('shipping_dpd_kazahstan_auth'),
			'KLIENT_CURRENCY_KZ' => $this->config->get('shipping_dpd_kazahstan_currency'),
			'KLIENT_NUMBER_BY' => $this->config->get('shipping_dpd_belarus_number'),
			'KLIENT_KEY_BY'   => $this->config->get('shipping_dpd_belarus_auth'),
			'KLIENT_CURRENCY_BY' => $this->config->get('shipping_dpd_belarus_currency'),
		);
		

		$options = array_merge($options, [
			'DB' => [
				'DSN'      => 'mysql:host=' . DB_HOSTNAME . ';dbname=' . DB_DATABASE,
				'USERNAME' => DB_USERNAME,
				'PASSWORD' => DB_PASSWORD,
				'DRIVER'   => null,
				'PDO'      => null,
			]
		]);
		
		$config  = new \Ipol\DPD\Config\Config($options);
		
		return $config;
	}
	
	public function autocomplete() {
		$json = array();

		if (isset($this->request->get['filter_name'])) {
			
			$config = $this->getOpencartConfig();
			$table   = \Ipol\DPD\DB\Connection::getInstance($config)->getTable('location');
			
			$results = $table->find([
				'where' => 'CITY_NAME LIKE :name',
				'limit' => '0,5',
				'order'	=> 'IS_CITY DESC,COUNTRY_NAME DESC',
				'bind'  => [
					'name' => '%' . mb_strtolower($this->request->get['filter_name']) . '%'
				]
			])->fetchAll();

			foreach ($results as $result) {
				
				if($result['CITY_ABBR'] == 'Город'){
					$result['CITY_ABBR'] = 'г.';
				}else{
					$result['CITY_ABBR'] = $result['CITY_ABBR'] . '.';
				}
				
				$json[] = array(
					'city_id' => $result['CITY_ID'],
					'value'   => $result['CITY_NAME'],
					'name'    => strip_tags(html_entity_decode($result['ORIG_NAME'], ENT_QUOTES, 'UTF-8'))
				);
			}
		}

		$sort_order = array();

		foreach ($json as $key => $value) {
			$sort_order[$key] = $value['name'];
		}

		array_multisort($sort_order, SORT_ASC, $json);

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
	
	public function save(){
		if(isset($this->request->post['city_id'])){
			$this->session->data['dpd']['city_id'] = $this->request->post['city_id'];
		}
		
		if(isset($this->request->post['address_off'])){
			unset($this->session->data['dpd']['address']);
			unset($this->session->data['dpd']['id']);
		}
		
		if(isset($this->request->post['address'])){
			$this->session->data['dpd']['address'] = $this->request->post['address'];
		}
		
		if(isset($this->request->post['id'])){
			$this->session->data['dpd']['id'] = $this->request->post['id'];
		}
	}
	
	# Проверка оплат
	public function checkPayment(){
		$json = array();
		
		$this->load->model('extension/shipping/dpd');
		
		if(isset($this->session->data['guest'])){
			$personeTypeId = $this->session->data['guest']['customer_group_id'];
		}elseif(isset($this->session->data['customer_id'])){
			$personeTypeId = $this->model_extension_shipping_dpd->selectCustomerGroup($this->session->data['customer_id']);
		}else{
			$personeTypeId = $this->config->get('config_customer_group_id');
		}
		
		if($this->config->get('shipping_dpd_comission_for_product_'.$personeTypeId) && $this->config->get('shipping_dpd_bind_payment_' . $personeTypeId)){
			if(isset($this->request->post['payment_method'])){
				if($this->session->data['payment_method']['code'] !== $this->request->post['payment_method']){
					foreach($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId) as $mthd){
						if($mthd == $this->session->data['payment_method']['code']){
							$before = true;
						}
						
						if($mthd == $this->request->post['payment_method']){
							$after = true;
						}
						
					}
					
					if(!isset($before) or !isset($after)){
						$this->session->data['payment_method']['code'] = $this->request->post['payment_method'];
						$json['success'] = 'yes';
						$json['test'] = $this->session->data['shipping_method']['code'];
					}
				}
			}
		}
		
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
		
	}
	
	public function getTerminals(){
		$json = array();
		$this->load->model('extension/shipping/dpd');
		
		require DIR_SYSTEM . 'dpd/src/autoload.php';
		
		error_reporting(E_ALL);

		ini_set('display_errors', 1);
		
		if(isset($this->session->data['guest'])){
			$personeTypeId = $this->session->data['guest']['customer_group_id'];
		}elseif(isset($this->session->data['customer_id'])){
			$personeTypeId = $this->model_extension_shipping_dpd->selectCustomerGroup($this->session->data['customer_id']);
		}else{
			$personeTypeId = $this->config->get('config_customer_group_id');
		}
		
		// Платёжная система
		if($this->config->get('shipping_dpd_comission_for_product_'.$personeTypeId)){
			if($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId)){
				if(is_array($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId))){
					$i = 1;
					foreach($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId) as $key => $mthd){	
						$COMMISSION_NPP_PAYMENT[$personeTypeId][$i] = array(
						$mthd
						);
						$i++;
					}
				}else{
					if($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId)){
						$COMMISSION_NPP_PAYMENT[$personeTypeId][] = array(
							$this->config->get('shipping_dpd_bind_payment_' . $personeTypeId),
						);
					}
				}
			}
		}else{
			$COMMISSION_NPP_PAYMENT[$personeTypeId][] = array();
		}
		
		if($this->config->get('shipping_dpd_comission_for_collection_'.$personeTypeId)){
			$COMMISSION_NPP_CHECK = [
				$personeTypeId => $this->config->get('shipping_dpd_comission_for_collection_'.$personeTypeId) ? true : false,
			];
		}else{
			$COMMISSION_NPP_CHECK = [];
		}
		
		if($this->config->get('shipping_dpd_comission_for_product_'.$personeTypeId)){
			$COMMISSION_NPP_PERCENT = [
				$personeTypeId => $this->config->get('shipping_dpd_comission_for_product_'.$personeTypeId),
			];
		}else{
			$COMMISSION_NPP_PERCENT = [];
		}
		
		if($this->config->get('shipping_dpd_min_sum_comission_'.$personeTypeId)){
			$COMMISSION_NPP_MINSUM = [
				$personeTypeId => $this->config->get('shipping_dpd_min_sum_comission_'.$personeTypeId),
			];
		}else{
			$COMMISSION_NPP_MINSUM = [];
		}
		
		if($this->config->get('shipping_dpd_not_payment_'.$personeTypeId)){
			$COMMISSION_NPP_DEFAULT = [
				$personeTypeId => $this->config->get('shipping_dpd_not_payment_'.$personeTypeId),
			];
		}else{
			$COMMISSION_NPP_DEFAULT = [];
		}
		
		$options = array(
			'KLIENT_NUMBER'   				=> $this->config->get('shipping_dpd_russian_number'),
			'KLIENT_KEY'      				=> $this->config->get('shipping_dpd_russian_auth'),
			'KLIENT_CURRENCY' 				=> $this->config->get('shipping_dpd_russian_currency'),
			'API_DEF_COUNTRY' 				=> $this->config->get('shipping_dpd_account_default') ? $this->config->get('shipping_dpd_account_default') : 'RU',
			'IS_TEST'         				=> $this->config->get('shipping_dpd_test') ? true : false,
			'KLIENT_NUMBER_KZ' 				=> $this->config->get('shipping_dpd_kazahstan_number'),
			'KLIENT_KEY_KZ'  				=> $this->config->get('shipping_dpd_kazahstan_auth'),
			'KLIENT_CURRENCY_KZ' 			=> $this->config->get('shipping_dpd_kazahstan_currency'),
			'KLIENT_NUMBER_BY' 				=> $this->config->get('shipping_dpd_belarus_number'),
			'KLIENT_KEY_BY'   				=> $this->config->get('shipping_dpd_belarus_auth'),
			'KLIENT_CURRENCY_BY' 			=> $this->config->get('shipping_dpd_belarus_currency'),
			'WEIGHT' 						=> $this->config->get('shipping_dpd_weight'),
			'LENGTH'						=> $this->config->get('shipping_dpd_length'),
			'WIDTH'  						=> $this->config->get('shipping_dpd_width'),
			'HEIGHT' 						=> $this->config->get('shipping_dpd_height'),
			'TARIFF_OFF' 					=> $this->config->get('shipping_dpd_not_calculate'),
			'DEFAULT_TARIFF_CODE'			=> $this->config->get('shipping_dpd_tariff_default'),
			'DEFAULT_TARIFF_THRESHOLD'		=> $this->config->get('shipping_dpd_max_for_default'),
			'DECLARED_VALUE'				=> $this->config->get('shipping_dpd_cart_equally_product') ? true : false,
			'COMMISSION_NPP_CHECK'      	=> $COMMISSION_NPP_CHECK,
			'COMMISSION_NPP_PERCENT'      	=> $COMMISSION_NPP_PERCENT,
			'COMMISSION_NPP_MINSUM'      	=> $COMMISSION_NPP_MINSUM,
			'COMMISSION_NPP_PAYMENT'		=> $COMMISSION_NPP_PAYMENT,
			'COMMISSION_NPP_DEFAULT'		=> $COMMISSION_NPP_DEFAULT,
		);
		
		$options = array_merge($options, [
			'DB' => [
				'DSN'      => 'mysql:host=' . DB_HOSTNAME . ';dbname=' . DB_DATABASE,
				'USERNAME' => DB_USERNAME,
				'PASSWORD' => DB_PASSWORD,
				'DRIVER'   => null,
				'PDO'      => null,
			]
		]);
		
		$config  = new \Ipol\DPD\Config\Config($options);
		$shipment = new \Ipol\DPD\Shipment($config);
		
		if($this->config->get('shipping_dpd_departure_method')){
			$shipment->setSelfPickup(true);
			$params['SelfPickup'] = true;
		}else{
			$shipment->setSelfPickup(false);
			$params['SelfPickup'] = false;
		}
		
		$table   = \Ipol\DPD\DB\Connection::getInstance($config)->getTable('location');
		
		$sender = $table->find([
			'where' => 'CITY_ID = :city_id',
			'limit' => '0,1',
			'bind'  => [
				'city_id' => $this->config->get('shipping_dpd_city_id')
			]
		])->fetchAll();
		
		if(isset($this->session->data['dpd']['city_id'])){
			$receiver = $table->find([
				'where' => 'CITY_ID = :city_id',
				'limit' => '0,1',
				'bind'  => [
					'city_id' => $this->session->data['dpd']['city_id']
				]
			])->fetchAll();
		}else{
			$receiver = $table->find([
				'where' => 'CITY_NAME = :city_name',
				'limit' => '0,1',
				'bind'  => [
					'city_name' => $this->session->data['shipping_address']['city']
				]
			])->fetchAll();
		}
		
		// Указываем города отправления и назначения
		if(!empty($receiver)){
			$shipment->setReceiver($receiver[0]['COUNTRY_NAME'], $receiver[0]['REGION_NAME'], $receiver[0]['CITY_NAME']);
			$params['receiver'] = $receiver[0]['COUNTRY_NAME'] . $receiver[0]['REGION_NAME'] . $receiver[0]['CITY_NAME'];
		}else{
			$shipment->setReceiver('empty', 'empty', 'empty');
			$params['receiver'] = 'empty';
		}
		
		$shipment->setSender($sender[0]['COUNTRY_NAME'], $sender[0]['REGION_NAME'], $sender[0]['CITY_NAME']);
		$params['sender'] = $sender[0]['COUNTRY_NAME'] . $sender[0]['REGION_NAME'] . $sender[0]['CITY_NAME'];
		
		// Страховка
		if($this->config->get('shipping_dpd_cart_equally_product')){
			$shipment->setDeclaredValue(true);
		}
		
		$params['DeclaredValue'] = $shipment->getDeclaredValue();
		
		// Итоговая цена
		$productsPrice = 0;
		
		// список товаров входящих в отправку
		$products = $this->cart->getProducts();
				
		foreach ($products as $key => $product) {
			if($product['length'] > 0){
				$length = $product['length'];
			}else{
				$length = $this->config->get('shipping_dpd_length');
			}
					
			if($product['width'] > 0){
				$width = $product['width'];
			}else{
				$width = $this->config->get('shipping_dpd_width');
			}
					
			if($product['height'] > 0){
				$height = $product['height'];
			}else{
				$height = $this->config->get('shipping_dpd_height');
			}
					
			if($product['weight'] > 0){
				$weight = $product['weight'];
			}else{
				$weight = $this->config->get('shipping_dpd_weight');
			}
			
			$currency_price = $this->currency->format($this->tax->calculate($product['price'], 0, $this->config->get('config_tax')), $this->session->data['currency']);
			$price = preg_replace("/[^,.0-9]/", '', $currency_price);
					
			$data['products'][] = array(
				'NAME'     => $product['name'],
				'QUANTITY' => $product['quantity'], // кол-во
				'PRICE'    => $price, // стоимость за единицу
				'VAT_RATE' => 0, // ставка налога, процент или строка Без НДС
				'WEIGHT'   => $weight, // вес, граммы,
				'DIMENSIONS' => [
				'LENGTH' => $length, // длина, мм,
				'WIDTH'  => $width, // ширина, мм,
				'HEIGHT' => $height, // высота, мм,
				]
			);
			$productsPrice += ($price*$product['quantity']);
		}

		$shipment->setItems($data['products'], $productsPrice);

		$params['price'] = $shipment->getPrice();
		
		$params['Width'] =  $shipment->getWidth();
		$params['Height'] =  $shipment->getHeight();
		$params['Length'] =  $shipment->getLength();
		$params['Weight'] =  $shipment->getWeight();
		
		// Платёжная система
		$payment_dt = array();

		$total = $this->cart->getTotal();
		
		$this->load->model('setting/extension');

		$results_pay = $this->model_setting_extension->getExtensions('payment');

		$recurring = $this->cart->hasRecurringProducts();

		foreach ($results_pay as $result) {
			if ($this->config->get('payment_' . $result['code'] . '_status')) {
				$this->load->model('extension/payment/' . $result['code']);

				$method_pay = $this->{'model_extension_payment_' . $result['code']}->getMethod($this->session->data['payment_address'], $total);

				if ($method_pay) {
					if ($recurring) {
						if (property_exists($this->{'model_extension_payment_' . $result['code']}, 'recurringPayments') && $this->{'model_extension_payment_' . $result['code']}->recurringPayments()) {
							$payment_dt[$result['code']] = $method_pay;
						}
					} else {
						$payment_dt[$result['code']] = $method_pay;
					}
				}
			}
		}
		
		$sort_order_pay = array();

		foreach ($payment_dt as $key => $value) {
			$sort_order_pay[$key] = $value['sort_order'];
		}

		array_multisort($sort_order_pay, SORT_ASC, $payment_dt);
		
		$first_payment = array_shift($payment_dt);
		
		if(!isset($this->session->data['payment_method']['code'])){
			$this->session->data['payment_method']['code']  = $first_payment['code'];
		}
		
		if($this->config->get('shipping_dpd_comission_for_product_'.$personeTypeId)){
			if(isset($this->session->data['payment_method']['code'])){
				$payment_code = $this->session->data['payment_method']['code'];
				if($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId)){
					if(is_array($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId))){
						foreach($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId) as $mthd){
							if($mthd == $payment_code){
								$paySystemId = $payment_code;
								$shipment->setPaymentMethod($personeTypeId, $paySystemId);
							}
						}
					}else{
						if($this->config->get('shipping_dpd_bind_payment_' . $personeTypeId) == $payment_code){
							$paySystemId = $payment_code;
							$shipment->setPaymentMethod($personeTypeId, $paySystemId);
						}
					}
				}
			}
		}
		
		# Наложенный платёж
		$params['npp_payment'] = $shipment->isPaymentOnDelivery();
		
		$converter =  new \Ipol\DPD\Currency\Converter();
		// Получаем калькулятор
		$calc = $shipment->calculator();
		$calc->setCurrencyConverter($converter);
		
		$params['currencyTo'] = $options['KLIENT_CURRENCY'];
		$params['currencyFrom'] = $this->session->data['currency'];
		
		try{
			$params['SelfDelivery'] = true;
			$shipment->setSelfDelivery(true);
			$cache_terminal = 'dpd.shipping.calculateTerminal.' . md5(implode('', $params));
			if (! $json['tariffs']['pickup'] = $this->cache->get($cache_terminal)) {
				$json['tariffs']['pickup'] = $calc->calculate($params['currencyFrom']);
				$this->cache->set($cache_terminal, $json['tariffs']['pickup']);
			}
			
			$params['SelfDelivery'] = false;
			$shipment->setSelfDelivery(false);
			$cache_door = 'dpd.shipping.calculateDoor.' . md5(implode('', $params));
			if (! $json['tariffs']['courier'] = $this->cache->get($cache_door)) {
				$json['tariffs']['courier'] = $calc->calculate($params['currencyFrom']);
				$this->cache->set($cache_door, $json['tariffs']['courier']);
			}
			
			
			if($this->config->get('shipping_dpd_wait_address') != 0){
			$ogd = '|ОЖД_'.$this->config->get('shipping_dpd_wait_address').'|';
			}else{
				$ogd = '';
			}

			$json['terminals'] = \Ipol\DPD\DB\Connection::getInstance($config)->getTable('terminal')->findModels([
				'where' => 'LOCATION_ID = :location AND SERVICES LIKE :ogd',
				'bind'  => 
				[
				'location' => $shipment->getReceiver()['CITY_ID'],
				'ogd' => '%'.$ogd.'%'
				],

			]);

			$json['terminals'] = array_filter($json['terminals'], function($terminal) use ($shipment) {
				return $terminal->checkShipment($shipment);
			});
			
			$json['terminals'] = array_values($json['terminals']);
			
		} catch (\Exception $e) {
			$json['error'] = $e->getMessage();
		}
		
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
	
	public function checkStatus() {
		
		$config = $this->getOpencartConfig();
		
		#cheked orders
		try{
			$upload  = \Ipol\DPD\Agents::checkOrderStatus($config);
		} catch (\Exception $e) {
			echo $e->getMessage();
		}
		
		#get orders
		$table  = \Ipol\DPD\DB\Connection::getInstance($config)->getTable('order');
		$orders = $table->find()->fetchAll();
		
		foreach($orders as $order){
			$this->db->query("UPDATE " . DB_PREFIX . "dpd_order SET status_dpd = '" . $order['ORDER_STATUS'] . "', dpd_id = '" . $order['ORDER_NUM'] . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
			
			if($this->config->get('shipping_dpd_track_status_dpd')){
				if($order['ORDER_STATUS'] == 'OnTerminalPickup' && $this->config->get('shipping_dpd_status_stock') !== 'non'){
					$this->db->query("UPDATE " . DB_PREFIX . "order SET order_status_id = '" . $this->config->get('shipping_dpd_status_stock') . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
				}elseif($order['ORDER_STATUS'] == 'OnRoad' && $this->config->get('shipping_dpd_status_ways') !== 'non'){
					$this->db->query("UPDATE " . DB_PREFIX . "order SET order_status_id = '" . $this->config->get('shipping_dpd_status_ways') . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
				}elseif($order['ORDER_STATUS'] == 'OnTerminal' && $this->config->get('shipping_dpd_status_point_issue') !== 'non'){
					$this->db->query("UPDATE " . DB_PREFIX . "order SET order_status_id = '" . $this->config->get('shipping_dpd_status_point_issue') . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
				}elseif($order['ORDER_STATUS'] == 'OnTerminalDelivery' && $this->config->get('shipping_dpd_status_ready_c_door') !== 'non'){
					$this->db->query("UPDATE " . DB_PREFIX . "order SET order_status_id = '" . $this->config->get('shipping_dpd_status_ready_c_door') . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
				}elseif($order['ORDER_STATUS'] == 'Delivering' && $this->config->get('shipping_dpd_status_over_c_door') !== 'non'){
					$this->db->query("UPDATE " . DB_PREFIX . "order SET order_status_id = '" . $this->config->get('shipping_dpd_status_over_c_door') . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
				}elseif($order['ORDER_STATUS'] == 'Delivered' && $this->config->get('shipping_dpd_status_issued_recipient') !== 'non'){
					$this->db->query("UPDATE " . DB_PREFIX . "order SET order_status_id = '" . $this->config->get('shipping_dpd_status_issued_recipient') . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
				}elseif($order['ORDER_STATUS'] == 'Problem' && $this->config->get('shipping_dpd_status_problem') !== 'non'){
					$this->db->query("UPDATE " . DB_PREFIX . "order SET order_status_id = '" . $this->config->get('shipping_dpd_status_problem') . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
				}elseif($order['ORDER_STATUS'] == 'Canceled' && $this->config->get('shipping_dpd_status_refused') !== 'non'){
					$this->db->query("UPDATE " . DB_PREFIX . "order SET order_status_id = '" . $this->config->get('shipping_dpd_status_refused') . "' WHERE order_id = '" . $order['ORDER_ID'] . "'");
				}
			}
		}
	}
	
	public function import() {
		
		$config = $this->getOpencartConfig();
		
		// устанавливаем позицию импорта
		$config->set('LOAD_EXTERNAL_DATA_STEP', 'LOAD_LOCATION_ALL');
		$config->set('LOAD_EXTERNAL_DATA_POSITION', 0);

		try{
			$loader = \Ipol\DPD\Agents::loadExternalData($config);
		} catch (\Exception $e) {
			echo $e->getMessage();
		}
		
		if($config->get('LOAD_EXTERNAL_DATA_STEP') != 'LOAD_FINISH'){
			// выводим на чем остановились (можно записать куда-то и потом начать с этого же места)
			echo $config->get('LOAD_EXTERNAL_DATA_STEP'), PHP_EOL;
			print_r($config->get('LOAD_EXTERNAL_DATA_POSITION'));
		}
		
	}
}