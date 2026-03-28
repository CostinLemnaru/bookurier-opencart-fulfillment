<?php
namespace Opencart\Admin\Controller\Extension\Bookurierfulfillment\Sale;

use Opencart\System\Library\Extension\Bookurierfulfillment\AdminOrderSyncService;
use Opencart\System\Library\Extension\Bookurierfulfillment\Settings;

class Fulfillment extends \Opencart\System\Engine\Controller {
	public function tab($order_id = 0): string {
		return $this->renderPanel((int)$order_id);
	}

	public function panel(): void {
		$this->response->setOutput($this->renderPanel($this->getOrderId()));
	}

	public function sync(): void {
		$this->load->language('extension/bookurierfulfillment/sale/fulfillment');
		$json = [];

		if (!$this->user->hasPermission('modify', Settings::ADMIN_PANEL_ROUTE)) {
			$json['error'] = $this->language->get('error_permission');
		}

		$order_id = $this->getOrderId();

		if (!$json && $order_id <= 0) {
			$json['error'] = $this->language->get('error_order_id');
		}

		if (!$json) {
			try {
				$result = (new AdminOrderSyncService($this->registry))->syncFromAdminPanel($order_id);
				$json['success'] = (string)($result['message'] ?? $this->language->get('text_success'));
			} catch (\Throwable $exception) {
				$json['error'] = $exception->getMessage();
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function renderPanel(int $order_id): string {
		$this->load->language('extension/bookurierfulfillment/sale/fulfillment');
		$data = ['error' => ''];

		if (!$this->user->hasPermission('access', Settings::ADMIN_PANEL_ROUTE)) {
			$data['error'] = $this->language->get('error_permission');

			return $this->load->view('extension/bookurierfulfillment/sale/fulfillment', $data);
		}

		if ($order_id <= 0) {
			$data['error'] = $this->language->get('error_order_id');

			return $this->load->view('extension/bookurierfulfillment/sale/fulfillment', $data);
		}

		try {
			$context = (new AdminOrderSyncService($this->registry))->getOrderContext($order_id);
			$record = is_array($context['record']) ? $context['record'] : [];

			$data = array_merge($data, [
				'order_id' => $order_id,
				'panel_url' => str_replace('&amp;', '&', $this->url->link(Settings::ADMIN_PANEL_ROUTE . '.panel', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $order_id)),
				'sync_url' => str_replace('&amp;', '&', $this->url->link(Settings::ADMIN_PANEL_ROUTE . '.sync', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . $order_id)),
				'sync_status' => (string)($record['sync_status'] ?? $this->language->get('text_not_synced')),
				'fulfillment_order_num' => (string)($record['fulfillment_order_num'] ?? ''),
				'order_status' => (string)($record['order_status'] ?? ''),
				'courier_status' => (string)($record['courier_status'] ?? ''),
				'awb_code' => (string)($record['awb_code'] ?? ''),
				'last_error' => (string)($record['last_error'] ?? ''),
				'action_hint' => !empty($record['fulfillment_order_num']) && strtolower((string)($record['sync_status'] ?? '')) === 'sent'
					? $this->language->get('text_action_hint_refresh')
					: $this->language->get('text_action_hint_send')
			]);
		} catch (\Throwable $exception) {
			$data['error'] = $exception->getMessage();
		}

		return $this->load->view('extension/bookurierfulfillment/sale/fulfillment', $data);
	}

	private function getOrderId(): int {
		return (int)($this->request->post['order_id'] ?? $this->request->get['order_id'] ?? 0);
	}
}
