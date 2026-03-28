<?php
require_once DIR_SYSTEM . 'library/extension/bookurierfulfillment_bootstrap.php';

use Opencart\System\Library\Extension\Bookurierfulfillment\AdminOrderSyncService;

class ControllerExtensionModuleBookurierfulfillmentPanel extends Controller {
	public function tab($order_id = 0) {
		return $this->renderPanel((int)$order_id);
	}

	public function panel() {
		$this->response->setOutput($this->renderPanel($this->getOrderId()));
	}

	public function sync() {
		$this->load->language('extension/module/bookurierfulfillment/panel');
		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/module/bookurierfulfillment/panel')) {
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

	private function renderPanel($order_id) {
		$this->load->language('extension/module/bookurierfulfillment/panel');
		$data = ['error' => ''];

		if (!$this->user->hasPermission('access', 'extension/module/bookurierfulfillment/panel')) {
			$data['error'] = $this->language->get('error_permission');

			return $this->load->view('extension/module/bookurierfulfillment/panel', $data);
		}

		if ((int)$order_id <= 0) {
			$data['error'] = $this->language->get('error_order_id');

			return $this->load->view('extension/module/bookurierfulfillment/panel', $data);
		}

		try {
			$context = (new AdminOrderSyncService($this->registry))->getOrderContext((int)$order_id);
			$record = is_array($context['record']) ? $context['record'] : [];

			$data = array_merge($data, [
				'order_id' => (int)$order_id,
				'panel_url' => str_replace('&amp;', '&', $this->url->link('extension/module/bookurierfulfillment/panel/panel', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$order_id, true)),
				'sync_url' => str_replace('&amp;', '&', $this->url->link('extension/module/bookurierfulfillment/panel/sync', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$order_id, true)),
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

		return $this->load->view('extension/module/bookurierfulfillment/panel', $data);
	}

	private function getOrderId() {
		return (int)($this->request->post['order_id'] ?? $this->request->get['order_id'] ?? 0);
	}
}
