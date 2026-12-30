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

	/**
	 * @param mixed $posted
	 */
	#[DataProvider('provideUndoesTheEscapingOfThePostedTextCases')]
	public function testUndoesTheEscapingOfThePostedText($posted, string $text): void {
		self::assertSame($text, Tracking::fromPost($posted));
	}

	/**
	 * @return iterable<string, array{0: mixed, 1: string}>
	 */
	public static function provideUndoesTheEscapingOfThePostedTextCases(): iterable {
		yield 'link with a query' => ['https://rastreio.frenet.com.br/rastreio?codigo=AA123&amp;tipo=1', 'https://rastreio.frenet.com.br/rastreio?codigo=AA123&tipo=1'];
		yield 'ampersand typed as an entity' => ['https://rastreio.frenet.com.br/?a=1&amp;amp;b=2', 'https://rastreio.frenet.com.br/?a=1&amp;b=2'];
		yield 'quotes and tags' => ['&quot;&lt;b&gt;', '"<b>'];
		yield 'spaces around' => ['  AA123456789BR  ', 'AA123456789BR'];
		yield 'not text' => [['AA123'], ''];
		yield 'not posted' => [null, ''];
	}

	public function testKeepsTheTypedLinkAfterTheEscapingOfTheCoreRequest(): void {
		$typed = 'https://rastreio.frenet.com.br/?' . str_repeat('a=1&', 55) . 'b=1';

		self::assertSame(Tracking::URL_MAX_LENGTH, strlen($typed));
		self::assertSame($typed, Tracking::fromPost(htmlspecialchars($typed, ENT_COMPAT, 'UTF-8')));
		self::assertTrue(Tracking::isUrl(Tracking::fromPost(htmlspecialchars($typed, ENT_COMPAT, 'UTF-8'))));
	}

	public function testRefusesTheQuotesAndTagsUndoneFromThePostedLink(): void {
		self::assertSame(['url' => Tracking::ERROR_URL], Tracking::validate('AA123', Tracking::fromPost('https://rastreio.frenet.com.br/&quot;&gt;&lt;script&gt;')));
	}

	public function testRestoresTheSavedLinkInTheCommentEscapedByTheCoreRequest(): void {
		$url = 'https://rastreio.frenet.com.br/rastreio?codigo=AA123456789BR&transportadora=JAD';
		$comment = "Frenet tracking code: AA123456789BR\nTracking link: " . $url;

		self::assertSame($comment, Tracking::restoreUrl(htmlspecialchars($comment, ENT_COMPAT, 'UTF-8'), $url));
	}

	public function testKeepsTheRestOfTheCommentEscaped(): void {
		$url = 'https://rastreio.frenet.com.br/?a=1&b=2';
		$comment = htmlspecialchars('<b>Tom & Jerry</b> ' . $url, ENT_COMPAT, 'UTF-8');

		self::assertSame('&lt;b&gt;Tom &amp; Jerry&lt;/b&gt; ' . $url, Tracking::restoreUrl($comment, $url));
	}

	#[DataProvider('provideKeepsTheCommentWithoutAValidSavedLinkCases')]
	public function testKeepsTheCommentWithoutAValidSavedLink(string $url): void {
		$comment = htmlspecialchars('Tracking link: https://rastreio.frenet.com.br/?a=1&b=2 "x"', ENT_COMPAT, 'UTF-8');

		self::assertSame($comment, Tracking::restoreUrl($comment, $url));
	}

	/**
	 * @return iterable<string, array{0: string}>
	 */
	public static function provideKeepsTheCommentWithoutAValidSavedLinkCases(): iterable {
		yield 'no saved link' => [''];
		yield 'link with quotes' => ['https://rastreio.frenet.com.br/?a=1&b=2 "x"'];
		yield 'link with tags' => ['https://rastreio.frenet.com.br/?a=<b>&b=2'];
		yield 'other link' => ['https://rastreio.frenet.com.br/?c=1&d=2'];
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
