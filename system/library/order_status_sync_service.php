<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class OrderStatusSyncService {
	private object $registry;
	private object $db;
	private object $config;
	private object $logger;
	private FulfillmentOrderRepository $repository;
	private OrderDataRepository $order_repository;

	public function __construct(object $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
		$this->logger = Platform::createLog(Settings::LOG_FILE);
		$this->repository = new FulfillmentOrderRepository($this->db);
		$this->order_repository = new OrderDataRepository($this->db);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function sync(int $limit = 50): array {
		$rows = $this->repository->findSentOrdersForStatusSync($limit);

		if (!$rows) {
			return [
				'success' => true,
				'message' => 'No sent orders to sync statuses.',
				'checked' => 0,
				'updated' => 0,
				'unchanged' => 0,
				'unmapped' => 0,
				'errors' => 0
			];
		}

		$checked = 0;
		$updated = 0;
		$unchanged = 0;
		$unmapped = 0;
		$errors = 0;

		foreach ($rows as $row) {
			$checked++;

			try {
				$result = $this->syncRow($row);
				$updated += (int)!empty($result['updated']);
				$unchanged += (int)!empty($result['unchanged']);
				$unmapped += (int)!empty($result['unmapped']);
			} catch (\Throwable $exception) {
				$errors++;
				$this->repository->saveStatusSyncError((int)($row['order_id'] ?? 0), $exception->getMessage());
				$this->logger->write('[Bookurierfulfillment] Status sync failed. order_id=' . (int)($row['order_id'] ?? 0) . ' message=' . $exception->getMessage());
			}
		}

		return [
			'success' => $errors === 0,
			'message' => sprintf('Status sync finished. checked=%d, updated=%d, unchanged=%d, unmapped=%d, errors=%d', $checked, $updated, $unchanged, $unmapped, $errors),
			'checked' => $checked,
			'updated' => $updated,
			'unchanged' => $unchanged,
			'unmapped' => $unmapped,
			'errors' => $errors
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function syncOrderById(int $order_id): array {
		$row = $this->repository->findByOrderId($order_id);

		if (!$row) {
			return [
				'success' => false,
				'message' => 'Order is not synced to Romania-Fulfillment yet.',
				'checked' => 0,
				'updated' => 0,
				'unchanged' => 0,
				'unmapped' => 0,
				'errors' => 1
			];
		}

		$sync_status = strtolower(trim((string)($row['sync_status'] ?? '')));
		$fulfillment_order_num = trim((string)($row['fulfillment_order_num'] ?? ''));

		if ($sync_status !== 'sent' || $fulfillment_order_num === '') {
			return [
				'success' => false,
				'message' => 'Order is not sent to Romania-Fulfillment yet.',
				'checked' => 0,
				'updated' => 0,
				'unchanged' => 0,
				'unmapped' => 0,
				'errors' => 1
			];
		}

		try {
			$result = $this->syncRow($row);

			return [
				'success' => true,
				'message' => !empty($result['updated']) ? 'Order status updated.' : (!empty($result['unmapped']) ? 'Fulfillment status has no configured OpenCart mapping.' : 'Order status already up to date.'),
				'checked' => 1,
				'updated' => (int)!empty($result['updated']),
				'unchanged' => (int)!empty($result['unchanged']),
				'unmapped' => (int)!empty($result['unmapped']),
				'errors' => 0
			];
		} catch (\Throwable $exception) {
			$this->repository->saveStatusSyncError($order_id, $exception->getMessage());

			return [
				'success' => false,
				'message' => $exception->getMessage(),
				'checked' => 1,
				'updated' => 0,
				'unchanged' => 0,
				'unmapped' => 0,
				'errors' => 1
			];
		}
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, bool>
	 */
	private function syncRow(array $row): array {
		$order_id = (int)($row['order_id'] ?? 0);
		$order = $this->order_repository->getOrder($order_id);

		if (!$order) {
			throw new \RuntimeException('Order not found in OpenCart.');
		}

		$fulfillment_order_number = trim((string)($row['fulfillment_order_num'] ?? ''));

		if ($fulfillment_order_number === '') {
			$fulfillment_order_number = (string)$order['bookurierfulfillment_order_num'];
		}

		$response = $this->getClient()->getOrderStatus($fulfillment_order_number);
		$this->assertApiStatusIsSuccessful($response);

		$order_status_code = FulfillmentResponseHelper::extractValue($response, ['order_status', 'order_status_id', 'orderstatus', 'status_comanda', 'status_order']);
		$order_status_text = FulfillmentResponseHelper::extractValue($response, ['order_status_name', 'order_status_text', 'order_status_desc', 'order_status_description']);
		$courier_status_code = FulfillmentResponseHelper::extractValue($response, ['courier_status', 'courier_status_id', 'courierstatus', 'status_curier', 'status_courier']);
		$courier_status_text = FulfillmentResponseHelper::extractValue($response, ['courier_status_name', 'courier_status_text', 'courier_status_desc', 'courier_status_description']);
		$awb_code = FulfillmentResponseHelper::extractValue($response, ['awb', 'awb_code', 'awb_number', 'awb_num']);

		$stored_order_status = $this->buildStoredStatus($order_status_code, $order_status_text);
		$stored_courier_status = $this->buildStoredStatus($courier_status_code, $courier_status_text);

		$this->repository->saveStatusSnapshot($order_id, $stored_order_status, $stored_courier_status, $awb_code, $response);

		$group = $this->resolveBusinessGroup($order_status_code, $order_status_text);

		if ($group === null) {
			return ['updated' => false, 'unchanged' => false, 'unmapped' => true];
		}

		$target_order_status_id = $this->resolveTargetOrderStatusId($group);

		if ($target_order_status_id <= 0) {
			return ['updated' => false, 'unchanged' => false, 'unmapped' => true];
		}

		if ((int)($order['order_status_id'] ?? 0) === $target_order_status_id) {
			return ['updated' => false, 'unchanged' => true, 'unmapped' => false];
		}

		Platform::addOrderHistory(
			$this->registry,
			$order_id,
			$target_order_status_id,
			'Status updated from Romania-Fulfillment.',
			false,
			true
		);

		return ['updated' => true, 'unchanged' => false, 'unmapped' => false];
	}

	private function resolveTargetOrderStatusId(string $group): int {
		$config_key = Settings::statusMapSettingKeys()[$group] ?? '';

		return $config_key !== '' ? (int)$this->config->get($config_key) : 0;
	}

	private function resolveBusinessGroup(string $status_code, string $status_text): ?string {
		$status_code = trim($status_code);
		$status_text = trim($status_text);

		if ($status_code !== '' && is_numeric($status_code)) {
			$id = (int)$status_code;

			if (in_array($id, [1, 2, 3, 6, 11, 33], true)) {
				return Settings::ORDER_GROUP_PREPARING;
			}

			if (in_array($id, [31, 88], true)) {
				return Settings::ORDER_GROUP_IN_DELIVERY;
			}

			if ($id === 98) {
				return Settings::ORDER_GROUP_DELIVERY_ISSUE;
			}

			if ($id === 4) {
				return Settings::ORDER_GROUP_DELIVERED;
			}

			if ($id === -1) {
				return Settings::ORDER_GROUP_CANCELED;
			}

			if ($id === 99) {
				return Settings::ORDER_GROUP_RETURNED;
			}

			if (in_array($id, [5, 10], true)) {
				return null;
			}
		}

		$normalized = FulfillmentResponseHelper::normalizeText($status_code !== '' ? $status_code : $status_text);

		if ($normalized === '') {
			return null;
		}

		if (strpos($normalized, 'anulat') !== false) {
			return Settings::ORDER_GROUP_CANCELED;
		}

		if (strpos($normalized, 'returnat') !== false) {
			return Settings::ORDER_GROUP_RETURNED;
		}

		if (strpos($normalized, 'livrat') !== false) {
			return Settings::ORDER_GROUP_DELIVERED;
		}

		if (strpos($normalized, 'esuat') !== false || strpos($normalized, 'neridicat') !== false || strpos($normalized, 'delay') !== false) {
			return Settings::ORDER_GROUP_DELIVERY_ISSUE;
		}

		if (strpos($normalized, 'expediat') !== false || strpos($normalized, 'tranzit') !== false || strpos($normalized, 'redirection') !== false || strpos($normalized, 'livrare') !== false) {
			return Settings::ORDER_GROUP_IN_DELIVERY;
		}

		if (
			strpos($normalized, 'nou') !== false
			|| strpos($normalized, 'ambalat') !== false
			|| strpos($normalized, 'verificat') !== false
			|| strpos($normalized, 'proces') !== false
			|| strpos($normalized, 'receptionat') !== false
			|| strpos($normalized, 'facturat') !== false
		) {
			return Settings::ORDER_GROUP_PREPARING;
		}

		if (strpos($normalized, 'rbs') !== false || strpos($normalized, 'incasat') !== false || strpos($normalized, 'achitat') !== false) {
			return null;
		}

		return null;
	}

	private function buildStoredStatus(string $status_code, string $status_text): string {
		$status_code = trim($status_code);
		$status_text = trim($status_text);

		if ($status_code !== '' && $status_text !== '') {
			return $status_code . ' - ' . $status_text;
		}

		return $status_code !== '' ? $status_code : $status_text;
	}

	/**
	 * @param array<string, mixed> $response
	 */
	private function assertApiStatusIsSuccessful(array $response): void {
		$status = FulfillmentResponseHelper::extractValue($response, ['status']);

		if ($status === '') {
			return;
		}

		$normalized = strtolower(trim($status));

		if ($normalized === 'ok' || $normalized === 'success') {
			return;
		}

		$description = FulfillmentResponseHelper::extractValue($response, ['description', 'message', 'error']);
		$message = 'Romania-Fulfillment get_order_status returned status "' . $status . '".';

		if ($description !== '') {
			$message .= ' description=' . $description;
		}

		throw new \RuntimeException($message);
	}

	private function getClient(): FulfillmentClient {
		return new FulfillmentClient(
			(string)$this->config->get(Settings::SETTING_API_USER),
			(string)$this->config->get(Settings::SETTING_API_PASSWORD)
		);
	}
}
