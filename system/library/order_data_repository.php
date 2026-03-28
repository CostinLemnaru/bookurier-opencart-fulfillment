<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class OrderDataRepository {
	private object $db;
	/** @var array<string, bool> */
	private array $table_exists = [];

	public function __construct(object $db) {
		$this->db = $db;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getOrder(int $order_id): ?array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "' LIMIT 1");

		if (!$query->num_rows) {
			return null;
		}

		$row = $query->row;
		$row['bookurierfulfillment_order_num'] = 'OC-' . $order_id;

		return $row;
	}

	/**
	 * @param array<int, int> $status_ids
	 * @return array<int, array<string, mixed>>
	 */
	public function findEligibleOrdersMissingSync(array $status_ids, int $limit = 50): array {
		$status_ids = array_values(array_unique(array_filter(array_map('intval', $status_ids))));
		$limit = max(1, $limit);

		if (!$status_ids) {
			return [];
		}

		$query = $this->db->query(
			"SELECT `o`.* FROM `" . DB_PREFIX . "order` `o`
			LEFT JOIN `" . Settings::fulfillmentTable(DB_PREFIX) . "` `bfo` ON (`bfo`.`order_id` = `o`.`order_id`)
			WHERE `o`.`order_status_id` IN (" . implode(',', $status_ids) . ")
				AND (`bfo`.`order_id` IS NULL OR COALESCE(`bfo`.`sync_status`, '') NOT IN ('sent', 'queued', 'error'))
			ORDER BY `o`.`date_modified` ASC, `o`.`order_id` ASC
			LIMIT " . $limit
		);

		$rows = [];

		foreach ($query->rows as $row) {
			$row['bookurierfulfillment_order_num'] = 'OC-' . (int)$row['order_id'];
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function getOrderProducts(int $order_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $order_id . "' ORDER BY `order_product_id` ASC");

		return $query->rows;
	}

	public function getProductBarcode(int $product_id): string {
		if ($product_id <= 0) {
			return '';
		}

		$barcode = $this->getProductCodeBarcode($product_id);

		if ($barcode !== '') {
			return $barcode;
		}

		$query = $this->db->query("SELECT `ean` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . $product_id . "' LIMIT 1");

		return trim((string)($query->row['ean'] ?? ''));
	}

	public function getCurrentQuantityByBarcode(string $barcode): ?int {
		$target = $this->findStockTargetByBarcode($barcode);

		if ($target === null) {
			return null;
		}

		$query = $this->db->query("SELECT `quantity` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$target['product_id'] . "' LIMIT 1");

		return $query->num_rows ? (int)$query->row['quantity'] : null;
	}

	/**
	 * @return array<string, int>|null
	 */
	public function findStockTargetByBarcode(string $barcode): ?array {
		$barcode = trim($barcode);

		if ($barcode === '') {
			return null;
		}

		if ($this->tableExists(DB_PREFIX . 'product_code')) {
			$query = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product_code` WHERE LOWER(`code`) = 'ean' AND `value` = '" . $this->db->escape($barcode) . "' ORDER BY `product_id` ASC LIMIT 1");

			if ($query->num_rows) {
				return [
					'product_id' => (int)$query->row['product_id']
				];
			}
		}

		$query = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `ean` = '" . $this->db->escape($barcode) . "' ORDER BY `product_id` ASC");

		if (!$query->num_rows) {
			return null;
		}

		return [
			'product_id' => (int)$query->row['product_id']
		];
	}

	public function updateProductQuantity(int $product_id, int $quantity): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `quantity` = '" . (int)$quantity . "', `date_modified` = NOW() WHERE `product_id` = '" . (int)$product_id . "'");
	}

	public function getOrderStatusName(int $order_status_id, int $language_id = 0): string {
		if ($order_status_id <= 0) {
			return '';
		}

		$sql = "SELECT `name` FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` = '" . $order_status_id . "'";

		if ($language_id > 0) {
			$sql .= " AND `language_id` = '" . $language_id . "'";
		}

		$sql .= " ORDER BY `language_id` ASC LIMIT 1";

		$query = $this->db->query($sql);

		return trim((string)($query->row['name'] ?? ''));
	}

	public function hasInvoice(array $order): bool {
		return (int)($order['invoice_no'] ?? 0) > 0;
	}

	public function getInvoiceDisplayNumber(array $order): string {
		$invoice_no = (int)($order['invoice_no'] ?? 0);

		if ($invoice_no <= 0) {
			return '';
		}

		return trim((string)($order['invoice_prefix'] ?? '')) . $invoice_no;
	}

	public function resolveLatestCourierAwb(int $order_id): string {
		$table = DB_PREFIX . 'bookurier_awb';

		if (!$this->tableExists($table)) {
			return '';
		}

		$query = $this->db->query("SELECT `awb_code` FROM `" . $table . "` WHERE `order_id` = '" . (int)$order_id . "' AND `awb_code` <> '' LIMIT 1");

		return trim((string)($query->row['awb_code'] ?? ''));
	}

	public function getStoreBaseUrl(array $order): string {
		$store_url = trim((string)($order['store_url'] ?? ''));

		if ($store_url !== '') {
			return rtrim($store_url, '/') . '/';
		}

		if (defined('HTTP_CATALOG')) {
			return rtrim((string)HTTP_CATALOG, '/') . '/';
		}

		if (defined('HTTPS_CATALOG')) {
			return rtrim((string)HTTPS_CATALOG, '/') . '/';
		}

		return '';
	}

	private function getProductCodeBarcode(int $product_id): string {
		if ($product_id <= 0 || !$this->tableExists(DB_PREFIX . 'product_code')) {
			return '';
		}

		$query = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "product_code` WHERE `product_id` = '" . $product_id . "' AND LOWER(`code`) = 'ean' AND `value` <> '' ORDER BY `product_code_id` ASC LIMIT 1");

		return trim((string)($query->row['value'] ?? ''));
	}

	private function tableExists(string $table): bool {
		if (array_key_exists($table, $this->table_exists)) {
			return $this->table_exists[$table];
		}

		$query = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($table) . "'");
		$this->table_exists[$table] = (bool)$query->num_rows;

		return $this->table_exists[$table];
	}
}
