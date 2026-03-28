<?php
namespace Opencart\System\Library\Extension\Bookurierfulfillment;

class FulfillmentResponseHelper {
	/**
	 * @param array<string, mixed> $payload
	 * @param array<int, string> $candidate_keys
	 */
	public static function extractValue(array $payload, array $candidate_keys): string {
		$normalized = [];

		foreach ($candidate_keys as $candidate_key) {
			$normalized[] = strtolower(trim($candidate_key));
		}

		return self::extractValueRecursive($payload, $normalized);
	}

	public static function normalizeText(string $value): string {
		$value = strtolower(trim($value));

		if ($value === '') {
			return '';
		}

		$value = strtr($value, [
			'ă' => 'a',
			'â' => 'a',
			'î' => 'i',
			'ș' => 's',
			'ş' => 's',
			'ț' => 't',
			'ţ' => 't'
		]);

		return preg_replace('/\s+/', ' ', $value) ?? $value;
	}

	/**
	 * @param mixed $node
	 * @param array<int, string> $candidate_keys
	 */
	private static function extractValueRecursive($node, array $candidate_keys): string {
		if (!is_array($node)) {
			return '';
		}

		foreach ($node as $key => $value) {
			if (in_array(strtolower(trim((string)$key)), $candidate_keys, true)) {
				$scalar = self::toScalarString($value);

				if ($scalar !== '') {
					return $scalar;
				}
			}
		}

		foreach ($node as $value) {
			if (!is_array($value)) {
				continue;
			}

			$found = self::extractValueRecursive($value, $candidate_keys);

			if ($found !== '') {
				return $found;
			}
		}

		return '';
	}

	/**
	 * @param mixed $value
	 */
	private static function toScalarString($value): string {
		if (is_scalar($value)) {
			return trim((string)$value);
		}

		if (!is_array($value)) {
			return '';
		}

		foreach ($value as $nested) {
			$scalar = self::toScalarString($nested);

			if ($scalar !== '') {
				return $scalar;
			}
		}

		return '';
	}
}
