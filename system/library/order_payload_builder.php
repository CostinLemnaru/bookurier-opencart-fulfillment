<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class OrderPayloadBuilder {
	private OrderDataRepository $order_repository;
	private InvoiceUrlService $invoice_url_service;

	public function __construct(OrderDataRepository $order_repository, InvoiceUrlService $invoice_url_service) {
		$this->order_repository = $order_repository;
		$this->invoice_url_service = $invoice_url_service;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function buildForOrder(int $order_id): array {
		$order = $this->order_repository->getOrder($order_id);

		if (!$order) {
			throw new \RuntimeException('Order not found.');
		}

		$products = $this->mapProducts($order_id);
		$address = $this->resolveAddress($order);

		return [
			'order_num' => (string)$order['bookurierfulfillment_order_num'],
			'receiver' => $this->resolveReceiver($order),
			'country' => $this->resolveCountry($order),
			'city' => trim((string)($order['shipping_city'] ?: $order['payment_city'] ?? '')),
			'district' => $this->resolveDistrict($order),
			'address' => $address,
			'zip' => trim((string)($order['shipping_postcode'] ?: $order['payment_postcode'] ?? '')),
			'phone' => trim((string)($order['telephone'] ?? '')),
			'email' => trim((string)($order['email'] ?? '')),
			'repayment' => number_format($this->resolveRepaymentAmount($order), 2, '.', ''),
			'currency' => strtoupper(trim((string)($order['currency_code'] ?? 'RON'))) ?: 'RON',
			'insurance' => '0',
			'packtype' => '1',
			'exchange_pack' => '0',
			'courier' => $this->resolveCourierName($order),
			'awb' => $this->order_repository->resolveLatestCourierAwb($order_id),
			'obs' => 'Order #' . (int)$order_id,
			'invoice_url' => $this->invoice_url_service->buildForOrder($order),
			'products' => $products
		];
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function mapProducts(int $order_id): array {
		$rows = $this->order_repository->getOrderProducts($order_id);

		if (!$rows) {
			throw new \RuntimeException('Order has no products to sync.');
		}

		$products = [];

		foreach ($rows as $row) {
			$quantity = (int)($row['quantity'] ?? 0);

			if ($quantity <= 0) {
				continue;
			}

			$barcode = $this->order_repository->getProductBarcode((int)($row['product_id'] ?? 0));

			if ($barcode === '') {
				throw new \RuntimeException('Missing EAN barcode for product "' . (string)($row['name'] ?? 'unknown') . '".');
			}

			$products[] = [
				'barcode' => $barcode,
				'quantity' => $quantity
			];
		}

		if (!$products) {
			throw new \RuntimeException('Order has no valid product lines for fulfillment sync.');
		}

		return $products;
	}

	/**
	 * @param array<string, mixed> $order
	 */
	private function resolveReceiver(array $order): string {
		$receiver = trim((string)($order['shipping_firstname'] ?? '') . ' ' . (string)($order['shipping_lastname'] ?? ''));

		if ($receiver !== '') {
			return $receiver;
		}

		$receiver = trim((string)($order['firstname'] ?? '') . ' ' . (string)($order['lastname'] ?? ''));

		return $receiver !== '' ? $receiver : 'Client';
	}

	/**
	 * @param array<string, mixed> $order
	 */
	private function resolveCountry(array $order): string {
		$country = trim((string)($order['shipping_country'] ?: $order['payment_country'] ?? ''));

		return $country !== '' ? $country : 'Romania';
	}

	/**
	 * @param array<string, mixed> $order
	 */
	private function resolveDistrict(array $order): string {
		$district = trim((string)($order['shipping_zone'] ?: $order['payment_zone'] ?? ''));

		if ($district !== '') {
			return $district;
		}

		return trim((string)($order['shipping_city'] ?: $order['payment_city'] ?? ''));
	}

	/**
	 * @param array<string, mixed> $order
	 */
	private function resolveAddress(array $order): string {
		$address_1 = trim((string)($order['shipping_address_1'] ?: $order['payment_address_1'] ?? ''));
		$address_2 = trim((string)($order['shipping_address_2'] ?: $order['payment_address_2'] ?? ''));

		if ($address_1 === '') {
			return $address_2;
		}

		if ($address_2 === '') {
			return $address_1;
		}

		if (strcasecmp($address_1, $address_2) === 0) {
			return $address_1;
		}

		return $address_1 . ', ' . $address_2;
	}

	/**
	 * @param array<string, mixed> $order
	 */
	private function resolveRepaymentAmount(array $order): float {
		$payment_code = strtolower($this->resolveOrderMethodCode($order['payment_method'] ?? ''));
		$payment_method = strtolower($this->resolveOrderMethodName($order['payment_method'] ?? ''));
		$is_cod = strpos($payment_code, 'cod') !== false
			|| strpos($payment_method, 'cod') !== false
			|| strpos($payment_method, 'cash') !== false
			|| strpos($payment_method, 'ramburs') !== false;

		return $is_cod ? (float)($order['total'] ?? 0) : 0.0;
	}

	/**
	 * @param array<string, mixed> $order
	 */
	private function resolveCourierName(array $order): string {
		$shipping_method_name = $this->resolveOrderMethodName($order['shipping_method'] ?? '');
		$shipping_method_code = strtolower($this->resolveOrderMethodCode($order['shipping_method'] ?? ''));
		$shipping_method = strtolower($shipping_method_name);

		if (strpos($shipping_method, 'sameday') !== false || strpos($shipping_method_code, 'sameday') !== false) {
			return 'Sameday';
		}

		if ($shipping_method_name !== '') {
			return $shipping_method_name;
		}

		return trim((string)($order['shipping_method'] ?? ''));
	}

	/**
	 * @param mixed $value
	 */
	private function resolveOrderMethodName($value): string {
		$method = $this->parseOrderMethod($value);

		if ($method !== null) {
			return trim((string)($method['name'] ?? ''));
		}

		return trim((string)$value);
	}

	/**
	 * @param mixed $value
	 */
	private function resolveOrderMethodCode($value): string {
		$method = $this->parseOrderMethod($value);

		if ($method !== null) {
			return trim((string)($method['code'] ?? ''));
		}

		return '';
	}

	/**
	 * @param mixed $value
	 * @return array<string, mixed>|null
	 */
	private function parseOrderMethod($value): ?array {
		if (!is_string($value)) {
			return null;
		}

		$value = trim($value);

		if ($value === '' || ($value[0] !== '{' && $value[0] !== '[')) {
			return null;
		}

		$decoded = json_decode($value, true);

		return is_array($decoded) ? $decoded : null;
	}
}
