<?php
require_once DIR_SYSTEM . 'library/extension/bookurierfulfillment_bootstrap.php';

use Opencart\System\Library\Extension\Bookurierfulfillment\CronCoordinator;
use Opencart\System\Library\Extension\Bookurierfulfillment\Settings;

class ControllerExtensionModuleBookurierfulfillmentCron extends Controller {
	public function index() {
		$token = trim((string)($this->request->get['token'] ?? ''));

		if ($token === '' || !hash_equals((string)$this->config->get(Settings::SETTING_CRON_TOKEN), $token)) {
			$this->sendJson(403, false, 'Invalid token.');
			return;
		}

		$task = trim((string)($this->request->get['task'] ?? 'all'));
		$force = (int)($this->request->get['force'] ?? 0) === 1;

		try {
			$result = (new CronCoordinator($this->registry))->run($task, $force);
			$this->sendJson(200, !empty($result['success']), 'Cron execution completed.', $result);
		} catch (\Throwable $exception) {
			$this->sendJson(500, false, 'Cron execution failed: ' . $exception->getMessage());
		}
	}

	private function sendJson($status_code, $success, $message, array $extra = []) {
		http_response_code((int)$status_code);
		$this->response->addHeader('Content-Type: application/json; charset=UTF-8');
		$this->response->setOutput(json_encode(array_merge([
			'success' => (bool)$success,
			'message' => (string)$message
		], $extra)));
	}
}
