<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class InvoiceUrlService {
	private object $config;
	private OrderDataRepository $order_repository;

	public function __construct(object $config, OrderDataRepository $order_repository) {
		$this->config = $config;
		$this->order_repository = $order_repository;
	}

	/**
	 * @param array<string, mixed> $order
	 */
	public function buildForOrder(array $order): string {
		if (!$this->order_repository->hasInvoice($order)) {
			return '';
		}

		$secret = trim((string)$this->config->get(Settings::SETTING_PUBLIC_SECRET));

		if ($secret === '') {
			return '';
		}

		$base_url = $this->order_repository->getStoreBaseUrl($order);

		if ($base_url === '') {
			return '';
		}

		$route = Platform::catalogModuleRoute(Settings::MODULE_CODE, 'invoice');
		$order_id = (int)($order['order_id'] ?? 0);
		$signature = $this->buildSignature($order_id, $this->order_repository->getInvoiceDisplayNumber($order), $secret);

		return $base_url . 'index.php?route=' . rawurlencode($route) . '&order_id=' . $order_id . '&token=' . rawurlencode($signature);
	}

	/**
	 * @param array<string, mixed> $order
	 */
	public function validateForOrder(array $order, string $token): bool {
		$token = trim($token);

		if ($token === '' || !$this->order_repository->hasInvoice($order)) {
			return false;
		}

		$secret = trim((string)$this->config->get(Settings::SETTING_PUBLIC_SECRET));

		if ($secret === '') {
			return false;
		}

		return hash_equals($this->buildSignature((int)$order['order_id'], $this->order_repository->getInvoiceDisplayNumber($order), $secret), $token);
	}

	private function buildSignature(int $order_id, string $invoice_number, string $secret): string {
		return hash_hmac('sha256', 'invoice|' . $order_id . '|' . $invoice_number, $secret);
	}
}
