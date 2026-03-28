<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class FulfillmentClient {
	private string $api_user;
	private string $api_password;
	private string $base_url;
	private object $api_logger;

	public function __construct(string $api_user = '', string $api_password = '', string $base_url = Settings::API_BASE_URL) {
		$this->api_user = trim($api_user);
		$this->api_password = trim($api_password);
		$this->base_url = rtrim($base_url, '/') . '/';
		$this->api_logger = Platform::createLog(Settings::API_LOG_FILE);
	}

	public function isConfigured(): bool {
		return $this->api_user !== '' && $this->api_password !== '';
	}

	public function ping(): bool {
		$this->getInventory();

		return true;
	}

	/**
	 * @param array<string, mixed> $order_payload
	 * @return array<string, mixed>
	 */
	public function addOrders(array $order_payload): array {
		$this->assertConfigured();

		return $this->requestXml('add_orders.php', [
			'msg' => $this->buildAddOrdersMessage($order_payload)
		]);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function updateInvoice(string $order_number, string $invoice_url): array {
		$this->assertConfigured();

		return $this->requestXml('update_invoice.php', [
			'msg' => $this->buildMessageXml([
				'order_num' => $order_number,
				'invoice_url' => $invoice_url
			])
		]);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getInventory(): array {
		$this->assertConfigured();

		return $this->requestXml('get_inventory.php');
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getOrderStatus(string $order_number): array {
		$this->assertConfigured();

		return $this->requestXml('get_order_status.php', [
			'msg' => $this->buildMessageXml([
				'order_num' => $order_number
			])
		]);
	}

	/**
	 * @param array<string, string> $fields
	 * @return array<string, mixed>
	 */
	private function requestXml(string $endpoint, array $fields = []): array {
		if (!function_exists('curl_init')) {
			throw new ApiException('cURL is not available on this server.');
		}

		$url = $this->base_url . ltrim($endpoint, '/');
		$form = array_merge([
			'userid' => $this->api_user,
			'pwd' => $this->api_password
		], $fields);

		$curl = curl_init($url);

		if ($curl === false) {
			throw new ApiException('Romania-Fulfillment request could not be initialized.');
		}

		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_POST, true);
		curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form));
		curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 15);
		curl_setopt($curl, CURLOPT_TIMEOUT, 60);
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
		curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);

		$request_id = $this->generateRequestId();
		$started_at = microtime(true);
		$this->logRequest($request_id, $endpoint, $url, $form);
		$body = curl_exec($curl);
		$status_code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

		if ($body === false) {
			$error = curl_error($curl);
			curl_close($curl);
			$this->logError($request_id, $endpoint, 'Romania-Fulfillment request failed: ' . $error);

			throw new ApiException('Romania-Fulfillment request failed: ' . $error);
		}

		curl_close($curl);
		$this->logResponse($request_id, $endpoint, $status_code, (string)$body, (int)round((microtime(true) - $started_at) * 1000));

		if ($status_code >= 400) {
			throw new ApiException('Romania-Fulfillment endpoint ' . $endpoint . ' returned HTTP ' . $status_code . '.');
		}

		return $this->parseXmlResponse((string)$body, $endpoint);
	}

	private function assertConfigured(): void {
		if (!$this->isConfigured()) {
			throw new ApiException('Romania-Fulfillment API user or password is missing.');
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function parseXmlResponse(string $body, string $endpoint): array {
		if (trim($body) === '') {
			throw new ApiException('Romania-Fulfillment response from ' . $endpoint . ' is empty.');
		}

		libxml_use_internal_errors(true);
		$xml = simplexml_load_string($body);

		if ($xml === false) {
			$errors = libxml_get_errors();
			libxml_clear_errors();
			$message = isset($errors[0]->message) ? trim((string)$errors[0]->message) : 'Unknown XML error.';

			throw new ApiException('Romania-Fulfillment response from ' . $endpoint . ' is not valid XML: ' . $message);
		}

		return $this->xmlToArray($xml);
	}

	/**
	 * @return array<string, mixed>|string
	 */
	private function xmlToArray(\SimpleXMLElement $element) {
		$children = $element->children();

		if ($children->count() === 0) {
			return trim((string)$element);
		}

		$result = [];

		foreach ($children as $name => $child) {
			$value = $this->xmlToArray($child);

			if (array_key_exists($name, $result)) {
				if (!is_array($result[$name]) || !$this->isSequentialArray($result[$name])) {
					$result[$name] = [$result[$name]];
				}

				$result[$name][] = $value;
			} else {
				$result[$name] = $value;
			}
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $value
	 */
	private function isSequentialArray(array $value): bool {
		return array_keys($value) === range(0, count($value) - 1);
	}

	/**
	 * @param array<string, scalar> $fields
	 */
	private function buildMessageXml(array $fields): string {
		$msg = new \SimpleXMLElement('<msg/>');

		foreach ($fields as $field_name => $field_value) {
			$msg->addChild($field_name, htmlspecialchars((string)$field_value));
		}

		return $this->serializeXmlFragment($msg);
	}

	/**
	 * @param array<string, mixed> $order
	 */
	private function buildAddOrdersMessage(array $order): string {
		$msg = new \SimpleXMLElement('<msg/>');
		$orders_node = $msg->addChild('orders');
		$order_node = $orders_node->addChild('order');
		$scalar_fields = [
			'order_num',
			'receiver',
			'country',
			'city',
			'district',
			'address',
			'zip',
			'phone',
			'email',
			'repayment',
			'currency',
			'insurance',
			'packtype',
			'exchange_pack',
			'courier',
			'awb',
			'obs',
			'invoice_url'
		];

		foreach ($scalar_fields as $field_name) {
			if (!array_key_exists($field_name, $order) || $order[$field_name] === '' || $order[$field_name] === null) {
				continue;
			}

			$order_node->addChild($field_name, htmlspecialchars((string)$order[$field_name]));
		}

		if (!empty($order['products']) && is_array($order['products'])) {
			$products_node = $order_node->addChild('products');

			foreach ($order['products'] as $product) {
				if (!is_array($product)) {
					continue;
				}

				$product_node = $products_node->addChild('product');
				$product_node->addChild('barcode', htmlspecialchars((string)($product['barcode'] ?? '')));
				$product_node->addChild('quantity', (string)(int)($product['quantity'] ?? 0));
			}
		}

		return $this->serializeXmlFragment($msg);
	}

	private function serializeXmlFragment(\SimpleXMLElement $xml): string {
		$raw = (string)$xml->asXML();
		$without_declaration = preg_replace('/^\s*<\?xml[^>]*\?>\s*/', '', $raw);

		return trim((string)$without_declaration);
	}

	/**
	 * @param array<string, string> $form
	 */
	private function logRequest(string $request_id, string $endpoint, string $url, array $form): void {
		$form['pwd'] = '[redacted]';
		$this->api_logger->write('[FulfillmentApi][request] ' . json_encode([
			'request_id' => $request_id,
			'endpoint' => $endpoint,
			'url' => $url,
			'payload' => $form
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}

	private function logResponse(string $request_id, string $endpoint, int $status_code, string $body, int $duration_ms): void {
		$this->api_logger->write('[FulfillmentApi][response] ' . json_encode([
			'request_id' => $request_id,
			'endpoint' => $endpoint,
			'status_code' => $status_code,
			'duration_ms' => $duration_ms,
			'body' => $body
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}

	private function logError(string $request_id, string $endpoint, string $message): void {
		$this->api_logger->write('[FulfillmentApi][error] ' . json_encode([
			'request_id' => $request_id,
			'endpoint' => $endpoint,
			'message' => $message
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}

	private function generateRequestId(): string {
		try {
			return bin2hex(random_bytes(8));
		} catch (\Throwable $exception) {
			return uniqid('ful_', true);
		}
	}
}
