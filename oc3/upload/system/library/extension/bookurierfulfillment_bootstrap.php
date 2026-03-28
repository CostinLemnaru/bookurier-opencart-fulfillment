<?php

if (!defined('BOOKURIER_FULFILLMENT_SHARED_LIBRARY_ROOT')) {
	$candidates = [
		DIR_SYSTEM . 'library/extension/bookurierfulfillment',
		'/workspace/modules/bookurierfulfillment/system/library'
	];
	$shared_root = '';

	foreach ($candidates as $candidate) {
		if (is_dir($candidate) && is_file($candidate . '/settings.php')) {
			$shared_root = rtrim($candidate, '/');
			break;
		}
	}

	if ($shared_root === '') {
		throw new \RuntimeException('Bookurier Fulfillment shared library root could not be resolved.');
	}

	define('BOOKURIER_FULFILLMENT_SHARED_LIBRARY_ROOT', $shared_root);

	$files = [
		'api_exception.php',
		'settings.php',
		'platform.php',
		'setting_repository.php',
		'fulfillment_response_helper.php',
		'fulfillment_order_repository.php',
		'order_data_repository.php',
		'fulfillment_client.php',
		'invoice_url_service.php',
		'invoice_html_renderer.php',
		'order_payload_builder.php',
		'invoice_sync_service.php',
		'order_sync_service.php',
		'inventory_sync_service.php',
		'order_status_sync_service.php',
		'cron_coordinator.php',
		'admin_order_sync_service.php'
	];

	foreach ($files as $file) {
		require_once BOOKURIER_FULFILLMENT_SHARED_LIBRARY_ROOT . '/' . $file;
	}
}
