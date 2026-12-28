<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\TDbConnection;

abstract class RwRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE rw_team (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE rw_player (id integer PRIMARY KEY, team_id integer REFERENCES rw_team(id), name varchar(20));
		CREATE TABLE rw_skill (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE rw_player_skill (player_id integer NOT NULL REFERENCES rw_player(id), skill_id integer NOT NULL REFERENCES rw_skill(id), PRIMARY KEY (player_id, skill_id));
		CREATE TABLE rw_venue (city varchar(10) NOT NULL, hall varchar(10) NOT NULL, PRIMARY KEY (city, hall));
		CREATE TABLE rw_player_venue (player_id integer NOT NULL REFERENCES rw_player(id), city varchar(10) NOT NULL, hall varchar(10) NOT NULL,
			PRIMARY KEY (player_id, city, hall), FOREIGN KEY (city, hall) REFERENCES rw_venue(city, hall));
		INSERT INTO rw_team VALUES (1, 'reds');
		INSERT INTO rw_player VALUES (1, 1, 'ann');
		INSERT INTO rw_player VALUES (2, 1, 'ben');
		INSERT INTO rw_skill VALUES (1, 'pass');
		INSERT INTO rw_skill VALUES (2, 'shoot');
		INSERT INTO rw_skill VALUES (3, 'tackle');
		INSERT INTO rw_player_skill VALUES (1, 1);
		INSERT INTO rw_player_skill VALUES (1, 2);
		INSERT INTO rw_player_skill VALUES (2, 2);
		INSERT INTO rw_venue VALUES ('rome', 'a');
		INSERT INTO rw_venue VALUES ('rome', 'b');
		INSERT INTO rw_venue VALUES ('oslo', 'a');
		INSERT INTO rw_player_venue VALUES (1, 'rome', 'a');
		SQL;

	protected static $conn;

	public static function resetDatabase(): void
	{
		self::closeDatabase();
		self::connection()->getPdoInstance()->exec(self::SCHEMA);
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
}

#[TRecordTable('rw_team')]
class RwTeam extends RwRecord
{
	public ?int $id = null;
	public ?string $name = null;
}

#[TRecordTable('rw_player')]
class RwPlayer extends RwRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;

	#[TBelongsTo(RwTeam::class, 'team_id')]
	public ?RwTeam $team = null;

	/** @var RwSkill[] loads on the first read */
	#[TManyToMany(RwSkill::class, 'rw_player_skill')]
	public array $skills;

	/** @var RwSkill[] a declared property with a value */
	#[TManyToMany(RwSkill::class, 'rw_player_skill')]
	public array $heldSkills = [];

	/** @var RwVenue[] the related key has two columns */
	#[TManyToMany(RwVenue::class, 'rw_player_venue')]
	public array $venues;
}

#[TRecordTable('rw_skill')]
class RwSkill extends RwRecord
{
	public ?int $id = null;
	public ?string $name = null;
}

#[TRecordTable('rw_venue')]
class RwVenue extends RwRecord
{
	public ?string $city = null;
	public ?string $hall = null;
}

/**
 * Covers linkRelation(), unlinkRelation(), and syncRelation() on a MANY_TO_MANY
 * relation over an in-memory SQLite database: the association rows they write, the
 * target forms, the transaction of a sync, and the errors.
 */
class TActiveRecordRelationWriteTest extends \PHPUnit\Framework\TestCase
{
	protected function setUp(): void
	{
		RwRecord::resetDatabase();
	}

	protected function tearDown(): void
	{
		RwRecord::closeDatabase();
	}

	/** @return int[] the skill ids of a player in the association table, sorted. */
	private function skillIds(int $player): array
	{
		$ids = RwRecord::connection()
			->createCommand("SELECT skill_id FROM rw_player_skill WHERE player_id = {$player} ORDER BY skill_id")
			->queryColumn();
		return array_map('intval', $ids);
	}

	private function venues(int $player): array
	{
		return RwRecord::connection()
			->createCommand("SELECT city || '/' || hall FROM rw_player_venue WHERE player_id = {$player} ORDER BY city, hall")
			->queryColumn();
	}

	private function player(int $id): RwPlayer
	{
		return RwPlayer::finder()->findByPk($id);
	}

	// ----- link -----

	public function testLink_addsARowForARecord()
	{
		$ben = $this->player(2);

		$this->assertSame(1, $ben->linkRelation('skills', RwSkill::finder()->findByPk(3)));

		$this->assertSame([2, 3], $this->skillIds(2));
		$this->assertSame([1, 2], $this->skillIds(1));
	}

	public function testLink_takesKeyValuesAndLists()
	{
		$ben = $this->player(2);

		$this->assertSame(1, $ben->linkRelation('skills', 1));
		$this->assertSame(1, $ben->linkRelation('skills', [RwSkill::finder()->findByPk(3)]));
		$this->assertSame([1, 2, 3], $this->skillIds(2));
		$this->assertSame(0, $ben->linkRelation('skills', []));
		$this->assertSame(2, $this->player(1)->unlinkRelation('skills', new \ArrayIterator([1, 2])));
	}

	public function testLink_leavesAnExistingPair()
	{
		$ann = $this->player(1);

		$this->assertSame(1, $ann->linkRelation('skills', [1, 2, 3, '3']));
		$this->assertSame([1, 2, 3], $this->skillIds(1));
	}

	public function testLink_doesNotSaveTheRelatedRecord()
	{
		$skill = RwSkill::finder()->findByPk(3);
		$skill->name = 'changed';

		$this->player(2)->linkRelation('skills', $skill);

		$this->assertSame('tackle', RwSkill::finder()->findByPk(3)->name);
	}

	public function testLink_discardsALoadedLazyRelation()
	{
		$ben = $this->player(2);
		$this->assertCount(1, $ben->skills);
		$this->assertCount(1, $ben->heldSkills = $ben->skills);

		$ben->linkRelation('skills', 3);

		$this->assertFalse($ben->getIsRelationLoaded('skills'));
		$this->assertCount(2, $ben->skills);
		$this->assertCount(1, $ben->heldSkills, 'A declared property keeps its value.');
	}

	public function testLink_compositeRelatedKey()
	{
		$ann = $this->player(1);

		$this->assertSame(1, $ann->linkRelation('venues', RwVenue::finder()->findByPk('rome', 'b')));
		$this->assertSame(1, $ann->linkRelation('venues', [['oslo', 'a']]));
		$this->assertSame(0, $ann->linkRelation('venues', [['city' => 'rome', 'hall' => 'a']]));
		$this->assertSame(['oslo/a', 'rome/a', 'rome/b'], $this->venues(1));
		$this->assertCount(3, $ann->venues);
	}

	// ----- unlink -----

	public function testUnlink_deletesTheGivenPairs()
	{
		$ann = $this->player(1);

		$this->assertSame(1, $ann->unlinkRelation('skills', RwSkill::finder()->findByPk(1)));
		$this->assertSame(0, $ann->unlinkRelation('skills', 3));

		$this->assertSame([2], $this->skillIds(1));
		$this->assertSame([2], $this->skillIds(2));
		$this->assertSame(3, RwSkill::finder()->count(), 'The related records stay.');
	}

	public function testUnlink_withoutTargetsDeletesEveryPairOfTheRecord()
	{
		$this->assertSame(2, $this->player(1)->unlinkRelation('skills'));

		$this->assertSame([], $this->skillIds(1));
		$this->assertSame([2], $this->skillIds(2));
	}

	public function testUnlink_compositeRelatedKey()
	{
		$ann = $this->player(1);
		$ann->linkRelation('venues', [['rome', 'b'], ['oslo', 'a']]);

		$this->assertSame(1, $ann->unlinkRelation('venues', [['rome', 'a']]));
		$this->assertSame(['oslo/a', 'rome/b'], $this->venues(1));
	}

	// ----- sync -----

	public function testSync_addsAndDeletesToMatchTheList()
	{
		$ann = $this->player(1);
		$this->assertCount(2, $ann->skills);

		$result = $ann->syncRelation('skills', [2, RwSkill::finder()->findByPk(3)]);

		$this->assertSame([2, 3], $this->skillIds(1));
		$this->assertEquals(['linked' => [['skill_id' => 3]], 'unlinked' => [['skill_id' => 1]]], $result);
		$this->assertSame([2], $this->skillIds(2));
		$this->assertFalse($ann->getIsRelationLoaded('skills'));
	}

	public function testSync_sameListChangesNothing()
	{
		$result = $this->player(1)->syncRelation('skills', ['2', 1, 1]);

		$this->assertSame(['linked' => [], 'unlinked' => []], $result);
		$this->assertSame([1, 2], $this->skillIds(1));
	}

	public function testSync_emptyListDeletesEveryPair()
	{
		$result = $this->player(1)->syncRelation('skills', []);

		$this->assertCount(2, $result['unlinked']);
		$this->assertSame([], $this->skillIds(1));
	}

	public function testSync_compositeRelatedKey()
	{
		$result = $this->player(1)->syncRelation('venues', [['rome', 'b'], RwVenue::finder()->findByPk('oslo', 'a')]);

		$this->assertSame(['oslo/a', 'rome/b'], $this->venues(1));
		$this->assertEquals([['city' => 'rome', 'hall' => 'a']], $result['unlinked']);
		$this->assertCount(2, $result['linked']);
	}

	public function testSync_rollsBackWhenAStatementFails()
	{
		$ann = $this->player(1);
		try {
			// Skill 99 does not exist; the foreign key rejects its row after skill 1 is deleted.
			RwRecord::connection()->createCommand('PRAGMA foreign_keys = ON')->execute();
			$ann->syncRelation('skills', [2, 99]);
			$this->fail('The insert of a missing skill fails.');
		} catch (\Prado\Exceptions\TDbException $e) {
			$this->assertSame([1, 2], $this->skillIds(1));
		}
		$transaction = RwRecord::connection()->getCurrentTransaction();
		$this->assertTrue($transaction === null || !$transaction->getActive());
	}

	public function testSync_usesAnActiveTransaction()
	{
		$transaction = RwRecord::connection()->beginTransaction();
		$this->player(1)->syncRelation('skills', [3]);
		$this->assertTrue($transaction->getActive(), 'The sync leaves the transaction of the caller open.');
		$transaction->rollback();

		$this->assertSame([1, 2], $this->skillIds(1));
	}

	// ----- errors -----

	public function testWrite_needsAManyToManyRelation()
	{
		try {
			$this->player(1)->linkRelation('team', 1);
			$this->fail('A BELONGS_TO relation has no association table.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_relation_write_type', $e->getErrorCode());
			$this->assertStringContainsString('BELONGS_TO', $e->getMessage());
		}
		$this->expectException(TActiveRecordException::class);
		$this->player(1)->syncRelation('nope', []);
	}

	public function testWrite_needsKeyValues()
	{
		try {
			(new RwPlayer())->linkRelation('skills', 1);
			$this->fail('A new record has no key.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_relation_write_no_key', $e->getErrorCode());
		}
		try {
			$this->player(1)->linkRelation('skills', new RwSkill());
			$this->fail('A new related record has no key.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_relation_write_no_key', $e->getErrorCode());
		}
		try {
			$this->player(1)->syncRelation('venues', ['rome']);
			$this->fail('A key of two columns needs two values.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_relation_write_no_key', $e->getErrorCode());
		}
		$this->assertSame([1, 2], $this->skillIds(1));
		$this->assertSame(['rome/a'], $this->venues(1));
	}
}
