<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class InventorySyncService {
	private object $registry;
	private object $config;
	private object $db;
	private object $logger;
	private OrderDataRepository $order_repository;

	public function __construct(object $registry) {
		$this->registry = $registry;
		$this->config = $registry->get('config');
		$this->db = $registry->get('db');
		$this->logger = Platform::createLog(Settings::LOG_FILE);
		$this->order_repository = new OrderDataRepository($this->db);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function sync(): array {
		if (!(int)$this->config->get(Settings::SETTING_UPDATE_STOCK)) {
			return [
				'success' => false,
				'message' => 'Stock sync is disabled.',
				'total' => 0,
				'updated' => 0,
				'unmatched' => 0,
				'skipped' => 0
			];
		}

		try {
			$payload = $this->getClient()->getInventory();
			$products = $this->extractProductRows($payload);
			$total = count($products);
			$updated = 0;
			$unmatched = 0;
			$skipped = 0;

			foreach ($products as $product) {
				$barcode = trim((string)($product['barcode'] ?? ''));

				if ($barcode === '') {
					$skipped++;
					continue;
				}

				$quantity = $this->resolveQuantity($product);

				if ($quantity === null) {
					$skipped++;
					continue;
				}

				$target = $this->order_repository->findStockTargetByBarcode($barcode);

				if ($target === null) {
					$unmatched++;
					$this->logger->write('[Bookurierfulfillment] Inventory barcode not matched to OpenCart EAN. barcode=' . $barcode . ' quantity=' . $quantity);
					continue;
				}

				$this->order_repository->updateProductQuantity((int)$target['product_id'], max(0, $quantity));
				$updated++;
			}

			return [
				'success' => true,
				'message' => sprintf('Inventory sync finished. total=%d, updated=%d, unmatched=%d, skipped=%d', $total, $updated, $unmatched, $skipped),
				'total' => $total,
				'updated' => $updated,
				'unmatched' => $unmatched,
				'skipped' => $skipped
			];
		} catch (\Throwable $exception) {
			$this->logger->write('[Bookurierfulfillment] Inventory sync failed. message=' . $exception->getMessage());

			return [
				'success' => false,
				'message' => $exception->getMessage(),
				'total' => 0,
				'updated' => 0,
				'unmatched' => 0,
				'skipped' => 0
			];
		}
	}

	private function getClient(): FulfillmentClient {
		return new FulfillmentClient(
			(string)$this->config->get(Settings::SETTING_API_USER),
			(string)$this->config->get(Settings::SETTING_API_PASSWORD)
		);
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return array<int, array<string, mixed>>
	 */
	private function extractProductRows(array $payload): array {
		$node = null;

		if (isset($payload['products']) && is_array($payload['products']) && array_key_exists('product', $payload['products'])) {
			$node = $payload['products']['product'];
		} elseif (isset($payload['response']) && is_array($payload['response']) && isset($payload['response']['products']) && is_array($payload['response']['products']) && array_key_exists('product', $payload['response']['products'])) {
			$node = $payload['response']['products']['product'];
		} elseif (array_key_exists('product', $payload)) {
			$node = $payload['product'];
		}

		if ($node === null) {
			return [];
		}

		if (!is_array($node)) {
			return [];
		}

		if ($this->looksLikeProductRow($node)) {
			return [$node];
		}

		if (!$this->isAssoc($node)) {
			$rows = [];

			foreach ($node as $entry) {
				if (is_array($entry) && $this->looksLikeProductRow($entry)) {
					$rows[] = $entry;
				}
			}

			return $rows;
		}

		return [];
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function looksLikeProductRow(array $row): bool {
		return array_key_exists('barcode', $row) || array_key_exists('stock', $row) || array_key_exists('sale_stock', $row);
	}

	/**
	 * @param array<string, mixed> $value
	 */
	private function isAssoc(array $value): bool {
		return array_keys($value) !== range(0, count($value) - 1);
	}

	/**
	 * @param array<string, mixed> $product
	 */
	private function resolveQuantity(array $product): ?int {
		$sale_stock = $this->toIntegerOrNull($product['sale_stock'] ?? null);

		if ($sale_stock !== null) {
			return max(0, $sale_stock);
		}

		$stock = $this->toIntegerOrNull($product['stock'] ?? null);

		if ($stock !== null) {
			return max(0, $stock);
		}

		return null;
	}

	/**
	 * @param mixed $value
	 */
	private function toIntegerOrNull($value): ?int {
		if ($value === null) {
			return null;
		}

		if (is_string($value)) {
			$value = trim($value);

			if ($value === '' || !is_numeric($value)) {
				return null;
			}
		}

		if (!is_numeric($value)) {
			return null;
		}

		return (int)round((float)$value);
	}
}
