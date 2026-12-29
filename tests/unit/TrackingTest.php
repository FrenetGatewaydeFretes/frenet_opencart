<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\Tracking;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrackingTest extends TestCase {
	private const URL = 'https://rastreio.frenet.com.br/COR/AA123456789BR';

	public function testAcceptsTheCodeWithTheLink(): void {
		self::assertSame([], Tracking::validate('AA123456789BR', self::URL));
	}

	public function testAcceptsTheCodeWithoutTheLink(): void {
		self::assertSame([], Tracking::validate('AA123456789BR', ''));
	}

	public function testAcceptsNoCodeAndNoLinkToRemoveThem(): void {
		self::assertSame([], Tracking::validate('', ''));
	}

	public function testRefusesTheLinkWithoutTheCode(): void {
		self::assertSame(['url' => Tracking::ERROR_URL_WITHOUT_CODE], Tracking::validate('', self::URL));
	}

	public function testReportsTheCodeAndTheLinkTogether(): void {
		self::assertSame(['code' => Tracking::ERROR_CODE, 'url' => Tracking::ERROR_URL], Tracking::validate('AA 123', 'http://rastreio.frenet.com.br/AA123'));
	}

	#[DataProvider('provideAcceptsOnlyLettersAndNumbersUpToFiftyCharactersCases')]
	public function testAcceptsOnlyLettersAndNumbersUpToFiftyCharacters(string $code, bool $valid): void {
		self::assertSame($valid, Tracking::isCode($code));
	}

	/**
	 * @return iterable<string, array{0: string, 1: bool}>
	 */
	public static function provideAcceptsOnlyLettersAndNumbersUpToFiftyCharactersCases(): iterable {
		yield 'correios' => ['AA123456789BR', true];
		yield 'lower case' => ['jd014600006aa', true];
		yield 'only numbers' => ['123456', true];
		yield 'fifty characters' => [str_repeat('A', Tracking::CODE_MAX_LENGTH), true];
		yield 'fifty one characters' => [str_repeat('A', Tracking::CODE_MAX_LENGTH + 1), false];
		yield 'empty' => ['', false];
		yield 'space' => ['AA123 BR', false];
		yield 'hyphen' => ['AA-123', false];
		yield 'accent' => ['ÁA123', false];
		yield 'html' => ['<b>AA</b>', false];
		yield 'line break' => ["AA123\n", false];
	}

	#[DataProvider('provideAcceptsOnlyHttpsLinksUpTo255CharactersCases')]
	public function testAcceptsOnlyHttpsLinksUpTo255Characters(string $url, bool $valid): void {
		self::assertSame($valid, Tracking::isUrl($url));
	}

	/**
	 * @return iterable<string, array{0: string, 1: bool}>
	 */
	public static function provideAcceptsOnlyHttpsLinksUpTo255CharactersCases(): iterable {
		yield 'frenet' => [self::URL, true];
		yield 'query' => ['https://www.linkcorreios.com.br/?id=AA123456789BR&x=1', true];
		yield 'upper case scheme' => ['HTTPS://rastreio.frenet.com.br/AA123', true];
		yield '255 characters' => ['https://rastreio.frenet.com.br/' . str_repeat('a', Tracking::URL_MAX_LENGTH - 31), true];
		yield '256 characters' => ['https://rastreio.frenet.com.br/' . str_repeat('a', Tracking::URL_MAX_LENGTH - 30), false];
		yield 'http' => ['http://rastreio.frenet.com.br/AA123', false];
		yield 'no scheme' => ['rastreio.frenet.com.br/AA123', false];
		yield 'javascript' => ['javascript:alert(1)', false];
		yield 'no host' => ['https://', false];
		yield 'space' => ['https://rastreio.frenet.com.br/AA 123', false];
		yield 'quote' => ['https://rastreio.frenet.com.br/"onmouseover="alert(1)', false];
		yield 'angle bracket' => ['https://rastreio.frenet.com.br/<script>', false];
	}

	public function testAddsTheCodeAndTheLinkToTheOrder(): void {
		$order = ['order_id' => 7, 'tracking' => 'AFFILIATE'];

		self::assertSame(
			['order_id' => 7, 'tracking' => 'AFFILIATE', 'frenet_tracking_code' => 'AA123456789BR', 'frenet_tracking_url' => self::URL],
			Tracking::addTo($order, ['frenet_tracking_code' => 'AA123456789BR', 'frenet_tracking_url' => self::URL])
		);
	}

	public function testAddsAnEmptyLinkWhenOnlyTheCodeIsSaved(): void {
		self::assertSame(['order_id' => 7, 'frenet_tracking_code' => 'AA123456789BR', 'frenet_tracking_url' => ''], Tracking::addTo(['order_id' => 7], ['frenet_tracking_code' => 'AA123456789BR']));
	}

	public function testKeepsTheOrderWithoutCode(): void {
		self::assertSame(['order_id' => 7], Tracking::addTo(['order_id' => 7], []));
	}

	/**
	 * @param mixed $order
	 */
	#[DataProvider('provideKeepsTheAnswerOfAMissingOrderCases')]
	public function testKeepsTheAnswerOfAMissingOrder($order): void {
		self::assertSame($order, Tracking::addTo($order, ['frenet_tracking_code' => 'AA123456789BR', 'frenet_tracking_url' => '']));
	}

	/**
	 * @return iterable<string, array{0: mixed}>
	 */
	public static function provideKeepsTheAnswerOfAMissingOrderCases(): iterable {
		yield 'false' => [false];
		yield 'null' => [null];
		yield 'empty array' => [[]];
	}
}
