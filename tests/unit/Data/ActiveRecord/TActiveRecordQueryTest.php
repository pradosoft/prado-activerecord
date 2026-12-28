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

		$this->assertSame('"qry_player"."name" = :arq1 AND "qry_player"."score" >= :arq2', $query->getCondition());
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
		$this->assertSame('"qry_team"."team_name" = :arq1', QryTeam::query()->where('name', 'reds')->getCondition());
		$this->assertSame('"qry_team"."team_name" = :arq1', QryTeam::query()->where('team_name', 'reds')->getCondition());
		$this->assertSame('"qry_team"."team_name" = :arq1', QryTeam::query()->where('TEAM_NAME', 'reds')->getCondition());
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

		$this->assertSame('"qry_player"."team_id" IS NULL', $isNull->getCondition());
		$this->assertSame([], $isNull->getParameters());
		$this->assertSame(['dan?'], $this->names($isNull->all()));
		$this->assertSame('"qry_player"."team_id" IS NOT NULL', $isNotNull->getCondition());
		$this->assertSame(3, $isNotNull->count());
		$this->assertSame(1, QryPlayer::query()->whereNull('score')->count());
		$this->assertSame(3, QryPlayer::query()->whereNotNull('score')->count());
		$this->assertSame(2, QryPlayer::query()->where('name', 'ann')->orWhereNull('score')->count());
		$this->assertSame(4, QryPlayer::query()->where('name', 'dan?')->orWhereNotNull('score')->count());
	}

	public function testWhere_arrayIsAGroupOfEqualities()
	{
		$query = QryPlayer::query()->where(['team_id' => 1, 'active' => true]);

		$this->assertSame('("qry_player"."team_id" = :arq1 AND "qry_player"."active" = :arq2)', $query->getCondition());
		$this->assertSame(['ann'], $this->names($query->all()));
		$this->assertSame(['dan?'], $this->names(QryPlayer::query()->where(['team_id' => null, 'active' => 1])->all()));
		$this->assertSame('', QryPlayer::query()->where([])->getCondition());
	}

	public function testOrWhere_groupsTheEarlierConditions()
	{
		$query = QryPlayer::query()->where('team_id', 1)->where('active', true)->orWhere('name', 'cat')->orWhere('name', 'dan?');

		$this->assertSame(
			'("qry_player"."team_id" = :arq1 AND "qry_player"."active" = :arq2) OR "qry_player"."name" = :arq3 OR "qry_player"."name" = :arq4',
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
			'"qry_player"."active" = :arq1 AND ("qry_player"."name" = :arq2 OR "qry_player"."score" > :arq3)',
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

		$this->assertSame('"qry_player"."id" IN (:arq1, :arq2)', $query->getCondition());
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

		$this->assertSame('"qry_player"."score" BETWEEN :arq1 AND :arq2', $query->getCondition());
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
		$this->assertSame([':arq1' => true, ':min' => 15, ':n' => 'ben'], $named->getParameters());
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
		$this->assertStringContainsString('MAX("qry_player"."score")', end($this->sql));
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
		$this->assertSame('"qry_player"."team_id" = :arq1', $criteria->getCondition());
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
		$this->assertSame('"qry_player"."team_id" = :arq1', $query->getCondition());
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

		$this->assertSame('"qry_player"."team_id" = :arq1 AND (active = :arq2)', $query->getCondition());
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
			'(EXISTS (SELECT 1 FROM "qry_player_skill" WHERE "qry_skill"."id" = "qry_player_skill"."skill_id" AND "qry_player_skill"."player_id" = :arq1))',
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
}
