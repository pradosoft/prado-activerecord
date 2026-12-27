<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Sqlite;

use Prado\Data\ActiveRecord\Relations\TActiveRecordRelation;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordCriteria;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

abstract class KeyListSqliteRecord extends TActiveRecord
{
	protected static $conn;

	public static function resetDatabase(int $teams): void
	{
		self::$conn = null;
		$pdo = self::connection()->getPdoInstance();
		$pdo->exec('CREATE TABLE kl_team (id integer PRIMARY KEY, name varchar(20))');
		$pdo->exec('CREATE TABLE kl_player (id integer PRIMARY KEY, team_id integer REFERENCES kl_team(id), name varchar(20))');
		$pdo->beginTransaction();
		$team = $pdo->prepare('INSERT INTO kl_team VALUES (?, ?)');
		$player = $pdo->prepare('INSERT INTO kl_player VALUES (?, ?, ?)');
		for ($i = 1; $i <= $teams; $i++) {
			$team->execute([$i, 'team' . $i]);
			$player->execute([$i, $i, 'player' . $i]);
		}
		$player->execute([$teams + 1, 1, 'second of team 1']);
		$player->execute([$teams + 2, 1, 'third of team 1']);
		$pdo->commit();
	}

	public static function connection()
	{
		if (self::$conn === null) {
			self::$conn = new TDbConnection('sqlite::memory:');
			self::$conn->setActive(true);
		}
		return self::$conn;
	}

	public static function closeDatabase(): void
	{
		if (self::$conn !== null) {
			self::$conn->setActive(false);
			self::$conn = null;
		}
	}

	public function getDbConnection()
	{
		return self::connection();
	}
}

class KlTeam extends KeyListSqliteRecord
{
	public const TABLE = 'kl_team';

	public $id;
	public $name;
	public $players = [];

	public static $RELATIONS = [
		'players' => [self::HAS_MANY, KlPlayer::class, 'team_id'],
	];
}

class KlPlayer extends KeyListSqliteRecord
{
	public const TABLE = 'kl_player';

	public $id;
	public $team_id;
	public $name;
	public $team;

	public static $RELATIONS = [
		'team' => [self::BELONGS_TO, KlTeam::class, 'team_id'],
	];
}

/**
 * Covers the key lists of the relation queries: repeated keys are sent once, and a
 * list longer than TActiveRecordRelation::KEY_LIST_SIZE is split into several queries.
 */
class RelationKeyListSqliteTest extends \PHPUnit\Framework\TestCase
{
	private const TEAMS = 2 * TActiveRecordRelation::KEY_LIST_SIZE + 500;

	/** @var string[] the SQL of the commands created since the last reset */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		KeyListSqliteRecord::resetDatabase(self::TEAMS);
		$this->sql = [];
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		KeyListSqliteRecord::closeDatabase();
	}

	/**
	 * @return string[] the statements that read the given table
	 */
	private function queriesOf(string $table): array
	{
		return array_values(array_filter($this->sql, fn ($sql) => str_contains($sql, 'FROM "' . $table . '"')));
	}

	public function test_has_many_splits_a_long_key_list()
	{
		$teams = KlTeam::finder()->withPlayers()->findAll();

		$this->assertCount(self::TEAMS, $teams);
		$this->assertCount(3, $this->queriesOf('kl_player'));
		$this->assertCount(3, $teams[0]->players);
		$this->assertCount(1, $teams[self::TEAMS - 1]->players);
		$this->assertSame('player' . self::TEAMS, $teams[self::TEAMS - 1]->players[0]->name);
	}

	public function test_belongs_to_splits_a_long_key_list()
	{
		$players = KlPlayer::finder()->withTeam()->findAll();

		$this->assertCount(self::TEAMS + 2, $players);
		$this->assertCount(3, $this->queriesOf('kl_team'));
		foreach ([0, self::TEAMS - 1, self::TEAMS + 1] as $index) {
			$this->assertEquals($players[$index]->team_id, $players[$index]->team->id);
		}
	}

	public function test_repeated_keys_are_sent_once()
	{
		$players = KlPlayer::finder()->withTeam()->findAll('team_id = ?', 1);

		$this->assertCount(3, $players);
		$queries = $this->queriesOf('kl_team');
		$this->assertCount(1, $queries);
		$this->assertSame(1, substr_count($queries[0], "'1'"));
		$this->assertSame($players[0]->team->name, $players[2]->team->name);
	}

	public function test_criteria_with_ordering_or_limit_runs_one_query()
	{
		$ordered = new TActiveRecordCriteria();
		$ordered->OrdersBy['name'] = 'desc';
		$teams = KlTeam::finder()->withPlayers($ordered)->findAll();
		$this->assertCount(1, $this->queriesOf('kl_player'));
		$this->assertSame('third of team 1', $teams[0]->players[0]->name);

		$this->sql = [];
		$limited = new TActiveRecordCriteria();
		$limited->setLimit(5);
		KlTeam::finder()->withPlayers($limited)->findAll();
		$this->assertCount(1, $this->queriesOf('kl_player'));
	}
}
