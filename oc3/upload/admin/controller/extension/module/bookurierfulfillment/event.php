<?php
require_once DIR_SYSTEM . 'library/extension/bookurierfulfillment_bootstrap.php';

use Opencart\System\Library\Extension\Bookurierfulfillment\InvoiceSyncService;

class ControllerExtensionModuleBookurierfulfillmentEvent extends Controller {
	public function orderInfoBefore(&$route, &$data, &$output) {
		$order_id = (int)($data['order_id'] ?? 0);

		if ($order_id <= 0) {
			return;
		}

		$this->load->language('extension/module/bookurierfulfillment/panel');

		if (!isset($data['tabs']) || !is_array($data['tabs'])) {
			$data['tabs'] = [];
		}

		$data['tabs'][] = [
			'code' => 'bookurier_fulfillment',
			'title' => $this->language->get('tab_bookurier_fulfillment'),
			'content' => $this->load->controller('extension/module/bookurierfulfillment/panel/tab', $order_id)
		];
	}

	public function invoiceCreated(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_bookurierfulfillment_status')) {
			return;
		}

		$order_id = (int)($args[0] ?? 0);

		if ($order_id <= 0) {
			return;
		}

		try {
			(new InvoiceSyncService($this->registry))->syncForOrder($order_id);
		} catch (\Throwable $exception) {
		}
	}
}
