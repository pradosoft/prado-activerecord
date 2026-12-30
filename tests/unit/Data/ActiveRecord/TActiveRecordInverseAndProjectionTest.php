<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\THasOne;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordConfigurationException;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

abstract class IpRecord extends TActiveRecord
{
	public static ?TDbConnection $conn = null;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

#[TRecordTable('ip_team')]
class IpTeam extends IpRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var IpPlayer[] */
	#[THasMany(IpPlayer::class, 'team_id', inverse: 'team')]
	public array $players;

	/** @var IpPlayer[] */
	#[THasMany(IpPlayer::class, 'team_id', 'active = ?', [1], inverse: 'team')]
	public array $activePlayers;

	/** @var IpPlayer[] */
	#[THasMany(IpPlayer::class, 'team_id')]
	public array $plainPlayers;

	/** @var IpPlayer[] */
	#[THasMany(IpPlayer::class, 'team_id', inverse: 'nothing')]
	public array $brokenPlayers;
}

#[TRecordTable('ip_player')]
class IpPlayer extends IpRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;
	public bool $active = true;
	public ?int $score = null;
	public ?string $joined = null;
	public ?string $rank = null;

	#[TBelongsTo(IpTeam::class, 'team_id')]
	public ?IpTeam $team;

	#[THasOne(IpProfile::class, 'player_id', inverse: 'player')]
	public ?IpProfile $profile;
}

#[TRecordTable('ip_profile')]
class IpProfile extends IpRecord
{
	public ?int $player_id = null;
	public ?string $bio = null;

	#[TBelongsTo(IpPlayer::class, 'player_id')]
	public ?IpPlayer $player;
}

class IpArrayTeam extends IpRecord
{
	public const TABLE = 'ip_team';
	public static $RELATIONS = [
		'players' => [self::HAS_MANY, IpArrayPlayer::class, 'team_id', null, [], 'team'],
		'plain' => [self::HAS_MANY, IpArrayPlayer::class, 'team_id', null, [], ''],
	];

	public $id;
	public $name;
	public $players = [];
	public $plain = [];
}

class IpArrayPlayer extends IpRecord
{
	public const TABLE = 'ip_player';
	public static $RELATIONS = [
		'team' => [self::BELONGS_TO, IpArrayTeam::class, 'team_id'],
		'owner' => [self::BELONGS_TO, IpArrayTeam::class, 'team_id', null, [], ''],
	];

	public $id;
	public $team_id;
	public $name;
	public $team;
	public $owner;
}

class IpBadInverse extends IpRecord
{
	public const TABLE = 'ip_player';

	#[TBelongsTo(IpTeam::class, 'team_id', inverse: 'players')]
	public ?IpTeam $team;
}

enum IpRank: string
{
	case Rookie = 'rookie';
	case Pro = 'pro';
}

enum IpLevel: int
{
	case Low = 10;
	case High = 20;
}

final class IpLevels
{
	public ?IpLevel $score = null;
	public ?\DateTimeImmutable $joined = null;
	public $name;
}

final class IpSummary
{
	public function __construct(
		public readonly string $name,
		public readonly int $score,
		public readonly ?string $team_name = null,
		public readonly bool $active = false
	) {
	}
}

final class IpPlain
{
	public string $name;
	public ?int $score = null;
	public ?IpRank $rank = null;
	public ?DateTimeImmutable $joined = null;
	public $players;
	protected $hidden;
	public static $shared;
}

final class IpTyped
{
	public function __construct(
		public readonly IpRank $rank,
		public readonly \DateTimeInterface $joined,
		public readonly \DateTime $again,
		public readonly float $score,
		public readonly mixed $name
	) {
	}
}

/**
 * Covers inverse relations and TActiveRecordQuery::rowsInto().
 */
class TActiveRecordInverseAndProjectionTest extends TestCase
{
	/** @var string[] */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		IpRecord::$conn = new TDbConnection('sqlite::memory:');
		IpRecord::$conn->setActive(true);
		IpRecord::$conn->getPdoInstance()->exec(<<<'SQL'
			CREATE TABLE ip_team (id integer PRIMARY KEY, name varchar(20));
			CREATE TABLE ip_player (id integer PRIMARY KEY, team_id integer REFERENCES ip_team(id), name varchar(20), active integer DEFAULT 1, score varchar(10), joined varchar(20), rank varchar(10));
			CREATE TABLE ip_profile (player_id integer PRIMARY KEY REFERENCES ip_player(id), bio varchar(20));
			INSERT INTO ip_team VALUES (1, 'reds');
			INSERT INTO ip_team VALUES (2, 'blues');
			INSERT INTO ip_player VALUES (1, 1, 'ann', 1, '10', '2024-01-10 08:00:00', 'pro');
			INSERT INTO ip_player VALUES (2, 1, 'ben', 0, '20', '2024-02-10 08:00:00', 'rookie');
			INSERT INTO ip_player VALUES (3, 2, 'cat', 1, '30', NULL, NULL);
			INSERT INTO ip_player VALUES (4, NULL, 'dan', 1, NULL, NULL, NULL);
			INSERT INTO ip_profile VALUES (1, 'captain');
			SQL);
		$this->sql = [];
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		IpRecord::$conn->setActive(false);
		IpRecord::$conn = null;
	}

	// ----- inverse -----

	public function testInverse_hasManySetsTheOwnerOnEveryRelatedRecord()
	{
		$team = IpTeam::finder()->findByPk(1);
		$players = $team->players;
		$this->sql = [];

		$this->assertCount(2, $players);
		$this->assertSame($team, $players[0]->team);
		$this->assertSame($team, $players[1]->team);
		$this->assertTrue($players[0]->getIsRelationLoaded('team'));
		$this->assertSame([], $this->sql, 'Reading the inverse runs no query.');
		$this->assertFalse($players[0]->getIsModified());
	}

	public function testInverse_eagerAndBatchLoadsSetEachOwner()
	{
		$teams = IpTeam::query()->with('players')->orderBy('id')->all();
		$this->sql = [];

		$this->assertSame($teams[0], $teams[0]->players[1]->team);
		$this->assertSame($teams[1], $teams[1]->players[0]->team);
		$this->assertSame([], $this->sql);

		$lazy = IpTeam::query()->orderBy('id')->all();
		$this->assertSame($lazy[1], $lazy[1]->players[0]->team);
		$this->assertSame($lazy[0], $lazy[0]->activePlayers[0]->team);
		$legacy = IpTeam::finder()->withPlayers()->findAll();
		$this->assertSame($legacy[0], $legacy[0]->players[0]->team);
	}

	public function testInverse_hasOneSetsTheOwner()
	{
		$players = IpPlayer::query()->with('profile')->orderBy('id')->all();
		$this->sql = [];

		$this->assertSame($players[0], $players[0]->profile->player);
		$this->assertNull($players[1]->profile);
		$this->assertSame([], $this->sql);
	}

	public function testWithoutInverse_theRelatedRecordReadsItsOwner()
	{
		$team = IpTeam::finder()->findByPk(1);
		$player = $team->plainPlayers[0];

		$this->assertFalse($player->getIsRelationLoaded('team'));
		$this->assertNotSame($team, $player->team);
		$this->assertSame('reds', $player->team->name);
	}

	public function testInverse_declaredInRelations()
	{
		$team = IpArrayTeam::finder()->withPlayers()->findByPk(1);

		$this->assertCount(2, $team->players);
		$this->assertSame($team, $team->players[0]->team);

		$plain = IpArrayTeam::finder()->withPlain()->findByPk(1);
		$this->assertCount(2, $plain->plain, 'An empty name is no inverse.');
		$this->assertNull($plain->plain[0]->team);
		$this->assertSame('reds', IpArrayPlayer::finder()->withOwner()->findByPk(1)->owner->name);
	}

	public function testInverse_errors()
	{
		try {
			IpTeam::finder()->findByPk(1)->brokenPlayers;
			$this->fail('The related class declares no such relation.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_relation_inverse_unknown', $e->getErrorCode());
		}
		try {
			new IpBadInverse();
			$this->fail('A BELONGS_TO relation has no inverse.');
		} catch (TActiveRecordConfigurationException $e) {
			$this->assertSame('ar_relation_inverse_type', $e->getErrorCode());
		}
	}

	// ----- rowsInto -----

	public function testRowsInto_constructorParametersByName()
	{
		$list = IpPlayer::query()->leftJoin('team')->select('name', 'score', 'team.name', 'active')->whereNotNull('score')->orderBy('id')->rowsInto(IpSummary::class);

		$this->assertCount(3, $list);
		$this->assertContainsOnlyInstancesOf(IpSummary::class, $list);
		$this->assertSame(['ann', 10, 'reds', true], [$list[0]->name, $list[0]->score, $list[0]->team_name, $list[0]->active]);
		$this->assertSame(['ben', 20, 'reds', false], [$list[1]->name, $list[1]->score, $list[1]->team_name, $list[1]->active]);

		$short = IpPlayer::query()->select('name', 'score')->where('id', 3)->rowsInto(IpSummary::class);
		$this->assertSame(['cat', 30, null, false], [$short[0]->name, $short[0]->score, $short[0]->team_name, $short[0]->active]);
		$this->assertSame([], IpPlayer::query()->select('name', 'score')->where('id', 99)->rowsInto(IpSummary::class));
	}

	public function testRowsInto_publicPropertiesAndTypes()
	{
		$list = IpPlayer::query()->select('name', 'score', 'rank', 'joined')->orderBy('id')->rowsInto(IpPlain::class);

		$this->assertSame('ann', $list[0]->name);
		$this->assertSame(10, $list[0]->score);
		$this->assertSame(IpRank::Pro, $list[0]->rank);
		$this->assertEquals(new DateTimeImmutable('2024-01-10 08:00:00'), $list[0]->joined);
		$this->assertNull($list[3]->score);
		$this->assertNull($list[3]->rank);
		$this->assertNull($list[3]->joined);

		$counted = IpTeam::query()->leftJoin('players')->select('name')->selectAggregate('COUNT', 'players.id', 'players')->groupBy('name')->orderBy('name')->rowsInto(IpPlain::class);
		$this->assertEquals([['blues', 1], ['reds', 2]], array_map(fn ($row) => [$row->name, $row->players], $counted));
	}

	public function testRowsInto_enumDateAndUntypedParameters()
	{
		$row = IpPlayer::query()->select('rank', 'joined', 'score', 'name')->selectAggregate('MAX', 'id', 'again')->groupBy('rank', 'joined', 'score', 'name')->where('id', 2)->rowsInto(IpTyped::class)[0];

		$this->assertSame(IpRank::Rookie, $row->rank);
		$this->assertInstanceOf(DateTimeImmutable::class, $row->joined);
		$this->assertSame('2024-02-10', $row->joined->format('Y-m-d'));
		$this->assertInstanceOf(\DateTime::class, $row->again);
		$this->assertSame(2, $row->again->getTimestamp());
		$this->assertSame(20.0, $row->score);
		$this->assertSame('ben', $row->name);
	}

	public function testRowsInto_enumWithAnIntegerValueAndAValueThatIsNoDate()
	{
		$list = IpPlayer::query()->select('score', 'name')->where('id', '<=', 2)->orderBy('id')->rowsInto(IpLevels::class);
		$this->assertSame([IpLevel::Low, IpLevel::High], [$list[0]->score, $list[1]->score]);

		$this->expectException(\TypeError::class);
		IpPlayer::query()->select('name')->selectAggregate('AVG', 'id', 'joined')->groupBy('name')->where('id', 1)->rowsInto(IpLevels::class);
	}

	public function testRowsInto_errors()
	{
		foreach ([
			'ar_query_projection_unknown' => fn () => IpPlayer::query()->select('name', 'score', 'rank')->rowsInto(IpSummary::class),
			'ar_query_projection_missing' => fn () => IpPlayer::query()->select('name')->rowsInto(IpSummary::class),
		] as $code => $call) {
			try {
				$call();
				$this->fail($code);
			} catch (TActiveRecordException $e) {
				$this->assertSame($code, $e->getErrorCode());
			}
		}
		foreach (['team_id', 'active'] as $column) {
			try {
				IpPlayer::query()->select('name', $column)->rowsInto(IpPlain::class);
				$this->fail($column);
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_query_projection_unknown', $e->getErrorCode());
				$this->assertStringContainsString($column, $e->getMessage());
			}
		}
		foreach (['hidden', 'shared'] as $alias) {
			try {
				IpPlayer::query()->select('name')->selectAggregate('MAX', 'id', $alias)->groupBy('name')->rowsInto(IpPlain::class);
				$this->fail($alias);
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_query_projection_unknown', $e->getErrorCode());
			}
		}
		$this->expectException(\TypeError::class);
		IpPlayer::query()->select('name', 'score')->where('id', 4)->rowsInto(IpSummary::class);
	}
}
