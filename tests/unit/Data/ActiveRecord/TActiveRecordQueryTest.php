<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use DateTimeImmutable;
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\THasOne;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordCriteria;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\ActiveRecord\TActiveRecordQuery;
use Prado\Data\TDbConnection;

abstract class QryRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE qry_team (id integer PRIMARY KEY, team_name varchar(20) NOT NULL, founded integer);
		CREATE TABLE qry_player (id integer PRIMARY KEY, team_id integer REFERENCES qry_team(id), name varchar(20), active integer DEFAULT 1, rank varchar(10) DEFAULT 'rookie', joined varchar(20), score integer);
		CREATE TABLE qry_profile (player_id integer PRIMARY KEY REFERENCES qry_player(id), bio varchar(50));
		CREATE TABLE qry_skill (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE qry_player_skill (player_id integer NOT NULL REFERENCES qry_player(id), skill_id integer NOT NULL REFERENCES qry_skill(id), PRIMARY KEY (player_id, skill_id));
		INSERT INTO qry_team VALUES (1, 'reds', 1901);
		INSERT INTO qry_team VALUES (2, 'blues', NULL);
		INSERT INTO qry_team VALUES (3, 'greens', 1950);
		INSERT INTO qry_player VALUES (1, 1, 'ann', 1, 'pro', '2024-01-10 00:00:00', 10);
		INSERT INTO qry_player VALUES (2, 1, 'ben', 0, 'rookie', '2024-02-10 00:00:00', 20);
		INSERT INTO qry_player VALUES (3, 2, 'cat', 1, 'pro', '2024-03-10 00:00:00', 30);
		INSERT INTO qry_player VALUES (4, NULL, 'dan?', 1, 'rookie', NULL, NULL);
		INSERT INTO qry_profile VALUES (1, 'captain');
		INSERT INTO qry_skill VALUES (1, 'pass');
		INSERT INTO qry_skill VALUES (2, 'shoot');
		INSERT INTO qry_skill VALUES (3, 'tackle');
		INSERT INTO qry_player_skill VALUES (1, 1);
		INSERT INTO qry_player_skill VALUES (1, 2);
		INSERT INTO qry_player_skill VALUES (3, 2);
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

	public static function useConnection(TDbConnection $connection): void
	{
		self::closeDatabase();
		self::$conn = $connection;
		$connection->setActive(true);
		$connection->getPdoInstance()->exec(self::SCHEMA);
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

enum QryRank: string
{
	case Rookie = 'rookie';
	case Pro = 'pro';
}

#[TRecordTable('qry_team')]
class QryTeam extends QryRecord
{
	public ?int $id = null;

	#[TRecordColumn('team_name')]
	public string $name;

	public ?int $founded = null;

	/** @var QryPlayer[] */
	#[THasMany(QryPlayer::class, 'team_id')]
	public array $players = [];

	/** @var QryPlayer[] */
	#[THasMany(QryPlayer::class, 'team_id', 'active = ?', [1])]
	public array $activePlayers = [];
}

#[TRecordTable('qry_player')]
class QryPlayer extends QryRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;
	public bool $active = true;
	public QryRank $rank = QryRank::Rookie;
	public ?DateTimeImmutable $joined = null;
	public ?int $score = null;

	#[TBelongsTo(QryTeam::class, 'team_id')]
	public ?QryTeam $team = null;

	#[THasOne(QryProfile::class)]
	public ?QryProfile $profile = null;

	/** @var QrySkill[] */
	#[TManyToMany(QrySkill::class, 'qry_player_skill')]
	public array $skills = [];
}

#[TRecordTable('qry_profile')]
class QryProfile extends QryRecord
{
	public int $player_id;
	public ?string $bio = null;
}

#[TRecordTable('qry_skill')]
class QrySkill extends QryRecord
{
	public int $id;
	public string $name;
}

/**
 * A query that builds the lock clause of a named driver family.
 */
class QryDialectQuery extends TActiveRecordQuery
{
	public string $dialect = '';

	protected function getLockDialect(): string
	{
		return $this->dialect;
	}
}

/**
 * A record whose connection the test sets, to read the driver family of a query.
 */
class QryDriverRecord extends TActiveRecord
{
	public const TABLE = 'qry_player';
	public static ?TDbConnection $driverConnection = null;

	public function getDbConnection()
	{
		return self::$driverConnection;
	}
}

/**
 * Covers TActiveRecordQuery over an in-memory SQLite database: conditions and their
 * SQL, bound values and casts, ordering and limits, the methods that run the query,
 * eager loading, and relations as queries.
 */
class TActiveRecordQueryTest extends \PHPUnit\Framework\TestCase
{
	/** @var string[] the SQL of the commands created since the last reset */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		QryRecord::resetDatabase();
		$this->sql = [];
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		QryRecord::closeDatabase();
	}

	private function names(array $records): array
	{
		return array_map(fn ($record) => $record->name, $records);
	}

	// ----- entry -----

	public function testQuery_runsOnTheFinderOfTheCalledClass()
	{
		$query = QryPlayer::query();

		$this->assertInstanceOf(TActiveRecordQuery::class, $query);
		$this->assertSame(QryPlayer::finder(), $query->getRecordFinder());
		$this->assertNotSame($query, QryPlayer::query());
		$this->assertSame('', $query->getCondition());
		$this->assertCount(4, $query->all());
		$this->assertContainsOnlyInstancesOf(QryPlayer::class, $query->all());
	}

	// ----- conditions -----

	public function testWhere_bindsValuesAndQuotesColumns()
	{
		$query = QryPlayer::query()->where('name', 'ann')->where('score', '>=', 10);

		$this->assertSame('"name" = :arq1 AND "score" >= :arq2', $query->getCondition());
		$this->assertSame([':arq1' => 'ann', ':arq2' => 10], $query->getParameters());
		$this->assertSame(['ann'], $this->names($query->all()));
	}

	public function testWhere_valueIsNeverPartOfTheSql()
	{
		$query = QryPlayer::query()->where('name', "x' OR '1'='1");

		$this->assertStringNotContainsString("'", $query->getCondition());
		$this->assertSame([], $query->all());
	}

	public function testWhere_resolvesPropertyAndColumnNames()
	{
		$this->assertSame('"team_name" = :arq1', QryTeam::query()->where('name', 'reds')->getCondition());
		$this->assertSame('"team_name" = :arq1', QryTeam::query()->where('team_name', 'reds')->getCondition());
		$this->assertSame('"team_name" = :arq1', QryTeam::query()->where('TEAM_NAME', 'reds')->getCondition());
		$this->assertSame(1, QryTeam::query()->where('name', 'reds')->one()->id);
	}

	public function testWhere_unknownColumnThrows()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessageMatches('/no column or property .*nope/');
		QryPlayer::query()->where('nope', 1);
	}

	public function testWhere_columnNameIsNotSqlText()
	{
		$this->expectException(TActiveRecordException::class);
		QryPlayer::query()->where('name = name OR 1', 1);
	}

	public function testWhere_unknownOperatorThrows()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessageMatches('/operator/');
		QryPlayer::query()->where('name', '; DROP', 'x');
	}

	public function testWhere_operators()
	{
		$this->assertSame(['ben', 'cat'], $this->names(QryPlayer::query()->where('score', '>', 10)->orderBy('id')->all()));
		$this->assertSame(['ann', 'ben'], $this->names(QryPlayer::query()->where('score', '<=', 20)->orderBy('id')->all()));
		$this->assertSame(['ann', 'cat'], $this->names(QryPlayer::query()->where('score', '!=', 20)->orderBy('id')->all()));
		$this->assertSame(['ann', 'cat'], $this->names(QryPlayer::query()->where('score', '<>', 20)->orderBy('id')->all()));
		$this->assertSame(['ann'], $this->names(QryPlayer::query()->where('name', 'like', 'a%')->all()));
		$this->assertSame(['ben', 'cat', 'dan?'], $this->names(QryPlayer::query()->where('name', 'not like', 'a%')->orderBy('id')->all()));
	}

	public function testWhere_nullComparesWithIsNull()
	{
		$isNull = QryPlayer::query()->where('team_id', null);
		$isNotNull = QryPlayer::query()->where('team_id', '<>', null);

		$this->assertSame('"team_id" IS NULL', $isNull->getCondition());
		$this->assertSame([], $isNull->getParameters());
		$this->assertSame(['dan?'], $this->names($isNull->all()));
		$this->assertSame('"team_id" IS NOT NULL', $isNotNull->getCondition());
		$this->assertSame(3, $isNotNull->count());
		$this->assertSame(1, QryPlayer::query()->whereNull('score')->count());
		$this->assertSame(3, QryPlayer::query()->whereNotNull('score')->count());
		$this->assertSame(2, QryPlayer::query()->where('name', 'ann')->orWhereNull('score')->count());
		$this->assertSame(4, QryPlayer::query()->where('name', 'dan?')->orWhereNotNull('score')->count());
	}

	public function testWhere_arrayIsAGroupOfEqualities()
	{
		$query = QryPlayer::query()->where(['team_id' => 1, 'active' => true]);

		$this->assertSame('("team_id" = :arq1 AND "active" = :arq2)', $query->getCondition());
		$this->assertSame(['ann'], $this->names($query->all()));
		$this->assertSame(['dan?'], $this->names(QryPlayer::query()->where(['team_id' => null, 'active' => 1])->all()));
		$this->assertSame('', QryPlayer::query()->where([])->getCondition());
	}

	public function testOrWhere_groupsTheEarlierConditions()
	{
		$query = QryPlayer::query()->where('team_id', 1)->where('active', true)->orWhere('name', 'cat')->orWhere('name', 'dan?');

		$this->assertSame(
			'("team_id" = :arq1 AND "active" = :arq2) OR "name" = :arq3 OR "name" = :arq4',
			$query->getCondition()
		);
		$this->assertSame(['ann', 'cat', 'dan?'], $this->names($query->orderBy('id')->all()));

		$query = QryPlayer::query()->where('name', 'ann')->orWhere('name', 'ben')->where('active', true);
		$this->assertSame(['ann'], $this->names($query->all()));
	}

	public function testWhere_closureAddsAGroup()
	{
		$query = QryPlayer::query()
			->where('active', true)
			->where(fn (TActiveRecordQuery $q) => $q->where('name', 'ann')->orWhere('score', '>', 25));

		$this->assertSame(
			'"active" = :arq1 AND ("name" = :arq2 OR "score" > :arq3)',
			$query->getCondition()
		);
		$this->assertSame([':arq1' => true, ':arq2' => 'ann', ':arq3' => 25], $query->getParameters());
		$this->assertSame(['ann', 'cat'], $this->names($query->orderBy('id')->all()));

		$query->where('id', '<', 3);
		$this->assertSame(':arq4', array_key_last($query->getParameters()));
		$this->assertSame('', QryPlayer::query()->where(fn ($q) => null)->getCondition());

		$either = QryPlayer::query()->where('name', 'ben')->orWhere(fn ($q) => $q->where('team_id', 2)->where('active', true));
		$this->assertSame(['ben', 'cat'], $this->names($either->orderBy('id')->all()));
	}

	public function testWhereIn_bindsEachValue()
	{
		$query = QryPlayer::query()->whereIn('id', [1, 3]);

		$this->assertSame('"id" IN (:arq1, :arq2)', $query->getCondition());
		$this->assertSame(['ann', 'cat'], $this->names($query->orderBy('id')->all()));
		$this->assertSame(['ben', 'dan?'], $this->names(QryPlayer::query()->whereNotIn('id', [1, 3])->orderBy('id')->all()));
		$this->assertSame(['ann', 'ben'], $this->names(QryPlayer::query()->where('id', 1)->orWhereIn('name', ['ben'])->orderBy('id')->all()));
		$this->assertSame(3, QryPlayer::query()->where('id', 1)->orWhereNotIn('id', [1, 2])->count());
		$this->assertSame(['ann'], $this->names(QryPlayer::query()->whereIn('id', new \ArrayIterator([1]))->all()));
	}

	public function testWhereIn_emptyListMatchesNoRow()
	{
		$this->assertSame('1=0', QryPlayer::query()->whereIn('id', [])->getCondition());
		$this->assertSame([], QryPlayer::query()->whereIn('id', [])->all());
		$this->assertSame(4, QryPlayer::query()->whereNotIn('id', [])->count());
	}

	public function testWhereIn_longListIsSplit()
	{
		$ids = range(1, TActiveRecordQuery::IN_LIST_SIZE + 5);
		$in = QryPlayer::query()->whereIn('id', $ids);
		$notIn = QryPlayer::query()->whereNotIn('id', array_slice($ids, 1));

		$this->assertSame(2, substr_count($in->getCondition(), ' IN ('));
		$this->assertStringContainsString(') OR ', $in->getCondition());
		$this->assertCount(count($ids), $in->getParameters());
		$this->assertSame(4, $in->count());
		$this->assertStringContainsString(') AND ', $notIn->getCondition());
		$this->assertSame(['ann'], $this->names($notIn->all()));
	}

	public function testWhereBetween()
	{
		$query = QryPlayer::query()->whereBetween('score', 10, 20);

		$this->assertSame('"score" BETWEEN :arq1 AND :arq2', $query->getCondition());
		$this->assertSame(['ann', 'ben'], $this->names($query->orderBy('id')->all()));
		$this->assertSame(3, QryPlayer::query()->where('name', 'cat')->orWhereBetween('score', 10, 20)->count());
	}

	public function testWhereRaw_bindsListedAndNamedValues()
	{
		$listed = QryPlayer::query()->whereRaw('LENGTH(name) > ? AND score < ?', [3, 100]);
		$named = QryPlayer::query()->where('active', true)->whereRaw('score > :min', [':min' => 15])->orWhereRaw('name = :n', ['n' => 'ben']);

		$this->assertSame('(LENGTH(name) > :arq1 AND score < :arq2)', $listed->getCondition());
		$this->assertSame([':arq1' => 3, ':arq2' => 100], $listed->getParameters());
		$this->assertSame(0, $listed->count());
		$this->assertSame([':arq1' => true, ':arq2' => 15, ':arq3' => 'ben'], $named->getParameters());
		$this->assertSame('("active" = :arq1 AND (score > :arq2)) OR (name = :arq3)', $named->getCondition());
		$this->assertSame(['ben', 'cat'], $this->names($named->orderBy('id')->all()));
		$this->assertSame('', QryPlayer::query()->whereRaw(' ')->getCondition());
	}

	public function testWhereRaw_keepsAQuestionMarkInQuotedText()
	{
		$query = QryPlayer::query()->whereRaw("name = 'dan?' AND active = ?", [1]);

		$this->assertSame("(name = 'dan?' AND active = :arq1)", $query->getCondition());
		$this->assertSame(['dan?'], $this->names($query->all()));
	}

	public function testWhereRaw_placeholderCountMustMatch()
	{
		try {
			QryPlayer::query()->whereRaw('score > ? AND score < ?', [1]);
			$this->fail('A missing value throws.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_query_parameter_count', $e->getErrorCode());
		}
		$this->expectException(TActiveRecordException::class);
		QryPlayer::query()->whereRaw('score > ?', [1, 2]);
	}

	// ----- casts -----

	public function testWhere_valuesPassThroughTheCastOfTheProperty()
	{
		$query = QryPlayer::query()
			->where('rank', QryRank::Pro)
			->where('joined', '>', new DateTimeImmutable('2024-02-01 00:00:00'));

		$this->assertSame([':arq1' => 'pro', ':arq2' => '2024-02-01 00:00:00'], $query->getParameters());
		$this->assertSame(['cat'], $this->names($query->all()));
		$this->assertSame(['ann', 'cat'], $this->names(QryPlayer::query()->whereIn('rank', [QryRank::Pro])->orderBy('id')->all()));
		$this->assertSame(
			['ann', 'ben'],
			$this->names(QryPlayer::query()->whereBetween('joined', new DateTimeImmutable('2024-01-01'), new DateTimeImmutable('2024-02-28'))->orderBy('id')->all())
		);
		$this->assertSame(2, QryPlayer::query()->where('rank', 'pro')->count());
	}

	public function testWhere_enumAndDateWithoutACast()
	{
		$query = QryTeam::query()->where('name', QryRank::Pro)->orWhere('founded', new DateTimeImmutable('2024-02-01 03:04:05'));

		$this->assertSame([':arq1' => 'pro', ':arq2' => '2024-02-01 03:04:05'], $query->getParameters());
	}

	// ----- ordering, limit, offset -----

	public function testOrderByLimitOffset()
	{
		$query = QryPlayer::query()->orderBy('name', 'DESC')->limit(2)->offset(1);

		$this->assertSame(['name' => 'desc'], $query->getOrdersBy());
		$this->assertSame(2, $query->getLimit());
		$this->assertSame(1, $query->getOffset());
		$this->assertSame(['cat', 'ben'], $this->names($query->all()));
		$this->assertSame(['dan?', 'cat', 'ben', 'ann'], $this->names($query->limit(null)->offset(null)->all()));
	}

	public function testOrderBy_severalColumnsAndProperties()
	{
		$query = QryPlayer::query()->orderBy(['active' => 'asc', 'score' => 'desc']);
		$this->assertSame(['ben', 'cat', 'ann', 'dan?'], $this->names($query->all()));

		$query->orderBy('active', 'desc');
		$this->assertSame(['score' => 'desc', 'active' => 'desc'], $query->getOrdersBy());

		$this->assertSame(['team_name' => 'asc'], QryTeam::query()->orderBy('name')->getOrdersBy());
		$this->assertSame(['blues', 'greens', 'reds'], $this->names(QryTeam::query()->orderBy('name')->all()));
	}

	public function testOrderBy_unknownColumnThrows()
	{
		$this->expectException(TActiveRecordException::class);
		QryPlayer::query()->orderBy('RANDOM()');
	}

	// ----- running -----

	public function testOne_returnsTheFirstRowOrNull()
	{
		$this->assertSame('cat', QryPlayer::query()->orderBy('score', 'desc')->where('score', '>', 0)->one()->name);
		$this->assertNull(QryPlayer::query()->where('id', 99)->one());
		$this->assertStringContainsString('LIMIT 1', end($this->sql));
	}

	public function testCount_ignoresOrderingAndLimit()
	{
		$query = QryPlayer::query()->where('active', true)->orderBy('name')->limit(1)->offset(1);

		$this->assertSame(3, $query->count());
		$this->assertStringNotContainsString('ORDER BY', end($this->sql));
		$this->assertStringNotContainsString('LIMIT', end($this->sql));
		$this->assertSame(4, QryPlayer::query()->count());
	}

	public function testExists_readsOneRow()
	{
		$this->assertTrue(QryPlayer::query()->where('name', 'ann')->orderBy('name')->exists());
		$this->assertStringContainsString('LIMIT 1', end($this->sql));
		$this->assertFalse(QryPlayer::query()->where('name', 'zed')->exists());
	}

	public function testAggregates()
	{
		$query = QryPlayer::query()->where('active', true);

		$this->assertEquals(40, $query->sum('score'));
		$this->assertEquals(20, $query->avg('score'));
		$this->assertEquals(10, $query->min('score'));
		$this->assertEquals(30, $query->max('score'));
		$this->assertStringContainsString('MAX("score")', end($this->sql));
		$this->assertNull(QryPlayer::query()->where('id', 99)->max('score'));
		$this->assertEquals(1950, QryTeam::query()->max('founded'));
	}

	public function testDelete_removesTheMatchingRows()
	{
		$this->assertSame(1, QrySkill::query()->where('name', 'tackle')->orderBy('id')->delete());
		$this->assertSame(2, QrySkill::query()->count());
	}

	public function testDelete_needsAConditionAndNoLimit()
	{
		try {
			QrySkill::query()->delete();
			$this->fail('A query without a condition does not delete.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_delete_all_unconditional', $e->getErrorCode());
		}
		try {
			QrySkill::query()->where('id', 3)->limit(1)->delete();
			$this->fail('A query with a limit does not delete.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_query_delete_limit', $e->getErrorCode());
		}
		$this->assertSame(3, QrySkill::query()->count());
	}

	public function testToCriteria_isAcceptedByTheFinder()
	{
		$criteria = QryPlayer::query()->where('team_id', 1)->orderBy('name', 'desc')->limit(1)->toCriteria();

		$this->assertInstanceOf(TActiveRecordCriteria::class, $criteria);
		$this->assertSame('"team_id" = :arq1', $criteria->getCondition());
		$this->assertSame([':arq1' => 1], $criteria->getParameters()->toArray());
		$this->assertSame(['name' => 'desc'], $criteria->getOrdersBy()->toArray());
		$this->assertSame(1, $criteria->getLimit());
		$this->assertSame(['ben'], $this->names(QryPlayer::finder()->findAll($criteria)));
	}

	public function testClone_isIndependent()
	{
		$base = QryPlayer::query()->where('active', true);
		$pros = (clone $base)->where('rank', QryRank::Pro);

		$this->assertSame(3, $base->count());
		$this->assertSame(2, $pros->count());
	}

	// ----- eager loading -----

	public function testWith_loadsARelationWithOneQuery()
	{
		$this->sql = [];
		$teams = QryTeam::query()->orderBy('id')->with('players')->all();

		$this->assertCount(2, $this->sql);
		$this->assertSame(['ann', 'ben'], $this->names($teams[0]->players));
		$this->assertSame(['cat'], $this->names($teams[1]->players));
		$this->assertSame([], $teams[2]->players);
	}

	public function testWith_severalRelationsAndOne()
	{
		$player = QryPlayer::query()->where('id', 1)->with('team', 'profile')->with(['skills'])->one();

		$this->assertSame('reds', $player->team->name);
		$this->assertSame('captain', $player->profile->bio);
		$this->assertSame(['pass', 'shoot'], $this->names($player->skills));
		$this->assertNull(QryPlayer::query()->where('id', 99)->with('team')->one());
	}

	public function testWith_nestedPath()
	{
		$this->sql = [];
		$teams = QryTeam::query()->orderBy('id')->with('players.skills')->all();

		$this->assertCount(3, $this->sql);
		$this->assertSame(['pass', 'shoot'], $this->names($teams[0]->players[0]->skills));
		$this->assertSame([], $teams[0]->players[1]->skills);
		$this->assertSame(['shoot'], $this->names($teams[1]->players[0]->skills));

		$player = QryPlayer::query()->where('id', 3)->with('team.players')->one();
		$this->assertSame(['cat'], $this->names($player->team->players));
	}

	public function testWith_closureRefinesTheRelationQuery()
	{
		$teams = QryTeam::query()->orderBy('id')->with([
			'players' => fn (TActiveRecordQuery $q) => $q->where('score', '>', 10)->orderBy('name', 'desc'),
			'activePlayers' => fn (TActiveRecordQuery $q) => $q->where('name', '<>', 'ann'),
		])->all();

		$this->assertSame(['ben'], $this->names($teams[0]->players));
		$this->assertSame(['cat'], $this->names($teams[1]->players));
		$this->assertSame([], $teams[0]->activePlayers);
		$this->assertSame(['cat'], $this->names($teams[1]->activePlayers));
	}

	public function testWith_declaredConditionApplies()
	{
		$teams = QryTeam::query()->orderBy('id')->with('activePlayers')->all();

		$this->assertSame(['ann'], $this->names($teams[0]->activePlayers));
	}

	public function testWith_unknownRelationThrows()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessageMatches('/nope/');
		QryTeam::query()->with('nope')->all();
	}

	public function testWith_unknownNestedRelationThrows()
	{
		$this->expectException(TActiveRecordException::class);
		QryTeam::query()->with('players.nope')->all();
	}

	// ----- relations as queries -----

	public function testRelationQuery_hasMany()
	{
		$team = QryTeam::finder()->findByPk(1);
		$query = $team->players();

		$this->assertInstanceOf(TActiveRecordQuery::class, $query);
		$this->assertSame(QryPlayer::finder(), $query->getRecordFinder());
		$this->assertSame('"team_id" = :arq1', $query->getCondition());
		$this->assertSame(['ben', 'ann'], $this->names($query->orderBy('name', 'desc')->all()));
		$this->assertSame(['ben'], $this->names($team->players()->where('active', false)->all()));
		$this->assertSame(2, $team->getRelationQuery('players')->count());
		$this->assertEquals(30, $team->players()->sum('score'));
		$this->assertSame([], $team->players, 'The query does not assign the relation property.');
	}

	public function testRelationQuery_holdsTheDeclaredCondition()
	{
		$team = QryTeam::finder()->findByPk(1);
		$query = $team->activePlayers();

		$this->assertSame('"team_id" = :arq1 AND (active = :arq2)', $query->getCondition());
		$this->assertSame([':arq1' => 1, ':arq2' => 1], $query->getParameters());
		$this->assertSame(['ann'], $this->names($query->all()));
		$this->assertFalse($team->activePlayers()->where('name', 'ben')->exists());
	}

	public function testRelationQuery_belongsToAndHasOne()
	{
		$ann = QryPlayer::finder()->findByPk(1);
		$dan = QryPlayer::finder()->findByPk(4);

		$this->assertSame('reds', $ann->team()->one()->name);
		$this->assertSame('captain', $ann->profile()->one()->bio);
		$this->assertNull($dan->team()->one());
		$this->assertSame(0, $dan->team()->count());
		$this->assertNull($dan->profile()->one());
	}

	public function testRelationQuery_manyToMany()
	{
		$ann = QryPlayer::finder()->findByPk(1);
		$query = $ann->skills();

		$this->assertSame(
			'("id" IN (SELECT "qry_player_skill"."skill_id" FROM "qry_player_skill" WHERE "qry_player_skill"."player_id" = :arq1))',
			$query->getCondition()
		);
		$this->assertSame(['shoot', 'pass'], $this->names($query->orderBy('name', 'desc')->all()));
		$this->assertSame(['shoot'], $this->names($ann->skills()->where('name', 'like', 's%')->all()));
		$this->assertSame(0, QryPlayer::finder()->findByPk(2)->skills()->count());
	}

	public function testRelationQuery_newRecordSelectsNoRow()
	{
		$team = new QryTeam();

		$this->assertSame('(1=0)', $team->players()->getCondition());
		$this->assertSame([], $team->players()->all());
		$this->assertSame([], (new QryPlayer())->skills()->all());
	}

	public function testRelationQuery_unknownRelationThrows()
	{
		$team = QryTeam::finder()->findByPk(1);
		try {
			$team->getRelationQuery('nope');
			$this->fail('An unknown relation throws.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_undefined_relation_prop', $e->getErrorCode());
		}
		$this->expectException(TActiveRecordException::class);
		$team->nope();
	}

	// ----- joins -----

	public function testJoin_filtersAndOrdersByAJoinedColumn()
	{
		$query = QryPlayer::query()->join('team')->where('team.name', 'reds')->where('active', true);

		$this->assertSame(
			'"qry_team"."team_name" = :arq1 AND "qry_player"."active" = :arq2',
			$query->getCondition()
		);
		$this->assertSame(['ann'], $this->names($query->all()));
		$this->assertStringContainsString(
			'FROM "qry_player" INNER JOIN "qry_team" ON "qry_team"."id" = "qry_player"."team_id" WHERE',
			end($this->sql)
		);
		$this->assertStringStartsWith('SELECT "qry_player"."id", "qry_player"."team_id"', end($this->sql));

		$ordered = QryPlayer::query()->join('team')->orderBy('team.name')->orderBy('name', 'desc');
		$this->assertSame(['team.team_name' => 'asc', 'name' => 'desc'], $ordered->getOrdersBy());
		$this->assertSame(['cat', 'ben', 'ann'], $this->names($ordered->all()));
		$this->assertContainsOnlyInstancesOf(QryPlayer::class, $ordered->all());
	}

	public function testJoin_conditionAddedBeforeTheJoinIsQualified()
	{
		$query = QryPlayer::query()->where('name', 'like', '%a%')->join('team')->where('team.founded', 1901);

		$this->assertSame(['ann'], $this->names($query->all()));
		$this->assertStringContainsString('"qry_player"."name" LIKE', end($this->sql));
	}

	public function testJoin_innerDropsAndLeftKeepsRecordsWithoutARelatedRow()
	{
		$this->assertSame(['ann', 'ben', 'cat'], $this->names(QryPlayer::query()->join('team')->orderBy('id')->all()));
		$this->assertSame(['ann', 'ben', 'cat', 'dan?'], $this->names(QryPlayer::query()->leftJoin('team')->orderBy('id')->all()));
		$this->assertSame(['dan?'], $this->names(QryPlayer::query()->leftJoin('team')->whereNull('team.id')->all()));
		$this->assertSame(['greens'], $this->names(QryTeam::query()->leftJoin('players')->whereNull('players.id')->all()));
	}

	public function testJoin_hasManyRepeatsARecordAndDistinctReturnsItOnce()
	{
		$this->assertSame(['reds', 'reds', 'blues'], $this->names(QryTeam::query()->join('players')->orderBy('id')->all()));
		$this->assertSame(['reds', 'blues'], $this->names(QryTeam::query()->join('players')->orderBy('id')->distinct()->all()));
		$this->assertSame(['reds'], $this->names(QryTeam::query()->join('players')->where('players.score', '<', 30)->distinct()->all()));
		$this->assertSame(['reds', 'reds', 'blues'], array_map(fn ($t) => $t->name, QryTeam::query()->join('players')->orderBy('id')->distinct(false)->all()));
	}

	public function testJoin_manyToManyJoinsTheAssociationTable()
	{
		$query = QryPlayer::query()->join('skills')->where('skills.name', 'shoot')->orderBy('id');

		$this->assertSame(['ann', 'cat'], $this->names($query->all()));
		$this->assertStringContainsString(
			'INNER JOIN "qry_player_skill" ON "qry_player_skill"."player_id" = "qry_player"."id" INNER JOIN "qry_skill" ON "qry_skill"."id" = "qry_player_skill"."skill_id"',
			end($this->sql)
		);
		$this->assertSame(['ben', 'dan?'], $this->names(QryPlayer::query()->leftJoin('skills')->whereNull('skills.id')->orderBy('id')->all()));
	}

	public function testJoin_declaredConditionIsPartOfTheJoin()
	{
		$query = QryTeam::query()->leftJoin('activePlayers')->whereNull('activePlayers.id');

		$this->assertSame(['greens'], $this->names($query->all()));
		$this->assertStringContainsString('"qry_player"."team_id" = "qry_team"."id" AND (active = :arq1)', end($this->sql));
	}

	public function testJoin_severalRelationsValuesAndGroups()
	{
		$query = QryPlayer::query()
			->join('team')
			->join('skills')
			->join('team')
			->where(fn (TActiveRecordQuery $q) => $q->where('team.name', 'blues')->orWhere('skills.name', 'pass'))
			->whereIn('rank', [QryRank::Pro])
			->distinct()
			->orderBy('id');

		$this->assertSame(['ann', 'cat'], $this->names($query->all()));
		$this->assertSame(1, substr_count(end($this->sql), 'JOIN "qry_team"'));
	}

	public function testJoin_limitOffsetOneCountExistsAndAggregates()
	{
		$query = QryPlayer::query()->join('team')->where('team.name', 'reds')->orderBy('name', 'desc');

		$this->assertSame(['ben'], $this->names((clone $query)->limit(1)->all()));
		$this->assertSame(['ann'], $this->names((clone $query)->limit(1)->offset(1)->all()));
		$this->assertSame('ben', $query->one()->name);
		$this->assertNull(QryPlayer::query()->join('team')->where('team.name', 'none')->one());
		$this->assertSame(2, $query->count());
		$this->assertTrue($query->exists());
		$this->assertFalse(QryPlayer::query()->join('team')->where('team.name', 'none')->exists());
		$this->assertEquals(30, $query->sum('score'));
		$this->assertEquals(1901, $query->max('team.founded'));
		$this->assertSame(3, QryTeam::query()->join('players')->count());
		$this->assertSame(2, QryTeam::query()->join('players')->distinct()->count());
	}

	public function testJoin_eagerLoadingStillApplies()
	{
		$players = QryPlayer::query()->join('team')->where('team.name', 'reds')->orderBy('id')->with('team', 'skills')->all();

		$this->assertSame('reds', $players[0]->team->name);
		$this->assertSame(['pass', 'shoot'], $this->names($players[0]->skills));
	}

	public function testJoin_errors()
	{
		try {
			QryPlayer::query()->where('team.name', 'reds');
			$this->fail('A relation that is not joined has no columns.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_query_unknown_join', $e->getErrorCode());
		}
		try {
			QryPlayer::query()->join('team')->where('team.nope', 1);
			$this->fail('The joined table has no such column.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_query_unknown_column', $e->getErrorCode());
		}
		try {
			QryPlayer::query()->join('nope');
			$this->fail('The class declares no such relation.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_undefined_relation_prop', $e->getErrorCode());
		}
		try {
			QryPlayer::query()->join('team')->where('team.name', 'reds')->delete();
			$this->fail('A joined query does not delete.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_query_compound', $e->getErrorCode());
		}
		$this->expectException(TActiveRecordException::class);
		QryPlayer::query()->join('team')->toCriteria();
	}

	// ----- rows, select, group -----

	public function testRows_returnsTheDeclaredColumnsByPropertyName()
	{
		$rows = QryTeam::query()->orderBy('id')->limit(2)->rows();

		$this->assertEquals([['id' => 1, 'name' => 'reds', 'founded' => 1901], ['id' => 2, 'name' => 'blues', 'founded' => null]], $rows);
		$this->assertSame(['id', 'name', 'founded'], array_keys($rows[0]));
		$this->assertSame([], QryTeam::query()->where('id', 99)->rows());
	}

	public function testSelect_namesTheColumnsOfTheRows()
	{
		$rows = QryPlayer::query()->join('team')->select('name', 'team.name', 'rank')->where('active', true)->orderBy('id')->rows();

		$this->assertSame(
			[['name' => 'ann', 'team.name' => 'reds', 'rank' => 'pro'], ['name' => 'cat', 'team.name' => 'blues', 'rank' => 'pro']],
			$rows
		);
		$this->assertEquals([['rank' => 'pro'], ['rank' => 'rookie']], QryPlayer::query()->select('rank')->distinct()->orderBy('rank')->rows());
	}

	public function testGroupBy_aggregatesPerGroup()
	{
		$rows = QryPlayer::query()
			->select('team_id')
			->selectAggregate('count', '*', 'players')
			->selectAggregate('SUM', 'score', 'total')
			->whereNotNull('team_id')
			->groupBy('team_id')
			->orderBy('team_id')
			->rows();

		$this->assertEquals([['team_id' => 1, 'players' => 2, 'total' => 30], ['team_id' => 2, 'players' => 1, 'total' => 30]], $rows);
		$this->assertStringContainsString('GROUP BY "qry_player"."team_id" ORDER BY "qry_player"."team_id" ASC', end($this->sql));
	}

	public function testGroupBy_joinedColumnAndHaving()
	{
		$query = QryTeam::query()
			->leftJoin('players')
			->select('name')
			->selectAggregate('COUNT', 'players.id', 'players')
			->selectAggregate('MAX', 'players.score', 'best')
			->groupBy('name')
			->orderBy('name');

		$this->assertEquals(
			[['name' => 'blues', 'players' => 1, 'best' => 30], ['name' => 'greens', 'players' => 0, 'best' => null], ['name' => 'reds', 'players' => 2, 'best' => 20]],
			$query->rows()
		);
		$this->assertSame(3, $query->count(), 'count() counts the groups.');

		$busy = (clone $query)->havingAggregate('COUNT', 'players.id', '>=', 1);
		$this->assertSame(['blues', 'reds'], array_column($busy->rows(), 'name'));
		$this->assertSame(2, $busy->count());
		$this->assertTrue($busy->exists());
		$this->assertSame(['reds'], array_column((clone $busy)->havingRaw('MAX("qry_player"."score") < ?', [25])->rows(), 'name'));
		$this->assertSame(['reds'], array_column((clone $busy)->limit(1)->offset(1)->rows(), 'name'));
		$this->assertFalse((clone $query)->havingAggregate('count', '*', '>', 5)->exists());
	}

	public function testSelectRaw_addsAnExpression()
	{
		$rows = QryPlayer::query()->select('name')->selectRaw('score * 2', 'doubled')->where('id', 3)->rows();

		$this->assertEquals([['name' => 'cat', 'doubled' => 60]], $rows);
	}

	public function testGroupBy_recordsAndSingleAggregatesAreRefused()
	{
		$query = QryPlayer::query()->select('team_id')->groupBy('team_id');
		foreach ([fn () => $query->all(), fn () => $query->one(), fn () => $query->sum('score')] as $call) {
			try {
				$call();
				$this->fail('A grouped query returns rows.');
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_query_rows_only', $e->getErrorCode());
			}
		}
	}

	public function testSelect_invalidAggregateAliasAndOperatorThrow()
	{
		foreach ([
			'ar_query_invalid_aggregate' => fn () => QryPlayer::query()->selectAggregate('MEDIAN', 'score', 'm'),
			'ar_query_invalid_alias' => fn () => QryPlayer::query()->selectAggregate('SUM', 'score', 'a b'),
			'ar_query_invalid_operator' => fn () => QryPlayer::query()->havingAggregate('SUM', 'score', 'LIKE', 1),
			'ar_query_unknown_column' => fn () => QryPlayer::query()->selectAggregate('SUM', '*', 'total'),
		] as $code => $call) {
			try {
				$call();
				$this->fail($code);
			} catch (TActiveRecordException $e) {
				$this->assertSame($code, $e->getErrorCode());
			}
		}
		$this->expectException(TActiveRecordException::class);
		QryPlayer::query()->selectRaw('1', 'x; DROP');
	}

	public function testOnLoaded_isRaisedForTheRecordsOfEveryRelationType()
	{
		$loaded = [];
		$handler = function ($record) use (&$loaded) {
			$loaded[] = $record::class;
		};
		foreach ([QryTeam::class, QryPlayer::class, QrySkill::class] as $class) {
			$class::finder()->OnLoaded[] = $handler;
		}
		try {
			QryPlayer::query()->where('name', 'ann')->with('team', 'skills')->all();
			QryTeam::query()->where('name', 'blues')->with('players')->all();
		} finally {
			foreach ([QryTeam::class, QryPlayer::class, QrySkill::class] as $class) {
				$class::finder()->getEventHandlers('OnLoaded')->clear();
			}
		}

		$this->assertSame(
			[QryPlayer::class, QryTeam::class, QrySkill::class, QrySkill::class, QryTeam::class, QryPlayer::class],
			$loaded
		);
	}

	// ----- lockForUpdate -----

	public function testLockForUpdate_readsTheSameRowsAndIsIgnoredByTheOtherRuns()
	{
		$query = QryPlayer::query()->where('active', true)->whereNotNull('team_id')->orderBy('name', 'desc')->lockForUpdate();

		$this->assertTrue($query->getIsLockForUpdate());
		$this->assertSame(['cat', 'ann'], $this->names($query->all()));
		$this->assertStringStartsWith('SELECT "qry_player"."id"', end($this->sql));
		$this->assertStringNotContainsString('FOR UPDATE', end($this->sql), 'SQLite has no lock clause.');
		$this->assertSame('cat', $query->one()->name);
		$this->assertSame(['ann'], $this->names((clone $query)->limit(1)->offset(1)->all()));
		$this->assertSame(['cat', 'ann'], array_column($query->rows(), 'name'));
		$this->assertSame(2, $query->count());
		$this->assertTrue($query->exists());
		$this->assertEquals(40, $query->sum('score'));
		$this->assertSame('reds', $query->with('team')->all()[1]->team->name);
		$this->assertInstanceOf(\Prado\Data\ActiveRecord\TActiveRecordCriteria::class, $query->toCriteria());
		$this->assertFalse($query->lockForUpdate(false)->getIsLockForUpdate());
	}

	public function testLockForUpdate_compoundQueryThrows()
	{
		foreach ([
			fn () => QryPlayer::query()->join('team')->lockForUpdate()->all(),
			fn () => QryPlayer::query()->distinct()->lockForUpdate()->one(),
			fn () => QryPlayer::query()->select('name')->lockForUpdate()->rows(),
		] as $call) {
			try {
				$call();
				$this->fail('A locked query reads one table.');
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_query_lock_compound', $e->getErrorCode());
			}
		}
		$this->assertSame(3, QryPlayer::query()->join('team')->lockForUpdate()->count());
	}

	// ----- chunk, each, stream -----

	public function testChunk_pagesByKeyWhenTheQueryHasNoOrdering()
	{
		$chunks = iterator_to_array(QryPlayer::query()->chunk(3));

		$this->assertSame([['ann', 'ben', 'cat'], ['dan?']], array_map(fn ($c) => $this->names($c), $chunks));
		$selects = array_values(array_filter($this->sql, fn ($sql) => str_contains($sql, 'qry_player')));
		$this->assertCount(2, $selects);
		$this->assertStringNotContainsString('OFFSET', $selects[1]);
		$this->assertStringContainsString('"id" > :arq1', $selects[1]);

		$this->assertSame([['ann', 'ben'], ['cat', 'dan?']], array_map(fn ($c) => $this->names($c), iterator_to_array(QryPlayer::query()->chunk(2))));
		$this->assertSame([['ann', 'cat'], ['dan?']], array_map(fn ($c) => $this->names($c), iterator_to_array(QryPlayer::query()->where('active', true)->chunk(2))));
		$this->assertSame([], iterator_to_array(QryPlayer::query()->where('id', 99)->chunk(2)));
	}

	public function testChunk_byKeySeesEveryRowWhenTheLoopChangesTheMatch()
	{
		$seen = [];
		foreach (QryPlayer::query()->where('active', true)->chunk(1) as $players) {
			$seen[] = $players[0]->name;
			$players[0]->active = false;
			$players[0]->save();
		}

		$this->assertSame(['ann', 'cat', 'dan?'], $seen);
		$this->assertSame(0, QryPlayer::query()->where('active', true)->count());
	}

	public function testChunk_pagesByOffsetInTheOrderingOfTheQuery()
	{
		$query = QryPlayer::query()->orderBy('name', 'desc');

		$this->assertSame([['dan?', 'cat', 'ben'], ['ann']], array_map(fn ($c) => $this->names($c), iterator_to_array($query->chunk(3))));
		$this->assertStringContainsString('OFFSET', end($this->sql));
		$this->assertSame([['cat'], ['ben']], array_map(fn ($c) => $this->names($c), iterator_to_array((clone $query)->offset(1)->limit(2)->chunk(1))));
		$this->assertSame([['ben', 'cat']], array_map(fn ($c) => $this->names($c), iterator_to_array(QryPlayer::query()->offset(1)->limit(2)->chunk(5))));
	}

	public function testChunk_limitIsTheTotalAndRelationsLoadPerGroup()
	{
		$chunks = iterator_to_array(QryPlayer::query()->limit(3)->with('team')->chunk(2));

		$this->assertSame([['ann', 'ben'], ['cat']], array_map(fn ($c) => $this->names($c), $chunks));
		$this->assertSame('reds', $chunks[0][1]->team->name);
		$this->assertSame('blues', $chunks[1][0]->team->name);
		$this->assertSame($chunks[0][0]->getRecordSet(), $chunks[0][1]->getRecordSet());

		$joined = iterator_to_array(QryPlayer::query()->join('team')->where('team.name', 'reds')->chunk(1));
		$this->assertSame([['ann'], ['ben']], array_map(fn ($c) => $this->names($c), $joined));
	}

	public function testChunk_invalidSizeThrowsAtTheCall()
	{
		$this->expectException(TActiveRecordException::class);
		QryPlayer::query()->chunk(0);
	}

	public function testEach_yieldsTheRecordsOfEveryGroup()
	{
		$players = iterator_to_array(QryPlayer::query()->where('active', true)->each(2));

		$this->assertSame([0, 1, 2], array_keys($players));
		$this->assertSame(['ann', 'cat', 'dan?'], $this->names($players));
		$this->assertCount(4, iterator_to_array(QryPlayer::query()->each()));
	}

	public function testStream_runsOneQueryAndBuildsRecordsOneAtATime()
	{
		$count = count($this->sql);
		$stream = QryPlayer::query()->where('active', true)->orderBy('name', 'desc')->limit(2)->stream();
		$this->assertCount($count + 1, $this->sql);

		$names = [];
		foreach ($stream as $player) {
			$this->assertInstanceOf(QryPlayer::class, $player);
			$this->assertNull($player->getRecordSet());
			$this->assertFalse($player->getIsModified());
			$names[] = $player->name;
		}
		$this->assertSame(['dan?', 'cat'], $names);
		$this->assertCount($count + 1, $this->sql);
		$this->assertSame(QryRank::Pro, iterator_to_array(QryPlayer::query()->where('name', 'ann')->stream())[0]->rank);
		$this->assertSame(['ann', 'ben'], $this->names(iterator_to_array(QryPlayer::query()->join('team')->where('team.name', 'reds')->orderBy('id')->stream())));
	}

	public function testStream_withRelationsOrAGroupThrows()
	{
		try {
			QryPlayer::query()->with('team')->stream();
			$this->fail('A stream loads no relations.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_query_stream_with', $e->getErrorCode());
		}
		$this->expectException(TActiveRecordException::class);
		QryPlayer::query()->select('name')->stream();
	}

	// ----- update, insert -----

	public function testUpdate_writesTheMatchingRowsWithOneStatement()
	{
		$count = QryPlayer::query()->where('team_id', 1)->update(['active' => true, 'rank' => QryRank::Pro, 'score' => null]);

		$this->assertSame(2, $count);
		$this->assertStringStartsWith('UPDATE "qry_player" SET "active" = :aru1, "rank" = :aru2, "score" = NULL WHERE "team_id" = :arq1', end($this->sql));
		$ben = QryPlayer::finder()->findByPk(2);
		$this->assertTrue($ben->active);
		$this->assertSame(QryRank::Pro, $ben->rank);
		$this->assertNull($ben->score);
		$this->assertEquals(30, QryPlayer::finder()->findByPk(3)->score);

		$this->assertSame(0, QryPlayer::query()->where('id', 99)->update(['score' => 1]));
		$this->assertSame(0, QryPlayer::query()->where('id', 1)->update([]));
		$this->assertSame(4, QryPlayer::query()->whereRaw('1=1')->update(['score' => 5]));
	}

	public function testUpdate_refusedForms()
	{
		foreach ([
			'ar_query_update_unconditional' => fn () => QryPlayer::query()->update(['score' => 1]),
			'ar_query_update_limit' => fn () => QryPlayer::query()->where('id', 1)->limit(1)->update(['score' => 1]),
			'ar_query_compound' => fn () => QryPlayer::query()->join('team')->where('team.name', 'reds')->update(['score' => 1]),
			'ar_query_unknown_column' => fn () => QryPlayer::query()->where('id', 1)->update(['nope' => 1]),
		] as $code => $call) {
			try {
				$call();
				$this->fail($code);
			} catch (TActiveRecordException $e) {
				$this->assertSame($code, $e->getErrorCode());
			}
		}
		$this->assertEquals(60, QryPlayer::query()->sum('score'));
	}

	public function testInsert_writesSeveralRowsWithOneStatement()
	{
		$count = QryPlayer::query()->insert([
			['name' => 'eve', 'team_id' => 3, 'active' => true, 'rank' => QryRank::Rookie, 'score' => 5],
			['name' => 'fay', 'team_id' => null, 'active' => false, 'rank' => QryRank::Pro, 'score' => null],
		]);

		$this->assertSame(2, $count);
		$this->assertStringStartsWith('INSERT INTO "qry_player" ("name", "team_id", "active", "rank", "score") VALUES (:ari1, :ari2, :ari3, :ari4, :ari5), (:ari6, NULL, :ari7, :ari8, NULL)', end($this->sql));
		$eve = QryPlayer::query()->where('name', 'eve')->one();
		$this->assertSame(5, $eve->id);
		$this->assertSame(QryRank::Rookie, $eve->rank);
		$this->assertTrue($eve->active);
		$fay = QryPlayer::query()->where('name', 'fay')->one();
		$this->assertNull($fay->team_id);
		$this->assertFalse($fay->active);

		$this->assertSame(0, QryPlayer::query()->insert([]));
	}

	public function testInsert_splitsManyRowsAndRollsBackEveryRowOnAFailure()
	{
		$rows = [];
		for ($i = 0; $i < 620; $i++) {
			$rows[] = ['name' => 't' . $i, 'founded' => 2000 + $i];
		}
		$before = count($this->sql);
		$this->assertSame(620, QryTeam::query()->insert((function () use ($rows) {
			yield from $rows;
		})()));
		$this->assertCount($before + 2, $this->sql, 'Two columns allow 450 rows per statement.');
		$this->assertSame(623, QryTeam::query()->count());

		$rows[619] = ['name' => null, 'founded' => 1];
		try {
			QryTeam::query()->insert($rows);
			$this->fail('The name column is NOT NULL.');
		} catch (\Throwable $e) {
			$this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
		}
		$this->assertSame(623, QryTeam::query()->count());
		$this->assertNull(QryTeam::finder()->getDbConnection()->getCurrentTransaction());
	}

	public function testInsert_rowWithOtherKeysThrowsBeforeAnyStatement()
	{
		try {
			QryTeam::query()->insert([['name' => 'a', 'founded' => 1], ['founded' => 2, 'name' => 'b']]);
			$this->fail('Every row has the keys of the first row.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_query_insert_columns', $e->getErrorCode());
		}
		$this->assertSame(3, QryTeam::query()->count());
	}

	// ----- SQL text -----

	public function testWhereNotNull_writesIsNotNull()
	{
		$this->assertSame(['ann', 'ben', 'cat'], $this->names(QryPlayer::query()->whereNotNull('team_id')->orderBy('name')->all()));
		$this->assertStringContainsString('"team_id" IS NOT NULL', end($this->sql));

		$names = $this->names(QryPlayer::query()->where('name', 'dan?')->orWhereNotNull('score')->orderBy('name')->all());
		$this->assertSame(['ann', 'ben', 'cat', 'dan?'], $names);
		$this->assertStringContainsString('OR "score" IS NOT NULL', end($this->sql));

		$this->assertSame(['dan?'], $this->names(QryPlayer::query()->whereNull('team_id')->all()));
		$this->assertStringContainsString('"team_id" IS NULL', end($this->sql));
	}

	public function testHavingAggregate_writesTheFunctionTheOperatorAndABoundValue()
	{
		$rows = QryPlayer::query()->select('team_id')->groupBy('team_id')->havingAggregate(' count ', '*', ' >= ', 2)->rows();
		$this->assertSame([['team_id' => 1]], $rows);
		$this->assertMatchesRegularExpression('/ HAVING COUNT\(\*\) >= (:arq\d+|2)$/', end($this->sql));

		$rows = QryPlayer::query()->select('team_id')->whereNotNull('team_id')->groupBy('team_id')
			->havingAggregate('max', 'score', '!=', 30)->havingAggregate('MIN', 'score', '<', 99)->rows();
		$this->assertSame([['team_id' => 1]], $rows);
		$this->assertMatchesRegularExpression('/ HAVING MAX\("qry_player"\."score"\) <> \S+ AND MIN\("qry_player"\."score"\) < \S+$/', end($this->sql));
	}

	public function testRows_aliasesEachItemOfTheSelectList()
	{
		QryPlayer::query()->select('name', 'score')->where('id', 1)->rows();
		$this->assertStringStartsWith('SELECT "qry_player"."name" AS arc1, "qry_player"."score" AS arc2 FROM', end($this->sql));
	}

	public function testOne_readsOneRow()
	{
		$this->assertSame('ann', QryPlayer::query()->orderBy('name')->one()->name);
		$this->assertStringContainsString('LIMIT 1', end($this->sql));

		$query = QryPlayer::query()->join('team')->orderBy('name')->limit(3);
		$this->assertSame('ann', $query->one()->name);
		$this->assertStringEndsWith('LIMIT 1', end($this->sql));
		$this->assertSame(3, $query->getLimit(), 'one() works on a copy.');
	}

	public function testExists_onACompoundQueryReadsOneRowOfACopy()
	{
		$query = QryPlayer::query()->join('team')->orderBy('name')->limit(3)->offset(2);

		$this->assertTrue($query->exists());
		$this->assertStringStartsWith('SELECT 1 AS arc1 FROM', end($this->sql));
		$this->assertStringNotContainsString('DISTINCT', end($this->sql));
		$this->assertStringNotContainsString('ORDER BY', end($this->sql));
		$this->assertStringEndsWith('LIMIT 1', end($this->sql));
		$this->assertSame(3, $query->getLimit());
		$this->assertSame(2, $query->getOffset());
		$this->assertFalse(QryPlayer::query()->join('team')->where('name', 'zed')->exists());
	}

	public function testCount_onACompoundQueryCountsWithoutOrderingAndLimit()
	{
		$query = QryPlayer::query()->join('team')->orderBy('name')->limit(1);

		$this->assertSame(3, $query->count());
		$this->assertStringStartsWith('SELECT COUNT(*) AS arc1 FROM (SELECT 1 AS arc1 FROM', end($this->sql));
		$this->assertStringNotContainsString('ORDER BY', end($this->sql));
		$this->assertStringNotContainsString('LIMIT', end($this->sql));
	}

	public function testAggregate_onACompoundQueryIgnoresOrderingLimitAndDistinct()
	{
		$query = QryPlayer::query()->join('team')->orderBy('name')->limit(1)->offset(1);

		$this->assertEquals(60, $query->sum('score'));
		$this->assertStringStartsWith('SELECT SUM(', end($this->sql));
		$this->assertStringNotContainsString('ORDER BY', end($this->sql));
		$this->assertStringNotContainsString('LIMIT', end($this->sql));
	}

	// ----- lock clause per driver -----

	/**
	 * @param string $dialect the driver family of {@see QryDialectQuery}.
	 * @param callable $run receives a locked query over the active players and runs it.
	 * @return string the SQL of the query; SQLite may reject it.
	 */
	private function lockedSql(string $dialect, callable $run): string
	{
		$connection = new DriverNameConnection('sqlite');
		QryRecord::useConnection($connection);
		$query = new QryDialectQuery(QryPlayer::finder());
		$query->dialect = $dialect;
		try {
			$run($query->where('active', true)->lockForUpdate());
		} catch (TActiveRecordException $e) {
			throw $e;
		} catch (\Throwable) {
			// SQLite has no lock clause.
		}
		return (string) end($connection->commands);
	}

	public function testLockForUpdate_clauseOfEachDriverFamily()
	{
		$all = fn ($query) => $query->all();

		$this->assertStringEndsWith(' FOR UPDATE', $this->lockedSql('', $all));
		$this->assertStringEndsWith(' FOR UPDATE', $this->lockedSql('oci', $all));
		$this->assertStringEndsWith(' WITH RS USE AND KEEP UPDATE LOCKS', $this->lockedSql('ibm', $all));
		$this->assertStringEndsWith(' WITH LOCK', $this->lockedSql('firebird', $all));

		$sql = $this->lockedSql('sqlsrv', $all);
		$this->assertStringContainsString(' FROM "qry_player" WITH (UPDLOCK, ROWLOCK) WHERE ', $sql);
		$this->assertStringNotContainsString('FOR UPDATE', $sql);

		$sql = $this->lockedSql('sqlite', $all);
		$this->assertStringNotContainsString('FOR UPDATE', $sql);
		$this->assertStringNotContainsString('WITH', $sql);
		$this->assertStringNotContainsString('UPDLOCK', $this->lockedSql('', $all));
	}

	public function testLockForUpdate_clauseFollowsTheLimit()
	{
		$this->assertStringEndsWith(' LIMIT 2 FOR UPDATE', $this->lockedSql('', fn ($query) => $query->limit(2)->all()));
		$this->assertStringEndsWith(' OFFSET 1 FOR UPDATE', $this->lockedSql('', fn ($query) => $query->offset(1)->all()));
		$this->assertStringEndsWith(' LIMIT 1 FOR UPDATE', $this->lockedSql('', fn ($query) => $query->limit(5)->one()));
		$this->assertStringEndsWith(' LIMIT 1 WITH LOCK', $this->lockedSql('firebird', fn ($query) => $query->one()));
	}

	public function testLockForUpdate_oracleTakesNoRowLimit()
	{
		$sql = $this->lockedSql('oci', fn ($query) => $query->one());
		$this->assertStringNotContainsString('LIMIT', $sql);
		$this->assertStringEndsWith(' FOR UPDATE', $sql);

		foreach ([fn ($query) => $query->limit(2)->all(), fn ($query) => $query->offset(1)->all(), fn ($query) => $query->limit(2)->offset(1)->rows()] as $run) {
			try {
				$this->lockedSql('oci', $run);
				$this->fail('Oracle takes no row limit with FOR UPDATE.');
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_query_lock_limit', $e->getErrorCode());
			}
		}
		$this->assertStringEndsWith(' LIMIT 2', $this->lockedSql('sqlite', fn ($query) => $query->limit(2)->all()));
	}

	public static function provideLockDrivers(): array
	{
		return [
			['sqlsrv', 'sqlsrv'], ['MSSQL', 'sqlsrv'], ['dblib', 'sqlsrv'],
			['sqlite', 'sqlite'], ['IBM', 'ibm'], ['firebird', 'firebird'], ['OCI', 'oci'],
			['mysql', ''], ['pgsql', ''],
		];
	}

	/**
	 * @dataProvider provideLockDrivers
	 */
	public function testLockForUpdate_driverFamilyOfTheConnection(string $driver, string $family)
	{
		QryDriverRecord::$driverConnection = new DriverNameConnection($driver);
		try {
			$query = new TActiveRecordQuery(new QryDriverRecord());
			$method = new \ReflectionMethod($query, 'getLockDialect');
			$this->assertSame($family, $method->invoke($query));
		} finally {
			QryDriverRecord::$driverConnection = null;
		}
	}

	// ----- sizes -----

	public function testInsert_rowsPerStatement()
	{
		$rows = [];
		for ($i = 0; $i < 1000; $i++) {
			$rows[] = ['name' => 'n' . $i];
		}
		$before = count($this->sql);
		$this->assertSame(1000, QryTeam::query()->insert($rows));
		$this->assertCount($before + 2, $this->sql, 'One column allows 500 rows per statement.');

		$before = count($this->sql);
		$this->assertSame(501, QryTeam::query()->insert(array_slice($rows, 0, 501)));
		$this->assertCount($before + 2, $this->sql);

		$rows = [];
		for ($i = 0; $i < 900; $i++) {
			$rows[] = ['name' => 'm' . $i, 'founded' => $i];
		}
		$before = count($this->sql);
		$this->assertSame(900, QryTeam::query()->insert($rows));
		$this->assertCount($before + 2, $this->sql, 'Two columns allow 450 rows per statement.');
	}

	public function testEach_countsTheKeysFromZeroAndReadsGroupsOfOneHundred()
	{
		$this->assertSame([0, 1, 2, 3], array_keys(iterator_to_array(QryPlayer::query()->each(3))));

		$rows = [];
		for ($i = 0; $i < 197; $i++) {
			$rows[] = ['name' => 'n' . $i];
		}
		QryTeam::query()->insert($rows);
		$before = count($this->sql);
		$this->assertCount(200, iterator_to_array(QryTeam::query()->each()));
		$this->assertCount($before + 3, $this->sql, 'Two full groups of 100 and an empty one.');
	}

	public function testChunk_leavesTheQueryAsItWasAndOrdersByTheKey()
	{
		$query = QryPlayer::query()->orderBy('active');
		$groups = iterator_to_array($query->chunk(3));

		$this->assertSame([['ben', 'ann', 'cat'], ['dan?']], array_map($this->names(...), $groups));
		$this->assertStringContainsString('ORDER BY "active" ASC, "id" ASC', $this->sql[count($this->sql) - 2]);
		$this->assertStringNotContainsString('OFFSET', $this->sql[count($this->sql) - 2]);
		$this->assertStringContainsString('OFFSET 3', end($this->sql));
		$this->assertSame(['active' => 'asc'], $query->getOrdersBy());
		$this->assertNull($query->getLimit());
		$this->assertNull($query->getOffset());

		$query = QryPlayer::query()->orderBy('id', 'desc');
		$this->assertSame([['dan?', 'cat'], ['ben', 'ann']], array_map($this->names(...), iterator_to_array($query->chunk(2))));
		$this->assertStringNotContainsString('"id" DESC, "id"', $this->sql[count($this->sql) - 2], 'A key that is ordered is not added again.');
	}

	// ----- empty IN lists and writes -----

	/** Removes the rows that reference a player, so that a player can be deleted. */
	private function freePlayers(): void
	{
		foreach (['qry_player_skill', 'qry_profile'] as $table) {
			QryPlayer::finder()->getDbConnection()->createCommand('DELETE FROM ' . $table)->execute();
		}
	}

	private function playerCount(): int
	{
		return (int) QryPlayer::finder()->count();
	}

	public static function matchEveryRowProvider(): array
	{
		return [
			'not in' => [fn () => QryPlayer::query()->whereNotIn('id', [])],
			'not in, generator' => [fn () => QryPlayer::query()->whereNotIn('id', (function () {
				yield from [];
			})())],
			'two not in' => [fn () => QryPlayer::query()->whereNotIn('id', [])->whereNotIn('team_id', [])],
			'or not in' => [fn () => QryPlayer::query()->where('id', 1)->orWhereNotIn('id', [])],
			'not in or a condition' => [fn () => QryPlayer::query()->whereNotIn('id', [])->orWhere('id', 1)],
			'in or not in' => [fn () => QryPlayer::query()->whereIn('id', [])->orWhereNotIn('id', [])],
			'group' => [fn () => QryPlayer::query()->where(fn ($q) => $q->whereNotIn('id', []))],
			'group with or' => [fn () => QryPlayer::query()->where(fn ($q) => $q->where('id', 1)->orWhereNotIn('id', []))],
			'or group' => [fn () => QryPlayer::query()->where('id', 1)->orWhere(fn ($q) => $q->whereNotIn('id', []))],
			'nested groups' => [fn () => QryPlayer::query()->where(fn ($q) => $q->where(fn ($r) => $r->whereNotIn('id', []))->whereNotIn('team_id', []))],
		];
	}

	/**
	 * @dataProvider matchEveryRowProvider
	 */
	public function testWrites_refuseAConditionThatAnEmptyNotInListMakesTrue(callable $query)
	{
		$this->assertCount(4, $query()->all(), 'The query reads every row.');
		foreach ([
			'ar_query_delete_unconditional' => [fn () => $query()->delete(), fn () => $query()->forceDelete()],
			'ar_query_update_unconditional' => [fn () => $query()->update(['score' => 0])],
		] as $code => $calls) {
			foreach ($calls as $call) {
				try {
					$call();
					$this->fail('No exception with the code ' . $code . '.');
				} catch (TActiveRecordException $e) {
					$this->assertSame($code, $e->getErrorCode());
					$this->assertStringContainsString('QryPlayer', $e->getMessage());
				}
			}
		}
		$this->assertSame(4, $this->playerCount());
		$this->assertSame(0, (int) QryPlayer::finder()->count('score = 0'));
	}

	public function testWrites_emptyNotInWithAConditionWritesTheMatchingRows()
	{
		$this->assertSame(1, QryPlayer::query()->where('id', 1)->whereNotIn('id', [])->update(['score' => 77]));
		$this->assertSame(1, (int) QryPlayer::finder()->count('score = 77'));
		$this->assertSame(1, QryPlayer::query()->whereNotIn('id', [])->where('id', 2)->update(['score' => 78]));
		$this->assertSame(1, QryPlayer::query()->where(fn ($q) => $q->whereNotIn('id', [])->where('id', 3))->update(['score' => 79]));
		$this->assertSame(1, QryPlayer::query()->where('id', 4)->where(fn ($q) => $q->whereNotIn('id', []))->update(['score' => 80]));
		$this->assertSame([77, 78, 79, 80], array_map(fn ($player) => (int) $player->score, QryPlayer::query()->orderBy('id')->all()));

		$this->freePlayers();
		$this->assertSame(1, QryPlayer::query()->where('id', 1)->whereNotIn('id', [])->forceDelete());
		$this->assertSame(1, QryPlayer::query()->where('id', 2)->whereNotIn('team_id', [])->delete());
		$this->assertSame(2, $this->playerCount());
	}

	public function testWrites_emptyInListWritesNoRow()
	{
		$this->assertSame(0, QryPlayer::query()->whereIn('id', [])->update(['score' => 0]));
		$this->assertSame(0, QryPlayer::query()->whereIn('id', [])->delete());
		$this->assertSame(0, QryPlayer::query()->whereIn('id', [])->forceDelete());
		$this->assertSame(0, QryPlayer::query()->where('id', 1)->whereIn('id', [])->delete());
		$this->assertSame(0, QryPlayer::query()->whereNotIn('id', [])->whereIn('id', [])->delete());
		$this->assertSame(0, QryPlayer::query()->where(fn ($q) => $q->where('id', 1)->whereIn('id', []))->delete());
		$this->assertSame(4, $this->playerCount());
		$this->assertSame(0, (int) QryPlayer::finder()->count('score = 0'));
	}

	public function testWrites_inOrAConditionWritesTheMatchingRows()
	{
		$this->freePlayers();
		$this->assertSame(1, QryPlayer::query()->whereIn('id', [])->orWhere('id', 1)->delete());
		$this->assertSame(1, QryPlayer::query()->where('id', 2)->orWhere(fn ($q) => $q->where('id', 3)->whereIn('id', []))->delete());
		$this->assertSame(2, $this->playerCount());
	}

	public function testWrites_rawConditionStatesEveryRow()
	{
		$this->assertSame(4, QryPlayer::query()->whereRaw('1=1')->update(['score' => 5]));
		$this->assertSame(4, QryPlayer::query()->whereNotIn('id', [])->whereRaw('1=1')->update(['score' => 6]));
		$this->freePlayers();
		$this->assertSame(4, QryPlayer::query()->whereRaw('1=1')->delete());
		$this->assertSame(0, $this->playerCount());
	}

	public function testConstantGroups_readTheRowsAndBindNoStrayParameter()
	{
		$this->assertSame(['ann', 'ben', 'cat', 'dan?'], $this->names(QryPlayer::query()->where(fn ($q) => $q->where('name', 'ann')->orWhereNotIn('id', []))->orderBy('id')->all()));
		$this->assertSame([], QryPlayer::query()->where(fn ($q) => $q->where('name', 'ann')->whereIn('id', []))->all());
		$this->assertSame(['ben'], $this->names(QryPlayer::query()->where(fn ($q) => $q->where('name', 'ann')->orWhereNotIn('id', []))->where('name', 'ben')->all()));
		$this->assertSame(['ben'], $this->names(QryPlayer::query()->where('name', 'ben')->orWhere(fn ($q) => $q->where('name', 'ann')->whereIn('id', []))->all()));
		$this->assertSame(['ann'], $this->names(QryPlayer::query()->where(fn ($q) => $q->where('name', 'ann')->orWhereIn('id', []))->all()));
		$this->assertSame(4, QryPlayer::query()->whereNotIn('id', [])->count());
		$this->assertSame(0, QryPlayer::query()->whereIn('id', [])->count());
	}
}
