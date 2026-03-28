<?php
namespace Opencart\Admin\Model\Extension\Bookurierfulfillment;

use Opencart\System\Library\Extension\Bookurierfulfillment\Settings;

class Setup extends \Opencart\System\Engine\Model {
	public function installModule(): void {
		$this->installSchema();
		$this->installEvents();
		$this->installPermissions();

		$defaults = Settings::moduleDefaults();
		$defaults[Settings::SETTING_SYNC_TRIGGER_STATUS_IDS] = $this->resolveDefaultSyncTriggerStatusIds();
		$defaults = array_merge($defaults, $this->resolveDefaultStatusMappings());

		if ($defaults[Settings::SETTING_CRON_TOKEN] === '') {
			$defaults[Settings::SETTING_CRON_TOKEN] = $this->generateToken();
		}

		if ($defaults[Settings::SETTING_PUBLIC_SECRET] === '') {
			$defaults[Settings::SETTING_PUBLIC_SECRET] = $this->generateToken(48);
		}

		$this->applyDefaultSettings(Settings::MODULE_SETTING_CODE, $defaults);
	}

	public function uninstallModule(): void {
		$this->uninstallEvents();
		$this->uninstallPermissions();
		$this->dropSchema();
	}

	public function installSchema(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . Settings::fulfillmentTable(DB_PREFIX) . "` (
			`bookurier_fulfillment_order_id` INT(11) NOT NULL AUTO_INCREMENT,
			`order_id` INT(11) NOT NULL,
			`store_id` INT(11) NOT NULL DEFAULT 0,
			`order_reference` VARCHAR(64) NOT NULL DEFAULT '',
			`fulfillment_order_num` VARCHAR(64) NOT NULL DEFAULT '',
			`awb_code` VARCHAR(64) NOT NULL DEFAULT '',
			`order_status` VARCHAR(191) NOT NULL DEFAULT '',
			`courier_status` VARCHAR(255) NOT NULL DEFAULT '',
			`sync_status` VARCHAR(32) NOT NULL DEFAULT 'queued',
			`request_payload` LONGTEXT NULL,
			`response_payload` LONGTEXT NULL,
			`last_error` TEXT NULL,
			`date_added` DATETIME NOT NULL,
			`date_modified` DATETIME NOT NULL,
			PRIMARY KEY (`bookurier_fulfillment_order_id`),
			UNIQUE KEY `order_id` (`order_id`),
			KEY `fulfillment_order_num` (`fulfillment_order_num`),
			KEY `sync_status` (`sync_status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	private function dropSchema(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . Settings::fulfillmentTable(DB_PREFIX) . "`");
	}

	private function installEvents(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode(Settings::EVENT_QUEUE_ORDER_CODE);
		$this->model_setting_event->deleteEventByCode(Settings::EVENT_INVOICE_CREATED_CODE);
		$this->model_setting_event->deleteEventByCode(Settings::EVENT_ADMIN_ORDER_INFO_CODE);

		$this->model_setting_event->addEvent([
			'code' => Settings::EVENT_QUEUE_ORDER_CODE,
			'description' => 'Queue order for Romania-Fulfillment sync on order history update',
			'trigger' => 'catalog/model/checkout/order.addHistory/after',
			'action' => Settings::CATALOG_EVENT_ROUTE . '.queueOrder',
			'status' => 1,
			'sort_order' => 0
		]);

		$this->model_setting_event->addEvent([
			'code' => Settings::EVENT_INVOICE_CREATED_CODE,
			'description' => 'Sync invoice URL to Romania-Fulfillment after invoice number generation',
			'trigger' => 'admin/model/sale/order.createInvoiceNo/after',
			'action' => Settings::ADMIN_EVENT_ROUTE . '.invoiceCreated',
			'status' => 1,
			'sort_order' => 0
		]);

		$this->model_setting_event->addEvent([
			'code' => Settings::EVENT_ADMIN_ORDER_INFO_CODE,
			'description' => 'Bookurier Fulfillment admin order panel',
			'trigger' => 'admin/view/sale/order_info/before',
			'action' => Settings::ADMIN_EVENT_ROUTE . '.orderInfoBefore',
			'status' => 1,
			'sort_order' => 0
		]);
	}

	private function uninstallEvents(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode(Settings::EVENT_QUEUE_ORDER_CODE);
		$this->model_setting_event->deleteEventByCode(Settings::EVENT_INVOICE_CREATED_CODE);
		$this->model_setting_event->deleteEventByCode(Settings::EVENT_ADMIN_ORDER_INFO_CODE);
	}

	private function installPermissions(): void {
		$this->load->model('user/user_group');

		foreach ([Settings::ADMIN_MODULE_ROUTE, Settings::ADMIN_PANEL_ROUTE] as $route) {
			foreach (['access', 'modify'] as $type) {
				$this->model_user_user_group->addPermission($this->user->getGroupId(), $type, $route);
			}
		}
	}

	private function uninstallPermissions(): void {
		$this->load->model('user/user_group');

		foreach ([Settings::ADMIN_MODULE_ROUTE, Settings::ADMIN_PANEL_ROUTE] as $route) {
			foreach (['access', 'modify'] as $type) {
				$this->model_user_user_group->removePermission($this->user->getGroupId(), $type, $route);
			}
		}
	}

	/**
	 * @param array<string, mixed> $defaults
	 */
	private function applyDefaultSettings(string $code, array $defaults): void {
		$this->load->model('setting/setting');
		$current = $this->model_setting_setting->getSetting($code);
		$this->model_setting_setting->editSetting($code, $current + $defaults);
	}

	/**
	 * @return array<int, int>
	 */
	private function resolveDefaultSyncTriggerStatusIds(): array {
		$query = $this->db->query("SELECT `order_status_id`, `name` FROM `" . DB_PREFIX . "order_status` ORDER BY `language_id` ASC, `order_status_id` ASC");
		$lookup = [];

		foreach ($query->rows as $row) {
			$name = strtolower(trim((string)$row['name']));

			if ($name !== '' && !isset($lookup[$name])) {
				$lookup[$name] = (int)$row['order_status_id'];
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
	 * @return array<string, string>
	 */
	private function resolveDefaultStatusMappings(): array {
		$query = $this->db->query("SELECT `order_status_id`, `name` FROM `" . DB_PREFIX . "order_status` ORDER BY `language_id` ASC, `order_status_id` ASC");
		$lookup = [];

		foreach ($query->rows as $row) {
			$name = strtolower(trim((string)$row['name']));

			if ($name !== '' && !isset($lookup[$name])) {
				$lookup[$name] = (int)$row['order_status_id'];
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

	private function generateToken(int $bytes = 32): string {
		try {
			return bin2hex(random_bytes($bytes / 2));
		} catch (\Throwable $exception) {
			return sha1(uniqid('bkf_', true));
		}
	}
}
