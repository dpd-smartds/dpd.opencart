<?php
namespace Ipol\DPD\API\User;

use \Ipol\DPD\Config\ConfigInterface;
use \Ipol\DPD\Config\Config;

/**
 * Класс реализует доступ к метода API
 */
class User implements UserInterface
{
	/**
	 * @var array
	 */
	public static $classmap = array(
		'geography'      => '\\Ipol\\DPD\\API\\Service\\Geography',
		'geography_old'  => '\\Ipol\\DPD\\API\\Service\\GeographyOld',
		'calculator'     => '\\Ipol\\DPD\\API\\Service\\Calculator',
		'order'          => '\\Ipol\\DPD\\API\\Service\\Order',
		'label-print'    => '\\Ipol\\DPD\\API\\Service\\LabelPrint',
		'tracking'       => '\\Ipol\\DPD\\API\\Service\\Tracking',
		'tracking-order' => '\\Ipol\\DPD\\API\\Service\\TrackingOrder',
		'event-tracking' => '\\Ipol\\DPD\\API\\Service\\EventTracking',
	);

	/**
	 * @var self
	 */
	protected static $instances = [];

	/**
	 * @var array
	 */
	protected $services = [];

	/**
	 * Проверяет наличие данных авторизации к аккаунту
	 * 
	 * @param  string  $account
	 * @return boolean
	 */
	public static function isActiveAccount(ConfigInterface $config, $account = false)
	{
		$accountLang = $account !== false ? $account : $config->get('API_DEF_COUNTRY');
		$accountLang = $accountLang == 'RU' ? '' : $accountLang;

		$clientNumber   = $config->get(trim('KLIENT_NUMBER_'. $accountLang, '_'));
		$clientKey      = $config->get(trim('KLIENT_KEY_'. $accountLang, '_'));

		return $clientNumber && $clientKey;
	}
	
	/**
	 * Возвращает инстанс класса по псевдониму
	 * 
	 * @param string $alias
	 * 
	 * @return \Ipol\DPD\User\UserInterface
	 */
	public static function getInstanceByAlias($alias)
	{
		if (isset(static::$instances[$alias])) {
			return static::$instances[$alias];
		}

		return false;
	}
    
    /**
	 * Возвращает инстанс класса с параметрами доступа указанными в настройках
	 * 
	 * @return \Ipol\DPD\User\UserInterface
	 */
	public static function getInstanceByConfig(ConfigInterface $config, $account = false)
	{
		$accountLang = $account !== false ? $account : $config->get('API_DEF_COUNTRY');
        $accountLang = $accountLang == 'RU' ? '' : $accountLang;
        
		$clientNumber   = $config->get(trim('KLIENT_NUMBER_'. $accountLang, '_'));
		$clientKey      = $config->get(trim('KLIENT_KEY_'. $accountLang, '_'));
		$testMode       = $config->get('IS_TEST');
		$currency       = $config->get(trim('KLIENT_CURRENCY_'. $accountLang, '_'), 'RUB');
		$alias          = md5($clientNumber . $clientKey . $testMode);
		$dataDir        = $config->get('DATA_DIR');
		$localWsdlCache = $config->get('USE_LOCAL_WSDL_CACHE', false);

		if (isset(static::$instances[$alias])) {
			return static::$instances[$alias];
		}

		return new static($clientNumber, $clientKey, $testMode, $currency, $dataDir, $localWsdlCache);
	}

	protected $clientNumber;
	protected $secretKey;
	protected $testMode;
	protected $currency;
	protected $dataDir;
	protected $localWsdlCache;

	/**
	 * @param string  $clientNumber номер клиента
	 * @param string  $secretKey    ключ доступа к API
	 * @param boolean $testMode     тестовый режим
	 * @param string  $currency     используемая валюта в API
	 * @param string  $alias        псевдоним под которым зарегистрируется текущий инстанс
	 */
	public function __construct($clientNumber, $secretKey, $testMode = false, $currency = false, $alias = false, $dataDir = false, $localWsdlCache = false)
	{
		$this->clientNumber        = $clientNumber;
		$this->secretKey           = $secretKey;
		$this->testMode            = (bool) $testMode;
		$this->currency            = $currency;
		$this->dataDir             = $dataDir;
		$this->localWsdlCache      = $localWsdlCache;

		$alias = $alias ?: md5($clientNumber . $secretKey . $testMode);
		static::$instances[$alias] = $this;
	}

	/**
	 * Возвращает номер клиента DPD
	 * 
	 * @return string
	 */
	public function getClientNumber()
	{
		return $this->clientNumber;
	}

	/**
	 * Возвращает токен авторизации DPD
	 * 
	 * @return string
	 */
	public function getSecretKey()
	{
		return $this->secretKey;
	}

	public function useLocalWsdlCache()
	{
		return $this->localWsdlCache;
	}

	/**
	 * Проверяет включен ли режим тестирования
	 * 
	 * @return boolean
	 */
	public function isTestMode()
	{
		return (bool) $this->testMode;
	}

	/**
	 * Возвращает валюту аккаунта
	 * 
	 * @return string
	 */
	public function getClientCurrency()
	{
		return $this->currency;
	}

	/**
	 * Возвращает конкретную службу API
	 * 
	 * @param  string $serviceName имя службы
	 * 
	 * @return \Ipol\API\Service\ServiceInterface
	 */
	public function getService($serviceName)
	{
		if (isset(static::$classmap[$serviceName])) {
			if (isset($this->services[$serviceName])) {
				return $this->services[$serviceName];
			}

			return $this->services[$serviceName] = new static::$classmap[$serviceName]($this);
		}

		throw new \Exception("Service {$serviceName} not found");
	}

	/**
	 * Конвертирует переданный uri в соответствии с тестовым режимом
	 * 
	 * @param string $uri
	 * 
	 * @return string
	 */
	public function resolveWsdl($uri)
	{
		if ($this->testMode) {
			$uri = str_replace('ws.dpd.ru', 'wstest.dpd.ru', $uri);
		}

		if (!$this->useLocalWsdlCache()) {
			return $uri;
		}

		$cacheDir  = trim($this->dataDir ?: realpath(__DIR__ .'/../../../../data/'), '/') . '/cache/wsdl/';
		$cacheFile = md5($uri) .'.xml';
		$cachePath = $cacheDir . $cacheFile;

		@mkdir($cacheDir, 0777, true);

		if (!file_exists($cachePath) || filemtime($cachePath) < time() - 86400) {
			$content = @file_get_contents($uri);

			if (!$content) {
				return $uri;
			}

			file_put_contents($cachePath, $content);
		}

		return $cachePath;
	}
}