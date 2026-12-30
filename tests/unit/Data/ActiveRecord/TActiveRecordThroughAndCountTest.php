<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\THasManyThrough;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

abstract class TcRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE tc_country (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE tc_user (id integer PRIMARY KEY, country_id integer REFERENCES tc_country(id), name varchar(20), active integer DEFAULT 1);
		CREATE TABLE tc_post (id integer PRIMARY KEY, user_id integer REFERENCES tc_user(id), title varchar(20), deleted_at integer);
		CREATE TABLE tc_role (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE tc_user_role (user_id integer NOT NULL REFERENCES tc_user(id), role_id integer NOT NULL REFERENCES tc_role(id), PRIMARY KEY (user_id, role_id));
		CREATE TABLE tc_pair (a integer NOT NULL, b integer NOT NULL, name varchar(20), PRIMARY KEY (a, b));
		CREATE TABLE tc_pair_item (id integer PRIMARY KEY, pair_a integer, pair_b integer, FOREIGN KEY (pair_a, pair_b) REFERENCES tc_pair (a, b));
		CREATE TABLE tc_log (message varchar(20));
		INSERT INTO tc_country VALUES (1, 'north');
		INSERT INTO tc_country VALUES (2, 'south');
		INSERT INTO tc_country VALUES (3, 'empty');
		INSERT INTO tc_user VALUES (1, 1, 'ann', 1);
		INSERT INTO tc_user VALUES (2, 1, 'ben', 0);
		INSERT INTO tc_user VALUES (3, 2, 'cat', 1);
		INSERT INTO tc_user VALUES (4, 2, 'dan', 1);
		INSERT INTO tc_post VALUES (1, 1, 'a1', NULL);
		INSERT INTO tc_post VALUES (2, 1, 'a2', NULL);
		INSERT INTO tc_post VALUES (3, 2, 'b1', NULL);
		INSERT INTO tc_post VALUES (4, 3, 'c1', NULL);
		INSERT INTO tc_post VALUES (5, 3, 'c-gone', 77);
		INSERT INTO tc_role VALUES (1, 'admin');
		INSERT INTO tc_role VALUES (2, 'editor');
		INSERT INTO tc_role VALUES (3, 'guest');
		INSERT INTO tc_user_role VALUES (1, 1);
		INSERT INTO tc_user_role VALUES (1, 2);
		INSERT INTO tc_user_role VALUES (2, 2);
		INSERT INTO tc_user_role VALUES (3, 3);
		INSERT INTO tc_pair VALUES (1, 1, 'one-one');
		INSERT INTO tc_pair VALUES (1, 2, 'one-two');
		INSERT INTO tc_pair_item VALUES (1, 1, 2);
		INSERT INTO tc_pair_item VALUES (2, 1, 2);
		INSERT INTO tc_pair_item VALUES (3, 1, 1);
		SQL;

	public static ?TDbConnection $conn = null;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

#[TRecordTable('tc_country')]
class TcCountry extends TcRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var TcUser[] */
	#[THasMany(TcUser::class, 'country_id')]
	public array $users;

	/** @var TcUser[] */
	#[THasMany(TcUser::class, 'country_id', 'active = ?', [1])]
	public array $activeUsers;

	/** @var TcPost[] */
	#[THasManyThrough(TcPost::class, 'users.posts')]
	public array $posts;

	/** @var TcRole[] */
	#[THasManyThrough(TcRole::class, 'users.roles')]
	public array $roles;

	/** @var TcRole[] */
	#[THasManyThrough(TcRole::class, 'activeUsers.roles')]
	public array $activeRoles;

	/** @var TcPost[] */
	#[THasManyThrough(TcPost::class, 'users.nothing')]
	public array $broken;

	/** @var TcPost[] */
	#[THasManyThrough(TcPost::class, 'users')]
	public array $short;
}

#[TRecordTable('tc_user')]
class TcUser extends TcRecord
{
	public ?int $id = null;
	public ?int $country_id = null;
	public ?string $name = null;
	public bool $active = true;

	#[TBelongsTo(TcCountry::class, 'country_id')]
	public ?TcCountry $country;

	/** @var TcPost[] */
	#[THasMany(TcPost::class, 'user_id')]
	public array $posts;

	/** @var TcRole[] */
	#[TManyToMany(TcRole::class, 'tc_user_role')]
	public array $roles;
}

#[TRecordTable('tc_post')]
class TcPost extends TcRecord
{
	public ?int $id = null;
	public ?int $user_id = null;
	public ?string $title = null;

	#[TRecordDeletedAt]
	public ?int $deleted_at = null;

	#[TBelongsTo(TcUser::class, 'user_id')]
	public ?TcUser $user;

	/** @var TcRole[] the roles of the post's author, through a relation to one record */
	#[THasManyThrough(TcRole::class, 'user.roles')]
	public array $authorRoles;

	/** @var TcUser[] the users of the country of the post's author, over three relations */
	#[THasManyThrough(TcUser::class, 'user.country.users')]
	public array $neighbors;
}

#[TRecordTable('tc_role')]
class TcRole extends TcRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var TcUser[] */
	#[TManyToMany(TcUser::class, 'tc_user_role')]
	public array $users;
}

#[TRecordTable('tc_pair')]
class TcPair extends TcRecord
{
	public ?int $a = null;
	public ?int $b = null;
	public ?string $name = null;

	/** @var TcPairItem[] */
	#[THasMany(TcPairItem::class, 'pair_a, pair_b')]
	public array $items;
}

#[TRecordTable('tc_pair_item')]
class TcPairItem extends TcRecord
{
	public ?int $id = null;
	public ?int $pair_a = null;
	public ?int $pair_b = null;
}

#[TRecordTable('tc_log')]
class TcLog extends TcRecord
{
	public ?string $message = null;
}

/**
 * A record class that declares a through relation in `$RELATIONS`, with untyped properties.
 */
class TcPlainCountry extends TcRecord
{
	public const TABLE = 'tc_country';
	public static $RELATIONS = [
		'users' => [self::HAS_MANY, TcUser::class, 'country_id'],
		'posts' => [self::HAS_MANY_THROUGH, TcPost::class, 'users.posts'],
		'nopath' => [self::HAS_MANY_THROUGH, TcPost::class],
		'spaced' => [self::HAS_MANY_THROUGH, TcPost::class, ' users . posts '],
		'gap' => [self::HAS_MANY_THROUGH, TcPost::class, 'users..posts'],
		'tail' => [self::HAS_MANY_THROUGH, TcPost::class, 'users.'],
	];

	public $id;
	public $name;
	public $users = [];
	public $posts = [];
	public $nopath = [];
	public $spaced = [];
	public $gap = [];
	public $tail = [];
}

/**
 * Covers withCount() on a query and relations declared with THasManyThrough.
 */
class TActiveRecordThroughAndCountTest extends TestCase
{
	/** @var string[] */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		TcRecord::$conn = new TDbConnection('sqlite::memory:');
		TcRecord::$conn->setActive(true);
		TcRecord::$conn->getPdoInstance()->exec(TcRecord::SCHEMA);
		$this->sql = [];
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		TcRecord::$conn->setActive(false);
		TcRecord::$conn = null;
	}

	private function names(iterable $records, string $property = 'name'): array
	{
		$names = [];
		foreach ($records as $record) {
			$names[] = $record->$property;
		}
		return $names;
	}

	// ----- withCount -----

	public function testWithCount_countsEachRelationWithOneQuery()
	{
		$countries = TcCountry::query()->withCount('users', 'activeUsers')->orderBy('id')->all();

		$this->assertCount(3, $this->sql);
		$this->assertMatchesRegularExpression('/\bIN\s*\(/i', $this->sql[1], 'The count reads the records of the result only.');
		$this->assertStringNotContainsStringIgnoringCase(' OR ', $this->sql[1]);
		$this->assertSame([2, 2, 0], array_map(fn ($country) => $country->getRelationCount('users'), $countries));
		$this->assertSame([1, 2, 0], array_map(fn ($country) => $country->getRelationCount('activeUsers'), $countries));
		$this->assertSame(2, $countries[0]->getRelationCount('USERS'));
		$this->assertNull($countries[0]->getRelationCount('posts'));
		$this->assertFalse($countries[0]->getIsRelationLoaded('users'), 'A count loads no related record.');
		$this->assertFalse($countries[0]->getIsModified());
	}

	public function testWithCount_everyRelationType()
	{
		$users = TcUser::query()->withCount('roles', 'posts', 'country')->orderBy('id')->all();

		$this->assertSame([2, 1, 1, 0], array_map(fn ($user) => $user->getRelationCount('roles'), $users));
		$this->assertSame([2, 1, 1, 0], array_map(fn ($user) => $user->getRelationCount('posts'), $users), 'A deleted post does not count.');
		$this->assertSame([1, 1, 1, 1], array_map(fn ($user) => $user->getRelationCount('country'), $users));
	}

	public function testWithCount_functionRefinesTheCountQuery()
	{
		$query = TcCountry::query()->withCount(['users' => fn ($q) => $q->where('users.active', true)])->orderBy('id');

		$this->assertSame([1, 2, 0], array_map(fn ($country) => $country->getRelationCount('users'), $query->all()));
		$this->assertSame(['users'], array_keys($query->getWithCount()));
		$this->assertInstanceOf(\Closure::class, $query->getWithCount()['users']);
		$this->assertSame(['users' => null], TcCountry::query()->withCount(['users'])->withCount('users')->getWithCount());
		$this->assertInstanceOf(\Closure::class, $query->withCount('users')->getWithCount()['users'], 'A later name keeps the function.');
	}

	public function testWithCount_onOneChunkEachAndWithRelations()
	{
		$this->assertSame(2, TcCountry::query()->withCount('users')->where('id', 2)->one()->getRelationCount('users'));
		$this->assertSame(2, TcCountry::query()->withCount('users')->join('users')->where('users.name', 'ann')->one()->getRelationCount('users'));
		$this->assertNull(TcCountry::query()->withCount('users')->where('id', 99)->one());

		$counts = [];
		foreach (TcCountry::query()->withCount('users')->chunk(2) as $group) {
			foreach ($group as $country) {
				$counts[$country->name] = $country->getRelationCount('users');
			}
		}
		$this->assertSame(['north' => 2, 'south' => 2, 'empty' => 0], $counts);
		$this->assertSame([2, 2, 0], array_map(fn ($country) => $country->getRelationCount('users'), iterator_to_array(TcCountry::query()->withCount('users')->each(2))));

		$country = TcCountry::query()->with('users')->withCount('users')->where('id', 1)->one();
		$this->assertSame(['ann', 'ben'], $this->names($country->users));
		$this->assertSame(2, $country->getRelationCount('users'));
	}

	public function testWithCount_compositeKeyAndDeletedRecords()
	{
		$pairs = TcPair::query()->withCount('items')->orderBy('a')->orderBy('b')->all();
		$this->assertSame([1, 2], array_map(fn ($pair) => $pair->getRelationCount('items'), $pairs));
		$this->assertCount(2, $this->sql);
		$this->assertStringContainsStringIgnoringCase(' OR ', $this->sql[1], 'A composite key selects the records of the result by a group of conditions.');
		$this->assertDoesNotMatchRegularExpression('/\bIN\s*\(/i', $this->sql[1]);

		TcRecord::$conn->createCommand("INSERT INTO tc_pair VALUES (2, 1, 'two-one')")->execute();
		TcRecord::$conn->createCommand('INSERT INTO tc_pair_item VALUES (4, 2, 1)')->execute();
		$one = TcPair::query()->withCount('items')->where('a', 1)->orderBy('b')->all();
		$this->assertSame([1, 2], array_map(fn ($pair) => $pair->getRelationCount('items'), $one));

		$posts = TcPost::query()->withDeleted()->withCount('user')->orderBy('id')->all();
		$this->assertCount(5, $posts);
		$this->assertSame(1, $posts[4]->getRelationCount('user'), 'A deleted record that the query read is counted for.');
	}

	public function testWithCount_manyRecordsAreCountedInGroups()
	{
		TcRecord::$conn->createCommand(
			"WITH RECURSIVE c(x) AS (SELECT 10 UNION ALL SELECT x + 1 FROM c WHERE x < 1209) INSERT INTO tc_country (id, name) SELECT x, 'c' || x FROM c"
		)->execute();
		TcRecord::$conn->createCommand("INSERT INTO tc_user (id, country_id, name) VALUES (50, 1209, 'last')")->execute();
		$this->sql = [];

		$countries = TcCountry::query()->withCount('users')->orderBy('id')->all();

		$this->assertCount(1203, $countries);
		$this->assertCount(1 + 3, $this->sql, 'One query for the records and one for each 500 of them.');
		$this->assertSame(1, end($countries)->getRelationCount('users'));
		$this->assertSame(0, $countries[600]->getRelationCount('users'));
		$this->assertSame(2, $countries[0]->getRelationCount('users'));
	}

	public function testWithCount_errors()
	{
		foreach ([
			'ar_query_count_key' => fn () => TcLog::query()->withCount('anything')->all(),
			'ar_relation_through_query' => fn () => TcCountry::query()->withCount('posts')->all(),
			'ar_undefined_relation_prop' => fn () => TcCountry::query()->withCount('nothing')->all(),
		] as $code => $call) {
			TcRecord::$conn->createCommand("DELETE FROM tc_log")->execute();
			TcRecord::$conn->createCommand("INSERT INTO tc_log VALUES ('x')")->execute();
			try {
				$call();
				$this->fail($code);
			} catch (TActiveRecordException $e) {
				$this->assertSame($code, $e->getErrorCode());
			}
		}
		$this->assertSame([], TcCountry::query()->withCount('nothing')->where('id', 99)->all());
		$this->assertCount(1, TcLog::query()->all(), 'A query without a count needs no primary key.');
	}

	public function testSetRelationCount()
	{
		$country = new TcCountry();
		$country->setRelationCount('Users', 7);
		$this->assertSame(7, $country->getRelationCount('users'));
		$country->setRelationCount('USERS', null);
		$this->assertNull($country->getRelationCount('users'));
	}

	// ----- has many through -----

	public function testThrough_lazyReadLoadsThePathForTheWholeResult()
	{
		$countries = TcCountry::query()->orderBy('id')->all();
		$this->sql = [];

		$this->assertSame(['a1', 'a2', 'b1'], $this->names($countries[0]->posts, 'title'));
		$this->assertCount(2, $this->sql, 'One query for the users and one for their posts.');
		$this->assertSame(['c1'], $this->names($countries[1]->posts, 'title'));
		$this->assertSame([], $countries[2]->posts);
		$this->assertCount(2, $this->sql);
		$this->assertTrue($countries[1]->getIsRelationLoaded('users'), 'The relations of the path are loaded into the records.');
		$this->assertContainsOnlyInstancesOf(TcPost::class, $countries[0]->posts);
	}

	public function testThrough_aRowReachedTwiceAppearsOnce()
	{
		$north = TcCountry::finder()->findByPk(1);

		$this->assertSame(['admin', 'editor'], $this->names($north->roles));
		$this->assertSame(['admin', 'editor'], $this->names($north->activeRoles));
		$this->assertSame(['guest'], $this->names(TcCountry::finder()->findByPk(2)->roles));
		$this->assertSame($north->users[0]->roles[1], $north->roles[1], 'The record that is reached first is the one in the result.');
		$this->assertNotSame($north->users[1]->roles[0], $north->roles[1]);
	}

	public function testThrough_pathNamesAreTrimmedAndEmptyNamesDropped()
	{
		$this->assertSame(['a1', 'a2', 'b1'], $this->names(TcPlainCountry::finder()->withSpaced()->findByPk(1)->spaced, 'title'));
		$this->assertSame(['a1', 'a2', 'b1'], $this->names(TcPlainCountry::finder()->withGap()->findByPk(1)->gap, 'title'));
		try {
			TcPlainCountry::finder()->withTail()->findByPk(1);
			$this->fail('One name is no path.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_relation_through_path', $e->getErrorCode());
		}
	}

	public function testThrough_eagerLoadAndNestedPaths()
	{
		$this->sql = [];
		$countries = TcCountry::query()->with('posts', 'roles')->orderBy('id')->all();

		$this->assertCount(4, $this->sql, 'The users load once for both relations.');
		$this->assertSame(['a1', 'a2', 'b1'], $this->names($countries[0]->posts, 'title'));
		$this->assertSame(['guest'], $this->names($countries[1]->roles));

		$nested = TcCountry::query()->with('posts.user')->where('id', 1)->one();
		$this->assertSame(['ann', 'ann', 'ben'], array_map(fn ($post) => $post->user->name, $nested->posts));
		$legacy = TcCountry::finder()->withPosts()->findByPk(2);
		$this->assertSame(['c1'], $this->names($legacy->posts, 'title'));
	}

	public function testThrough_usesTheRelationARecordAlreadyHolds()
	{
		$north = TcCountry::finder()->findByPk(1);
		$north->users = [TcUser::finder()->findByPk(2)];

		$this->assertSame(['b1'], $this->names($north->posts, 'title'));
	}

	public function testThrough_pathOverOneRecordAndOverThreeRelations()
	{
		$post = TcPost::finder()->findByPk(1);

		$this->assertSame(['admin', 'editor'], $this->names($post->authorRoles));
		$this->assertSame(['ann', 'ben'], $this->names($post->neighbors));

		TcRecord::$conn->createCommand('UPDATE tc_post SET user_id = NULL WHERE id = 3')->execute();
		$this->assertSame([], TcPost::finder()->findByPk(3)->authorRoles);
	}

	public function testThrough_declaredInRelationsWithUntypedProperties()
	{
		$countries = TcPlainCountry::finder()->withPosts()->findAll();

		$this->assertSame(['a1', 'a2', 'b1'], $this->names($countries[0]->posts, 'title'));
		$this->assertSame([], $countries[2]->posts);
		$this->assertSame(['ann', 'ben'], $this->names($countries[0]->users));
	}

	public function testThrough_isReadOnly()
	{
		$north = TcCountry::finder()->findByPk(1);
		$posts = $north->posts;
		$posts[0]->title = 'changed';
		$north->name = 'renamed';

		$this->assertTrue($north->save());
		$this->assertTrue($north->saveWith('users'));
		$this->assertEquals(0, TcRecord::$conn->createCommand("SELECT COUNT(*) FROM tc_post WHERE title = 'changed'")->queryScalar());
		$this->assertEquals(5, TcRecord::$conn->createCommand('SELECT COUNT(*) FROM tc_post')->queryScalar());
	}

	public function testThrough_errors()
	{
		$north = TcCountry::finder()->findByPk(1);
		foreach ([
			'ar_relation_through_unknown' => fn () => $north->broken,
			'ar_relation_through_path' => fn () => $north->short,
			'ar_relation_through_query' => fn () => $north->posts()->all(),
		] as $code => $call) {
			try {
				$call();
				$this->fail($code);
			} catch (TActiveRecordException $e) {
				$this->assertSame($code, $e->getErrorCode());
			}
		}
		foreach ([
			fn () => TcCountry::query()->join('posts')->all(),
			fn () => TcCountry::query()->with(['posts' => fn ($q) => $q->where('title', 'a1')])->all(),
			fn () => $north->getRelationQuery('roles'),
			fn () => TcPlainCountry::finder()->withNopath()->findAll(),
		] as $index => $call) {
			try {
				$call();
				$this->fail('call ' . $index);
			} catch (TActiveRecordException $e) {
				$this->assertContains($e->getErrorCode(), ['ar_relation_through_query', 'ar_relation_through_path'], 'call ' . $index);
			}
		}
	}
}
