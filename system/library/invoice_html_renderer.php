<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class InvoiceHtmlRenderer {
	/**
	 * @param array<string, mixed> $order
	 * @param array<int, array<string, mixed>> $products
	 */
	public function render(array $order, array $products, string $invoice_number): string {
		$rows = '';

		foreach ($products as $product) {
			$name = $this->escape((string)($product['name'] ?? ''));
			$model = $this->escape((string)($product['model'] ?? ''));
			$quantity = (int)($product['quantity'] ?? 0);
			$price = number_format((float)($product['price'] ?? 0), 2, '.', '');
			$total = number_format((float)($product['total'] ?? 0), 2, '.', '');

			$rows .= '<tr>'
				. '<td>' . $name . ($model !== '' ? '<div class="muted">' . $model . '</div>' : '') . '</td>'
				. '<td class="num">' . $quantity . '</td>'
				. '<td class="num">' . $price . '</td>'
				. '<td class="num">' . $total . '</td>'
				. '</tr>';
		}

		$shipping_address = $this->escape(trim((string)($order['shipping_firstname'] ?? '') . ' ' . (string)($order['shipping_lastname'] ?? '')))
			. '<br>' . $this->escape((string)($order['shipping_address_1'] ?? ''))
			. (!empty($order['shipping_address_2']) ? '<br>' . $this->escape((string)$order['shipping_address_2']) : '')
			. '<br>' . $this->escape(trim((string)($order['shipping_postcode'] ?? '') . ' ' . (string)($order['shipping_city'] ?? '')))
			. '<br>' . $this->escape((string)($order['shipping_zone'] ?? ''))
			. '<br>' . $this->escape((string)($order['shipping_country'] ?? ''));

		$total = number_format((float)($order['total'] ?? 0), 2, '.', '');
		$order_number = 'OC-' . (int)($order['order_id'] ?? 0);

		return '<!doctype html><html><head><meta charset="utf-8"><title>Invoice ' . $this->escape($invoice_number) . '</title>'
			. '<style>'
			. 'body{font-family:Arial,sans-serif;margin:32px;color:#111;}'
			. 'h1{margin:0 0 8px;font-size:28px;}'
			. 'h2{margin:24px 0 8px;font-size:18px;}'
			. '.meta{color:#555;margin-bottom:24px;}'
			. '.grid{display:grid;grid-template-columns:1fr 1fr;gap:24px;}'
			. 'table{width:100%;border-collapse:collapse;margin-top:24px;}'
			. 'th,td{border-bottom:1px solid #ddd;padding:10px 8px;text-align:left;vertical-align:top;}'
			. '.num{text-align:right;white-space:nowrap;}'
			. '.muted{color:#777;font-size:12px;margin-top:4px;}'
			. '.total{margin-top:24px;font-size:18px;text-align:right;}'
			. '</style></head><body>'
			. '<h1>Invoice ' . $this->escape($invoice_number) . '</h1>'
			. '<div class="meta">Order ' . $this->escape($order_number) . ' • ' . $this->escape((string)($order['date_added'] ?? '')) . '</div>'
			. '<div class="grid">'
			. '<div><h2>Customer</h2><div>' . $this->escape(trim((string)($order['firstname'] ?? '') . ' ' . (string)($order['lastname'] ?? ''))) . '<br>' . $this->escape((string)($order['email'] ?? '')) . '<br>' . $this->escape((string)($order['telephone'] ?? '')) . '</div></div>'
			. '<div><h2>Shipping Address</h2><div>' . $shipping_address . '</div></div>'
			. '</div>'
			. '<table><thead><tr><th>Product</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Total</th></tr></thead><tbody>' . $rows . '</tbody></table>'
			. '<div class="total"><strong>Total: ' . $total . ' ' . $this->escape((string)($order['currency_code'] ?? 'RON')) . '</strong></div>'
			. '</body></html>';
	}

	private function escape(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
	}
}
