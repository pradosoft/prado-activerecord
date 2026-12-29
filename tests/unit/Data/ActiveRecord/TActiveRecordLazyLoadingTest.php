<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordLazyLoading;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\ActiveRecord\TActiveRecordResultSet;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TInvalidDataValueException;
use Prado\Prado;
use Prado\Util\Log\TLogger;

abstract class LzyRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE lzy_team (id integer PRIMARY KEY, name varchar(20) NOT NULL);
		CREATE TABLE lzy_player (id integer PRIMARY KEY, team_id integer REFERENCES lzy_team(id), name varchar(20));
		CREATE TABLE lzy_skill (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE lzy_player_skill (player_id integer NOT NULL REFERENCES lzy_player(id), skill_id integer NOT NULL REFERENCES lzy_skill(id), PRIMARY KEY (player_id, skill_id));
		INSERT INTO lzy_team VALUES (1, 'reds');
		INSERT INTO lzy_team VALUES (2, 'blues');
		INSERT INTO lzy_team VALUES (3, 'greens');
		INSERT INTO lzy_player VALUES (1, 1, 'ann');
		INSERT INTO lzy_player VALUES (2, 1, 'ben');
		INSERT INTO lzy_player VALUES (3, 2, 'cat');
		INSERT INTO lzy_player VALUES (4, NULL, 'dan');
		INSERT INTO lzy_skill VALUES (1, 'pass');
		INSERT INTO lzy_skill VALUES (2, 'shoot');
		INSERT INTO lzy_player_skill VALUES (1, 1);
		INSERT INTO lzy_player_skill VALUES (1, 2);
		INSERT INTO lzy_player_skill VALUES (3, 2);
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

#[TRecordTable('lzy_team')]
class LzyTeam extends LzyRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var LzyPlayer[] loads on the first read */
	#[THasMany(LzyPlayer::class, 'team_id')]
	public array $players;
}

#[TRecordTable('lzy_player')]
class LzyPlayer extends LzyRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;

	#[TBelongsTo(LzyTeam::class, 'team_id')]
	public ?LzyTeam $team;

	/** @var LzySkill[] */
	#[TManyToMany(LzySkill::class, 'lzy_player_skill')]
	public array $skills;
}

#[TRecordTable('lzy_skill')]
class LzySkill extends LzyRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var LzyPlayer[] */
	#[TManyToMany(LzyPlayer::class, 'lzy_player_skill')]
	public array $players;
}

/** A version 1 class: the relation is not a declared property. */
class LzyLegacyTeam extends LzyRecord
{
	public const TABLE = 'lzy_team';

	public static $RELATIONS = [
		'players' => [self::HAS_MANY, LzyPlayer::class, 'team_id'],
	];

	public $id;
	public $name;
}

/**
 * Covers the lazy read of a relation on a record that was read with other records:
 * the result set, one query for the set, the LazyLoading modes, and the cases in
 * which a record loads for itself. Runs over an in-memory SQLite database.
 */
class TActiveRecordLazyLoadingTest extends \PHPUnit\Framework\TestCase
{
	/** @var string[] the SQL of the commands created since the last reset */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		LzyRecord::resetDatabase();
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
		$this->sql = [];
	}

	protected function tearDown(): void
	{
		$manager = TActiveRecordManager::getInstance();
		$manager->setLazyLoading(TActiveRecordLazyLoading::Batch);
		$manager->getRecordGateway()->OnCreateCommand->remove($this->handler);
		LzyRecord::closeDatabase();
	}

	private function names(array $records): array
	{
		$names = array_map(fn ($record) => $record->name, $records);
		sort($names);
		return $names;
	}

	/** @return LzyTeam[] the three teams, with the SQL log cleared. */
	private function teams(string $class = LzyTeam::class): array
	{
		$teams = $class::finder()->findAll();
		$this->assertCount(3, $teams);
		$this->sql = [];
		return $teams;
	}

	// ----- result set -----

	public function testFinder_recordsOfOneResultShareASet()
	{
		$teams = $this->teams();
		$set = $teams[0]->getRecordSet();

		$this->assertInstanceOf(TActiveRecordResultSet::class, $set);
		$this->assertSame($set, $teams[1]->getRecordSet());
		$this->assertSame($set, $teams[2]->getRecordSet());
		$this->assertSame($teams, $set->getRecords());
		$this->assertCount(3, $set);
		$this->assertNotSame($set, LzyTeam::finder()->findAll()[0]->getRecordSet());
	}

	public function testFinder_recordReadAloneHasNoSet()
	{
		$this->assertNull(LzyTeam::finder()->findByPk(1)->getRecordSet());
		$this->assertNull(LzyTeam::finder()->find('id = ?', 1)->getRecordSet());
		$this->assertNull(LzyTeam::finder()->findAll('id = ?', 1)[0]->getRecordSet());
		$this->assertNull((new LzyTeam())->getRecordSet());
		$teams = LzyTeam::query()->all();
		$this->assertCount(3, $teams[0]->getRecordSet());
	}

	public function testResultSet_doesNotKeepRecordsAlive()
	{
		$teams = $this->teams();
		$set = $teams[0]->getRecordSet();
		$first = $teams[0];
		unset($teams);

		$this->assertSame([$first], $set->getRecords());
		$this->assertCount(1, $set);
		$this->assertSame(['ann', 'ben'], $this->names($first->players));
	}

	public function testResultSet_isNotSerialized()
	{
		$teams = $this->teams();
		$copy = unserialize(serialize($teams[0]));

		$this->assertNull($copy->getRecordSet());
		$this->assertSame(['ann', 'ben'], $this->names($copy->players));
		$this->assertFalse($teams[1]->getIsRelationLoaded('players'));
	}

	// ----- batch -----

	public function testBatch_firstReadLoadsTheRelationForTheSet()
	{
		$this->assertSame(TActiveRecordLazyLoading::Batch, TActiveRecordManager::getInstance()->getLazyLoading());
		$teams = $this->teams();
		$this->assertFalse($teams[0]->getIsRelationLoaded('players'));

		$this->assertSame(['ann', 'ben'], $this->names($teams[0]->players));

		$this->assertCount(1, $this->sql);
		$this->assertTrue($teams[1]->getIsRelationLoaded('players'));
		$this->assertTrue($teams[2]->getIsRelationLoaded('players'));
		$this->assertSame(['cat'], $this->names($teams[1]->players));
		$this->assertSame([], $teams[2]->players);
		$this->assertCount(1, $this->sql);
	}

	public function testBatch_belongsToAndManyToMany()
	{
		$players = LzyPlayer::finder()->findAll();
		$this->sql = [];

		$this->assertSame('reds', $players[0]->team->name);
		$this->assertCount(1, $this->sql);
		$this->assertSame('reds', $players[1]->team->name);
		$this->assertSame('blues', $players[2]->team->name);
		$this->assertNull($players[3]->team);
		$this->assertCount(1, $this->sql);

		$this->assertSame(['shoot'], $this->names($players[2]->skills));
		$this->assertCount(2, $this->sql);
		$this->assertSame(['pass', 'shoot'], $this->names($players[0]->skills));
		$this->assertSame([], $players[1]->skills);
		$this->assertCount(2, $this->sql);
	}

	public function testBatch_relatedRecordsFormASet()
	{
		$teams = $this->teams();
		$ann = $teams[0]->players[0];
		$this->assertCount(3, $ann->getRecordSet(), 'The players of every team were read with one query.');
		$this->sql = [];

		$ann->skills;

		$this->assertCount(1, $this->sql);
		$this->assertTrue($teams[1]->players[0]->getIsRelationLoaded('skills'));
		$this->assertSame(['shoot'], $this->names($teams[1]->players[0]->skills));
		$this->assertCount(1, $this->sql);
	}

	public function testBatch_manyToManyRecordsFormASet()
	{
		$players = LzyPlayer::finder()->withSkills()->findAll();
		$skills = $players[0]->skills;
		$this->assertCount(3, $skills[0]->getRecordSet(), 'One join read the skills of every player.');
		$this->sql = [];

		$this->assertSame(['ann'], $this->names($skills[0]->players));
		$this->assertCount(1, $this->sql);
		$this->assertTrue($players[2]->skills[0]->getIsRelationLoaded('players'));
	}

	public function testBatch_keepsAnAssignedOrLoadedRelation()
	{
		$teams = $this->teams();
		$assigned = [new LzyPlayer(['name' => 'zed'])];
		$teams[1]->players = $assigned;

		$teams[0]->players;

		$this->assertSame($assigned, $teams[1]->players);
		$this->assertSame([], $teams[2]->players);
		$this->assertCount(1, $this->sql);
	}

	public function testBatch_unsetRelationLoadsAgainForTheRecordsThatWait()
	{
		$teams = $this->teams();
		$first = $teams[0]->players;
		$second = $teams[1]->players;
		unset($teams[0]->players);
		$this->sql = [];

		$this->assertSame(['ann', 'ben'], $this->names($teams[0]->players));
		$this->assertNotSame($first, $teams[0]->players);
		$this->assertCount(1, $this->sql);
		$this->assertSame($second, $teams[1]->players, 'A loaded relation of another record is kept.');
	}

	public function testBatch_eagerLoadedSetRunsNoQueryOnRead()
	{
		$teams = LzyTeam::query()->with('players')->orderBy('id')->all();
		$this->sql = [];

		$this->assertSame(['ann', 'ben'], $this->names($teams[0]->players));
		$this->assertSame(['cat'], $this->names($teams[1]->players));
		$this->assertCount(0, $this->sql);
	}

	public function testBatch_versionOneRelationProperty()
	{
		$teams = $this->teams(LzyLegacyTeam::class);

		$this->assertSame(['ann', 'ben'], $this->names($teams[0]->players));
		$this->assertSame(['cat'], $this->names($teams[1]->players));
		$this->assertSame([], $teams[2]->players);
		$this->assertCount(1, $this->sql);
	}

	public function testBatch_recordTakenOutOfTheSetLoadsForItself()
	{
		$teams = $this->teams();
		$teams[0]->setRecordSet(null);

		$teams[0]->players;

		$this->assertFalse($teams[1]->getIsRelationLoaded('players'));
		$teams[1]->players;
		$this->assertTrue($teams[2]->getIsRelationLoaded('players'));
		$this->assertCount(2, $this->sql);
	}

	public function testGetIsRelationLoaded()
	{
		$team = LzyTeam::finder()->findByPk(1);

		$this->assertFalse($team->getIsRelationLoaded('players'));
		$this->assertFalse($team->getIsRelationLoaded('PLAYERS'));
		$this->assertTrue($team->getIsRelationLoaded('name'), 'A name that is no relation needs no query.');
		$team->players;
		$this->assertTrue($team->getIsRelationLoaded('players'));
	}

	// ----- modes -----

	public function testSingle_loadsOneRecordPerRead()
	{
		TActiveRecordManager::getInstance()->setLazyLoading('Single');
		$teams = $this->teams();

		$this->assertSame(['ann', 'ben'], $this->names($teams[0]->players));
		$this->assertFalse($teams[1]->getIsRelationLoaded('players'));
		$this->assertSame(['cat'], $this->names($teams[1]->players));
		$this->assertSame([], $teams[2]->players);
		$this->assertCount(3, $this->sql);
	}

	public function testException_throwsForARecordOfASet()
	{
		TActiveRecordManager::getInstance()->setLazyLoading(TActiveRecordLazyLoading::Exception);
		$teams = $this->teams();

		try {
			$teams[0]->players;
			$this->fail('The lazy read of a record of a set throws.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_lazy_load_guard', $e->getErrorCode());
			$this->assertStringContainsString('players', $e->getMessage());
			$this->assertStringContainsString(LzyTeam::class, $e->getMessage());
		}
		$this->assertCount(0, $this->sql);
		$this->assertFalse($teams[0]->getIsRelationLoaded('players'));
	}

	public function testException_allowsARecordReadAloneAndAnEagerLoad()
	{
		TActiveRecordManager::getInstance()->setLazyLoading(TActiveRecordLazyLoading::Exception);

		$this->assertSame(['ann', 'ben'], $this->names(LzyTeam::finder()->findByPk(1)->players));
		$teams = LzyTeam::query()->with('players')->orderBy('id')->all();
		$this->assertSame(['cat'], $this->names($teams[1]->players));

		$this->expectException(TActiveRecordException::class);
		$teams[0]->players[0]->skills;
	}

	public function testLog_loadsTheSetAndLogsAWarning()
	{
		TActiveRecordManager::getInstance()->setLazyLoading(TActiveRecordLazyLoading::Log);
		$teams = $this->teams();
		$logger = Prado::getLogger();
		$logger->deleteLogs(TLogger::WARNING, TActiveRecord::class);

		$this->assertSame(['ann', 'ben'], $this->names($teams[0]->players));
		$this->assertSame(['cat'], $this->names($teams[1]->players));

		$this->assertCount(1, $this->sql);
		$logs = $logger->deleteLogs(TLogger::WARNING, TActiveRecord::class);
		$this->assertCount(1, $logs);
		$this->assertSame(
			"Lazy read of relation 'players' of " . LzyTeam::class . ' loaded it for ' . count($teams) . ' records of one result. Load it with with() in the query.',
			$logs[0][TLogger::LOG_MESSAGE]
		);

		LzyTeam::finder()->findByPk(1)->players;
		$this->assertCount(0, $logger->deleteLogs(TLogger::WARNING, TActiveRecord::class));
	}

	public function testSetLazyLoading_acceptsTheEnumValues()
	{
		$manager = new TActiveRecordManager();

		$this->assertSame(TActiveRecordLazyLoading::Batch, $manager->getLazyLoading());
		$manager->setLazyLoading('exception');
		$this->assertSame(TActiveRecordLazyLoading::Exception, $manager->getLazyLoading());
		$this->expectException(TInvalidDataValueException::class);
		$manager->setLazyLoading('Never');
	}
}
