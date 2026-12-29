<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordEventHandler;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordConfigurationException;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordDefinition;
use Prado\Data\TDbConnection;

#[TRecordTable('eh_article')]
class EhArticle extends TActiveRecord
{
	public static ?TDbConnection $conn = null;
	/** @var string[] */
	public static array $calls = [];

	public ?int $id = null;
	public ?string $title = null;
	public ?string $slug = null;

	public function getDbConnection()
	{
		return self::$conn;
	}

	#[TRecordEventHandler('OnSaving')]
	protected function makeSlug($param): void
	{
		self::$calls[] = 'makeSlug';
		$this->slug = strtolower(str_replace(' ', '-', (string) $this->title));
	}

	#[TRecordEventHandler('OnSaving')]
	public function refuseEmpty($param): void
	{
		self::$calls[] = 'refuseEmpty';
		if ($this->title === '') {
			$param->setIsValid(false);
		}
	}

	#[TRecordEventHandler('oninserted')]
	#[TRecordEventHandler('OnUpdated')]
	#[TRecordEventHandler('OnDeleted')]
	protected function note($param): void
	{
		self::$calls[] = 'note';
	}

	#[TRecordEventHandler('OnInsert')]
	#[TRecordEventHandler('OnUpdate')]
	#[TRecordEventHandler('OnDelete')]
	#[TRecordEventHandler('OnSaved')]
	#[TRecordEventHandler('OnLoaded')]
	protected function trace($param): void
	{
		self::$calls[] = 'trace:' . $param::class;
	}
}

class EhNews extends EhArticle
{
	#[TRecordEventHandler('OnSaving')]
	protected function stamp($param): void
	{
		self::$calls[] = 'stamp';
	}

	// The override carries no attribute, so it handles no event.
	public function refuseEmpty($param): void
	{
		self::$calls[] = 'never';
	}
}

#[TRecordTable('eh_article')]
class EhPlain extends TActiveRecord
{
	public ?int $id = null;
	public ?string $title = null;

	public function getDbConnection()
	{
		return EhArticle::$conn;
	}
}

#[TRecordTable('eh_article')]
class EhLoaded extends EhPlain
{
	public int $loaded = 0;

	#[TRecordEventHandler('OnLoaded')]
	protected function countLoad($param): void
	{
		$this->loaded++;
	}
}

class EhUnknownEvent extends EhPlain
{
	#[TRecordEventHandler('OnSomething')]
	protected function handle($param): void
	{
	}
}

class EhStaticHandler extends EhPlain
{
	#[TRecordEventHandler('OnSaving')]
	protected static function handle($param): void
	{
	}
}

class EhPrivateHandler extends EhPlain
{
	#[TRecordEventHandler('OnSaving')]
	private function handle($param): void
	{
	}
}

/**
 * Covers methods that TRecordEventHandler marks as handlers of a record event, and saveOrFail().
 */
class TActiveRecordEventHandlerTest extends TestCase
{
	protected function setUp(): void
	{
		EhArticle::$conn = new TDbConnection('sqlite::memory:');
		EhArticle::$conn->setActive(true);
		EhArticle::$conn->getPdoInstance()->exec(<<<'SQL'
			CREATE TABLE eh_article (id integer PRIMARY KEY AUTOINCREMENT, title varchar(40), slug varchar(40));
			INSERT INTO eh_article VALUES (1, 'First Post', 'first-post');
			SQL);
		EhArticle::$calls = [];
	}

	protected function tearDown(): void
	{
		EhArticle::$conn->setActive(false);
		EhArticle::$conn = null;
	}

	public function testDefinition_listsTheHandlersByEvent()
	{
		$handlers = TActiveRecordDefinition::of(EhArticle::class)->getEventHandlers();

		$this->assertSame(['makeSlug', 'refuseEmpty'], $handlers['onsaving']);
		$this->assertSame(['note'], $handlers['oninserted']);
		$this->assertSame(['note'], $handlers['onupdated']);
		$this->assertSame(['trace'], $handlers['onloaded']);
		$this->assertSame([], TActiveRecordDefinition::of(EhPlain::class)->getEventHandlers());
	}

	public function testInsert_callsTheHandlersInOrder()
	{
		$article = new EhArticle(['title' => 'Hello World']);

		$this->assertTrue($article->save());

		$this->assertSame(
			['makeSlug', 'refuseEmpty', 'trace:' . \Prado\Data\ActiveRecord\TActiveRecordChangeEventParameter::class, 'note', 'trace:' . \Prado\Data\ActiveRecord\TActiveRecordSavedEventParameter::class],
			EhArticle::$calls
		);
		$this->assertSame('hello-world', $article->slug);
		$this->assertSame('hello-world', EhArticle::$conn->createCommand('SELECT slug FROM eh_article WHERE id = ' . (int) $article->id)->queryScalar());
	}

	public function testUpdateDeleteAndLoad_callTheirHandlers()
	{
		$article = EhArticle::finder()->findByPk(1);
		$this->assertSame(['trace:' . \Prado\TEventParameter::class], EhArticle::$calls);

		EhArticle::$calls = [];
		$article->title = 'Second Post';
		$this->assertTrue($article->save());
		$this->assertSame('second-post', $article->slug);
		$this->assertSame(['makeSlug', 'refuseEmpty', 'trace:' . \Prado\Data\ActiveRecord\TActiveRecordChangeEventParameter::class, 'note', 'trace:' . \Prado\Data\ActiveRecord\TActiveRecordSavedEventParameter::class], EhArticle::$calls);

		EhArticle::$calls = [];
		$this->assertTrue($article->delete());
		$this->assertSame('trace:' . \Prado\Data\ActiveRecord\TActiveRecordChangeEventParameter::class, EhArticle::$calls[0]);
		$this->assertSame('note', EhArticle::$calls[1]);
		$this->assertCount(2, EhArticle::$calls);
	}

	public function testHandler_canStopTheWrite()
	{
		$article = new EhArticle(['title' => '']);

		$this->assertFalse($article->save());
		$this->assertSame(['makeSlug', 'refuseEmpty'], EhArticle::$calls);
		$this->assertEquals(1, EhArticle::$conn->createCommand('SELECT COUNT(*) FROM eh_article')->queryScalar());
	}

	public function testHandlers_runBeforeTheAttachedOnes()
	{
		$article = new EhArticle(['title' => 'Order']);
		$article->attachEventHandler('OnSaving', function ($sender, $param) {
			EhArticle::$calls[] = 'attached';
		});
		$finderHandler = function ($sender, $param) {
			EhArticle::$calls[] = 'finder';
		};
		EhArticle::finder()->attachEventHandler('OnSaving', $finderHandler);
		try {
			$article->save();
		} finally {
			EhArticle::finder()->detachEventHandler('OnSaving', $finderHandler);
		}

		$this->assertSame(['makeSlug', 'refuseEmpty', 'attached', 'finder'], array_slice(EhArticle::$calls, 0, 4));
	}

	public function testSubclass_inheritsTheHandlersParentFirstAndAnOverrideWithoutTheAttributeHandlesNothing()
	{
		$this->assertSame(['makeSlug', 'stamp'], TActiveRecordDefinition::of(EhNews::class)->getEventHandlers()['onsaving']);

		$news = new EhNews(['title' => '']);
		$this->assertTrue($news->save());
		$this->assertSame(['makeSlug', 'stamp'], array_slice(EhArticle::$calls, 0, 2));
		$this->assertNotContains('never', EhArticle::$calls);
	}

	public function testOnLoaded_handlerRunsForEachRecordAndAClassWithoutOneSkipsTheEvent()
	{
		EhArticle::$conn->createCommand("INSERT INTO eh_article (title) VALUES ('two')")->execute();

		$records = EhLoaded::finder()->findAll();

		$this->assertSame([1, 1], array_map(fn ($record) => $record->loaded, $records));
		$this->assertCount(2, EhPlain::finder()->findAll());
	}

	public static function provideInvalid(): array
	{
		return [
			[EhUnknownEvent::class, 'ar_event_handler_unknown'],
			[EhStaticHandler::class, 'ar_event_handler_method'],
			[EhPrivateHandler::class, 'ar_event_handler_method'],
		];
	}

	/**
	 * @dataProvider provideInvalid
	 */
	public function testInvalidHandler_throwsWhenTheClassIsRead(string $class, string $code)
	{
		try {
			new $class();
			$this->fail($code);
		} catch (TActiveRecordConfigurationException $e) {
			$this->assertSame($code, $e->getErrorCode());
			$this->assertStringContainsString('handle', $e->getMessage());
		}
	}

	public function testSaveOrFail_returnsTheRecordOrThrows()
	{
		$article = new EhArticle(['title' => 'Kept']);

		$this->assertSame($article, $article->saveOrFail());
		$this->assertNotNull($article->id);
		$this->assertSame($article, $article->saveOrFail(), 'A save that writes nothing succeeds.');

		$empty = new EhArticle(['title' => '']);
		try {
			$empty->saveOrFail();
			$this->fail('The handler stops the write.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_save_failed', $e->getErrorCode());
			$this->assertStringContainsString(EhArticle::class, $e->getMessage());
		}
		$this->assertEquals(2, EhArticle::$conn->createCommand('SELECT COUNT(*) FROM eh_article')->queryScalar());
	}
}
