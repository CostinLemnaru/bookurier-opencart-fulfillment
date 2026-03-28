<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class InvoiceSyncService {
	private object $registry;
	private object $config;
	private object $db;
	private object $logger;
	private FulfillmentOrderRepository $repository;
	private OrderDataRepository $order_repository;
	private InvoiceUrlService $invoice_url_service;

	public function __construct(object $registry) {
		$this->registry = $registry;
		$this->config = $registry->get('config');
		$this->db = $registry->get('db');
		$this->logger = Platform::createLog(Settings::LOG_FILE);
		$this->repository = new FulfillmentOrderRepository($this->db);
		$this->order_repository = new OrderDataRepository($this->db);
		$this->invoice_url_service = new InvoiceUrlService($this->config, $this->order_repository);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function syncForOrder(int $order_id): array {
		$order = $this->order_repository->getOrder($order_id);

		if (!$order) {
			return [
				'success' => false,
				'skipped' => true,
				'message' => 'Order not found.'
			];
		}

		$row = $this->repository->findByOrderId($order_id);

		if (!$row) {
			return [
				'success' => false,
				'skipped' => true,
				'message' => 'Order is not synced to fulfillment yet.'
			];
		}

		$sync_status = strtolower(trim((string)($row['sync_status'] ?? '')));

		if ($sync_status !== 'sent') {
			return [
				'success' => false,
				'skipped' => true,
				'message' => 'Order sync status is "' . (string)($row['sync_status'] ?? '') . '".'
			];
		}

		$invoice_url = $this->invoice_url_service->buildForOrder($order);

		if ($invoice_url === '') {
			return [
				'success' => false,
				'skipped' => true,
				'message' => 'Order has no invoice URL yet.'
			];
		}

		$order_number = trim((string)($row['fulfillment_order_num'] ?? ''));

		if ($order_number === '') {
			$order_number = (string)$order['bookurierfulfillment_order_num'];
		}

		$response = $this->getClient()->updateInvoice($order_number, $invoice_url);
		$status = strtolower(trim(FulfillmentResponseHelper::extractValue($response, ['status'])));
		$message = trim(FulfillmentResponseHelper::extractValue($response, ['description', 'message', 'error']));

		if ($status === 'ok' || $status === 'success') {
			$this->logger->write('[Bookurierfulfillment] Invoice URL synced. order_id=' . $order_id . ' order_num=' . $order_number);

			return [
				'success' => true,
				'skipped' => false,
				'message' => $message !== '' ? $message : 'Invoice synced.'
			];
		}

		if ($this->isDuplicateInvoiceMessage($message)) {
			$this->logger->write('[Bookurierfulfillment] Invoice URL already present. order_id=' . $order_id . ' order_num=' . $order_number);

			return [
				'success' => true,
				'skipped' => false,
				'message' => $message
			];
		}

		return [
			'success' => false,
			'skipped' => false,
			'message' => $message !== '' ? $message : 'Fulfillment did not acknowledge invoice update.'
		];
	}

	private function getClient(): FulfillmentClient {
		return new FulfillmentClient(
			(string)$this->config->get(Settings::SETTING_API_USER),
			(string)$this->config->get(Settings::SETTING_API_PASSWORD)
		);
	}

	private function isDuplicateInvoiceMessage(string $message): bool {
		$message = strtolower(trim($message));

		return $message !== '' && (
			strpos($message, 'already') !== false
			|| strpos($message, 'exist') !== false
			|| strpos($message, 'duplicate') !== false
		);
	}
}
