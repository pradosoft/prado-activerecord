<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\THasOne;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

abstract class CsRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE cs_team (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20) NOT NULL);
		CREATE TABLE cs_player (id integer PRIMARY KEY AUTOINCREMENT, team_id integer REFERENCES cs_team(id), name varchar(20) NOT NULL);
		CREATE TABLE cs_profile (player_id integer PRIMARY KEY REFERENCES cs_player(id), bio varchar(50));
		CREATE TABLE cs_skill (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20) NOT NULL);
		CREATE TABLE cs_player_skill (player_id integer NOT NULL REFERENCES cs_player(id), skill_id integer NOT NULL REFERENCES cs_skill(id), PRIMARY KEY (player_id, skill_id));
		INSERT INTO cs_team VALUES (1, 'reds');
		INSERT INTO cs_player VALUES (1, 1, 'ann');
		INSERT INTO cs_player VALUES (2, 1, 'ben');
		INSERT INTO cs_skill VALUES (1, 'pass');
		INSERT INTO cs_player_skill VALUES (1, 1);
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

/** save() cascades to the players. */
#[TRecordTable('cs_team')]
class CsTeam extends CsRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var CsPlayer[] */
	#[THasMany(CsPlayer::class, 'team_id', cascade: true)]
	public array $players = [];
}

/** save() cascades to the team; the other relations cascade through saveWith(). */
#[TRecordTable('cs_player')]
class CsPlayer extends CsRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;

	#[TBelongsTo(CsTeam::class, 'team_id', cascade: true)]
	public ?CsTeam $team = null;

	#[THasOne(CsProfile::class)]
	public ?CsProfile $profile = null;

	/** @var CsSkill[] */
	#[TManyToMany(CsSkill::class, 'cs_player_skill')]
	public array $skills = [];

	public function onInsert($param)
	{
		parent::onInsert($param);
		if ($this->name === 'invalid') {
			$param->setIsValid(false);
		}
	}
}

#[TRecordTable('cs_profile')]
class CsProfile extends CsRecord
{
	public ?int $player_id = null;
	public ?string $bio = null;
}

#[TRecordTable('cs_skill')]
class CsSkill extends CsRecord
{
	public ?int $id = null;
	public ?string $name = null;
}

/** No relation states cascade; `players` loads on the first read. */
#[TRecordTable('cs_team')]
class CsPlainTeam extends CsRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var CsPlayer[] */
	#[THasMany(CsPlayer::class, 'team_id')]
	public array $players;
}

/** A version 1 class. */
class CsLegacyTeam extends CsRecord
{
	public const TABLE = 'cs_team';

	public static $RELATIONS = [
		'players' => [self::HAS_MANY, CsPlayer::class, 'team_id'],
	];

	public $id;
	public $name;
}

/**
 * Covers the cascade of save() and saveWith() to related records over an in-memory
 * SQLite database: the order of the writes for each relation type, the relations
 * that are skipped, the transaction, and a relation cycle.
 */
class TActiveRecordCascadeSaveTest extends \PHPUnit\Framework\TestCase
{
	/** @var string[] the SQL of the commands created since the last reset */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		CsRecord::resetDatabase();
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
		$this->sql = [];
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		CsRecord::closeDatabase();
	}

	private function column(string $sql): array
	{
		return CsRecord::connection()->createCommand($sql)->queryColumn();
	}

	private function assertNoTransaction(): void
	{
		$transaction = CsRecord::connection()->getCurrentTransaction();
		$this->assertTrue($transaction === null || !$transaction->getActive());
	}

	// ----- definition -----

	public function testDefinition_listsTheCascadeRelations()
	{
		$this->assertSame(['players'], CsTeam::getRecordDefinition()->getCascadeRelations());
		$this->assertSame(['team'], CsPlayer::getRecordDefinition()->getCascadeRelations());
		$this->assertSame([], CsPlainTeam::getRecordDefinition()->getCascadeRelations());
		$this->assertSame([], CsLegacyTeam::getRecordDefinition()->getCascadeRelations());
	}

	// ----- has many -----

	public function testSave_insertsANewRecordWithItsHasManyRecords()
	{
		$team = new CsTeam(['name' => 'blues']);
		$team->players = [new CsPlayer(['name' => 'cat']), new CsPlayer(['name' => 'dan'])];

		$this->assertTrue($team->save());

		$this->assertSame(2, $team->id);
		$this->assertSame(2, $team->players[0]->team_id);
		$this->assertNotNull($team->players[1]->id);
		$this->assertSame(['cat', 'dan'], $this->column('SELECT name FROM cs_player WHERE team_id = 2 ORDER BY name'));
		$this->assertNoTransaction();
	}

	public function testSave_updatesModifiedHasManyRecordsOnly()
	{
		$team = CsTeam::query()->with('players')->where('id', 1)->one();
		$team->players[1]->name = 'bob';
		$this->sql = [];

		$this->assertTrue($team->save());

		$this->assertCount(1, $this->sql, 'The team and the first player hold no change.');
		$this->assertStringStartsWith('UPDATE', ltrim($this->sql[0]));
		$this->assertSame(['ann', 'bob'], $this->column('SELECT name FROM cs_player ORDER BY id'));
	}

	public function testSave_movesAHasManyRecordToTheRecord()
	{
		$team = new CsTeam(['name' => 'blues']);
		$team->players = [CsPlayer::finder()->findByPk(2)];

		$this->assertTrue($team->save());

		$this->assertSame(['2'], array_map('strval', $this->column('SELECT team_id FROM cs_player WHERE id = 2')));
		$this->assertSame(['1'], array_map('strval', $this->column('SELECT team_id FROM cs_player WHERE id = 1')));
	}

	public function testSave_skipsARelationThatIsEmptyOrNotLoaded()
	{
		$team = CsTeam::finder()->findByPk(1);
		$team->name = 'crimson';
		$this->sql = [];

		$this->assertTrue($team->save());
		$this->assertCount(1, $this->sql);

		$plain = CsPlainTeam::finder()->findByPk(1);
		$plain->name = 'scarlet';
		$this->sql = [];
		$this->assertTrue($plain->saveWith('players'));
		$this->assertCount(1, $this->sql, 'The save does not load the relation.');
		$this->assertFalse($plain->getIsRelationLoaded('players'));
	}

	public function testSave_recordRemovedFromTheListKeepsItsRow()
	{
		$team = CsTeam::query()->with('players')->where('id', 1)->one();
		array_pop($team->players);

		$this->assertTrue($team->save());

		$this->assertSame(['ann', 'ben'], $this->column('SELECT name FROM cs_player WHERE team_id = 1 ORDER BY id'));
	}

	// ----- belongs to -----

	public function testSave_savesTheBelongsToRecordFirst()
	{
		$player = new CsPlayer(['name' => 'eve']);
		$player->team = new CsTeam(['name' => 'golds']);

		$this->assertTrue($player->save());

		$this->assertSame(2, $player->team->id);
		$this->assertSame(2, $player->team_id);
		$this->assertSame(['golds'], $this->column('SELECT t.name FROM cs_player p JOIN cs_team t ON t.id = p.team_id WHERE p.name = \'eve\''));
		$this->assertStringContainsString('cs_team', $this->sql[0]);
	}

	public function testSave_relationCycleSavesEachRecordOnce()
	{
		$team = new CsTeam(['name' => 'blues']);
		$player = new CsPlayer(['name' => 'cat']);
		$team->players = [$player];
		$player->team = $team;

		$this->assertTrue($team->save());

		$this->assertSame(['blues'], $this->column("SELECT name FROM cs_team WHERE id > 1"));
		$this->assertSame(['cat'], $this->column("SELECT name FROM cs_player WHERE team_id = {$team->id}"));

		$other = new CsPlayer(['name' => 'dan']);
		$other->team = $team;
		$team->players[] = $other;
		$this->assertTrue($other->save());
		$this->assertSame(['cat', 'dan'], $this->column("SELECT name FROM cs_player WHERE team_id = {$team->id} ORDER BY name"));
	}

	// ----- saveWith -----

	public function testSaveWith_hasOne()
	{
		$player = CsPlayer::finder()->findByPk(2);
		$player->profile = new CsProfile(['bio' => 'keeper']);

		$this->assertTrue($player->save());
		$this->assertSame([], $this->column('SELECT bio FROM cs_profile'), 'The relation states no cascade.');

		$this->assertTrue($player->saveWith('profile'));
		$this->assertSame(2, $player->profile->player_id);
		$this->assertSame(['keeper'], $this->column('SELECT bio FROM cs_profile WHERE player_id = 2'));

		$player->profile->bio = 'captain';
		$this->assertTrue($player->saveWith('PROFILE'));
		$this->assertSame(['captain'], $this->column('SELECT bio FROM cs_profile'));
	}

	public function testSaveWith_manyToManySavesRecordsAndAddsAssociationRows()
	{
		$player = CsPlayer::finder()->withSkills()->findByPk(1);
		$player->skills[0]->name = 'long pass';
		$player->skills[] = new CsSkill(['name' => 'shoot']);

		$this->assertTrue($player->saveWith('skills'));

		$this->assertSame(['long pass', 'shoot'], $this->column('SELECT name FROM cs_skill ORDER BY id'));
		$this->assertSame(['1', '2'], array_map('strval', $this->column('SELECT skill_id FROM cs_player_skill WHERE player_id = 1 ORDER BY skill_id')));

		array_shift($player->skills);
		$this->assertTrue($player->saveWith('skills'));
		$this->assertCount(2, $this->column('SELECT skill_id FROM cs_player_skill WHERE player_id = 1'), 'An association row is not deleted.');
	}

	public function testSaveWith_severalRelationsOfANewRecord()
	{
		$player = new CsPlayer(['name' => 'eve']);
		$player->team = new CsTeam(['name' => 'golds']);
		$player->profile = new CsProfile(['bio' => 'rookie']);
		$player->skills = [CsSkill::finder()->findByPk(1), new CsSkill(['name' => 'tackle'])];

		$this->assertTrue($player->saveWith('profile', 'skills'));

		$this->assertSame($player->team->id, $player->team_id);
		$this->assertSame(['rookie'], $this->column("SELECT bio FROM cs_profile WHERE player_id = {$player->id}"));
		$this->assertCount(2, $this->column("SELECT skill_id FROM cs_player_skill WHERE player_id = {$player->id}"));
	}

	public function testSaveWith_versionOneRelations()
	{
		$team = new CsLegacyTeam(['name' => 'blues']);
		$team->players = [new CsPlayer(['name' => 'cat'])];

		$this->assertTrue($team->save());
		$this->assertSame([], $this->column('SELECT name FROM cs_player WHERE name = \'cat\''));

		$this->assertTrue($team->saveWith('players'));
		$this->assertSame(['cat'], $this->column("SELECT name FROM cs_player WHERE team_id = {$team->id}"));
	}

	public function testSaveWith_unknownRelationThrows()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessageMatches('/nope/');
		CsTeam::finder()->findByPk(1)->saveWith('nope');
	}

	// ----- transaction -----

	public function testSave_rollsBackWhenARelatedSaveReturnsFalse()
	{
		$team = new CsTeam(['name' => 'blues']);
		$team->players = [new CsPlayer(['name' => 'cat']), new CsPlayer(['name' => 'invalid'])];

		$this->assertFalse($team->save());

		$this->assertSame(['reds'], $this->column('SELECT name FROM cs_team'));
		$this->assertSame(['ann', 'ben'], $this->column('SELECT name FROM cs_player ORDER BY id'));
		$this->assertNoTransaction();
	}

	public function testSave_rollsBackWhenAStatementFails()
	{
		$team = new CsTeam(['name' => 'blues']);
		$team->players = [new CsPlayer(['name' => 'cat']), new CsPlayer()];

		try {
			$team->save();
			$this->fail('A player without a name violates NOT NULL.');
		} catch (\Prado\Exceptions\TDbException $e) {
			$this->assertSame(['reds'], $this->column('SELECT name FROM cs_team'));
			$this->assertSame(['ann', 'ben'], $this->column('SELECT name FROM cs_player ORDER BY id'));
		}
		$this->assertNoTransaction();
	}

	public function testSave_usesAnActiveTransaction()
	{
		$transaction = CsRecord::connection()->beginTransaction();
		$team = new CsTeam(['name' => 'blues']);
		$team->players = [new CsPlayer(['name' => 'cat'])];

		$this->assertTrue($team->save());
		$this->assertTrue($transaction->getActive());
		$transaction->rollback();

		$this->assertSame(['reds'], $this->column('SELECT name FROM cs_team'));
	}

	public function testSave_withoutCascadeRunsNoTransaction()
	{
		$plain = new CsPlainTeam(['name' => 'blues']);
		$this->assertTrue($plain->save());
		$this->assertNull(CsRecord::connection()->getCurrentTransaction());
	}

	public function testGetIsRelationLoaded_declaredPropertyWithAValue()
	{
		$this->assertTrue((new CsTeam())->getIsRelationLoaded('players'));
		$this->assertFalse(CsPlainTeam::finder()->findByPk(1)->getIsRelationLoaded('players'));
	}
}
