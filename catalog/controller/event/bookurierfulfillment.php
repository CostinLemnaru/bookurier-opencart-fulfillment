<?php
namespace Opencart\Catalog\Controller\Extension\Bookurierfulfillment\Event;

use Opencart\System\Library\Extension\Bookurierfulfillment\FulfillmentOrderRepository;
use Opencart\System\Library\Extension\Bookurierfulfillment\OrderDataRepository;
use Opencart\System\Library\Extension\Bookurierfulfillment\Settings;

class Bookurierfulfillment extends \Opencart\System\Engine\Controller {
	public function queueOrder(string &$route, array &$args, &$output): void {
		if (!(int)$this->config->get(Settings::SETTING_STATUS) || !(int)$this->config->get(Settings::SETTING_AUTO_SYNC_ORDERS)) {
			return;
		}

		$order_id = (int)($args[0] ?? 0);
		$order_status_id = (int)($args[1] ?? 0);
		$allowed_status_ids = $this->normalizeStatusIds($this->config->get(Settings::SETTING_SYNC_TRIGGER_STATUS_IDS));

		if ($order_id <= 0 || $order_status_id <= 0 || !in_array($order_status_id, $allowed_status_ids, true)) {
			return;
		}

		$order = (new OrderDataRepository($this->db))->getOrder($order_id);

		if (!$order) {
			return;
		}

		(new FulfillmentOrderRepository($this->db))->upsertQueuedOrder($order, $order_status_id);
	}

	/**
	 * @param mixed $value
	 * @return array<int, int>
	 */
	private function normalizeStatusIds($value): array {
		if (is_string($value) && $value !== '') {
			$decoded = json_decode($value, true);

			if (is_array($decoded)) {
				$value = $decoded;
			} else {
				$value = preg_split('/\s*,\s*/', $value) ?: [];
			}
		}

		if (!is_array($value)) {
			return [];
		}

		return array_values(array_unique(array_filter(array_map('intval', $value))));
	}
}
