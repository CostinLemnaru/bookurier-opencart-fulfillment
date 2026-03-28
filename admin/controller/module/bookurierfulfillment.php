<?php
namespace Opencart\Admin\Controller\Extension\Bookurierfulfillment\Module;

use Opencart\System\Library\Extension\Bookurierfulfillment\CronCoordinator;
use Opencart\System\Library\Extension\Bookurierfulfillment\Platform;
use Opencart\System\Library\Extension\Bookurierfulfillment\Settings;

class Bookurierfulfillment extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/bookurierfulfillment/module/bookurierfulfillment');
		$this->ensureSchema();

		$this->document->setTitle($this->language->get('heading_title'));
		$data['breadcrumbs'] = [];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module')
		];
		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link(Settings::ADMIN_MODULE_ROUTE, 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link(Settings::ADMIN_MODULE_ROUTE . '.save', 'user_token=' . $this->session->data['user_token']);
		$data['action_order_sync'] = $this->url->link(Settings::ADMIN_MODULE_ROUTE . '.runOrderSync', 'user_token=' . $this->session->data['user_token']);
		$data['action_inventory_sync'] = $this->url->link(Settings::ADMIN_MODULE_ROUTE . '.runInventorySync', 'user_token=' . $this->session->data['user_token']);
		$data['action_status_sync'] = $this->url->link(Settings::ADMIN_MODULE_ROUTE . '.runStatusSync', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module');

		$this->load->model('localisation/order_status');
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
		$data['success'] = $this->session->data['success'] ?? '';
		$data['error_warning'] = $this->session->data['error_warning'] ?? '';
		unset($this->session->data['success'], $this->session->data['error_warning']);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/bookurierfulfillment/module/bookurierfulfillment', $data));
	}

	public function save(): void {
		$this->load->language('extension/bookurierfulfillment/module/bookurierfulfillment');

		if (!$this->user->hasPermission('modify', Settings::ADMIN_MODULE_ROUTE)) {
			$this->session->data['error_warning'] = $this->language->get('error_permission');
			$this->redirectToModule();

			return;
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting(Settings::MODULE_SETTING_CODE, $this->collectSettings());
		$this->session->data['success'] = $this->language->get('text_success');
		$this->redirectToModule();
	}

	public function runOrderSync(): void {
		$this->runManualTask('orders');
	}

	public function runInventorySync(): void {
		$this->runManualTask('inventory');
	}

	public function runStatusSync(): void {
		$this->runManualTask('statuses');
	}

	public function install(): void {
		$this->load->model('extension/bookurierfulfillment/setup');
		$this->model_extension_bookurierfulfillment_setup->installModule();
	}

	public function uninstall(): void {
		$this->load->model('extension/bookurierfulfillment/setup');
		$this->model_extension_bookurierfulfillment_setup->uninstallModule();
	}

	/**
	 * @param mixed $default
	 * @return mixed
	 */
	private function getConfigValue(string $key, $default) {
		if (isset($this->request->post[$key])) {
			return $this->request->post[$key];
		}

		$value = $this->config->get($key);

		if ($value === null || (is_string($value) && $value === '' && $default !== '')) {
			return $default;
		}

		return $value;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function collectSettings(): array {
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

	private function ensureSchema(): void {
		$this->load->model('extension/bookurierfulfillment/setup');
		$this->model_extension_bookurierfulfillment_setup->installSchema();
	}

	/**
	 * @param array<int, array<string, mixed>> $order_statuses
	 * @return array<int, int>
	 */
	private function resolveDefaultSyncTriggerStatusIds(array $order_statuses): array {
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

	/**
	 * @param array<int, array<string, mixed>> $order_statuses
	 * @return array<string, string>
	 */
	private function resolveDefaultStatusMappings(array $order_statuses): array {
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

	/**
	 * @return array<string, string>
	 */
	private function buildCronUrls(string $token): array {
		$base_url = $this->resolveCatalogBaseUrl();
		$base = $base_url . 'index.php?route=' . rawurlencode(Settings::CATALOG_CRON_ROUTE) . '&token=' . rawurlencode($token) . '&task=all';

		return [
			'all' => $base,
			'orders' => str_replace('task=all', 'task=orders', $base),
			'inventory' => str_replace('task=all', 'task=inventory', $base),
			'statuses' => str_replace('task=all', 'task=statuses', $base)
		];
	}

	private function runManualTask(string $task): void {
		$this->load->language('extension/bookurierfulfillment/module/bookurierfulfillment');

		if (!$this->user->hasPermission('modify', Settings::ADMIN_MODULE_ROUTE)) {
			$this->session->data['error_warning'] = $this->language->get('error_permission');
			$this->redirectToModule();

			return;
		}

		try {
			$result = (new CronCoordinator($this->registry))->run($task, true);
			$task_result = $result['results'][$task] ?? [];
			$this->session->data['success'] = (string)($task_result['message'] ?? $this->language->get('text_success'));
		} catch (\Throwable $exception) {
			$this->session->data['error_warning'] = $exception->getMessage();
		}

		$this->redirectToModule();
	}

	private function redirectToModule(): void {
		$this->response->redirect($this->url->link(Settings::ADMIN_MODULE_ROUTE, 'user_token=' . $this->session->data['user_token']));
	}

	private function resolveCatalogBaseUrl(): string {
		if (defined('HTTPS_CATALOG') && HTTPS_CATALOG) {
			return rtrim((string)HTTPS_CATALOG, '/') . '/';
		}

		if (defined('HTTP_CATALOG') && HTTP_CATALOG) {
			return rtrim((string)HTTP_CATALOG, '/') . '/';
		}

		return '/';
	}
}
