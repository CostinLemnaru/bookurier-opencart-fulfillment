<?php
require_once DIR_SYSTEM . 'library/extension/bookurierfulfillment_bootstrap.php';

use Opencart\System\Library\Extension\Bookurierfulfillment\InvoiceHtmlRenderer;
use Opencart\System\Library\Extension\Bookurierfulfillment\InvoiceUrlService;
use Opencart\System\Library\Extension\Bookurierfulfillment\OrderDataRepository;

class ControllerExtensionModuleBookurierfulfillmentInvoice extends Controller {
	public function index() {
		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$token = trim((string)($this->request->get['token'] ?? ''));
		$order_repository = new OrderDataRepository($this->db);
		$order = $order_repository->getOrder($order_id);

		if (!$order) {
			http_response_code(404);
			$this->response->addHeader('Content-Type: text/plain; charset=UTF-8');
			$this->response->setOutput('Order not found.');
			return;
		}

		$invoice_url_service = new InvoiceUrlService($this->config, $order_repository);

		if (!$invoice_url_service->validateForOrder($order, $token)) {
			http_response_code(403);
			$this->response->addHeader('Content-Type: text/plain; charset=UTF-8');
			$this->response->setOutput('Invalid token.');
			return;
		}

		$invoice_number = $order_repository->getInvoiceDisplayNumber($order);

		if ($invoice_number === '') {
			http_response_code(404);
			$this->response->addHeader('Content-Type: text/plain; charset=UTF-8');
			$this->response->setOutput('Invoice not found.');
			return;
		}

		$html = (new InvoiceHtmlRenderer())->render($order, $order_repository->getOrderProducts($order_id), $invoice_number);
		$this->response->addHeader('Content-Type: text/html; charset=UTF-8');
		$this->response->setOutput($html);
	}
}
