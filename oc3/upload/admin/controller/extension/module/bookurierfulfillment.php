<?php
require_once DIR_SYSTEM . 'library/extension/bookurierfulfillment_bootstrap.php';

use Opencart\System\Library\Extension\Bookurierfulfillment\CronCoordinator;
use Opencart\System\Library\Extension\Bookurierfulfillment\Platform;
use Opencart\System\Library\Extension\Bookurierfulfillment\Settings;

class ControllerExtensionModuleBookurierfulfillment extends Controller {
	private $error = [];

	public function index() {
		$this->load->language('extension/module/bookurierfulfillment');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->ensureSchema();
		$this->load->model('setting/setting');
		$this->load->model('localisation/order_status');

		if (($this->request->server['REQUEST_METHOD'] === 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting(Settings::MODULE_SETTING_CODE, $this->collectSettings());
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/bookurierfulfillment', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		$data['error_warning'] = isset($this->session->data['error_warning']) ? $this->session->data['error_warning'] : '';
		$data['success'] = isset($this->session->data['success']) ? $this->session->data['success'] : '';
		unset($this->session->data['error_warning'], $this->session->data['success']);

		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true)
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/module/bookurierfulfillment', 'user_token=' . $this->session->data['user_token'], true)
		];

		$data['action'] = $this->url->link('extension/module/bookurierfulfillment', 'user_token=' . $this->session->data['user_token'], true);
		$data['action_order_sync'] = $this->url->link('extension/module/bookurierfulfillment/runOrderSync', 'user_token=' . $this->session->data['user_token'], true);
		$data['action_inventory_sync'] = $this->url->link('extension/module/bookurierfulfillment/runInventorySync', 'user_token=' . $this->session->data['user_token'], true);
		$data['action_status_sync'] = $this->url->link('extension/module/bookurierfulfillment/runStatusSync', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$defaults = Settings::moduleDefaults();
		$defaults[Settings::SETTING_SYNC_TRIGGER_STATUS_IDS] = $this->resolveDefaultSyncTriggerStatusIds($data['order_statuses']);
		$defaults = array_merge($defaults, $this->resolveDefaultStatusMappings($data['order_statuses']));

		foreach ($defaults as $key => $default) {
			$data[$key] = $this->getConfigValue($key, $default);
		}

		$data['cron_urls'] = $this->buildCronUrls((string)$data[Settings::SETTING_CRON_TOKEN]);
		$data['last_order_sync_label'] = Platform::formatTimestamp((int)$data[Settings::SETTING_LAST_ORDER_SYNC]);
		$data['last_inventory_sync_label'] = Platform::formatTimestamp((int)$data[Settings::SETTING_LAST_INVENTORY_SYNC]);
		$data['last_status_sync_label'] = Platform::formatTimestamp((int)$data[Settings::SETTING_LAST_STATUS_SYNC]);
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/bookurierfulfillment', $data));
	}

	public function runOrderSync() {
		$this->runManualTask('orders');
	}

	public function runInventorySync() {
		$this->runManualTask('inventory');
	}

	public function runStatusSync() {
		$this->runManualTask('statuses');
	}

	public function install() {
		$this->load->model('extension/module/bookurierfulfillment_setup');
		$this->model_extension_module_bookurierfulfillment_setup->installModule();
	}

	public function uninstall() {
		$this->load->model('extension/module/bookurierfulfillment_setup');
		$this->model_extension_module_bookurierfulfillment_setup->uninstallModule();
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/bookurierfulfillment')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	private function ensureSchema() {
		$this->load->model('extension/module/bookurierfulfillment_setup');
		$this->model_extension_module_bookurierfulfillment_setup->installSchema();
	}

	private function getConfigValue($key, $default) {
		if (isset($this->request->post[$key])) {
			return $this->request->post[$key];
		}

		$value = $this->config->get($key);

		if ($value === null || (is_string($value) && $value === '' && $default !== '')) {
			return $default;
		}

		return $value;
	}

	private function collectSettings() {
		$data = [];
		$post = $this->request->post;
		$current_password = (string)$this->config->get(Settings::SETTING_API_PASSWORD);

		foreach (Settings::moduleDefaults() as $key => $default) {
			if (in_array($key, Settings::internalModuleSettingKeys(), true)) {
				$value = $this->config->get($key);
				$data[$key] = $value !== null ? $value : $default;
				continue;
			}

			if ($key === Settings::SETTING_API_PASSWORD) {
				$input = trim((string)($post[$key] ?? ''));
				$data[$key] = $input !== '' ? $input : $current_password;
				continue;
			}

			if ($key === Settings::SETTING_SYNC_TRIGGER_STATUS_IDS) {
				$value = isset($post[$key]) && is_array($post[$key]) ? $post[$key] : [];
				$data[$key] = array_values(array_unique(array_filter(array_map('intval', $value))));
				continue;
			}

			if (in_array($key, [Settings::SETTING_STATUS, Settings::SETTING_AUTO_SYNC_ORDERS, Settings::SETTING_UPDATE_STOCK], true)) {
				$data[$key] = !empty($post[$key]) ? 1 : 0;
				continue;
			}

			$data[$key] = trim((string)($post[$key] ?? $default));
		}

		return $data;
	}

	private function resolveDefaultSyncTriggerStatusIds($order_statuses) {
		$lookup = [];

		foreach ($order_statuses as $order_status) {
			$name = strtolower(trim((string)($order_status['name'] ?? '')));

			if ($name !== '' && !isset($lookup[$name])) {
				$lookup[$name] = (int)$order_status['order_status_id'];
			}
		}

		$status_ids = [];

		foreach (['processing', 'processed', 'shipped', 'complete'] as $name) {
			if (!empty($lookup[$name])) {
				$status_ids[] = (int)$lookup[$name];
			}
		}

		return array_values(array_unique(array_filter($status_ids)));
	}

	private function resolveDefaultStatusMappings($order_statuses) {
		$lookup = [];

		foreach ($order_statuses as $order_status) {
			$name = strtolower(trim((string)($order_status['name'] ?? '')));

			if ($name !== '' && !isset($lookup[$name])) {
				$lookup[$name] = (int)$order_status['order_status_id'];
			}
		}

		return [
			Settings::SETTING_STATUS_MAP_PREPARING => (string)($lookup['processed'] ?? $lookup['processing'] ?? 0),
			Settings::SETTING_STATUS_MAP_IN_DELIVERY => (string)($lookup['shipped'] ?? 0),
			Settings::SETTING_STATUS_MAP_DELIVERY_ISSUE => '0',
			Settings::SETTING_STATUS_MAP_DELIVERED => (string)($lookup['complete'] ?? 0),
			Settings::SETTING_STATUS_MAP_CANCELED => (string)($lookup['canceled'] ?? 0),
			Settings::SETTING_STATUS_MAP_RETURNED => (string)($lookup['refunded'] ?? 0)
		];
	}

	private function buildCronUrls($token) {
		$base = $this->resolveCatalogBaseUrl() . 'index.php?route=' . rawurlencode('extension/module/bookurierfulfillment/cron') . '&token=' . rawurlencode($token) . '&task=all';

		return [
			'all' => $base,
			'orders' => str_replace('task=all', 'task=orders', $base),
			'inventory' => str_replace('task=all', 'task=inventory', $base),
			'statuses' => str_replace('task=all', 'task=statuses', $base)
		];
	}

	private function runManualTask($task) {
		$this->load->language('extension/module/bookurierfulfillment');

		if (!$this->user->hasPermission('modify', 'extension/module/bookurierfulfillment')) {
			$this->session->data['error_warning'] = $this->language->get('error_permission');
			$this->response->redirect($this->url->link('extension/module/bookurierfulfillment', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		try {
			$result = (new CronCoordinator($this->registry))->run($task, true);
			$task_result = $result['results'][$task] ?? [];
			$this->session->data['success'] = (string)($task_result['message'] ?? $this->language->get('text_success'));
		} catch (\Throwable $exception) {
			$this->session->data['error_warning'] = $exception->getMessage();
		}

		$this->response->redirect($this->url->link('extension/module/bookurierfulfillment', 'user_token=' . $this->session->data['user_token'], true));
	}

	private function resolveCatalogBaseUrl() {
		if (defined('HTTPS_CATALOG') && HTTPS_CATALOG) {
			return rtrim((string)HTTPS_CATALOG, '/') . '/';
		}

		if (defined('HTTP_CATALOG') && HTTP_CATALOG) {
			return rtrim((string)HTTP_CATALOG, '/') . '/';
		}

		return '/';
	}
}
