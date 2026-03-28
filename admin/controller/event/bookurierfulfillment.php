<?php
namespace Opencart\Admin\Controller\Extension\Bookurierfulfillment\Event;

use Opencart\System\Library\Extension\Bookurierfulfillment\InvoiceSyncService;
use Opencart\System\Library\Extension\Bookurierfulfillment\Settings;

class Bookurierfulfillment extends \Opencart\System\Engine\Controller {
	public function orderInfoBefore(string &$route, array &$data, string &$code, string &$output): void {
		$order_id = (int)($data['order_id'] ?? 0);

		if ($order_id <= 0) {
			return;
		}

		$this->load->language('extension/bookurierfulfillment/sale/fulfillment');

		if (!isset($data['tabs']) || !is_array($data['tabs'])) {
			$data['tabs'] = [];
		}

		$data['tabs'][] = [
			'code' => 'bookurier_fulfillment',
			'title' => $this->language->get('tab_bookurier_fulfillment'),
			'content' => $this->load->controller(Settings::ADMIN_PANEL_ROUTE . '.tab', $order_id)
		];
	}

	public function invoiceCreated(string &$route, array &$args, &$output): void {
		if (!(int)$this->config->get(Settings::SETTING_STATUS)) {
			return;
		}

		$order_id = (int)($args[0] ?? 0);

		if ($order_id <= 0) {
			return;
		}

		try {
			(new InvoiceSyncService($this->registry))->syncForOrder($order_id);
		} catch (\Throwable $exception) {
			// keep event silent, invoice sync is best-effort
		}
	}
}
