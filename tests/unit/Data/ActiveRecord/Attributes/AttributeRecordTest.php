<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Attributes;

use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\THasOne;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordCriteria;
use Prado\Data\ActiveRecord\TActiveRecordDefinition;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

abstract class AttrRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE attr_team (id integer PRIMARY KEY AUTOINCREMENT, team_name varchar(20) NOT NULL, founded integer);
		CREATE TABLE attr_player (id integer PRIMARY KEY AUTOINCREMENT, team_id integer REFERENCES attr_team(id), name varchar(20), active integer DEFAULT 1);
		CREATE TABLE attr_profile (player_id integer PRIMARY KEY REFERENCES attr_player(id), bio varchar(50));
		CREATE TABLE attr_skill (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE attr_player_skill (player_id integer NOT NULL REFERENCES attr_player(id), skill_id integer NOT NULL REFERENCES attr_skill(id), PRIMARY KEY (player_id, skill_id));
		INSERT INTO attr_team VALUES (1, 'reds', 1901);
		INSERT INTO attr_team VALUES (2, 'blues', NULL);
		INSERT INTO attr_player VALUES (1, 1, 'ann', 1);
		INSERT INTO attr_player VALUES (2, 1, 'ben', 0);
		INSERT INTO attr_player VALUES (3, 2, 'cat', 1);
		INSERT INTO attr_profile VALUES (1, 'captain');
		INSERT INTO attr_skill VALUES (1, 'pass');
		INSERT INTO attr_skill VALUES (2, 'shoot');
		INSERT INTO attr_player_skill VALUES (1, 1);
		INSERT INTO attr_player_skill VALUES (1, 2);
		INSERT INTO attr_player_skill VALUES (3, 2);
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

#[TRecordTable('attr_team')]
class AttrTeam extends AttrRecord
{
	public ?int $id = null;

	#[TRecordColumn('team_name')]
	public string $name;

	public ?int $founded = null;

	/** @var AttrPlayer[] loads on the first read */
	#[THasMany(AttrPlayer::class, 'team_id')]
	public array $players;

	/** @var AttrPlayer[] loads through withActivePlayers() only */
	#[THasMany(AttrPlayer::class, 'team_id', 'active = ?', [1])]
	public array $activePlayers = [];
}

/** A subclass uses the TRecordTable of its parent. */
class AttrYouthTeam extends AttrTeam
{
}

#[TRecordTable('attr_player')]
class AttrPlayer extends AttrRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;
	public bool $active = true;

	#[TBelongsTo(AttrTeam::class, 'team_id')]
	public ?AttrTeam $team;

	#[THasOne(AttrProfile::class)]
	public ?AttrProfile $profile;

	/** @var AttrSkill[] */
	#[TManyToMany(AttrSkill::class, 'attr_player_skill')]
	public array $skills;
}

#[TRecordTable('attr_profile')]
class AttrProfile extends AttrRecord
{
	public int $player_id;
	public ?string $bio = null;
}

#[TRecordTable('attr_skill')]
class AttrSkill extends AttrRecord
{
	public int $id;
	public string $name;
}

/** Attributes and version 1 members in one class. */
#[TRecordTable('attr_team')]
class AttrMixedTeam extends AttrRecord
{
	public const TABLE = 'not_this_table';

	public static $COLUMN_MAPPING = ['team_name' => 'title'];

	public static $RELATIONS = [
		'players' => [self::HAS_MANY, AttrPlayer::class, 'team_id', 'active = ?', [0]],
		'everyone' => [self::HAS_MANY, AttrPlayer::class, 'team_id'],
	];

	public $id;

	#[TRecordColumn('team_name')]
	public $label;

	public $title;
	public $founded;

	#[THasMany(AttrPlayer::class, 'team_id')]
	public array $players;
}

/** Declares three of the four attr_player columns. */
#[TRecordTable('attr_player')]
class AttrNarrowPlayer extends AttrRecord
{
	public ?int $id = null;
	public ?string $name = null;
	public ?int $team_id = null;
}

#[TRecordTable('attr_team')]
class AttrNarrowTeam extends AttrRecord
{
	public ?int $id = null;

	#[THasMany(AttrNarrowPlayer::class, 'team_id')]
	public array $players = [];
}

#[TRecordTable('attr_skill')]
class AttrNarrowSkill extends AttrRecord
{
	public ?int $id = null;

	#[TManyToMany(AttrNarrowPlayer::class, 'attr_player_skill')]
	public array $players = [];
}

#[TRecordTable('')]
class AttrUnnamed extends AttrRecord
{
	public $id;
}

/**
 * Covers records declared with the mapping attributes: TRecordTable, TRecordColumn, and the
 * relation attributes, over an in-memory SQLite database.
 */
class AttributeRecordTest extends \PHPUnit\Framework\TestCase
{
	/** @var string[] the SQL of the commands created since the last reset */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		AttrRecord::resetDatabase();
		$this->sql = [];
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		AttrRecord::closeDatabase();
	}

	private function queriesOf(string $table): int
	{
		return count(array_filter($this->sql, fn ($sql) => str_contains($sql, '"' . $table . '"')));
	}

	// ----- definition -----

	public function testDefinition_readsTableColumnsAndRelations()
	{
		$definition = AttrTeam::getRecordDefinition();

		$this->assertSame(AttrTeam::class, $definition->getClassName());
		$this->assertSame($definition, TActiveRecordDefinition::of(AttrTeam::class));
		$this->assertSame('attr_team', $definition->getTableName());
		$this->assertSame(['id', 'name', 'founded', 'players', 'activePlayers'], $definition->getPropertyNames());
		$this->assertSame('name', $definition->getColumnMapping()['team_name']);
		$this->assertSame('id', $definition->getColumnMapping()['id']);
		$this->assertSame(
			[
				'players' => ['players', [TActiveRecord::HAS_MANY, AttrPlayer::class, 'team_id']],
				'activeplayers' => ['activePlayers', [TActiveRecord::HAS_MANY, AttrPlayer::class, 'team_id', 'active = ?', [1]]],
			],
			$definition->getRelations()
		);
		$this->assertSame(['players'], $definition->getLazyRelationProperties());
		$this->assertTrue($definition->getIsUninitializedProperty('name'));
		$this->assertFalse($definition->getIsUninitializedProperty('id'));
	}

	public function testDefinition_withoutAttributesHasNoTableName()
	{
		$this->assertNull(TActiveRecordDefinition::of(AttrRecord::class)->getTableName());
	}

	public function testDefinition_subclassUsesTheTableOfItsParent()
	{
		$this->assertSame('attr_team', AttrYouthTeam::getRecordDefinition()->getTableName());
		$this->assertSame('reds', (new AttrYouthTeam())->findByPk(1)->name);
	}

	public function testDefinition_attributeAndVersionOneMembers()
	{
		$definition = AttrMixedTeam::getRecordDefinition();

		$this->assertSame('attr_team', $definition->getTableName());
		// $COLUMN_MAPPING takes precedence over TRecordColumn.
		$this->assertSame('title', $definition->getColumnMapping()['team_name']);
		// The attribute replaces the $RELATIONS entry of the same name.
		$this->assertSame(['players', [TActiveRecord::HAS_MANY, AttrPlayer::class, 'team_id']], $definition->getRelations()['players']);
		$this->assertSame(['everyone', [TActiveRecord::HAS_MANY, AttrPlayer::class, 'team_id']], $definition->getRelations()['everyone']);

		$team = (new AttrMixedTeam())->findByPk(1);
		$this->assertSame('reds', $team->title);
		$this->assertNull($team->label);
		$this->assertCount(2, $team->players);
		$this->assertCount(2, $team->everyone);
	}

	public function testRelationAttribute_buildsTheRelationsEntry()
	{
		$this->assertSame([TActiveRecord::HAS_ONE, AttrProfile::class], (new THasOne(AttrProfile::class))->toRelationArray());
		$this->assertSame([TActiveRecord::BELONGS_TO, AttrTeam::class, 'team_id'], (new TBelongsTo(AttrTeam::class, 'team_id'))->toRelationArray());
		$this->assertSame(
			[TActiveRecord::HAS_MANY, AttrPlayer::class, null, 'active = ?', [1]],
			(new THasMany(AttrPlayer::class, null, 'active = ?', [1]))->toRelationArray()
		);
		$this->assertSame([TActiveRecord::MANY_TO_MANY, AttrSkill::class, 'attr_player_skill'], (new TManyToMany(AttrSkill::class, 'attr_player_skill'))->toRelationArray());
	}

	public function testTable_emptyNameThrows()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('TRecordTable attribute');
		(new AttrUnnamed())->findByPk(1);
	}

	// ----- columns -----

	public function testFind_fillsTypedAndMappedProperties()
	{
		$team = AttrTeam::finder()->findByPk(1);

		$this->assertSame(1, $team->id);
		$this->assertSame('reds', $team->name);
		$this->assertSame(1901, $team->founded);
		$this->assertNull(AttrTeam::finder()->findByPk(2)->founded);

		$player = AttrPlayer::finder()->findByPk(2);
		$this->assertFalse($player->active);
		$this->assertSame(['id' => 1, 'team_name' => 'reds', 'founded' => 1901], $team->toArray());
	}

	public function testSave_insertsARecordWithUnassignedTypedProperties()
	{
		$team = new AttrTeam();
		$team->name = 'greens';
		$this->assertTrue($team->save());
		$this->assertSame(3, $team->id);

		$team->name = 'golds';
		$team->founded = 1950;
		$this->assertTrue($team->save());

		$found = AttrTeam::finder()->find('team_name = ?', 'golds');
		$this->assertSame(3, $found->id);
		$this->assertSame(1950, $found->founded);
		$this->assertTrue($found->delete());
	}

	public function testSave_requiredTypedPropertyWithoutValueThrows()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('must not be null');
		(new AttrTeam())->save();
	}

	public function testConstructor_takesDataByColumnOrPropertyName()
	{
		$this->assertSame('a', (new AttrTeam(['team_name' => 'a']))->name);
		$this->assertSame('b', (new AttrTeam(['name' => 'b']))->name);
	}

	public function testViewData_readsUnassignedTypedPropertiesAsNull()
	{
		$profile = new AttrProfile();

		$this->assertSame(['player_id' => null, 'bio' => null], $profile->getViewData());
		$this->assertSame(['player_id' => null, 'bio' => null], $profile->getRecordColumnValues());
		$profile->setViewData(['player_id' => 4, 'bio' => 'new']);
		$this->assertSame(4, $profile->player_id);
	}

	// ----- select list -----

	public function testFinders_selectTheDeclaredColumns()
	{
		$finder = AttrNarrowPlayer::finder();

		$this->assertSame('ann', $finder->findByPk(1)->name);
		$finder->find('id = ?', 2);
		$finder->findAll();
		$finder->findAllByPks(1, 2);
		$finder->findByName('cat');

		$this->assertCount(5, $this->sql);
		foreach ($this->sql as $sql) {
			$this->assertStringStartsWith('SELECT "id", "team_id", "name" FROM "attr_player"', $sql);
		}
	}

	public function testFinders_keepTheSelectListOfACriteria()
	{
		$criteria = new TActiveRecordCriteria('id = ?', [1]);
		$criteria->setSelect(['name' => null]);
		$player = AttrNarrowPlayer::finder()->find($criteria);

		$this->assertSame('ann', $player->name);
		$this->assertNull($player->id);
		$this->assertStringStartsWith('SELECT "name" FROM', $this->sql[0]);
	}

	public function testFinders_readAColumnAddedAfterTheMetadataWasCached()
	{
		$this->assertSame('reds', AttrTeam::finder()->findByPk(1)->name);
		AttrRecord::connection()->getPdoInstance()->exec('ALTER TABLE attr_team ADD COLUMN added_later varchar(10)');

		$this->assertSame('blues', AttrTeam::finder()->findByPk(2)->name);
		$this->assertCount(2, AttrTeam::finder()->findAll());
	}

	public function testRelations_selectTheDeclaredColumns()
	{
		$team = AttrNarrowTeam::finder()->withPlayers()->findByPk(1);
		$this->assertCount(2, $team->players);
		$this->assertStringStartsWith('SELECT "id", "team_id", "name" FROM "attr_player"', $this->sql[1]);

		$this->sql = [];
		$skill = AttrNarrowSkill::finder()->withPlayers()->findByPk(2);
		$this->assertSame(['ann', 'cat'], array_map(fn ($player) => $player->name, $skill->players));
		$this->assertStringStartsWith('SELECT "attr_player"."id", "attr_player"."team_id", "attr_player"."name", "attr_player_skill"."skill_id" FROM "attr_player"', $this->sql[1]);
	}

	// ----- relations -----

	public function testHasMany_typedPropertyWithoutDefaultLoadsOnFirstRead()
	{
		$team = AttrTeam::finder()->findByPk(1);
		$this->assertSame(0, $this->queriesOf('attr_player'));
		$this->assertFalse(isset($team->players));

		$this->assertCount(2, $team->players);
		$this->assertInstanceOf(AttrPlayer::class, $team->players[0]);
		$this->assertCount(2, $team->players);
		$this->assertSame(1, $this->queriesOf('attr_player'));
		$this->assertTrue(isset($team->players));

		unset($team->players);
		$this->assertCount(2, $team->players);
		$this->assertSame(2, $this->queriesOf('attr_player'));
	}

	public function testHasMany_propertyWithDefaultLoadsThroughWithOnly()
	{
		$team = AttrTeam::finder()->findByPk(1);
		$this->assertSame([], $team->activePlayers);
		$this->assertSame(0, $this->queriesOf('attr_player'));

		$team = AttrTeam::finder()->withActivePlayers()->findByPk(1);
		$this->assertCount(1, $team->activePlayers);
		$this->assertSame('ann', $team->activePlayers[0]->name);
	}

	public function testHasMany_withLoadsEveryRecordInOneQuery()
	{
		$teams = AttrTeam::finder()->withPlayers()->findAll();

		$this->assertSame(1, $this->queriesOf('attr_player'));
		$this->assertCount(2, $teams[0]->players);
		$this->assertCount(1, $teams[1]->players);
		$this->assertSame(1, $this->queriesOf('attr_player'));
	}

	public function testBelongsToAndHasOne_loadOnFirstRead()
	{
		$player = AttrPlayer::finder()->findByPk(1);

		$this->assertInstanceOf(AttrTeam::class, $player->team);
		$this->assertSame('reds', $player->team->name);
		$this->assertSame('captain', $player->profile->bio);
		$this->assertNull(AttrPlayer::finder()->findByPk(2)->profile);
	}

	public function testManyToMany_loadsOnFirstReadAndThroughWith()
	{
		$player = AttrPlayer::finder()->findByPk(1);
		$this->assertSame(['pass', 'shoot'], array_map(fn ($skill) => $skill->name, $player->skills));

		$players = AttrPlayer::finder()->withSkills()->findAll();
		$this->assertCount(2, $players[0]->skills);
		$this->assertSame([], $players[1]->skills);
		$this->assertCount(1, $players[2]->skills);
	}

	public function testRelation_assignedValueIsKept()
	{
		$team = new AttrTeam(['name' => 'new']);
		$player = new AttrPlayer(['name' => 'dee']);
		$team->players = [$player];

		$this->assertSame([$player], $team->players);
		$this->assertSame(0, $this->queriesOf('attr_player'));
	}

	public function testRelation_isLeftOutOfColumnsAndWrites()
	{
		$player = AttrPlayer::finder()->findByPk(1);
		$this->assertSame(['id', 'team_id', 'name', 'active'], array_keys($player->getRecordColumnValues()));

		$player->name = 'anna';
		$this->assertTrue($player->save());
		$this->assertSame('anna', AttrPlayer::finder()->findByPk(1)->name);
	}

	public function testSerialize_keepsColumnsAndReloadsRelations()
	{
		$team = AttrTeam::finder()->findByPk(1);
		$copy = unserialize(serialize($team));

		$this->assertSame('reds', $copy->name);
		$this->assertCount(2, $copy->players);
	}
}
