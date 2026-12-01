<?php

define('VERSION', '3.0.3.9');
define('DIR_ROOT', dirname(__DIR__) . '/');
define('DIR_SYSTEM', DIR_ROOT . 'system/');
define('DB_PREFIX', 'oc_');

require_once DIR_ROOT . 'vendor/autoload.php';

class RedirectException extends RuntimeException
{
}

final class TestState
{
    public static $orders = array();
    public static $orderHistory = array();
    public static $settings = array();
    public static $lastView = array();

    public static function reset()
    {
        self::$orders = array();
        self::$orderHistory = array();
        self::$settings = array();
        self::$lastView = array();
    }
}

class Registry
{
    private $data = array();

    public function get($key)
    {
        return isset($this->data[$key]) ? $this->data[$key] : null;
    }

    public function set($key, $value)
    {
        $this->data[$key] = $value;
    }

    public function has($key)
    {
        return isset($this->data[$key]);
    }
}

abstract class Controller
{
    protected $registry;

    public function __construct($registry)
    {
        $this->registry = $registry;
    }

    public function __get($key)
    {
        return $this->registry->get($key);
    }

    public function __set($key, $value)
    {
        $this->registry->set($key, $value);
    }
}

abstract class Model extends Controller
{
}

class Config
{
    private $data = array();

    public function get($key)
    {
        return isset($this->data[$key]) ? $this->data[$key] : null;
    }

    public function set($key, $value)
    {
        $this->data[$key] = $value;
    }

    public function has($key)
    {
        return isset($this->data[$key]);
    }
}

class Request
{
    public $get = array();
    public $post = array();
    public $server = array();
}

class Response
{
    public $headers = array();
    public $output = '';

    public function addHeader($header)
    {
        $this->headers[] = $header;
    }

    public function setOutput($output)
    {
        $this->output = $output;
    }

    public function redirect($url)
    {
        throw new RedirectException((string) $url);
    }
}

class Session
{
    public $data = array();
}

class Language
{
    public $data = array();

    public function get($key)
    {
        return isset($this->data[$key]) ? $this->data[$key] : $key;
    }
}

class Log
{
    public $lines = array();

    public function write($line)
    {
        $this->lines[] = $line;
    }
}

class Url
{
    public function link($route, $args = '', $secure = false)
    {
        return 'https://shop.example/index.php?route=' . $route . ($args !== '' ? '&' . $args : '');
    }
}

class User
{
    public function hasPermission($key, $value)
    {
        return true;
    }
}

class Document
{
    public function setTitle($title)
    {
    }
}

class Loader
{
    private $registry;
    private $area;

    public function __construct($registry, $area)
    {
        $this->registry = $registry;
        $this->area = $area;
    }

    public function language($route)
    {
        $_ = array();
        require DIR_ROOT . $this->area . '/language/en-gb/' . $route . '.php';
        $language = $this->registry->get('language');
        $language->data = array_merge($language->data, $_);

        return $language->data;
    }

    public function model($route)
    {
        $models = array(
            'checkout/order' => 'FakeOrderModel',
            'setting/setting' => 'FakeSettingModel',
            'localisation/order_status' => 'FakeListModel',
            'localisation/geo_zone' => 'FakeListModel',
        );
        $class = $models[$route];
        $this->registry->set('model_' . str_replace('/', '_', $route), new $class());
    }

    public function controller($route)
    {
        return '';
    }

    public function view($template, array $data = array())
    {
        TestState::$lastView = $data;
        $file = DIR_ROOT . $this->area . '/view/template/' . $template . '.twig';
        if ($this->area !== 'admin' || !is_file($file)) {
            return '';
        }

        $twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(DIR_ROOT . $this->area . '/view/template/'), array('autoescape' => false));

        return $twig->render($template . '.twig', $data);
    }
}

class FakeDb
{
    public function query($sql)
    {
        $result = new stdClass();
        $result->num_rows = 0;
        $result->row = array();
        $result->rows = array();

        return $result;
    }

    public function escape($value)
    {
        return addslashes((string) $value);
    }
}

class FakeOrderModel
{
    public function getOrder($orderId)
    {
        return isset(TestState::$orders[(int) $orderId]) ? TestState::$orders[(int) $orderId] : false;
    }

    public function addOrderHistory($orderId, $statusId, $comment = '', $notify = false)
    {
        TestState::$orderHistory[] = array((int) $orderId, (int) $statusId);
        TestState::$orders[(int) $orderId]['order_status_id'] = (int) $statusId;
    }
}

class FakeSettingModel
{
    public function editSetting($code, array $data)
    {
        TestState::$settings[$code] = $data;
    }
}

class FakeListModel
{
    public function getOrderStatuses()
    {
        return array();
    }

    public function getGeoZones()
    {
        return array();
    }
}

function createRegistry($area, array $configuration)
{
    $registry = new Registry();
    $config = new Config();
    foreach ($configuration as $key => $value) {
        $config->set($key, $value);
    }
    $registry->set('config', $config);
    $registry->set('request', new Request());
    $registry->set('response', new Response());
    $registry->set('session', new Session());
    $registry->set('language', new Language());
    $registry->set('log', new Log());
    $registry->set('url', new Url());
    $registry->set('user', new User());
    $registry->set('document', new Document());
    $registry->set('load', new Loader($registry, $area));
    $registry->set('db', new FakeDb());

    return $registry;
}

require_once __DIR__ . '/TestDoubles.php';
require_once __DIR__ . '/Fixture.php';
