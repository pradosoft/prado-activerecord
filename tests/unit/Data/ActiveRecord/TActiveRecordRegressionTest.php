<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Casts\TDateTimeCast;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\TDbConnection;

abstract class RgRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE rg_blob (id blob PRIMARY KEY, name varchar(20));
		CREATE TABLE rg_note (id integer PRIMARY KEY AUTOINCREMENT, author_id integer, title varchar(20), deleted_at integer);
		CREATE TABLE rg_team (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20));
		CREATE TABLE rg_player (id integer PRIMARY KEY AUTOINCREMENT, team_id integer REFERENCES rg_team(id), name varchar(20), active integer DEFAULT 1);
		CREATE TABLE rg_skill (skill_id integer PRIMARY KEY AUTOINCREMENT, name varchar(20));
		CREATE TABLE rg_player_skill (player_id integer NOT NULL REFERENCES rg_player(id), skill_id integer NOT NULL REFERENCES rg_skill(skill_id), PRIMARY KEY (player_id, skill_id));
		CREATE TABLE rg_link (player_id integer NOT NULL REFERENCES rg_player(id), main_skill_id integer REFERENCES rg_skill(skill_id), alt_skill_id integer REFERENCES rg_skill(skill_id));
		INSERT INTO rg_note (id, author_id, title, deleted_at) VALUES (1, 3, 'live', NULL);
		INSERT INTO rg_note (id, author_id, title, deleted_at) VALUES (2, 3, 'gone', 100);
		INSERT INTO rg_team (id, name) VALUES (1, 'reds');
		INSERT INTO rg_player (id, team_id, name, active) VALUES (1, 1, 'ann', 1);
		INSERT INTO rg_player (id, team_id, name, active) VALUES (2, 1, 'ben', 0);
		INSERT INTO rg_player (id, team_id, name, active) VALUES (3, 1, 'cat', 1);
		INSERT INTO rg_skill (skill_id, name) VALUES (1, 'pass');
		INSERT INTO rg_skill (skill_id, name) VALUES (2, 'shoot');
		INSERT INTO rg_player_skill VALUES (1, 1);
		INSERT INTO rg_player_skill VALUES (1, 2);
		INSERT INTO rg_link VALUES (1, 1, 2);
		SQL;

	public static ?TDbConnection $conn = null;

	public static function resetDatabase(): void
	{
		if (self::$conn !== null) {
			self::$conn->setActive(false);
		}
		self::$conn = new TDbConnection('sqlite::memory:');
		self::$conn->setActive(true);
		self::$conn->getPdoInstance()->exec(self::SCHEMA);
	}

	public function getDbConnection()
	{
		return self::$conn;
	}
}

#[TRecordTable('rg_blob')]
class RgBlob extends RgRecord
{
	public $id;
	public $name;
}

#[TRecordTable('rg_note')]
class RgNote extends RgRecord
{
	public ?int $id = null;
	public ?int $author_id = null;
	public ?string $title = null;

	#[TRecordDeletedAt]
	public ?int $deleted_at = null;
}

#[TRecordTable('rg_team')]
class RgTeam extends RgRecord
{
	public ?int $id = null;
	public ?string $name = null;

	#[THasMany(RgPlayer::class, 'team_id', cascade: true)]
	public array $players = [];

	#[THasMany(RgPlayer::class, 'team_id', 'active = 1 ORDER BY name DESC')]
	public array $activeByName = [];
}

#[TRecordTable('rg_player')]
class RgPlayer extends RgRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;
	public ?int $active = 1;

	#[TBelongsTo(RgTeam::class, 'team_id')]
	public ?RgTeam $team = null;

	#[TManyToMany(RgSkill::class, 'rg_player_skill')]
	public array $skills = [];

	#[TManyToMany(RgSkill::class, 'rg_link.alt_skill_id')]
	public array $altSkills = [];
}

#[TRecordTable('rg_skill')]
class RgSkill extends RgRecord
{
	public ?int $skill_id = null;
	public ?string $name = null;
}

/** A cascading record on a connection that cannot run its statements. */
#[TRecordTable('rg_team')]
class RgDetachedTeam extends TActiveRecord
{
	public ?int $id = null;
	public ?string $name = null;

	#[THasMany(RgPlayer::class, 'team_id', cascade: true)]
	public array $players = [];

	public static ?TDbConnection $detached = null;

	public function getDbConnection()
	{
		return self::$detached;
	}
}

/**
 * One test per defect an independent review of version 2 found.
 */
class TActiveRecordRegressionTest extends TestCase
{
	protected function setUp(): void
	{
		RgRecord::resetDatabase();
	}

	private function names(iterable $records): array
	{
		$names = [];
		foreach ($records as $record) {
			$names[] = $record->name;
		}
		return $names;
	}

	public function testSession_keepsRowsWithBinaryKeysApart()
	{
		$a = "\xff\x01";
		$b = "\xff\x02";
		(new RgBlob(['id' => $a, 'name' => 'first']))->save();
		(new RgBlob(['id' => $b, 'name' => 'second']))->save();

		[$first, $second] = RgBlob::session(fn () => [RgBlob::finder()->findByPk($a), RgBlob::finder()->findByPk($b)]);

		$this->assertNotSame($first, $second);
		$this->assertSame('first', $first->name);
		$this->assertSame('second', $second->name);
	}

	public function testDelete_ofOnlyDeletedRowsLeavesLiveRowsAlone()
	{
		$this->assertSame(0, RgNote::query()->where('author_id', 3)->onlyDeleted()->delete());

		$this->assertSame(['live'], array_map(fn ($n) => $n->title, RgNote::query()->all()));
		$this->assertSame(100, RgNote::query()->onlyDeleted()->one()->deleted_at);
	}

	public function testDelete_restoresThePropertyWhenTheStatementThrows()
	{
		$note = RgNote::finder()->findByPk(1);
		RgRecord::$conn->getPdoInstance()->exec('ALTER TABLE rg_note RENAME TO rg_note_moved');
		try {
			$note->delete();
			$this->fail('The UPDATE has no table.');
		} catch (\Throwable $e) {
			$this->assertNull($note->deleted_at);
		}
		RgRecord::$conn->getPdoInstance()->exec('ALTER TABLE rg_note_moved RENAME TO rg_note');

		$this->assertTrue($note->delete());
		$this->assertNull(RgNote::finder()->findByPk(1));
	}

	public function testDelete_writesADeletedTimeThatWasAssignedAndNotSaved()
	{
		$note = RgNote::finder()->findByPk(1);
		$note->deleted_at = 555;

		$this->assertTrue($note->delete());
		$this->assertSame(555, RgNote::query()->onlyDeleted()->where('id', 1)->one()->deleted_at);
	}

	public function testRestore_keepsTheDeletedTimeWhenTheStatementThrows()
	{
		$note = RgNote::query()->onlyDeleted()->one();
		RgRecord::$conn->getPdoInstance()->exec('ALTER TABLE rg_note RENAME TO rg_note_moved');
		try {
			$note->restore();
			$this->fail('The UPDATE has no table.');
		} catch (\Throwable $e) {
			$this->assertSame(100, $note->deleted_at);
		}
	}

	public function testCascadeSave_failsTheSameWayTwice()
	{
		RgDetachedTeam::$detached = new TDbConnection('sqlite::memory:');
		$team = new RgDetachedTeam(['name' => 'nowhere']);
		$team->players = [new RgPlayer(['name' => 'zed'])];
		for ($i = 0; $i < 2; $i++) {
			try {
				$team->save();
				$this->fail('The connection has no rg_team table.');
			} catch (\Throwable $e) {
				$this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
			}
		}
		$this->assertNull($team->id);
	}

	public function testCascadeSave_readsAListWithGaps()
	{
		$team = RgTeam::query()->with('players')->where('id', 1)->one();
		unset($team->players[0]);
		$team->players[1]->name = 'benny';
		$team->name = 'crimson';

		$this->assertTrue($team->save());
		$this->assertSame(['ann', 'benny', 'cat'], $this->names(RgPlayer::query()->orderBy('id')->all()));
	}

	public function testWith_pathsThatShareARelationLoadItOnce()
	{
		$team = RgTeam::query()
			->with(['players' => fn ($q) => $q->where('active', 1)->orderBy('id')], 'players.skills')
			->where('id', 1)
			->one();

		$this->assertSame(['ann', 'cat'], $this->names($team->players));
		$this->assertSame(['pass', 'shoot'], $this->names($team->players[0]->skills));

		$team = RgTeam::query()->with('players.skills', 'players.team')->where('id', 1)->one();
		$this->assertSame(['pass', 'shoot'], $this->names($team->players[0]->skills));
		$this->assertSame('reds', $team->players[0]->team?->name);
	}

	public function testWith_refinedManyToManyNamesAColumnOfBothTables()
	{
		$player = RgPlayer::query()->with(['skills' => fn ($q) => $q->where('skill_id', 2)])->where('id', 1)->one();

		$this->assertSame(['shoot'], $this->names($player->skills));
	}

	public function testWith_refinesARelationWhoseConditionOrders()
	{
		$plain = RgTeam::query()->with('activeByName')->where('id', 1)->one();
		$refined = RgTeam::query()->with(['activeByName' => fn ($q) => $q->where('name', '<>', 'zed')])->where('id', 1)->one();

		$this->assertSame(['cat', 'ann'], $this->names($plain->activeByName));
		$this->assertSame(['cat', 'ann'], $this->names($refined->activeByName));
	}

	public function testWhereRaw_sameParameterNameInTwoConditions()
	{
		$query = RgPlayer::query()->whereRaw('id > :v', [':v' => 1])->whereRaw('id < :v', [':v' => 3]);

		$this->assertSame(['ben'], $this->names($query->all()));
		$this->assertSame(['ann'], $this->names(RgPlayer::query()->whereRaw("name <> ':v' AND id = :v", ['v' => 1])->all()));
	}

	public function testHavingAggregate_comparesAFloatAsANumber()
	{
		$above = RgPlayer::query()->select('team_id')->groupBy('team_id')->havingAggregate('AVG', 'id', '>', 1.5)->rows();
		$below = RgPlayer::query()->select('team_id')->groupBy('team_id')->havingAggregate('AVG', 'id', '<', 1.5)->rows();

		$this->assertCount(1, $above, 'The average id is 2.');
		$this->assertCount(0, $below);
		$this->assertSame(['cat'], $this->names(RgPlayer::query()->whereRaw('id + 0.25 > ?', [3.0])->all()));
	}

	public function testChunk_endsAnOrderingThatTiesWithThePrimaryKey()
	{
		$names = [];
		foreach (RgPlayer::query()->orderBy('team_id')->chunk(1) as $players) {
			$names[] = $players[0]->name;
		}

		$this->assertSame(['ann', 'ben', 'cat'], $names);
	}

	public function testJoinAndLink_useTheNamedAssociationColumn()
	{
		$this->assertSame(['ann'], $this->names(RgPlayer::query()->join('altSkills')->where('altSkills.name', 'shoot')->all()));
		$this->assertSame([], $this->names(RgPlayer::query()->join('altSkills')->where('altSkills.name', 'pass')->all()));

		$player = RgPlayer::finder()->findByPk(3);
		$player->linkRelation('altSkills', RgSkill::finder()->findByPk(1));
		$this->assertSame('1', (string) RgRecord::$conn->createCommand('SELECT alt_skill_id FROM rg_link WHERE player_id = 3')->queryScalar());
	}

	public function testDateTimeCast_readsATimestampInTheDefaultTimeZone()
	{
		$zone = date_default_timezone_get();
		date_default_timezone_set('America/New_York');
		try {
			$cast = new TDateTimeCast(DateTimeImmutable::class);
			$time = 1700000000;
			$value = $cast->fromDatabase($time);

			$this->assertSame($time, $value->getTimestamp());
			$this->assertSame($time, $cast->fromDatabase($cast->toDatabase($value))->getTimestamp());
		} finally {
			date_default_timezone_set($zone);
		}
	}
}
