<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class AdminOrderSyncService {
	private object $registry;
	private object $db;
	private FulfillmentOrderRepository $repository;
	private OrderDataRepository $order_repository;

	public function __construct(object $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->repository = new FulfillmentOrderRepository($this->db);
		$this->order_repository = new OrderDataRepository($this->db);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getOrderContext(int $order_id): array {
		$order = $this->order_repository->getOrder($order_id);

		if (!$order) {
			throw new \RuntimeException('Order not found.');
		}

		return [
			'order' => $order,
			'record' => $this->repository->findByOrderId($order_id) ?? []
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function syncFromAdminPanel(int $order_id): array {
		$row = $this->repository->findByOrderId($order_id);
		$is_sent = is_array($row)
			&& strtolower(trim((string)($row['sync_status'] ?? ''))) === 'sent'
			&& trim((string)($row['fulfillment_order_num'] ?? '')) !== '';

		if ($is_sent) {
			$result = (new OrderStatusSyncService($this->registry))->syncOrderById($order_id);

			return [
				'success' => !empty($result['success']),
				'mode' => 'status_sync',
				'message' => (string)($result['message'] ?? ''),
				'result' => $result
			];
		}

		$order = $this->order_repository->getOrder($order_id);

		if (!$order) {
			throw new \RuntimeException('Order not found.');
		}

		$this->repository->upsertQueuedOrder($order, (int)($order['order_status_id'] ?? 0));
		$result = (new OrderSyncService($this->registry))->syncOrderById($order_id);

		return [
			'success' => !empty($result['success']),
			'mode' => 'send_order',
			'message' => (string)($result['message'] ?? ''),
			'result' => $result
		];
	}
}
