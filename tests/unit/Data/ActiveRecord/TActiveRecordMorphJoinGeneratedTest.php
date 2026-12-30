<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TMorphMany;
use Prado\Data\ActiveRecord\Attributes\TMorphOne;
use Prado\Data\ActiveRecord\Attributes\TMorphTo;
use Prado\Data\ActiveRecord\Attributes\TRecordGenerated;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordDefinition;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

abstract class MjRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE mj_country (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE mj_team (id integer PRIMARY KEY, country_id integer REFERENCES mj_country(id), name varchar(20));
		CREATE TABLE mj_player (id integer PRIMARY KEY, team_id integer REFERENCES mj_team(id), name varchar(20));
		CREATE TABLE mj_badge (id integer PRIMARY KEY, player_id integer REFERENCES mj_player(id), label varchar(20));
		CREATE TABLE mj_note (id integer PRIMARY KEY, subject_type varchar(80), subject_id integer, body varchar(20), kind varchar(80), ref integer);
		CREATE TABLE mj_pair (a integer NOT NULL, b integer NOT NULL, PRIMARY KEY (a, b));
		CREATE TABLE mj_order (id integer PRIMARY KEY AUTOINCREMENT, item varchar(20), state varchar(10) NOT NULL DEFAULT 'new', code varchar(20) NOT NULL DEFAULT 'none', touched integer DEFAULT 0);
		CREATE TRIGGER mj_order_code AFTER INSERT ON mj_order BEGIN UPDATE mj_order SET code = 'C-' || NEW.id WHERE id = NEW.id; END;
		CREATE TRIGGER mj_order_touch AFTER UPDATE OF item ON mj_order BEGIN UPDATE mj_order SET touched = touched + 1 WHERE id = NEW.id; END;
		CREATE TABLE mj_keyless (item varchar(20), state varchar(10) DEFAULT 'new');
		CREATE TABLE mj_upper (ID integer PRIMARY KEY AUTOINCREMENT, ITEM varchar(20), STATE varchar(10) DEFAULT 'new');
		INSERT INTO mj_country VALUES (1, 'chile');
		INSERT INTO mj_country VALUES (2, 'peru');
		INSERT INTO mj_team VALUES (1, 1, 'reds');
		INSERT INTO mj_team VALUES (2, 2, 'blues');
		INSERT INTO mj_team VALUES (3, NULL, 'lost');
		INSERT INTO mj_player VALUES (1, 1, 'ann');
		INSERT INTO mj_player VALUES (2, 1, 'ben');
		INSERT INTO mj_player VALUES (3, 2, 'cat');
		INSERT INTO mj_player VALUES (4, 3, 'dan');
		INSERT INTO mj_player VALUES (5, NULL, 'eve');
		INSERT INTO mj_badge VALUES (1, 1, 'gold');
		INSERT INTO mj_badge VALUES (2, 3, 'silver');
		INSERT INTO mj_note VALUES (1, 'team', 1, 'on reds', 'Prado\Test\Unit\Data\ActiveRecord\MjTeam', 1);
		INSERT INTO mj_note VALUES (2, 'player', 1, 'on ann', 'Prado\Test\Unit\Data\ActiveRecord\MjPlayer', 3);
		INSERT INTO mj_note VALUES (3, 'team', 1, 'reds again', NULL, NULL);
		INSERT INTO mj_note VALUES (4, 'player', 99, 'gone', NULL, 5);
		INSERT INTO mj_note VALUES (5, NULL, NULL, 'free', NULL, NULL);
		INSERT INTO mj_note VALUES (6, 'team', 2, 'on blues', 'stdClass', 1);
		SQL;

	public static ?TDbConnection $conn = null;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

#[TRecordTable('mj_country')]
class MjCountry extends MjRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var MjTeam[] */
	#[THasMany(MjTeam::class, 'country_id')]
	public array $teams;
}

#[TRecordTable('mj_team')]
class MjTeam extends MjRecord
{
	public ?int $id = null;
	public ?int $country_id = null;
	public ?string $name = null;

	#[TBelongsTo(MjCountry::class, 'country_id')]
	public ?MjCountry $country;

	/** @var MjPlayer[] */
	#[THasMany(MjPlayer::class, 'team_id')]
	public array $players;

	/** @var MjNote[] */
	#[TMorphMany(MjNote::class, 'subject', 'team', inverse: 'subject')]
	public array $notes;

	/** @var MjNote[] */
	#[TMorphMany(MjNote::class, 'kind, ref')]
	public array $classNotes;
}

#[TRecordTable('mj_player')]
class MjPlayer extends MjRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;

	#[TBelongsTo(MjTeam::class, 'team_id')]
	public ?MjTeam $team;

	/** @var MjBadge[] */
	#[THasMany(MjBadge::class, 'player_id')]
	public array $badges;

	#[TMorphOne(MjNote::class, 'subject', 'player')]
	public ?MjNote $note;
}

#[TRecordTable('mj_badge')]
class MjBadge extends MjRecord
{
	public ?int $id = null;
	public ?int $player_id = null;
	public ?string $label = null;

	#[TBelongsTo(MjPlayer::class, 'player_id')]
	public ?MjPlayer $player;
}

#[TRecordTable('mj_note')]
class MjNote extends MjRecord
{
	public ?int $id = null;
	public ?string $subject_type = null;
	public ?int $subject_id = null;
	public ?string $body = null;
	public ?string $kind = null;
	public ?int $ref = null;

	#[TMorphTo('subject', ['team' => MjTeam::class, 'player' => MjPlayer::class])]
	public ?TActiveRecord $subject;

	#[TMorphTo('kind, ref')]
	public ?TActiveRecord $target;

	#[TMorphTo('subject', ['team' => MjPair::class, 'player' => MjPlayer::class])]
	public ?TActiveRecord $paired;
}

#[TRecordTable('mj_pair')]
class MjPair extends MjRecord
{
	public ?int $a = null;
	public ?int $b = null;
}

class MjPlainNote extends MjRecord
{
	public const TABLE = 'mj_note';
	public static $RELATIONS = [
		'subject' => [self::MORPH_TO, TActiveRecord::class, 'subject', null, ['team' => MjTeam::class]],
		'owner' => [self::MORPH_TO, TActiveRecord::class],
	];

	public $id;
	public $subject_type;
	public $subject_id;
	public $body;
	public $subject;
	public $owner;
	public $owner_type;
	public $owner_id;
}

#[TRecordTable('mj_order')]
class MjOrder extends MjRecord
{
	public ?int $id = null;
	public ?string $item = null;

	#[TRecordGenerated]
	public ?string $state = null;

	#[TRecordGenerated]
	public ?string $code = null;

	#[TRecordGenerated(update: true)]
	public ?int $touched = null;
}

#[TRecordTable('mj_order')]
class MjPlainOrder extends MjRecord
{
	public ?int $id = null;
	public ?string $item = null;
	public ?string $state = null;
}

#[TRecordTable('mj_upper')]
class MjUpper extends MjRecord
{
	public static $COLUMN_MAPPING = ['ID' => 'id', 'ITEM' => 'item', 'STATE' => 'status'];

	public ?int $id = null;
	public ?string $item = null;

	#[TRecordGenerated(update: true)]
	public ?string $status = null;
}

#[TRecordTable('mj_keyless')]
class MjKeyless extends MjRecord
{
	public ?string $item = null;

	#[TRecordGenerated(update: true)]
	public ?string $state = null;
}

/**
 * A gateway that reports no RETURNING support, as the drivers that read generated values with a SELECT.
 */
class MjSelectGateway extends \Prado\Data\ActiveRecord\TActiveRecordGateway
{
	protected function getSupportsReturning(TActiveRecord $record): bool
	{
		return false;
	}
}

/**
 * Covers polymorphic relations, joins along a path, and generated column values.
 */
class TActiveRecordMorphJoinGeneratedTest extends TestCase
{
	/** @var string[] */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		MjRecord::$conn = new TDbConnection('sqlite::memory:');
		MjRecord::$conn->setActive(true);
		MjRecord::$conn->getPdoInstance()->exec(MjRecord::SCHEMA);
		$this->listen();
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		MjRecord::$conn->setActive(false);
		MjRecord::$conn = null;
	}

	private function listen(): void
	{
		$this->sql = [];
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
	}

	private function assertCode(string $code, callable $call): void
	{
		try {
			$call();
			$this->fail($code);
		} catch (TActiveRecordException $e) {
			$this->assertSame($code, $e->getErrorCode());
		}
	}

	// ----- polymorphic -----

	public function testMorphTo_loadsEachClassWithOneQuery()
	{
		$notes = MjNote::query()->orderBy('id')->all();
		$this->sql = [];

		$this->assertInstanceOf(MjTeam::class, $notes[0]->subject);
		$this->assertCount(2, $this->sql, 'One query for the teams and one for the players of the whole result.');
		$this->assertSame('reds', $notes[0]->subject->name);
		$this->assertInstanceOf(MjPlayer::class, $notes[1]->subject);
		$this->assertSame('ann', $notes[1]->subject->name);
		$this->assertSame('reds', $notes[2]->subject->name);
		$this->assertNull($notes[3]->subject, 'No row has the id.');
		$this->assertNull($notes[4]->subject, 'The type and the id are null.');
		$this->assertSame('blues', $notes[5]->subject->name);
		$this->assertCount(2, $this->sql);
		$this->assertTrue($notes[4]->getIsRelationLoaded('subject'));
	}

	public function testMorphTo_eagerAndSingleRecord()
	{
		$notes = MjNote::query()->with('subject')->where('id', '<=', 2)->orderBy('id')->all();
		$this->assertCount(3, $this->sql);
		$this->assertSame(['reds', 'ann'], [$notes[0]->subject->name, $notes[1]->subject->name]);

		$one = MjNote::finder()->findByPk(2);
		$this->assertSame('ann', $one->subject->name);
		$this->assertSame('reds', MjNote::finder()->withSubject()->findByPk(1)->subject->name);
	}

	public function testMorphTo_typeColumnHoldsTheClassNameWithoutAMap()
	{
		$notes = MjNote::query()->where('id', '<=', 4)->orderBy('id')->all();

		$this->assertInstanceOf(MjTeam::class, $notes[0]->target);
		$this->assertSame('cat', $notes[1]->target->name);
		$this->assertNull($notes[2]->target);
		$this->assertNull($notes[3]->target, 'The id without a type reads nothing.');
		$this->assertCode('ar_relation_morph_type', fn () => MjNote::finder()->findByPk(6)->target);
	}

	public function testMorphTo_declaredInRelations()
	{
		$note = MjPlainNote::finder()->withSubject()->findByPk(1);
		$this->assertSame('reds', $note->subject->name);
		$this->assertNull(MjPlainNote::finder()->withOwner()->findByPk(1)->owner, 'Without a name the columns are those of the property.');
		$this->assertCode('ar_relation_morph_type', fn () => MjPlainNote::finder()->withSubject()->findByPk(2));
	}

	public function testMorphTo_errors()
	{
		$note = MjNote::finder()->findByPk(1);
		$this->assertCode('ar_relation_morph_key', fn () => $note->paired);
		$this->assertCode('ar_relation_morph_query', fn () => $note->subject()->all());
		$this->assertCode('ar_relation_morph_query', fn () => MjNote::query()->join('subject')->all());
		$this->assertCode('ar_relation_morph_query', fn () => MjNote::query()->withCount('subject')->all());
		$this->assertCode('ar_relation_morph_query', fn () => MjNote::query()->with('subject.players')->all());
		$this->assertCode('ar_relation_morph_query', fn () => MjNote::query()->with(['subject' => fn ($q) => $q->where('id', 1)])->all());
		$this->assertSame([], MjNote::query()->with('subject')->where('id', 99)->all());

		$note->body = 'changed';
		$this->assertTrue($note->save(), 'A save writes the columns and leaves the relation.');
	}

	public function testMorphManyAndOne_readTheRecordsThatPointBack()
	{
		$teams = MjTeam::query()->with('notes')->orderBy('id')->all();

		$this->assertSame(['on reds', 'reds again'], array_map(fn ($note) => $note->body, $teams[0]->notes));
		$this->assertSame(['on blues'], array_map(fn ($note) => $note->body, $teams[1]->notes));
		$this->assertSame([], $teams[2]->notes);
		$this->sql = [];
		$this->assertSame($teams[0], $teams[0]->notes[0]->subject, 'The inverse is the team.');
		$this->assertSame([], $this->sql);

		$this->assertSame(['on reds'], array_map(fn ($note) => $note->body, $teams[0]->classNotes), 'Without a type the class name is the type.');
		$this->assertSame('on ann', MjPlayer::finder()->findByPk(1)->note->body);
		$this->assertNull(MjPlayer::finder()->findByPk(2)->note);

		$this->assertSame([2, 1, 0], array_map(fn ($team) => $team->getRelationCount('notes'), MjTeam::query()->withCount('notes')->orderBy('id')->all()));
		$this->assertSame(['reds'], array_map(fn ($team) => $team->name, MjTeam::query()->join('notes')->where('notes.body', 'reds again')->all()));
		$this->assertSame(2, $teams[0]->notes()->count());
		$relation = TActiveRecordDefinition::of(MjTeam::class)->getRelations()['classnotes'][1];
		$this->assertSame([TActiveRecord::HAS_MANY, MjNote::class, 'ref', 'kind = ?', [MjTeam::class]], $relation);
	}

	public function testMorphAttributes_relationArrays()
	{
		$this->assertSame(['subject_type', 'subject_id'], TMorphTo::splitName('subject'));
		$this->assertSame(['kind', 'ref'], TMorphTo::splitName(' kind , ref '));
		$this->assertSame(['a_type', 'a_id'], TMorphTo::splitName('a,'));
		$this->assertSame(['_type', '_id'], TMorphTo::splitName(',b'));
		$this->assertSame([], TActiveRecordDefinition::of(MjTeam::class)->getCascadeRelations(), 'A polymorphic relation does not cascade.');
		$this->assertSame([], TActiveRecordDefinition::of(MjPlayer::class)->getCascadeRelations());
		$this->assertSame([TActiveRecord::MORPH_TO, TActiveRecord::class, 'subject', null, ['x' => MjTeam::class]], (new TMorphTo('subject', ['x' => MjTeam::class]))->toRelationArray());
		$this->assertSame([TActiveRecord::HAS_ONE, MjNote::class, 'subject_id', 'subject_type = ?', ['Owner'], 'subject'], (new TMorphOne(MjNote::class, 'subject', inverse: 'subject'))->toRelationArray('Owner'));
		$this->assertSame([TActiveRecord::HAS_MANY, MjNote::class, 'subject_id', 'subject_type = ?', ['t']], (new TMorphMany(MjNote::class, 'subject', 't'))->toRelationArray('Owner'));
	}

	// ----- nested joins -----

	public function testJoin_alongAPath()
	{
		$players = MjPlayer::query()->join('team.country')->where('team.country.name', 'chile')->orderBy('id')->all();
		$this->assertSame(['ann', 'ben'], array_map(fn ($player) => $player->name, $players));
		$this->assertSame(1, substr_count($this->sql[0], 'JOIN mj_team') + substr_count($this->sql[0], 'JOIN "mj_team"') + substr_count($this->sql[0], 'JOIN `mj_team`') + substr_count($this->sql[0], "JOIN 'mj_team'"));

		$this->assertSame(['cat'], array_map(fn ($player) => $player->name, MjPlayer::query()->join('team')->join(' team . country ')->where('team.name', 'blues')->where('TEAM.Country.name', 'peru')->all()));
		$this->assertSame(3, MjPlayer::query()->join('team.country')->count());
		$this->assertSame(5, MjPlayer::query()->leftJoin('team.country')->count());
		$this->assertSame(['dan', 'eve'], array_map(fn ($player) => $player->name, MjPlayer::query()->leftJoin('team.country')->whereNull('team.country.id')->orderBy('id')->all()));
		$this->assertSame(['cat', 'ann', 'ben'], array_map(fn ($player) => $player->name, MjPlayer::query()->join('team.country')->orderBy('team.country.name', 'desc')->orderBy('id')->all()));
	}

	public function testJoin_alongAPathOfManyRelationsAndRows()
	{
		$rows = MjCountry::query()->join('teams.players.badges')->select('name', 'teams.name', 'teams.players.name', 'teams.players.badges.label')->orderBy('id')->rows();
		$this->assertSame([
			['name' => 'chile', 'teams.name' => 'reds', 'teams.players.name' => 'ann', 'teams.players.badges.label' => 'gold'],
			['name' => 'peru', 'teams.name' => 'blues', 'teams.players.name' => 'cat', 'teams.players.badges.label' => 'silver'],
		], $rows);

		$counts = MjCountry::query()->leftJoin('teams.players')->select('name')->selectAggregate('COUNT', 'teams.players.id', 'players')->groupBy('name')->orderBy('name')->rows();
		$this->assertEquals([['name' => 'chile', 'players' => 2], ['name' => 'peru', 'players' => 1]], $counts);
		$this->assertSame(['chile'], array_map(fn ($country) => $country->name, MjCountry::query()->join('teams.players')->where('teams.players.name', 'ben')->distinct()->all()));
	}

	public function testJoin_errors()
	{
		$this->assertCode('ar_query_join_table', fn () => MjPlayer::query()->join('team.players'));
		$this->assertCode('ar_query_join_table', fn () => MjTeam::query()->join('notes')->join('classNotes'));
		$this->assertCode('ar_query_join_table', fn () => MjCountry::query()->join('teams.country'));
		$this->assertCode('ar_undefined_relation_prop', fn () => MjPlayer::query()->join('team.nothing'));
		$this->assertCode('ar_query_unknown_join', fn () => MjPlayer::query()->join('team')->where('team.country.name', 'x'));
		$this->assertCode('ar_query_unknown_join', fn () => MjPlayer::query()->join('team.country')->where('country.name', 'x'));
		$this->assertCount(4, MjPlayer::query()->leftJoin('team')->leftJoin('team')->leftJoin('team.country')->where('team.id', '>', 0)->all(), 'A relation joined twice joins once.');
	}

	// ----- generated values -----

	public function testGenerated_insertReadsTheValuesWithReturning()
	{
		$order = new MjOrder(['item' => 'pen']);
		$this->assertTrue($order->save());

		$this->assertCount(1, $this->sql);
		$this->assertStringContainsString(' RETURNING ', $this->sql[0]);
		$this->assertStringNotContainsString('item', substr($this->sql[0], (int) strpos($this->sql[0], ' RETURNING ')), 'Only the sequence and the generated columns are returned.');
		$this->assertSame(1, $order->id);
		$this->assertSame('new', $order->state);
		$this->assertSame('none', $order->code, 'RETURNING reads the row before an AFTER trigger runs.');
		$this->assertSame(0, $order->touched);
		$this->assertFalse($order->getIsModified());
		$this->assertSame(1, $order->getRecordKeys()['id'] ?? null);

		$given = new MjOrder(['item' => 'ink', 'state' => 'paid']);
		$given->save();
		$this->assertSame([2, 'paid'], [$given->id, $given->state]);
		$this->assertSame(['state' => false, 'code' => false, 'touched' => true], TActiveRecordDefinition::of(MjOrder::class)->getGeneratedProperties());
	}

	public function testGenerated_gatewayReportsTheRowAndRaisesTheExecuteEvent()
	{
		$gateway = TActiveRecordManager::getInstance()->getRecordGateway();
		$results = [];
		$handler = function ($sender, $param) use (&$results) {
			$results[] = $param->getResult();
		};
		$gateway->OnExecuteCommand[] = $handler;
		try {
			$this->assertSame(1, $gateway->insert(new MjOrder(['item' => 'pen'])));
		} finally {
			$gateway->OnExecuteCommand->remove($handler);
		}
		$this->assertSame([1], $results);
	}

	public function testGenerated_mappedPropertyAndUpperCaseColumns()
	{
		$record = new MjUpper(['item' => 'pen']);
		$this->assertTrue($record->save());
		$this->assertSame([1, 'new'], [$record->id, $record->status]);

		MjRecord::$conn->createCommand("UPDATE mj_upper SET STATE = 'sent'")->execute();
		$record->item = 'ink';
		$record->save();
		$this->assertSame('sent', $record->status);
	}

	public function testGenerated_updateReadsTheMarkedValues()
	{
		$order = new MjOrder(['item' => 'pen']);
		$order->save();
		$this->sql = [];
		$order->item = 'pencil';
		$this->assertTrue($order->save());

		$this->assertCount(2, $this->sql, 'The update and one read.');
		$this->assertSame(1, $order->touched);
		$this->assertSame('none', $order->code, 'An update leaves a value that only an insert reads.');
		$this->assertFalse($order->getIsModified());

		$this->sql = [];
		$this->assertTrue($order->save());
		$this->assertSame([], $this->sql, 'A save that writes nothing reads nothing.');
	}

	public function testGenerated_selectByPrimaryKeyWithoutReturning()
	{
		$manager = TActiveRecordManager::getInstance();
		$previous = $manager->getGatewayClass();
		$manager->getRecordGateway()->OnCreateCommand->remove($this->handler);
		$manager->setGatewayClass(MjSelectGateway::class);
		try {
			$this->listen();
			$order = new MjOrder(['item' => 'pen']);
			$this->assertTrue($order->save());

			$this->assertCount(2, $this->sql);
			$this->assertStringNotContainsString('RETURNING', implode(' ', $this->sql));
			$this->assertSame([1, 'new', 'C-1', 0], [$order->id, $order->state, $order->code, $order->touched]);
			$this->assertFalse($order->getIsModified());

			$this->assertCode('ar_generated_key', fn () => (new MjKeyless(['item' => 'x']))->save());

			$upper = new MjUpper(['item' => 'pen']);
			$upper->save();
			$this->assertSame([1, 'new'], [$upper->id, $upper->status]);
		} finally {
			$manager->getRecordGateway()->OnCreateCommand->remove($this->handler);
			$manager->setGatewayClass($previous);
			$this->listen();
		}
	}

	public function testGenerated_withoutTheAttributeNothingIsRead()
	{
		$order = new MjPlainOrder(['item' => 'pen']);
		$order->save();

		$this->assertCount(1, $this->sql);
		$this->assertStringNotContainsString('RETURNING', $this->sql[0]);
		$this->assertNull($order->state);
		$this->assertSame(1, $order->id);

		$keyless = new MjKeyless(['item' => 'x']);
		$this->assertTrue($keyless->save(), 'RETURNING needs no primary key.');
		$this->assertSame('new', $keyless->state);
	}
}
