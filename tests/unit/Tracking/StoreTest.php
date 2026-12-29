<?php
declare(strict_types=1);

namespace Frenet\Tests\Tracking;

use Frenet\Tracking\Store;
use PHPUnit\Framework\TestCase;

final class StoreTest extends TestCase {
	private const URL = 'https://rastreio.frenet.com.br/COR/AA123456789BR';

	private TrackingDb $db;

	private Store $store;

	protected function setUp(): void {
		$this->db = new TrackingDb();
		$this->store = new Store($this->db, 'oc_');
	}

	public function testSavesAndFindsTheCodeAndTheLink(): void {
		$this->store->save(7, 'AA123456789BR', self::URL);

		self::assertSame(['frenet_tracking_code' => 'AA123456789BR', 'frenet_tracking_url' => self::URL], $this->store->find(7));
		self::assertSame([], $this->store->find(8));
	}

	public function testSavesTheCodeWithoutTheLink(): void {
		$this->store->save(7, 'AA123456789BR', '');

		self::assertSame(['frenet_tracking_code' => 'AA123456789BR', 'frenet_tracking_url' => ''], $this->store->find(7));
	}

	public function testReplacesTheCodeAndTheLinkOfTheOrder(): void {
		$this->store->save(7, 'AA123456789BR', self::URL);
		$this->store->save(7, 'BB987654321BR', '');

		self::assertSame(['frenet_tracking_code' => 'BB987654321BR', 'frenet_tracking_url' => ''], $this->store->find(7));
		self::assertCount(1, $this->db->rows);
	}

	public function testRemovesTheCodeAndTheLinkWhenTheCodeIsEmpty(): void {
		$this->store->save(7, 'AA123456789BR', self::URL);
		$this->store->save(8, 'BB987654321BR', '');
		$this->store->save(7, '', self::URL);

		self::assertSame([], $this->store->find(7));
		self::assertSame(['frenet_tracking_code' => 'BB987654321BR', 'frenet_tracking_url' => ''], $this->store->find(8));
	}

	public function testEscapesTheValues(): void {
		$this->store->save(7, "AA'1", "https://x.com/?a='b");

		self::assertStringContainsString("'AA\\'1'", $this->db->queries[0]);
		self::assertSame(['frenet_tracking_code' => "AA'1", 'frenet_tracking_url' => "https://x.com/?a='b"], $this->store->find(7));
	}

	public function testDoesNotQueryAnOrderWithoutId(): void {
		self::assertSame([], $this->store->find(0));
		self::assertSame([], $this->db->queries);
	}

	public function testCreatesTheMissingTableBeforeFinding(): void {
		$this->db->table_exists = false;

		self::assertSame([], $this->store->find(7));
		self::assertTrue($this->db->table_exists);
		self::assertCount(3, $this->db->queries);
	}

	public function testCreatesTheMissingTableBeforeSaving(): void {
		$this->db->table_exists = false;

		$this->store->save(7, 'AA123456789BR', '');

		self::assertSame(['frenet_tracking_code' => 'AA123456789BR', 'frenet_tracking_url' => ''], $this->store->find(7));
	}

	public function testThrowsTheFailureOfTheQueryWhenTheTableCannotBeCreated(): void {
		$this->db->table_exists = false;
		$this->db->create_failure = new \Exception('CREATE command denied');

		$this->expectExceptionMessage("Table 'opencart.oc_frenet_order' doesn't exist");

		$this->store->find(7);
	}

	public function testThrowsTheFailureThatCreatingTheTableDoesNotFix(): void {
		$this->db->failure = new \Exception('Lost connection');

		$this->expectExceptionMessage('Lost connection');

		$this->store->save(7, 'AA123456789BR', '');
	}

	public function testDropsTheTableWithItsRows(): void {
		$this->store->save(7, 'AA123456789BR', '');

		Store::dropTable($this->db, 'oc_');

		self::assertFalse($this->db->table_exists);
		self::assertSame([], $this->db->rows);
	}
}
