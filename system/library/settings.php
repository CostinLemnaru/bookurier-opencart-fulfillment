<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class Settings {
	public const MODULE_CODE = 'bookurierfulfillment';
	public const MODULE_SETTING_CODE = 'module_bookurierfulfillment';
	public const API_BASE_URL = 'https://romania-fulfillment.ro/api/v3/';
	public const LOG_FILE = 'bookurierfulfillment.log';
	public const API_LOG_FILE = 'bookurierfulfillment_api.log';

	public const SETTING_STATUS = 'module_bookurierfulfillment_status';
	public const SETTING_API_USER = 'module_bookurierfulfillment_api_user';
	public const SETTING_API_PASSWORD = 'module_bookurierfulfillment_api_password';
	public const SETTING_AUTO_SYNC_ORDERS = 'module_bookurierfulfillment_auto_sync_orders';
	public const SETTING_SYNC_TRIGGER_STATUS_IDS = 'module_bookurierfulfillment_sync_trigger_status_ids';
	public const SETTING_ORDER_SYNC_INTERVAL = 'module_bookurierfulfillment_order_sync_interval';
	public const SETTING_UPDATE_STOCK = 'module_bookurierfulfillment_update_stock';
	public const SETTING_INVENTORY_SYNC_INTERVAL = 'module_bookurierfulfillment_inventory_sync_interval';
	public const SETTING_STATUS_SYNC_INTERVAL = 'module_bookurierfulfillment_status_sync_interval';
	public const SETTING_LAST_ORDER_SYNC = 'module_bookurierfulfillment_last_order_sync';
	public const SETTING_LAST_INVENTORY_SYNC = 'module_bookurierfulfillment_last_inventory_sync';
	public const SETTING_LAST_STATUS_SYNC = 'module_bookurierfulfillment_last_status_sync';
	public const SETTING_STATUS_MAP_PREPARING = 'module_bookurierfulfillment_status_map_preparing';
	public const SETTING_STATUS_MAP_IN_DELIVERY = 'module_bookurierfulfillment_status_map_in_delivery';
	public const SETTING_STATUS_MAP_DELIVERY_ISSUE = 'module_bookurierfulfillment_status_map_delivery_issue';
	public const SETTING_STATUS_MAP_DELIVERED = 'module_bookurierfulfillment_status_map_delivered';
	public const SETTING_STATUS_MAP_CANCELED = 'module_bookurierfulfillment_status_map_canceled';
	public const SETTING_STATUS_MAP_RETURNED = 'module_bookurierfulfillment_status_map_returned';
	public const SETTING_CRON_TOKEN = 'module_bookurierfulfillment_cron_token';
	public const SETTING_PUBLIC_SECRET = 'module_bookurierfulfillment_public_secret';

	public const EVENT_QUEUE_ORDER_CODE = 'bookurierfulfillment_queue_order';
	public const EVENT_INVOICE_CREATED_CODE = 'bookurierfulfillment_invoice_created';
	public const EVENT_ADMIN_ORDER_INFO_CODE = 'bookurierfulfillment_admin_order_info';

	public const ORDER_GROUP_PREPARING = 'preparing';
	public const ORDER_GROUP_IN_DELIVERY = 'in_delivery';
	public const ORDER_GROUP_DELIVERY_ISSUE = 'delivery_issue';
	public const ORDER_GROUP_DELIVERED = 'delivered';
	public const ORDER_GROUP_CANCELED = 'canceled';
	public const ORDER_GROUP_RETURNED = 'returned';

	public const ADMIN_MODULE_ROUTE = 'extension/bookurierfulfillment/module/bookurierfulfillment';
	public const ADMIN_EVENT_ROUTE = 'extension/bookurierfulfillment/event/bookurierfulfillment';
	public const ADMIN_PANEL_ROUTE = 'extension/bookurierfulfillment/sale/fulfillment';
	public const CATALOG_EVENT_ROUTE = 'extension/bookurierfulfillment/event/bookurierfulfillment';
	public const CATALOG_CRON_ROUTE = 'extension/bookurierfulfillment/module/cron';
	public const CATALOG_INVOICE_ROUTE = 'extension/bookurierfulfillment/module/invoice';

	public static function fulfillmentTable(string $prefix): string {
		return $prefix . 'bookurier_fulfillment_order';
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function moduleDefaults(): array {
		return [
			self::SETTING_STATUS => 1,
			self::SETTING_API_USER => '',
			self::SETTING_API_PASSWORD => '',
			self::SETTING_AUTO_SYNC_ORDERS => 1,
			self::SETTING_SYNC_TRIGGER_STATUS_IDS => [],
			self::SETTING_ORDER_SYNC_INTERVAL => 15,
			self::SETTING_UPDATE_STOCK => 1,
			self::SETTING_INVENTORY_SYNC_INTERVAL => 60,
			self::SETTING_STATUS_SYNC_INTERVAL => 30,
			self::SETTING_LAST_ORDER_SYNC => '0',
			self::SETTING_LAST_INVENTORY_SYNC => '0',
			self::SETTING_LAST_STATUS_SYNC => '0',
			self::SETTING_STATUS_MAP_PREPARING => '0',
			self::SETTING_STATUS_MAP_IN_DELIVERY => '0',
			self::SETTING_STATUS_MAP_DELIVERY_ISSUE => '0',
			self::SETTING_STATUS_MAP_DELIVERED => '0',
			self::SETTING_STATUS_MAP_CANCELED => '0',
			self::SETTING_STATUS_MAP_RETURNED => '0',
			self::SETTING_CRON_TOKEN => '',
			self::SETTING_PUBLIC_SECRET => ''
		];
	}

	/**
	 * @return array<int, string>
	 */
	public static function internalModuleSettingKeys(): array {
		return [
			self::SETTING_LAST_ORDER_SYNC,
			self::SETTING_LAST_INVENTORY_SYNC,
			self::SETTING_LAST_STATUS_SYNC,
			self::SETTING_CRON_TOKEN,
			self::SETTING_PUBLIC_SECRET
		];
	}

	/**
	 * @return array<string, string>
	 */
	public static function statusMapSettingKeys(): array {
		return [
			self::ORDER_GROUP_PREPARING => self::SETTING_STATUS_MAP_PREPARING,
			self::ORDER_GROUP_IN_DELIVERY => self::SETTING_STATUS_MAP_IN_DELIVERY,
			self::ORDER_GROUP_DELIVERY_ISSUE => self::SETTING_STATUS_MAP_DELIVERY_ISSUE,
			self::ORDER_GROUP_DELIVERED => self::SETTING_STATUS_MAP_DELIVERED,
			self::ORDER_GROUP_CANCELED => self::SETTING_STATUS_MAP_CANCELED,
			self::ORDER_GROUP_RETURNED => self::SETTING_STATUS_MAP_RETURNED
		];
	}
}
