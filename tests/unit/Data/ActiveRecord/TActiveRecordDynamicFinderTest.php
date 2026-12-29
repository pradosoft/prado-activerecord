<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult;
use Prado\Data\TDbConnection;

class DfPlayer extends TActiveRecord
{
	public const TABLE = 'df_player';
	public static $RELATIONS = ['team' => [self::BELONGS_TO, DfTeam::class, 'team_id']];
	public static ?TDbConnection $conn = null;

	public $id;
	public $team_id;
	public $name;
	public $rank;
	public $team;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

class DfTeam extends TActiveRecord
{
	public const TABLE = 'df_team';

	public $id;
	public $name;

	public function getDbConnection()
	{
		return DfPlayer::$conn;
	}
}

/**
 * Covers the method names TActiveRecord::__call() reads as finders: the prefixes
 * without regard to case, the optional underscore after the prefix, and the names
 * that are no finder.
 */
class TActiveRecordDynamicFinderTest extends TestCase
{
	protected function setUp(): void
	{
		DfPlayer::$conn = new TDbConnection('sqlite::memory:');
		DfPlayer::$conn->setActive(true);
		DfPlayer::$conn->getPdoInstance()->exec(<<<'SQL'
			CREATE TABLE df_team (id integer PRIMARY KEY, name varchar(20));
			CREATE TABLE df_player (id integer PRIMARY KEY, team_id integer REFERENCES df_team(id), name varchar(20), rank varchar(10));
			INSERT INTO df_team VALUES (1, 'reds');
			INSERT INTO df_player VALUES (1, 1, 'ann', 'pro');
			INSERT INTO df_player VALUES (2, 1, 'ben', 'pro');
			INSERT INTO df_player VALUES (3, NULL, 'cat', 'rookie');
			SQL);
	}

	protected function tearDown(): void
	{
		DfPlayer::$conn->setActive(false);
		DfPlayer::$conn = null;
	}

	private function names(): array
	{
		return DfPlayer::$conn->createCommand('SELECT name FROM df_player ORDER BY id')->queryColumn();
	}

	public static function provideFindOne(): array
	{
		return [['findByName'], ['findBy_Name'], ['findby_name'], ['FINDBYNAME'], ['FindBy_name']];
	}

	/**
	 * @dataProvider provideFindOne
	 */
	public function testFindBy_readsOneRecord(string $method)
	{
		$player = DfPlayer::finder()->$method('ben');

		$this->assertInstanceOf(DfPlayer::class, $player);
		$this->assertEquals(2, $player->id);
		$this->assertNull(DfPlayer::finder()->$method('zed'));
	}

	public static function provideFindAll(): array
	{
		return [['findAllByRank'], ['findAllBy_Rank'], ['findallby_rank'], ['FINDALLBYRANK']];
	}

	/**
	 * @dataProvider provideFindAll
	 */
	public function testFindAllBy_readsEveryRecord(string $method)
	{
		$players = DfPlayer::finder()->$method('pro');

		$this->assertIsArray($players);
		$this->assertSame(['ann', 'ben'], array_map(fn ($player) => $player->name, $players));
		$this->assertSame([], DfPlayer::finder()->$method('none'));
	}

	public function testFindBy_severalColumns()
	{
		$this->assertEquals(2, DfPlayer::finder()->findByRankAndName('pro', 'ben')->id);
		$this->assertEquals(2, DfPlayer::finder()->findBy_Rank_And_Name('pro', 'ben')->id);
		$this->assertCount(3, DfPlayer::finder()->findAllByRankOrName('pro', 'cat'));
		$this->assertCount(3, DfPlayer::finder()->findAllBy_Rank_Or_Name('pro', 'cat'));
	}

	public static function provideDelete(): array
	{
		return [
			['deleteByRank', 'pro', ['cat']],
			['deleteBy_Rank', 'pro', ['cat']],
			['DELETEBY_NAME', 'ann', ['ben', 'cat']],
			['deleteAllByRank', 'pro', ['cat']],
			['deleteAllBy_Rank', 'rookie', ['ann', 'ben']],
			['DELETEALLBYNAME', 'cat', ['ann', 'ben']],
		];
	}

	/**
	 * @dataProvider provideDelete
	 */
	public function testDeleteBy_deletesTheMatchingRows(string $method, string $value, array $remaining)
	{
		$this->assertSame(3 - count($remaining), (int) DfPlayer::finder()->$method($value));
		$this->assertSame($remaining, $this->names());
	}

	public static function provideWith(): array
	{
		return [['withTeam'], ['with_team'], ['WITHteam']];
	}

	/**
	 * @dataProvider provideWith
	 */
	public function testWith_loadsTheRelation(string $method)
	{
		$player = DfPlayer::finder()->$method()->findByPk(1);

		$this->assertSame('reds', $player->team->name);
	}

	public static function provideNoFinder(): array
	{
		return [
			['findbxName'], ['findallbxName'], ['deletebxName'], ['deleteallbxName'],
			['findName'], ['doSomething'], ['fetch'], ['sav'],
		];
	}

	/**
	 * @dataProvider provideNoFinder
	 */
	public function testAnotherName_isNoFinder(string $method)
	{
		try {
			DfPlayer::finder()->$method('ann');
			$this->fail($method . ' is no finder.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_invalid_finder_method', $e->getErrorCode());
		}
		$this->assertSame(['ann', 'ben', 'cat'], $this->names());

		$finder = new DfPlayer();
		$finder->setInvalidFinderResult(TActiveRecordInvalidFinderResult::Null);
		$this->assertNull($finder->$method('ann'));
		$this->assertSame(['ann', 'ben', 'cat'], $this->names());
	}

	public function testWith_aNameThatIsNoRelation()
	{
		foreach (['withNothing', 'witxTeam'] as $method) {
			try {
				DfPlayer::finder()->$method();
				$this->fail($method . ' names no relation.');
			} catch (TActiveRecordException $e) {
				$this->assertContains($e->getErrorCode(), $method === 'withNothing' ? ['ar_invalid_relation_method'] : ['ar_invalid_finder_method']);
			}
		}
	}

	public function testRelationName_returnsAQuery()
	{
		$this->assertSame('reds', DfPlayer::finder()->findByPk(1)->team()->one()->name);
	}
}
