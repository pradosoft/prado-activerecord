<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\ActiveRecord\TActiveRecordSession;
use Prado\Data\TDbConnection;
use PHPUnit\Framework\TestCase;

abstract class SsRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE ss_team (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20) NOT NULL, deleted integer);
		CREATE TABLE ss_player (id integer PRIMARY KEY AUTOINCREMENT, team_id integer REFERENCES ss_team(id), name varchar(20) NOT NULL, score integer);
		CREATE TABLE ss_skill (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20) NOT NULL);
		CREATE TABLE ss_player_skill (player_id integer NOT NULL REFERENCES ss_player(id), skill_id integer NOT NULL REFERENCES ss_skill(id), PRIMARY KEY (player_id, skill_id));
		CREATE TABLE ss_log (message varchar(20));
		INSERT INTO ss_team VALUES (1, 'reds', NULL);
		INSERT INTO ss_team VALUES (2, 'blues', NULL);
		INSERT INTO ss_player VALUES (1, 1, 'ann', 10);
		INSERT INTO ss_player VALUES (2, 1, 'ben', 20);
		INSERT INTO ss_player VALUES (3, 2, 'cat', 30);
		INSERT INTO ss_skill VALUES (1, 'pass');
		INSERT INTO ss_player_skill VALUES (1, 1);
		INSERT INTO ss_player_skill VALUES (2, 1);
		INSERT INTO ss_log VALUES ('one');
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

#[TRecordTable('ss_team')]
class SsTeam extends SsRecord
{
	public ?int $id = null;
	public ?string $name = null;

	#[TRecordDeletedAt]
	public ?int $deleted = null;

	/** @var SsPlayer[] */
	#[THasMany(SsPlayer::class, 'team_id')]
	public array $players;
}

#[TRecordTable('ss_player')]
class SsPlayer extends SsRecord
{
	public ?int $id = null;
	public ?int $team_id = null;
	public ?string $name = null;
	public ?int $score = null;

	#[TBelongsTo(SsTeam::class, 'team_id')]
	public ?SsTeam $team;

	/** @var SsSkill[] */
	#[TManyToMany(SsSkill::class, 'ss_player_skill')]
	public array $skills;

	/** @var int the number of times OnLoaded was raised. */
	public static int $loaded = 0;

	public function onLoaded($param)
	{
		self::$loaded++;
		parent::onLoaded($param);
	}
}

#[TRecordTable('ss_skill')]
class SsSkill extends SsRecord
{
	public ?int $id = null;
	public ?string $name = null;
}

/** A table without a primary key. */
#[TRecordTable('ss_log')]
class SsLog extends SsRecord
{
	public ?string $message = null;
}

/**
 * Covers TActiveRecordSession and TActiveRecord::session() over an in-memory SQLite
 * database: one object per row across finders, queries, and relations, the refresh
 * of an unmodified record, the records a write adds and a delete drops, and the
 * weak references of the session.
 */
class TActiveRecordSessionTest extends TestCase
{
	protected function setUp(): void
	{
		SsRecord::resetDatabase();
		SsPlayer::$loaded = 0;
		TActiveRecordManager::getInstance()->setSession(null);
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->setSession(null);
		SsRecord::closeDatabase();
	}

	public function testWithoutASession_everyReadBuildsANewObject()
	{
		$this->assertNull(TActiveRecordManager::getInstance()->getSession());
		$this->assertNotSame(SsPlayer::finder()->findByPk(1), SsPlayer::finder()->findByPk(1));
	}

	public function testSession_givesOneObjectPerRowAcrossFindersAndQueries()
	{
		$result = TActiveRecord::session(function (TActiveRecordSession $session) {
			$this->assertSame($session, TActiveRecordManager::getInstance()->getSession());
			$ann = SsPlayer::finder()->findByPk(1);

			$this->assertSame($ann, SsPlayer::finder()->findByPk(1));
			$this->assertSame($ann, SsPlayer::finder()->find('name = ?', 'ann'));
			$this->assertSame($ann, SsPlayer::finder()->findAll()[0]);
			$this->assertSame($ann, SsPlayer::query()->where('name', 'ann')->one());
			$this->assertSame($ann, SsPlayer::query()->join('team')->where('team.name', 'reds')->orderBy('id')->all()[0]);
			$this->assertSame($ann, iterator_to_array(SsPlayer::query()->limit(1)->stream())[0]);
			$this->assertSame($ann, SsPlayer::finder()->findAllBySql('SELECT * FROM ss_player WHERE id = 1')[0]);
			$this->assertNotSame($ann, SsPlayer::finder()->findByPk(2));
			$this->assertTrue($session->contains($ann));
			$this->assertSame($ann, $session->get(SsPlayer::finder(), 1));
			$this->assertNull($session->get(SsPlayer::finder(), 99));
			$this->assertNull($session->get(SsTeam::finder(), 1));
			return 'done';
		});

		$this->assertSame('done', $result);
		$this->assertNull(TActiveRecordManager::getInstance()->getSession());
	}

	public function testSession_relationsShareTheObjects()
	{
		TActiveRecord::session(function () {
			$players = SsPlayer::query()->orderBy('id')->with('team', 'skills')->all();
			$reds = SsTeam::finder()->findByPk(1);

			$this->assertSame($reds, $players[0]->team);
			$this->assertSame($players[0]->team, $players[1]->team);
			$this->assertSame($players[0]->skills[0], $players[1]->skills[0], 'Many-to-many records are shared.');
			$this->assertSame($players[0], $reds->players[0]);
			$this->assertSame($players[1], $reds->players()->where('name', 'ben')->one());
			$this->assertSame($players[2]->team, SsTeam::query()->where('name', 'blues')->one());
		});
	}

	public function testSession_onLoadedIsRaisedOncePerObject()
	{
		TActiveRecord::session(function () {
			$first = SsPlayer::finder()->findAll();
			$this->assertSame(3, SsPlayer::$loaded);
			$again = SsPlayer::finder()->findAll();
			$this->assertSame(3, SsPlayer::$loaded);
			$this->assertSame($first, $again);
		});
	}

	public function testSession_unmodifiedRecordTakesTheValuesOfANewRead()
	{
		TActiveRecord::session(function () {
			$ann = SsPlayer::finder()->findByPk(1);
			SsRecord::connection()->getPdoInstance()->exec("UPDATE ss_player SET score = 99, name = 'anna' WHERE id = 1");

			$this->assertSame($ann, SsPlayer::finder()->findByPk(1));
			$this->assertSame(99, $ann->score);
			$this->assertSame('anna', $ann->name);
			$this->assertFalse($ann->getIsModified());

			SsRecord::connection()->getPdoInstance()->exec('UPDATE ss_player SET score = NULL WHERE id = 1');
			SsPlayer::finder()->findByPk(1);
			$this->assertNull($ann->score);
		});
	}

	public function testSession_modifiedRecordKeepsItsValues()
	{
		TActiveRecord::session(function () {
			$ann = SsPlayer::finder()->findByPk(1);
			$ann->score = 55;
			SsRecord::connection()->getPdoInstance()->exec("UPDATE ss_player SET score = 99, name = 'anna' WHERE id = 1");

			$this->assertSame($ann, SsPlayer::query()->where('id', 1)->one());
			$this->assertSame(55, $ann->score);
			$this->assertSame('ann', $ann->name);
			$this->assertSame(['score'], $ann->getModifiedPropertyNames());

			$this->assertTrue($ann->save());
			$this->assertSame('anna', SsPlayer::finder()->findByPk(1)->name, 'A saved record is unmodified and reads the row again.');
			$this->assertSame(55, $ann->score);
		});
	}

	public function testSession_keepsTheLoadedRelationsOfAKeptRecord()
	{
		TActiveRecord::session(function () {
			$reds = SsTeam::query()->where('id', 1)->with('players')->one();
			$players = $reds->players;

			$this->assertSame($reds, SsTeam::finder()->findByPk(1));
			$this->assertTrue($reds->getIsRelationLoaded('players'));
			$this->assertSame($players, $reds->players);
		});
	}

	public function testSession_savedRecordIsKeptAndADeletedOneIsDropped()
	{
		TActiveRecord::session(function (TActiveRecordSession $session) {
			$dan = new SsPlayer(['name' => 'dan', 'team_id' => 2]);
			$this->assertFalse($session->contains($dan));
			$dan->save();
			$this->assertTrue($session->contains($dan));
			$this->assertSame($dan, SsPlayer::finder()->findByPk($dan->id));
			$this->assertSame($dan, SsPlayer::query()->where('name', 'dan')->one());

			$id = $dan->id;
			$dan->id = 40;
			$dan->save();
			$this->assertSame($dan, SsPlayer::finder()->findByPk(40), 'A changed key moves the record.');
			$this->assertNull($session->get(SsPlayer::finder(), $id));

			$this->assertTrue($dan->delete());
			$this->assertFalse($session->contains($dan));
			$this->assertNull($session->get(SsPlayer::finder(), 40));

			$upsert = new SsPlayer(['id' => 50, 'name' => 'eve']);
			$upsert->upsert();
			$this->assertSame($upsert, SsPlayer::finder()->findByPk(50));
		});
	}

	public function testSession_softDeletedRecordStaysAndForceDeleteDropsIt()
	{
		TActiveRecord::session(function (TActiveRecordSession $session) {
			$blues = SsTeam::finder()->findByPk(2);
			$blues->delete();
			$this->assertTrue($session->contains($blues));
			$this->assertSame($blues, SsTeam::query()->withDeleted()->where('id', 2)->one());

			SsRecord::connection()->getPdoInstance()->exec('DELETE FROM ss_player WHERE team_id = 2');
			$blues->forceDelete();
			$this->assertFalse($session->contains($blues));
		});
	}

	public function testSession_recordsWithoutAPrimaryKeyAreNotKept()
	{
		TActiveRecord::session(function (TActiveRecordSession $session) {
			$log = SsLog::finder()->find('1=1');
			$this->assertSame('one', $log->message);
			$this->assertFalse($session->contains($log));
			$this->assertNotSame($log, SsLog::finder()->find('1=1'));
			$this->assertSame(0, $session->getCount());
		});
	}

	public function testSession_holdsWeakReferences()
	{
		TActiveRecord::session(function (TActiveRecordSession $session) {
			$ann = SsPlayer::finder()->findByPk(1);
			$id = spl_object_id($ann);
			$this->assertSame(1, $session->getCount());

			unset($ann);
			gc_collect_cycles();
			$this->assertSame(0, $session->getCount());
			$this->assertNull($session->get(SsPlayer::finder(), 1));
			$this->assertSame(1, SsPlayer::$loaded);
			$this->assertInstanceOf(SsPlayer::class, SsPlayer::finder()->findByPk(1));
			$this->assertSame(2, SsPlayer::$loaded, 'The row builds a new object.');
		});
	}

	public function testSession_clearAndRemoveForgetRecords()
	{
		TActiveRecord::session(function (TActiveRecordSession $session) {
			$ann = SsPlayer::finder()->findByPk(1);
			$ben = SsPlayer::finder()->findByPk(2);
			$session->remove($ann);
			$this->assertNotSame($ann, SsPlayer::finder()->findByPk(1));
			$this->assertSame($ben, SsPlayer::finder()->findByPk(2));

			$session->clear();
			$this->assertSame(0, $session->getCount());
			$this->assertNotSame($ben, SsPlayer::finder()->findByPk(2));
		});
	}

	public function testSession_nestedCallUsesTheOuterSessionAndAnExceptionRemovesIt()
	{
		TActiveRecord::session(function (TActiveRecordSession $outer) {
			$ann = SsPlayer::finder()->findByPk(1);
			TActiveRecord::session(function (TActiveRecordSession $inner) use ($outer, $ann) {
				$this->assertSame($outer, $inner);
				$this->assertSame($ann, SsPlayer::finder()->findByPk(1));
			});
			$this->assertSame($outer, TActiveRecordManager::getInstance()->getSession());
		});

		try {
			TActiveRecord::session(function () {
				throw new \RuntimeException('stop');
			});
		} catch (\RuntimeException) {
		}
		$this->assertNull(TActiveRecordManager::getInstance()->getSession());
	}

	public function testManagerSession_servesUntilItIsRemoved()
	{
		$manager = TActiveRecordManager::getInstance();
		$session = new TActiveRecordSession();
		$manager->setSession($session);

		$ann = SsPlayer::finder()->findByPk(1);
		$this->assertSame($ann, SsPlayer::finder()->findByPk(1));
		TActiveRecord::session(fn ($inner) => $this->assertSame($session, $inner));
		$this->assertSame($session, $manager->getSession(), 'session() leaves a session it did not create.');

		$manager->setSession(null);
		$this->assertNotSame($ann, SsPlayer::finder()->findByPk(1));
	}

	public function testSession_keyNamesTheClassAndTheKeyValues()
	{
		TActiveRecord::session(function (TActiveRecordSession $session) {
			$team = SsTeam::finder()->findByPk(1);
			$player = SsPlayer::finder()->findByPk(1);

			$this->assertNotSame($team, $player);
			$this->assertSame($team, $session->get(SsTeam::finder(), 1));
			$this->assertSame($player, $session->get(SsPlayer::finder(), '1'));
			$this->assertSame($player, $session->get(SsPlayer::finder(), ['id' => 1]));
			$this->assertNull($session->get(SsPlayer::finder(), 3));
			$this->assertNull($session->get(SsPlayer::finder(), [1, 1]));
			$this->assertSame(2, $session->getCount());
		});
	}

	/**
	 * Keeps records under distinct keys through the session's own method, without a database.
	 * @param int $live the number of records the test holds on to.
	 * @param int $total the number of records kept, the held ones first.
	 * @return int the number of references the session holds afterwards.
	 */
	private function referencesAfter(int $live, int $total): int
	{
		$session = new TActiveRecordSession();
		$keep = new \ReflectionMethod($session, 'keep');
		$held = [];
		for ($i = 1; $i <= $total; $i++) {
			$record = new SsLog();
			if ($i <= $live) {
				$held[] = $record;
			}
			$keep->invoke($session, $record, 'key' . $i);
			unset($record);
		}
		$this->assertSame($live, $session->getCount());
		return count(\Prado\Test\Unit\PradoUnit::getProp($session, '_records'));
	}

	public function testSession_dropsTheReferencesOfFreedRecordsOnceTheyOutnumberTheLiveOnes()
	{
		$this->assertSame(10, $this->referencesAfter(0, 10), 'Fewer than 1024 references are kept as they are.');
	}

	public function testSession_dropsFreedReferencesAtTheThousandTwentyFifthRecord()
	{
		$this->assertSame(1024, $this->referencesAfter(0, 1024));
	}

	public function testSession_keepsOnlyTheNewReferenceAfterTheDrop()
	{
		$this->assertSame(1, $this->referencesAfter(0, 1025));
	}

	public function testSession_dropKeepsTheLiveRecords()
	{
		$this->assertSame(401, $this->referencesAfter(400, 1025));
	}

	public function testSession_noDropWhileTheLiveRecordsAreMoreThanHalf()
	{
		$this->assertSame(1025, $this->referencesAfter(600, 1025));
	}
}
