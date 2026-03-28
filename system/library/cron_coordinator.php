<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class CronCoordinator {
	private object $registry;
	private object $config;
	private object $db;
	private SettingRepository $setting_repository;

	public function __construct(object $registry) {
		$this->registry = $registry;
		$this->config = $registry->get('config');
		$this->db = $registry->get('db');
		$this->setting_repository = new SettingRepository($this->db);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function run(string $task = 'all', bool $force = false): array {
		$task = strtolower(trim($task));
		$allowed = ['orders', 'inventory', 'statuses', 'all'];

		if (!in_array($task, $allowed, true)) {
			throw new \RuntimeException('Invalid cron task.');
		}

		$tasks = $task === 'all' ? ['orders', 'inventory', 'statuses'] : [$task];
		$results = [];
		$errors = 0;

		foreach ($tasks as $task_name) {
			$result = $this->runSingleTask($task_name, $force);
			$results[$task_name] = $result;

			if (!empty($result['executed']) && empty($result['success'])) {
				$errors++;
			}
		}

		return [
			'success' => $errors === 0,
			'task' => $task,
			'force' => $force,
			'results' => $results
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function runSingleTask(string $task_name, bool $force): array {
		if (!in_array($task_name, ['orders', 'inventory', 'statuses'], true)) {
			return [
				'task' => $task_name,
				'executed' => false,
				'success' => false,
				'message' => 'Unsupported task.'
			];
		}

		if (!$this->isTaskEnabled($task_name)) {
			return [
				'task' => $task_name,
				'executed' => false,
				'success' => true,
				'message' => 'Skipped by settings.'
			];
		}

		$interval_minutes = (int)$this->config->get($this->getTaskIntervalKey($task_name));
		$interval_minutes = $interval_minutes > 0 ? $interval_minutes : $this->getDefaultTaskIntervalMinutes($task_name);
		$last_run = (int)$this->config->get($this->getTaskLastRunKey($task_name));
		$next_allowed_at = $last_run + ($interval_minutes * 60);
		$now = time();
		$should_run = $force || $last_run <= 0 || $now >= $next_allowed_at;

		if (!$should_run) {
			return [
				'task' => $task_name,
				'executed' => false,
				'success' => true,
				'message' => 'Skipped by interval.',
				'interval_minutes' => $interval_minutes,
				'now' => Platform::formatTimestamp($now),
				'last_run' => Platform::formatTimestamp($last_run),
				'next_run_at' => Platform::formatTimestamp($next_allowed_at)
			];
		}

		$result = $this->executeTask($task_name);
		$executed_at = time();
		$this->setting_repository->set(Settings::MODULE_SETTING_CODE, $this->getTaskLastRunKey($task_name), (string)$executed_at);

		return [
			'task' => $task_name,
			'executed' => true,
			'success' => !empty($result['success']),
			'message' => (string)($result['message'] ?? ''),
			'interval_minutes' => $interval_minutes,
			'now' => Platform::formatTimestamp($executed_at),
			'last_run' => Platform::formatTimestamp($executed_at),
			'next_run_at' => Platform::formatTimestamp($executed_at + ($interval_minutes * 60)),
			'result' => $result
		];
	}

	private function isTaskEnabled(string $task_name): bool {
		if ($task_name === 'orders') {
			return (int)$this->config->get(Settings::SETTING_AUTO_SYNC_ORDERS) === 1;
		}

		if ($task_name === 'inventory') {
			return (int)$this->config->get(Settings::SETTING_UPDATE_STOCK) === 1;
		}

		return true;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function executeTask(string $task_name): array {
		if ($task_name === 'orders') {
			return (new OrderSyncService($this->registry))->syncQueuedOrders();
		}

		if ($task_name === 'inventory') {
			return (new InventorySyncService($this->registry))->sync();
		}

		return (new OrderStatusSyncService($this->registry))->sync();
	}

	private function getTaskIntervalKey(string $task_name): string {
		if ($task_name === 'orders') {
			return Settings::SETTING_ORDER_SYNC_INTERVAL;
		}

		if ($task_name === 'inventory') {
			return Settings::SETTING_INVENTORY_SYNC_INTERVAL;
		}

		return Settings::SETTING_STATUS_SYNC_INTERVAL;
	}

	private function getTaskLastRunKey(string $task_name): string {
		if ($task_name === 'orders') {
			return Settings::SETTING_LAST_ORDER_SYNC;
		}

		if ($task_name === 'inventory') {
			return Settings::SETTING_LAST_INVENTORY_SYNC;
		}

		return Settings::SETTING_LAST_STATUS_SYNC;
	}

	private function getDefaultTaskIntervalMinutes(string $task_name): int {
		if ($task_name === 'orders') {
			return 15;
		}

		if ($task_name === 'inventory') {
			return 60;
		}

		return 30;
	}
}
