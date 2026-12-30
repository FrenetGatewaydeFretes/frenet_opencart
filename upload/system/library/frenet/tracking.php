<?php
declare(strict_types=1);

namespace Frenet;

/**
 * Tracking code and link the store types on an order, under the names every Frenet module uses.
 */
final class Tracking {
	/**
	 * @var string
	 */
	public const CODE = 'frenet_tracking_code';

	/**
	 * @var string
	 */
	public const URL = 'frenet_tracking_url';

	/**
	 * @var int
	 */
	public const CODE_MAX_LENGTH = 50;

	/**
	 * @var int
	 */
	public const URL_MAX_LENGTH = 255;

	/**
	 * @var string
	 */
	public const ERROR_CODE = 'error_tracking_code';

	/**
	 * @var string
	 */
	public const ERROR_URL = 'error_tracking_url';

	/**
	 * @var string
	 */
	public const ERROR_URL_WITHOUT_CODE = 'error_tracking_url_without_code';

	/**
	 * Text posted in a field without the HTML escaping the core request adds, trimmed, and empty when it is not text.
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function fromPost($value): string {
		return is_string($value) ? trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8')) : '';
	}

	/**
	 * Comment with the HTML escaping the core request added to the saved link undone, so the link works in the e-mail.
	 *
	 * @param string $comment
	 * @param string $url
	 * @return string
	 */
	public static function restoreUrl(string $comment, string $url): string {
		if (!self::isUrl($url)) {
			return $comment;
		}

		return str_replace(htmlspecialchars($url, ENT_COMPAT, 'UTF-8'), $url, $comment);
	}

	/**
	 * Language keys of the errors in the typed code and link, by field, empty when both can be saved.
	 *
	 * @param string $code
	 * @param string $url
	 * @return array<string, string>
	 */
	public static function validate(string $code, string $url): array {
		$errors = [];

		if ($code !== '' && !self::isCode($code)) {
			$errors['code'] = self::ERROR_CODE;
		}

		if ($url !== '' && $code === '') {
			$errors['url'] = self::ERROR_URL_WITHOUT_CODE;
		} elseif ($url !== '' && !self::isUrl($url)) {
			$errors['url'] = self::ERROR_URL;
		}

		return $errors;
	}

	/**
	 * @param string $code
	 * @return bool
	 */
	public static function isCode(string $code): bool {
		return (bool)preg_match('/^[A-Za-z0-9]{1,' . self::CODE_MAX_LENGTH . '}\z/', $code);
	}

	/**
	 * @param string $url
	 * @return bool
	 */
	public static function isUrl(string $url): bool {
		if (
			strlen($url) > self::URL_MAX_LENGTH
			|| strncasecmp($url, 'https://', 8) !== 0
			|| preg_match('/[\s"\'<>\\\\`]/', $url)
		) {
			return false;
		}

		return filter_var($url, FILTER_VALIDATE_URL) !== false && (string)parse_url($url, PHP_URL_HOST) !== '';
	}

	/**
	 * Order of a getOrder() with the saved code and link added, or the order unchanged when it has no code.
	 *
	 * @param mixed $order
	 * @param array<string, string> $tracking
	 * @return mixed
	 */
	public static function addTo($order, array $tracking) {
		if (!is_array($order) || !$order || ($tracking[self::CODE] ?? '') === '') {
			return $order;
		}

		$order[self::CODE] = $tracking[self::CODE];
		$order[self::URL] = $tracking[self::URL] ?? '';

		return $order;
	}
}
