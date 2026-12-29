<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordChangeEventParameter;
use Prado\Data\ActiveRecord\TActiveRecordSavedEventParameter;
use Prado\Data\TDbConnection;
use PHPUnit\Framework\TestCase;

#[TRecordTable('lc_item')]
class LcItem extends TActiveRecord
{
	public const EVENTS = ['OnSaving', 'OnInsert', 'OnUpdate', 'OnDelete', 'OnInserted', 'OnUpdated', 'OnSaved', 'OnDeleted', 'OnLoaded'];

	public ?int $id = null;
	public ?string $name = null;
	public ?int $qty = null;

	/** @var string[] the event methods called on any record, in order. */
	public static array $calls = [];

	protected static $conn;

	public static function resetDatabase(): void
	{
		self::closeDatabase();
		self::connection()->getPdoInstance()->exec(
			'CREATE TABLE lc_item (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20) NOT NULL UNIQUE, qty integer);'
			. "INSERT INTO lc_item VALUES (1, 'one', 1); INSERT INTO lc_item VALUES (2, 'two', 2);"
		);
		self::$calls = [];
		foreach (self::EVENTS as $event) {
			self::finder()->getEventHandlers($event)->clear();
		}
	}

	public static function closeDatabase(): void
	{
		if (self::$conn !== null) {
			self::$conn->setActive(false);
			self::$conn = null;
		}
	}

	public static function connection()
	{
		if (self::$conn === null) {
			self::$conn = new TDbConnection('sqlite::memory:');
			self::$conn->setActive(true);
		}
		return self::$conn;
	}

	public function getDbConnection()
	{
		return self::connection();
	}

	public function onSaving($param)
	{
		self::$calls[] = 'saving';
		parent::onSaving($param);
		if ($this->name === 'refused') {
			$param->setIsValid(false);
		}
	}

	public function onInsert($param)
	{
		self::$calls[] = 'insert';
		parent::onInsert($param);
	}

	public function onUpdate($param)
	{
		self::$calls[] = 'update';
		parent::onUpdate($param);
	}

	public function onInserted($param)
	{
		self::$calls[] = 'inserted:' . $this->id;
		parent::onInserted($param);
	}

	public function onUpdated($param)
	{
		self::$calls[] = 'updated';
		parent::onUpdated($param);
	}

	public function onSaved($param)
	{
		self::$calls[] = 'saved:' . $param->getOperation();
		parent::onSaved($param);
	}

	public function onDelete($param)
	{
		self::$calls[] = 'delete';
		parent::onDelete($param);
	}

	public function onDeleted($param)
	{
		self::$calls[] = 'deleted';
		parent::onDeleted($param);
	}

	public function onLoaded($param)
	{
		self::$calls[] = 'loaded:' . $this->id;
		parent::onLoaded($param);
	}
}

/**
 * Covers the record lifecycle events and TActiveRecord::transaction() over an
 * in-memory SQLite database.
 */
class TActiveRecordLifecycleTest extends TestCase
{
	protected function setUp(): void
	{
		LcItem::resetDatabase();
	}

	protected function tearDown(): void
	{
		LcItem::resetDatabase();
		LcItem::closeDatabase();
	}

	private function names(): array
	{
		$names = array_map(fn ($item) => $item->name, LcItem::query()->orderBy('id')->all());
		LcItem::$calls = [];
		return $names;
	}

	// ----- events -----

	public function testSave_newRecordRaisesTheInsertEventsInOrder()
	{
		$item = new LcItem(['name' => 'three', 'qty' => 3]);

		$this->assertTrue($item->save());
		$this->assertSame(['saving', 'insert', 'inserted:3', 'saved:insert'], LcItem::$calls);
	}

	public function testSave_loadedRecordRaisesTheUpdateEventsInOrder()
	{
		$item = LcItem::finder()->findByPk(1);
		$item->qty = 10;

		$this->assertTrue($item->save());
		$this->assertSame(['loaded:1', 'saving', 'update', 'updated', 'saved:update'], LcItem::$calls);
	}

	public function testSavedParameter_holdsTheOperationAndTheModifiedProperties()
	{
		$params = [];
		$item = LcItem::finder()->findByPk(1);
		$item->OnUpdated[] = function ($sender, $param) use (&$params) {
			$params[] = $param;
		};
		$item->OnSaved[] = function ($sender, $param) use (&$params) {
			$params[] = $param;
		};
		$item->qty = 10;
		$item->save();

		$this->assertCount(2, $params);
		$this->assertSame($params[0], $params[1]);
		$this->assertInstanceOf(TActiveRecordSavedEventParameter::class, $params[0]);
		$this->assertSame(TActiveRecordSavedEventParameter::UPDATE, $params[0]->getOperation());
		$this->assertFalse($params[0]->getIsInsert());
		$this->assertSame(['qty'], $params[0]->getModifiedPropertyNames());
		$this->assertTrue($params[0]->getIsPropertyModified('qty'));
		$this->assertFalse($params[0]->getIsPropertyModified('name'));
		$this->assertFalse($item->getIsModified(), 'The record is clean when the event is raised and after it.');

		$new = new LcItem(['name' => 'three']);
		$insert = null;
		$new->OnSaved[] = function ($sender, $param) use (&$insert) {
			$insert = $param;
		};
		$new->save();
		$this->assertTrue($insert->getIsInsert());
		$this->assertSame(['id', 'name', 'qty'], $insert->getModifiedPropertyNames());
	}

	public function testOnSaving_stopsTheWriteBeforeTheInsertAndUpdateEvents()
	{
		$item = new LcItem(['name' => 'refused']);
		$this->assertFalse($item->save());
		$this->assertSame(['saving'], LcItem::$calls);

		$loaded = LcItem::finder()->findByPk(1);
		LcItem::$calls = [];
		$loaded->name = 'refused';
		$this->assertFalse($loaded->save());
		$this->assertSame(['saving'], LcItem::$calls);
		$this->assertSame(['one', 'two'], $this->names());
	}

	public function testOnInsert_vetoRaisesNoAfterEvent()
	{
		$item = new LcItem(['name' => 'three']);
		$item->OnInsert[] = fn ($sender, TActiveRecordChangeEventParameter $param) => $param->setIsValid(false);

		$this->assertFalse($item->save());
		$this->assertSame(['saving', 'insert'], LcItem::$calls);
	}

	public function testDelete_raisesOnDeletedAfterTheRowIsGone()
	{
		$item = LcItem::finder()->findByPk(2);
		$count = null;
		$item->OnDeleted[] = function ($sender) use (&$count) {
			$count = LcItem::finder()->count();
		};
		LcItem::$calls = [];

		$this->assertTrue($item->delete());
		$this->assertSame(['delete', 'deleted'], LcItem::$calls);
		$this->assertSame(1, $count);

		$kept = LcItem::finder()->findByPk(1);
		$kept->OnDelete[] = fn ($sender, $param) => $param->setIsValid(false);
		LcItem::$calls = [];
		$this->assertFalse($kept->delete());
		$this->assertSame(['delete'], LcItem::$calls);
	}

	public function testOnLoaded_isRaisedForEachRecordAFinderOrQueryBuilds()
	{
		LcItem::finder()->findAll();
		$this->assertSame(['loaded:1', 'loaded:2'], LcItem::$calls);

		LcItem::$calls = [];
		LcItem::query()->where('id', 2)->one();
		LcItem::query()->distinct()->all();
		$this->assertSame(['loaded:2', 'loaded:1', 'loaded:2'], LcItem::$calls);

		LcItem::$calls = [];
		new LcItem(['name' => 'made']);
		$this->assertSame([], LcItem::$calls);
	}

	public function testFinderHandlers_receiveTheEventsOfEveryRecordOfTheClass()
	{
		$seen = [];
		$finder = LcItem::finder();
		foreach (['OnSaving', 'OnInsert', 'OnInserted', 'OnUpdate', 'OnUpdated', 'OnSaved', 'OnDelete', 'OnDeleted', 'OnLoaded'] as $event) {
			$finder->attachEventHandler($event, function ($sender, $param) use (&$seen, $event) {
				$seen[] = $event . ':' . $sender->name;
			});
		}

		$item = new LcItem(['name' => 'three']);
		$item->save();
		$loaded = LcItem::finder()->findByPk(1);
		$loaded->qty = 5;
		$loaded->save();
		$loaded->delete();

		$this->assertSame([
			'OnSaving:three', 'OnInsert:three', 'OnInserted:three', 'OnSaved:three',
			'OnLoaded:one',
			'OnSaving:one', 'OnUpdate:one', 'OnUpdated:one', 'OnSaved:one',
			'OnDelete:one', 'OnDeleted:one',
		], $seen);
	}

	public function testFinderHandler_canStopAWriteAndTheRecordHandlerRunsFirst()
	{
		$order = [];
		LcItem::finder()->OnSaving[] = function ($sender, $param) use (&$order) {
			$order[] = 'finder';
			$param->setIsValid(false);
		};
		$item = new LcItem(['name' => 'three']);
		$item->OnSaving[] = function () use (&$order) {
			$order[] = 'record';
		};

		$this->assertFalse($item->save());
		$this->assertSame(['record', 'finder'], $order);
		$this->assertSame(['one', 'two'], $this->names());
	}

	public function testInsertOrIgnoreAndUpsert_raiseTheSaveEvents()
	{
		$item = new LcItem(['name' => 'three']);
		$this->assertNotFalse($item->insertOrIgnore());
		$this->assertSame(['saving', 'insert', 'inserted:3', 'saved:insert'], LcItem::$calls);

		LcItem::$calls = [];
		$duplicate = new LcItem(['name' => 'three']);
		$this->assertFalse($duplicate->insertOrIgnore(['name']));
		$this->assertSame(['saving', 'insert'], LcItem::$calls);

		LcItem::$calls = [];
		$upsert = new LcItem(['name' => 'three', 'qty' => 9]);
		$this->assertNotFalse($upsert->upsert(null, ['name']));
		$this->assertSame(['saving', 'insert', 'saved:upsert'], LcItem::$calls);

		LcItem::$calls = [];
		$this->assertFalse((new LcItem(['name' => 'refused']))->upsert(null, ['name']));
		$this->assertSame(['saving'], LcItem::$calls);
	}

	public function testSave_unmodifiedRecordRaisesTheUpdateEventsWithNoModifiedProperty()
	{
		$item = LcItem::finder()->findByPk(1);
		$modified = null;
		$clean = null;
		$item->OnSaved[] = function ($sender, $param) use (&$modified, &$clean) {
			$modified = $param->getModifiedPropertyNames();
			$clean = !$sender->getIsModified();
		};
		LcItem::$calls = [];

		$this->assertTrue($item->save());
		$this->assertSame(['saving', 'update', 'updated', 'saved:update'], LcItem::$calls);
		$this->assertSame([], $modified);

		$item->qty = 7;
		$item->save();
		$this->assertSame(['qty'], $modified);
		$this->assertTrue($clean, 'The record reads as unmodified in the event.');
	}

	public function testAfterEvent_exceptionInsideATransactionRollsTheWriteBack()
	{
		LcItem::finder()->OnInserted[] = function () {
			throw new \RuntimeException('index failed');
		};
		try {
			LcItem::transaction(fn () => (new LcItem(['name' => 'three']))->save());
			$this->fail('The exception of the handler leaves save().');
		} catch (\RuntimeException $e) {
			$this->assertSame('index failed', $e->getMessage());
		}
		LcItem::finder()->getEventHandlers('OnInserted')->clear();

		$this->assertSame(['one', 'two'], $this->names());
	}

	// ----- transactions -----

	public function testTransaction_commitsAndReturnsTheValueOfTheFunction()
	{
		$connection = LcItem::connection();
		$result = LcItem::transaction(function ($passed) use ($connection) {
			$this->assertSame($connection, $passed);
			$this->assertNotNull($connection->getCurrentTransaction());
			(new LcItem(['name' => 'three']))->save();
			return 'done';
		});

		$this->assertSame('done', $result);
		$this->assertNull($connection->getCurrentTransaction());
		$this->assertSame(['one', 'two', 'three'], $this->names());
	}

	public function testTransaction_rollsBackAndThrowsAgain()
	{
		try {
			LcItem::transaction(function () {
				(new LcItem(['name' => 'three']))->save();
				throw new \RuntimeException('stop');
			});
			$this->fail('The exception is thrown again.');
		} catch (\RuntimeException $e) {
			$this->assertSame('stop', $e->getMessage());
		}

		$this->assertNull(LcItem::connection()->getCurrentTransaction());
		$this->assertSame(['one', 'two'], $this->names());
	}

	public function testTransaction_nestedCallRollsBackToItsSavepointOnly()
	{
		LcItem::transaction(function () {
			(new LcItem(['name' => 'outer']))->save();
			try {
				LcItem::transaction(function () {
					(new LcItem(['name' => 'inner']))->save();
					throw new \RuntimeException('inner');
				});
			} catch (\RuntimeException) {
			}
			LcItem::transaction(function () {
				(new LcItem(['name' => 'kept']))->save();
				LcItem::transaction(fn () => (new LcItem(['name' => 'deep']))->save());
			});
			(new LcItem(['name' => 'after']))->save();
		});

		$this->assertSame(['one', 'two', 'outer', 'kept', 'deep', 'after'], $this->names());
	}

	public function testTransaction_nestedExceptionThatIsNotCaughtRollsBackEverything()
	{
		try {
			LcItem::transaction(function () {
				(new LcItem(['name' => 'outer']))->save();
				LcItem::transaction(function () {
					(new LcItem(['name' => 'inner']))->save();
					throw new \RuntimeException('inner');
				});
			});
			$this->fail('The exception passes through both calls.');
		} catch (\RuntimeException) {
		}

		$this->assertSame(['one', 'two'], $this->names());
	}

	public function testTransaction_usesASavepointInsideATransactionTheCallerBegan()
	{
		$transaction = LcItem::connection()->beginTransaction();
		try {
			LcItem::transaction(function () {
				(new LcItem(['name' => 'three']))->save();
				throw new \RuntimeException('stop');
			});
		} catch (\RuntimeException) {
		}
		$this->assertTrue($transaction->getActive(), 'The caller ends its own transaction.');
		LcItem::transaction(fn () => (new LcItem(['name' => 'four']))->save());
		$this->assertTrue($transaction->getActive());
		$transaction->commit();

		$this->assertSame(['one', 'two', 'four'], $this->names());
	}

	public function testTransaction_leavesATransactionTheFunctionEndedItself()
	{
		LcItem::transaction(function ($connection) {
			(new LcItem(['name' => 'three']))->save();
			$connection->getCurrentTransaction()->rollback();
		});

		$this->assertNull(LcItem::connection()->getCurrentTransaction());
		$this->assertSame(['one', 'two'], $this->names());
	}

	public function testTransaction_falseReturnValueCommits()
	{
		$this->assertFalse(LcItem::transaction(function () {
			(new LcItem(['name' => 'three']))->save();
			return false;
		}));
		$this->assertSame(['one', 'two', 'three'], $this->names());
	}

	private function deadlock(): \PDOException
	{
		$e = new \PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock');
		$e->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];
		return $e;
	}

	public function testTransaction_retriesAfterADeadlockAndKeepsTheLastAttemptOnly()
	{
		$attempts = 0;
		$result = LcItem::transaction(function () use (&$attempts) {
			$attempts++;
			(new LcItem(['name' => 'try' . $attempts]))->save();
			if ($attempts < 3) {
				throw $this->deadlock();
			}
			return $attempts;
		}, 3);

		$this->assertSame(3, $result);
		$this->assertSame(['one', 'two', 'try3'], $this->names());
	}

	public function testTransaction_throwsTheDeadlockWhenTheRetriesAreUsedOrNoneIsAllowed()
	{
		foreach ([0 => 1, 2 => 3] as $retries => $expected) {
			$attempts = 0;
			try {
				LcItem::transaction(function () use (&$attempts) {
					$attempts++;
					(new LcItem(['name' => 'try' . $attempts]))->save();
					throw $this->deadlock();
				}, $retries);
				$this->fail('The deadlock is thrown after the last attempt.');
			} catch (\PDOException) {
			}
			$this->assertSame($expected, $attempts);
			$this->assertNull(LcItem::connection()->getCurrentTransaction());
			$this->assertSame(['one', 'two'], $this->names());
		}
	}

	public function testTransaction_retriesTheMessagesTheFrameworkWraps()
	{
		foreach ([
			'TDbCommand failed to execute the query SQL "x": SQLSTATE[40P01]: Deadlock detected' => 2,
			'OCIStmtExecute: ORA-00060: deadlock detected while waiting for resource' => 2,
			'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction' => 2,
			'SQLSTATE[HY000]: General error: 5 database is locked' => 2,
			'SQLSTATE[23000]: Integrity constraint violation' => 1,
		] as $message => $expected) {
			$attempts = 0;
			try {
				LcItem::transaction(function () use (&$attempts, $message) {
					$attempts++;
					throw new \RuntimeException('wrapped', 0, new \Prado\Exceptions\TDbException($message));
				}, 1);
			} catch (\RuntimeException) {
			}
			$this->assertSame($expected, $attempts, $message);
		}
	}

	public function testTransaction_nestedCallDoesNotRetry()
	{
		$attempts = 0;
		try {
			LcItem::transaction(function () use (&$attempts) {
				LcItem::transaction(function () use (&$attempts) {
					$attempts++;
					throw $this->deadlock();
				}, 5);
			});
		} catch (\PDOException) {
		}
		$this->assertSame(1, $attempts);

		$outer = 0;
		LcItem::transaction(function () use (&$outer) {
			$outer++;
			LcItem::transaction(function () use ($outer) {
				if ($outer === 1) {
					throw $this->deadlock();
				}
			});
		}, 1);
		$this->assertSame(2, $outer, 'The outer call retries the deadlock of a nested call.');
	}
}
