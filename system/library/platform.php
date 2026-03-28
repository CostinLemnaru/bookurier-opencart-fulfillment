<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class Platform {
	public static function isOc4(): bool {
		return class_exists('\Opencart\System\Engine\Controller');
	}

	public static function createLog(string $filename): object {
		if (class_exists('\Opencart\System\Library\Log')) {
			return new \Opencart\System\Library\Log($filename);
		}

		if (class_exists('\Log')) {
			return new \Log($filename);
		}

		throw new \RuntimeException('OpenCart log class is not available.');
	}

	public static function catalogModuleRoute(string $module, string $action = ''): string {
		$route = self::isOc4() ? 'extension/' . $module . '/module' : 'extension/module/' . $module;

		return $action !== '' ? $route . '/' . $action : $route;
	}

	public static function adminModuleRoute(string $module, string $action = ''): string {
		$route = self::isOc4() ? 'extension/' . $module . '/module/' . $module : 'extension/module/' . $module;

		return $action !== '' ? $route . '/' . $action : $route;
	}

	public static function adminOrderPanelRoute(string $module): string {
		return self::isOc4() ? 'extension/' . $module . '/sale/fulfillment' : 'extension/module/' . $module . '/panel';
	}

	public static function addOrderHistory(object $registry, int $order_id, int $order_status_id, string $comment = '', bool $notify = false, bool $override = false): void {
		$loader = $registry->get('load');

		if (self::isOc4()) {
			if (method_exists($registry, 'has') && $registry->has('user')) {
				self::addOrderHistoryViaOc4StoreApi($registry, $order_id, $order_status_id, $comment, $notify, $override);

				return;
			}

			$loader->model('checkout/order');
			$registry->get('model_checkout_order')->addHistory($order_id, $order_status_id, $comment, $notify, $override);

			return;
		}

		$loader->model('checkout/order');
		$registry->get('model_checkout_order')->addOrderHistory($order_id, $order_status_id, $comment, $notify, $override);
	}

	public static function adminUserToken(object $session): string {
		return trim((string)($session->data['user_token'] ?? $session->data['token'] ?? ''));
	}

	public static function formatTimestamp(int $timestamp): string {
		if ($timestamp <= 0) {
			return '-';
		}

		return date('Y-m-d H:i:s', $timestamp);
	}

	private static function addOrderHistoryViaOc4StoreApi(object $registry, int $order_id, int $order_status_id, string $comment, bool $notify, bool $override): void {
		$load = $registry->get('load');
		$db = $registry->get('db');
		$config = $registry->get('config');

		$store_id = 0;
		$language = (string)$config->get('config_language');
		$currency = (string)$config->get('config_currency');

		$order_query = $db->query("SELECT `store_id`, `language_code`, `currency_code` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$order_id . "' LIMIT 1");

		if ($order_query->num_rows) {
			$store_id = (int)($order_query->row['store_id'] ?? 0);
			$language = trim((string)($order_query->row['language_code'] ?? '')) ?: $language;
			$currency = trim((string)($order_query->row['currency_code'] ?? '')) ?: $currency;
		}

		$load->model('setting/store');

		$store = $registry->get('model_setting_store')->createStoreInstance($store_id, $language, $currency);
		$store->config->set('config_store_id', $store_id);
		$store->session->data['currency'] = $currency;
		$store->request->get = [
			'route' => 'api/order',
			'call' => 'history_add'
		];
		$store->request->post = [
			'order_id' => $order_id,
			'order_status_id' => $order_status_id,
			'comment' => $comment,
			'notify' => $notify ? 1 : 0,
			'override' => $override ? 1 : 0
		];

		$store->load->controller('api/order');

		$output = json_decode((string)$store->response->getOutput(), true);

		if (is_array($output) && !empty($output['error'])) {
			$message = is_array($output['error']) ? json_encode($output['error']) : (string)$output['error'];

			if (method_exists($store->session, 'destroy')) {
				$store->session->destroy();
			}

			throw new \RuntimeException($message ?: 'Could not add order history via OpenCart store API.');
		}

		if (isset($store->cart) && method_exists($store->cart, 'clear')) {
			$store->cart->clear();
		}

		if (method_exists($store->session, 'destroy')) {
			$store->session->destroy();
		}
	}
}
