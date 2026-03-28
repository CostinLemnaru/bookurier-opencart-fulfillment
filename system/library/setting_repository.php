<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class SettingRepository {
	private object $db;

	public function __construct(object $db) {
		$this->db = $db;
	}

	/**
	 * @param mixed $value
	 */
	public function set(string $code, string $key, $value, int $store_id = 0): void {
		$serialized = is_array($value) ? 1 : 0;
		$raw_value = is_array($value) ? json_encode($value) : (string)$value;
		$raw_value = $raw_value === false ? '[]' : $raw_value;

		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$store_id . "' AND `code` = '" . $this->db->escape($code) . "' AND `key` = '" . $this->db->escape($key) . "'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . (int)$store_id . "', `code` = '" . $this->db->escape($code) . "', `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape($raw_value) . "', `serialized` = '" . (int)$serialized . "'");
	}
}
