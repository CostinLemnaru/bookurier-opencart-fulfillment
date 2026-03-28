<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class OrderSyncService {
	private object $registry;
	private object $db;
	private object $config;
	private object $logger;
	private FulfillmentOrderRepository $repository;
	private OrderDataRepository $order_repository;
	private OrderPayloadBuilder $payload_builder;

	public function __construct(object $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
		$this->logger = Platform::createLog(Settings::LOG_FILE);
		$this->repository = new FulfillmentOrderRepository($this->db);
		$this->order_repository = new OrderDataRepository($this->db);
		$this->payload_builder = new OrderPayloadBuilder(
			$this->order_repository,
			new InvoiceUrlService($this->config, $this->order_repository)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function syncQueuedOrders(int $limit = 50): array {
		$queued_from_orders = $this->backfillEligibleOrders($limit);
		$rows = $this->repository->findOrdersForSync($limit);

		if (!$rows) {
			return [
				'success' => true,
				'message' => $queued_from_orders > 0 ? 'Eligible orders were queued, but nothing remained to sync.' : 'No queued orders to sync.',
				'queued' => $queued_from_orders,
				'total' => 0,
				'sent' => 0,
				'failed' => 0
			];
		}

		$total = 0;
		$sent = 0;
		$failed = 0;

		foreach ($rows as $row) {
			$total++;
			$result = $this->syncRow($row);

			if (!empty($result['sent'])) {
				$sent++;
			} elseif (empty($result['success'])) {
				$failed++;
			}
		}

		return [
			'success' => $failed === 0,
			'message' => sprintf('Order sync finished. queued=%d, total=%d, sent=%d, failed=%d', $queued_from_orders, $total, $sent, $failed),
			'queued' => $queued_from_orders,
			'total' => $total,
			'sent' => $sent,
			'failed' => $failed
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function syncOrderById(int $order_id): array {
		if ($order_id <= 0) {
			return [
				'success' => false,
				'message' => 'Invalid order id.',
				'sent' => 0,
				'failed' => 1
			];
		}

		$order = $this->order_repository->getOrder($order_id);

		if (!$order) {
			return [
				'success' => false,
				'message' => 'Order not found.',
				'sent' => 0,
				'failed' => 1
			];
		}

		$row = $this->repository->findByOrderId($order_id);

		if (!$row || strtolower(trim((string)($row['sync_status'] ?? ''))) !== 'sent') {
			$this->repository->upsertQueuedOrder($order, (int)($order['order_status_id'] ?? 0));
			$row = $this->repository->findByOrderId($order_id);
		}

		if (!$row) {
			return [
				'success' => false,
				'message' => 'Could not queue order for sync.',
				'sent' => 0,
				'failed' => 1
			];
		}

		$result = $this->syncRow($row);

		return [
			'success' => !empty($result['success']),
			'message' => (string)($result['message'] ?? 'Order sync failed.'),
			'sent' => !empty($result['sent']) ? 1 : 0,
			'failed' => empty($result['success']) ? 1 : 0
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function syncRow(array $row): array {
		$order_id = (int)($row['order_id'] ?? 0);

		if ($order_id <= 0) {
			return [
				'success' => false,
				'sent' => false,
				'message' => 'Invalid order id in sync row.'
			];
		}

		$order = $this->order_repository->getOrder($order_id);

		if (!$order) {
			$this->repository->markSyncError($order_id, 'Order not found in OpenCart.');

			return [
				'success' => false,
				'sent' => false,
				'message' => 'Order not found in OpenCart.'
			];
		}

		$request_payload = [];
		$response_payload = [];

		try {
			$request_payload = $this->payload_builder->buildForOrder($order_id);
			$response_payload = $this->getClient()->addOrders($request_payload);

			$status = strtolower(trim(FulfillmentResponseHelper::extractValue($response_payload, ['status'])));
			$fulfillment_order_number = trim(FulfillmentResponseHelper::extractValue($response_payload, ['number', 'order_num']));

			if ($status === 'ok' || $status === 'success' || $fulfillment_order_number !== '') {
				if ($fulfillment_order_number === '') {
					$fulfillment_order_number = (string)$request_payload['order_num'];
				}

				$this->repository->markSyncSuccess($order_id, $fulfillment_order_number, $request_payload, $response_payload);
				$this->logger->write('[Bookurierfulfillment] Order synced. order_id=' . $order_id . ' fulfillment_order_num=' . $fulfillment_order_number);
				$this->syncInvoiceIfPossible($order_id, $request_payload);

				return [
					'success' => true,
					'sent' => true,
					'message' => 'Order synced.'
				];
			}

			$error_message = trim(FulfillmentResponseHelper::extractValue($response_payload, ['description', 'message', 'error']));
			$error_message = $error_message !== '' ? $error_message : 'Unknown fulfillment response status.';
			$recovery = $this->recoverAsAlreadySentIfExistsInFulfillment($order, $request_payload, $response_payload, $error_message);

			if (!empty($recovery['success'])) {
				return $recovery;
			}

			$this->repository->markSyncError($order_id, $error_message, $request_payload, $response_payload);

			return [
				'success' => false,
				'sent' => false,
				'message' => $error_message
			];
		} catch (\Throwable $exception) {
			$this->repository->markSyncError($order_id, $exception->getMessage(), $request_payload ?: null, $response_payload ?: null);

			return [
				'success' => false,
				'sent' => false,
				'message' => $exception->getMessage()
			];
		}
	}

	private function backfillEligibleOrders(int $limit): int {
		if ((int)$this->config->get(Settings::SETTING_AUTO_SYNC_ORDERS) !== 1) {
			return 0;
		}

		$status_ids = $this->normalizeStatusIds($this->config->get(Settings::SETTING_SYNC_TRIGGER_STATUS_IDS));

		if (!$status_ids) {
			return 0;
		}

		$orders = $this->order_repository->findEligibleOrdersMissingSync($status_ids, $limit);
		$queued = 0;

		foreach ($orders as $order) {
			if ($this->repository->upsertQueuedOrder($order, (int)($order['order_status_id'] ?? 0))) {
				$queued++;
			}
		}

		if ($queued > 0) {
			$this->logger->write('[Bookurierfulfillment] Backfilled eligible orders into fulfillment queue. count=' . $queued);
		}

		return $queued;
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

	/**
	 * @param array<string, mixed> $order
	 * @param array<string, mixed> $request_payload
	 * @param array<string, mixed> $add_order_response
	 * @return array<string, mixed>
	 */
	private function recoverAsAlreadySentIfExistsInFulfillment(array $order, array $request_payload, array $add_order_response, string $error_message): array {
		$order_number = trim((string)($request_payload['order_num'] ?? ''));

		if ($order_number === '') {
			return ['success' => false];
		}

		try {
			$status_response = $this->getClient()->getOrderStatus($order_number);
		} catch (\Throwable $exception) {
			return ['success' => false];
		}

		$status = strtolower(trim(FulfillmentResponseHelper::extractValue($status_response, ['status'])));

		if ($status !== 'ok' && $status !== 'success') {
			return ['success' => false];
		}

		$order_id = (int)$order['order_id'];
		$fulfillment_order_number = trim(FulfillmentResponseHelper::extractValue($status_response, ['order_num', 'number']));

		if ($fulfillment_order_number === '') {
			$fulfillment_order_number = $order_number;
		}

		$response_payload = [
			'add_order_response' => $add_order_response,
			'get_order_status_response' => $status_response,
			'recovered_existing_order' => true
		];

		$this->repository->markSyncSuccess($order_id, $fulfillment_order_number, $request_payload, $response_payload);
		$this->repository->saveStatusSnapshot(
			$order_id,
			$this->buildStoredStatus(
				FulfillmentResponseHelper::extractValue($status_response, ['order_status', 'order_status_id', 'status_order']),
				FulfillmentResponseHelper::extractValue($status_response, ['order_status_name', 'order_status_text', 'order_status_description'])
			),
			$this->buildStoredStatus(
				FulfillmentResponseHelper::extractValue($status_response, ['courier_status', 'courier_status_id', 'status_courier']),
				FulfillmentResponseHelper::extractValue($status_response, ['courier_status_name', 'courier_status_text', 'courier_status_description'])
			),
			FulfillmentResponseHelper::extractValue($status_response, ['awb', 'awb_code', 'awb_number', 'awb_num']),
			$status_response
		);

		$this->logger->write('[Bookurierfulfillment] Order already existed in fulfillment. order_id=' . $order_id . ' error=' . $error_message);
		$this->syncInvoiceIfPossible($order_id, $request_payload);

		return [
			'success' => true,
			'sent' => true,
			'message' => 'Order already existed in Romania-Fulfillment and was linked successfully.'
		];
	}

	/**
	 * @param array<string, mixed> $request_payload
	 */
	private function syncInvoiceIfPossible(int $order_id, array $request_payload): void {
		if (trim((string)($request_payload['invoice_url'] ?? '')) !== '') {
			return;
		}

		try {
			(new InvoiceSyncService($this->registry))->syncForOrder($order_id);
		} catch (\Throwable $exception) {
			$this->logger->write('[Bookurierfulfillment] Invoice sync after order sync failed. order_id=' . $order_id . ' message=' . $exception->getMessage());
		}
	}

	private function getClient(): FulfillmentClient {
		return new FulfillmentClient(
			(string)$this->config->get(Settings::SETTING_API_USER),
			(string)$this->config->get(Settings::SETTING_API_PASSWORD)
		);
	}

	private function buildStoredStatus(string $status_code, string $status_text): string {
		$status_code = trim($status_code);
		$status_text = trim($status_text);

		if ($status_code !== '' && $status_text !== '') {
			return $status_code . ' - ' . $status_text;
		}

		return $status_code !== '' ? $status_code : $status_text;
	}
}
