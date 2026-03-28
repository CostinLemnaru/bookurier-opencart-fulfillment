<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class FulfillmentOrderRepository {
	private object $db;

	public function __construct(object $db) {
		$this->db = $db;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function findByOrderId(int $order_id): ?array {
		if ($order_id <= 0) {
			return null;
		}

		$query = $this->db->query("SELECT * FROM `" . Settings::fulfillmentTable(DB_PREFIX) . "` WHERE `order_id` = '" . (int)$order_id . "' LIMIT 1");

		return $query->num_rows ? $query->row : null;
	}

	/**
	 * @param array<string, mixed> $order
	 */
	public function upsertQueuedOrder(array $order, int $order_status_id): bool {
		$order_id = (int)($order['order_id'] ?? 0);

		if ($order_id <= 0) {
			return false;
		}

		$existing = $this->findByOrderId($order_id);
		$now = date('Y-m-d H:i:s');
		$order_reference = trim((string)($order['bookurierfulfillment_order_num'] ?? ''));

		if ($order_reference === '') {
			$order_reference = 'OC-' . $order_id;
		}

		if ($existing) {
			$existing_fulfillment_number = trim((string)($existing['fulfillment_order_num'] ?? ''));
			$existing_sync_status = strtolower(trim((string)($existing['sync_status'] ?? '')));

			if ($existing_fulfillment_number !== '' && $existing_sync_status === 'sent') {
				$this->db->query("UPDATE `" . Settings::fulfillmentTable(DB_PREFIX) . "` SET `order_status` = '" . $this->db->escape((string)$order_status_id) . "', `date_modified` = '" . $this->db->escape($now) . "' WHERE `order_id` = '" . $order_id . "'");

				return true;
			}
		}

		if (!$existing) {
			$this->db->query("INSERT INTO `" . Settings::fulfillmentTable(DB_PREFIX) . "` SET `order_id` = '" . $order_id . "', `store_id` = '" . (int)($order['store_id'] ?? 0) . "', `order_reference` = '" . $this->db->escape($order_reference) . "', `order_status` = '" . $this->db->escape((string)$order_status_id) . "', `sync_status` = 'queued', `date_added` = '" . $this->db->escape($now) . "', `date_modified` = '" . $this->db->escape($now) . "'");

			return true;
		}

		$this->db->query("UPDATE `" . Settings::fulfillmentTable(DB_PREFIX) . "` SET `store_id` = '" . (int)($order['store_id'] ?? 0) . "', `order_reference` = '" . $this->db->escape($order_reference) . "', `order_status` = '" . $this->db->escape((string)$order_status_id) . "', `sync_status` = 'queued', `date_modified` = '" . $this->db->escape($now) . "' WHERE `order_id` = '" . $order_id . "'");

		return true;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function findOrdersForSync(int $limit = 50): array {
		$limit = max(1, $limit);
		$query = $this->db->query("SELECT * FROM `" . Settings::fulfillmentTable(DB_PREFIX) . "` WHERE `sync_status` IN ('queued', 'error') ORDER BY `date_modified` ASC LIMIT " . $limit);

		return $query->rows;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function findSentOrdersForStatusSync(int $limit = 50): array {
		$limit = max(1, $limit);
		$query = $this->db->query("SELECT * FROM `" . Settings::fulfillmentTable(DB_PREFIX) . "` WHERE `sync_status` = 'sent' AND `fulfillment_order_num` <> '' ORDER BY `date_modified` ASC LIMIT " . $limit);

		return $query->rows;
	}

	/**
	 * @param array<string, mixed> $request_payload
	 * @param array<string, mixed> $response_payload
	 */
	public function markSyncSuccess(int $order_id, string $fulfillment_order_number, array $request_payload, array $response_payload): bool {
		$now = date('Y-m-d H:i:s');
		$request_json = json_encode($request_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$response_json = json_encode($response_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		$this->db->query("UPDATE `" . Settings::fulfillmentTable(DB_PREFIX) . "` SET `fulfillment_order_num` = '" . $this->db->escape($fulfillment_order_number) . "', `sync_status` = 'sent', `request_payload` = '" . $this->db->escape($request_json === false ? '{}' : $request_json) . "', `response_payload` = '" . $this->db->escape($response_json === false ? '{}' : $response_json) . "', `last_error` = '', `date_modified` = '" . $this->db->escape($now) . "' WHERE `order_id` = '" . (int)$order_id . "'");

		return true;
	}

	/**
	 * @param array<string, mixed>|null $request_payload
	 * @param array<string, mixed>|null $response_payload
	 */
	public function markSyncError(int $order_id, string $error_message, ?array $request_payload = null, ?array $response_payload = null): bool {
		$fields = [
			"`sync_status` = 'error'",
			"`last_error` = '" . $this->db->escape(trim($error_message)) . "'",
			"`date_modified` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'"
		];

		if ($request_payload !== null) {
			$json = json_encode($request_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$fields[] = "`request_payload` = '" . $this->db->escape($json === false ? '{}' : $json) . "'";
		}

		if ($response_payload !== null) {
			$json = json_encode($response_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$fields[] = "`response_payload` = '" . $this->db->escape($json === false ? '{}' : $json) . "'";
		}

		$this->db->query("UPDATE `" . Settings::fulfillmentTable(DB_PREFIX) . "` SET " . implode(', ', $fields) . " WHERE `order_id` = '" . (int)$order_id . "'");

		return true;
	}

	/**
	 * @param array<string, mixed> $response_payload
	 */
	public function saveStatusSnapshot(int $order_id, string $order_status, string $courier_status, string $awb_code, array $response_payload): bool {
		$json = json_encode($response_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		$fields = [
			"`order_status` = '" . $this->db->escape(trim($order_status)) . "'",
			"`courier_status` = '" . $this->db->escape(trim($courier_status)) . "'",
			"`response_payload` = '" . $this->db->escape($json === false ? '{}' : $json) . "'",
			"`last_error` = ''",
			"`date_modified` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'"
		];

		$awb_code = trim($awb_code);

		if ($awb_code !== '') {
			$fields[] = "`awb_code` = '" . $this->db->escape($awb_code) . "'";
		}

		$this->db->query("UPDATE `" . Settings::fulfillmentTable(DB_PREFIX) . "` SET " . implode(', ', $fields) . " WHERE `order_id` = '" . (int)$order_id . "'");

		return true;
	}

	public function saveStatusSyncError(int $order_id, string $error_message): bool {
		$this->db->query("UPDATE `" . Settings::fulfillmentTable(DB_PREFIX) . "` SET `last_error` = '" . $this->db->escape(trim($error_message)) . "', `date_modified` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "' WHERE `order_id` = '" . (int)$order_id . "'");

		return true;
	}
}
