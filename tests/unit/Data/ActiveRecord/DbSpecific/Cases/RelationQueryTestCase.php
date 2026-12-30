<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecordLazyLoading;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\ActiveRecord\TActiveRecordQuery;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\RelPlayerRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\RelPlayerSkillRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\RelPlayerSummary;
use Prado\Test\Unit\Data\ActiveRecord\Records\RelProfileRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\RelSkillRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\RelTeamRecord;

/**
 * Covers relations on a server, with the foreign keys read from the table metadata:
 * lazy loading, `with<Relation>()` on a finder, `with()` on a query with nested paths
 * and a refined related query, and relations as queries for the four relation types.
 * Each test writes the rows of the five rel_ tables and removes them.
 *
 * | Team | Players (score, active) | Skills |
 * |---|---|---|
 * | 1 reds | 1 ann (10, yes), 2 ben (20, no) | ann: pass, shoot |
 * | 2 blues | 3 cat (30, yes) | cat: shoot |
 * | 3 greens | none | |
 * | none | 4 dan (null, yes) | none |
 *
 * Player 1 has a profile. Skill 3, tackle, has no player.
 */
abstract class RelationQueryTestCase extends ActiveRecordDbTestCase
{
	/** @var string[] the SQL of the commands created since {@see recordSql()}. */
	private array $sql = [];
	private $handler;

	protected function getTestTables(): array
	{
		return ['rel_teams', 'rel_players', 'rel_profiles', 'rel_skills', 'rel_player_skills'];
	}

	protected function getRecordClasses(): array
	{
		return [RelTeamRecord::class, RelPlayerRecord::class, RelProfileRecord::class, RelSkillRecord::class, RelPlayerSkillRecord::class];
	}

	protected function setUp(): void
	{
		$this->requireFeature('foreign_key_metadata', 'The driver metadata does not report the table and columns a foreign key references.');
		parent::setUp();
		$this->removeRows();
		foreach ([1 => 'reds', 2 => 'blues', 3 => 'greens'] as $id => $name) {
			$this->insert(new RelTeamRecord(), ['team_id' => $id, 'team_name' => $name]);
		}
		foreach ([[1, 1, 'ann', 1, 10], [2, 1, 'ben', 0, 20], [3, 2, 'cat', 1, 30], [4, null, 'dan', 1, null]] as [$id, $team, $name, $active, $score]) {
			$this->insert(new RelPlayerRecord(), ['player_id' => $id, 'team_id' => $team, 'player_name' => $name, 'is_active' => $active, 'score' => $score]);
		}
		$this->insert(new RelProfileRecord(), ['player_id' => 1, 'bio' => 'captain']);
		foreach ([1 => 'pass', 2 => 'shoot', 3 => 'tackle'] as $id => $name) {
			$this->insert(new RelSkillRecord(), ['skill_id' => $id, 'skill_name' => $name]);
		}
		foreach ([[1, 1], [1, 2], [3, 2]] as [$player, $skill]) {
			$this->insert(new RelPlayerSkillRecord(), ['player_id' => $player, 'skill_id' => $skill]);
		}
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->setLazyLoading(TActiveRecordLazyLoading::Batch);
		if ($this->handler !== null) {
			TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
			$this->handler = null;
		}
		if (static::$connection !== null && !in_array('foreign_key_metadata', $this->getUnsupportedFeatures(), true)) {
			$this->removeRows();
		}
		parent::tearDown();
	}

	private function insert($record, array $values): void
	{
		foreach ($values as $name => $value) {
			if ($value !== null) {
				$record->$name = $value;
			}
		}
		$this->assertTrue((bool) $record->save());
	}

	/** Deletes the rows of the five tables, the referencing tables first. */
	private function removeRows(): void
	{
		RelPlayerSkillRecord::query()->where('player_id', '>', 0)->delete();
		RelProfileRecord::query()->where('player_id', '>', 0)->delete();
		RelPlayerRecord::query()->where('player_id', '>', 0)->delete();
		RelSkillRecord::query()->where('skill_id', '>', 0)->delete();
		RelTeamRecord::query()->where('team_id', '>', 0)->delete();
	}

	private function recordSql(): void
	{
		$this->sql = [];
		if ($this->handler === null) {
			$this->handler = function ($sender, $param) {
				$this->sql[] = $param->getCommand()->getText();
			};
			TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
		}
	}

	/** @return string[] the values of one property, sorted. */
	private function sorted(iterable $records, string $property): array
	{
		$values = [];
		foreach ($records as $record) {
			$values[] = $record->$property;
		}
		sort($values);
		return $values;
	}

	/** @return RelTeamRecord[] team_id => team */
	private function byTeam(array $teams): array
	{
		$result = [];
		foreach ($teams as $team) {
			$result[$team->team_id] = $team;
		}
		return $result;
	}

	public function test_lazy_read_loads_a_has_many_relation()
	{
		$team = RelTeamRecord::finder()->findByPk(1);

		$this->assertSame(['ann', 'ben'], $this->sorted($team->players, 'player_name'));
		$this->assertContainsOnlyInstancesOf(RelPlayerRecord::class, $team->players);
		$this->assertSame([], RelTeamRecord::finder()->findByPk(3)->players);
	}

	public function test_lazy_read_loads_the_relation_for_the_whole_result()
	{
		$teams = $this->byTeam(RelTeamRecord::finder()->findAll());
		$this->assertCount(3, $teams);
		$this->recordSql();

		$this->assertSame(['cat'], $this->sorted($teams[2]->players, 'player_name'));

		$this->assertCount(1, $this->sql);
		$this->assertTrue($teams[1]->getIsRelationLoaded('players'));
		$this->assertSame(['ann', 'ben'], $this->sorted($teams[1]->players, 'player_name'));
		$this->assertSame([], $teams[3]->players);
		$this->assertCount(1, $this->sql);
	}

	public function test_lazy_loading_modes()
	{
		$manager = TActiveRecordManager::getInstance();

		$manager->setLazyLoading(TActiveRecordLazyLoading::Single);
		$teams = $this->byTeam(RelTeamRecord::finder()->findAll());
		$this->recordSql();
		$this->assertSame(['ann', 'ben'], $this->sorted($teams[1]->players, 'player_name'));
		$this->assertFalse($teams[2]->getIsRelationLoaded('players'));
		$this->assertSame(['cat'], $this->sorted($teams[2]->players, 'player_name'));
		$this->assertCount(2, $this->sql);

		$manager->setLazyLoading(TActiveRecordLazyLoading::Exception);
		$this->assertSame(['ann', 'ben'], $this->sorted(RelTeamRecord::finder()->findByPk(1)->players, 'player_name'));
		$teams = RelTeamRecord::finder()->findAll();
		try {
			$teams[0]->players;
			$this->fail('The lazy read of a record of a result throws.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_lazy_load_guard', $e->getErrorCode());
		}
	}

	public function test_finder_with_loads_has_many_for_every_result()
	{
		$this->recordSql();
		$teams = $this->byTeam(RelTeamRecord::finder()->withPlayers()->findAll());

		$this->assertCount(2, $this->sql);
		$this->assertCount(3, $teams);
		$this->assertSame(['ann', 'ben'], $this->sorted($teams[1]->players, 'player_name'));
		$this->assertSame(['cat'], $this->sorted($teams[2]->players, 'player_name'));
		$this->assertSame([], $teams[3]->players);
	}

	public function test_finder_with_loads_belongs_to_has_one_and_many_to_many()
	{
		$players = [];
		foreach (RelPlayerRecord::finder()->withTeam()->withProfile()->withSkills()->findAll() as $player) {
			$players[$player->player_id] = $player;
		}

		$this->assertCount(4, $players);
		$this->assertSame('reds', $players[1]->team->team_name);
		$this->assertSame('reds', $players[2]->team->team_name);
		$this->assertSame('blues', $players[3]->team->team_name);
		$this->assertNull($players[4]->team);
		$this->assertSame('captain', $players[1]->profile->bio);
		$this->assertNull($players[2]->profile);
		$this->assertSame(['pass', 'shoot'], $this->sorted($players[1]->skills, 'skill_name'));
		$this->assertSame([], $players[2]->skills);
		$this->assertSame(['shoot'], $this->sorted($players[3]->skills, 'skill_name'));
		$this->assertSame([], $players[4]->skills);
	}

	public function test_many_to_many_loads_from_both_sides()
	{
		$skills = [];
		foreach (RelSkillRecord::finder()->withPlayers()->findAll() as $skill) {
			$skills[$skill->skill_id] = $skill;
		}

		$this->assertSame(['ann'], $this->sorted($skills[1]->players, 'player_name'));
		$this->assertSame(['ann', 'cat'], $this->sorted($skills[2]->players, 'player_name'));
		$this->assertSame([], $skills[3]->players);
	}

	public function test_query_with_loads_each_relation_with_one_query()
	{
		$this->recordSql();
		$teams = RelTeamRecord::query()->orderBy('team_id')->with('players')->all();

		$this->assertCount(2, $this->sql);
		$this->assertSame([1, 2, 3], array_map(fn ($team) => $team->team_id, $teams));
		$this->assertSame(['ann', 'ben'], $this->sorted($teams[0]->players, 'player_name'));
		$this->assertSame(['cat'], $this->sorted($teams[1]->players, 'player_name'));
		$this->assertSame([], $teams[2]->players);

		$player = RelPlayerRecord::query()->where('player_id', 1)->with('team', 'profile', 'skills')->one();
		$this->assertSame('reds', $player->team->team_name);
		$this->assertSame('captain', $player->profile->bio);
		$this->assertSame(['pass', 'shoot'], $this->sorted($player->skills, 'skill_name'));
	}

	public function test_query_with_follows_a_nested_path()
	{
		$this->recordSql();
		$teams = RelTeamRecord::query()->orderBy('team_id')->with('players.skills')->all();

		$this->assertCount(3, $this->sql);
		$skills = [];
		foreach ($teams[0]->players as $player) {
			$skills[$player->player_name] = $this->sorted($player->skills, 'skill_name');
		}
		$this->assertSame(['pass', 'shoot'], $skills['ann']);
		$this->assertSame([], $skills['ben']);
		$this->assertSame(['shoot'], $this->sorted($teams[1]->players[0]->skills, 'skill_name'));

		$player = RelPlayerRecord::query()->where('player_id', 3)->with('team.players')->one();
		$this->assertSame(['cat'], $this->sorted($player->team->players, 'player_name'));
	}

	public function test_query_with_refines_the_related_query()
	{
		$teams = RelTeamRecord::query()->orderBy('team_id')->with([
			'players' => fn (TActiveRecordQuery $q) => $q->where('score', '>', 10)->orderBy('player_name', 'desc'),
			'activePlayers' => fn (TActiveRecordQuery $q) => $q->where('player_name', '<>', 'ann'),
		])->all();

		$this->assertSame(['ben'], $this->sorted($teams[0]->players, 'player_name'));
		$this->assertSame(['cat'], $this->sorted($teams[1]->players, 'player_name'));
		$this->assertSame([], $teams[0]->activePlayers);
		$this->assertSame(['cat'], $this->sorted($teams[1]->activePlayers, 'player_name'));
	}

	public function test_declared_condition_applies_to_eager_loading_and_to_the_query()
	{
		$teams = RelTeamRecord::query()->orderBy('team_id')->with('activePlayers')->all();
		$this->assertSame(['ann'], $this->sorted($teams[0]->activePlayers, 'player_name'));

		$team = RelTeamRecord::finder()->findByPk(1);
		$this->assertSame(['ann'], $this->sorted($team->activePlayers()->all(), 'player_name'));
		$this->assertSame(1, $team->activePlayers()->count());
		$this->assertFalse($team->activePlayers()->where('player_name', 'ben')->exists());
	}

	public function test_has_many_as_a_query()
	{
		$team = RelTeamRecord::finder()->findByPk(1);

		$this->assertSame(['ben', 'ann'], array_map(fn ($p) => $p->player_name, $team->players()->orderBy('player_name', 'desc')->all()));
		$this->assertSame(['ben'], $this->sorted($team->players()->where('is_active', 0)->all(), 'player_name'));
		$this->assertSame('ben', $team->players()->orderBy('score', 'desc')->limit(1)->one()->player_name);
		$this->assertSame(2, $team->getRelationQuery('players')->count());
		$this->assertEquals(30, $team->players()->sum('score'));
		$this->assertSame(0, RelTeamRecord::finder()->findByPk(3)->players()->count());
		$this->assertSame([], (new RelTeamRecord())->players()->all());
	}

	public function test_belongs_to_and_has_one_as_queries()
	{
		$ann = RelPlayerRecord::finder()->findByPk(1);
		$dan = RelPlayerRecord::finder()->findByPk(4);

		$this->assertSame('reds', $ann->team()->one()->team_name);
		$this->assertSame('captain', $ann->profile()->one()->bio);
		$this->assertTrue($ann->team()->where('team_name', 'reds')->exists());
		$this->assertFalse($ann->team()->where('team_name', 'blues')->exists());
		$this->assertNull($dan->team()->one());
		$this->assertSame(0, $dan->team()->count());
		$this->assertNull($dan->profile()->one());
	}

	public function test_many_to_many_as_a_query()
	{
		$ann = RelPlayerRecord::finder()->findByPk(1);

		$this->assertSame(['shoot', 'pass'], array_map(fn ($s) => $s->skill_name, $ann->skills()->orderBy('skill_name', 'desc')->all()));
		$this->assertSame(['shoot'], $this->sorted($ann->skills()->where('skill_name', 'LIKE', 's%')->all(), 'skill_name'));
		$this->assertSame('pass', $ann->skills()->orderBy('skill_name')->limit(1)->one()->skill_name);
		$this->assertSame(['shoot'], array_map(fn ($s) => $s->skill_name, $ann->skills()->orderBy('skill_name')->limit(1)->offset(1)->all()));
		$this->assertSame(2, $ann->skills()->count());
		$this->assertSame(0, RelPlayerRecord::finder()->findByPk(2)->skills()->count());

		$shoot = RelSkillRecord::finder()->findByPk(2);
		$this->assertSame(['ann', 'cat'], $this->sorted($shoot->players()->all(), 'player_name'));
		$this->assertSame(['cat'], $this->sorted($shoot->players()->where('score', '>', 10)->all(), 'player_name'));
	}

	public function test_link_and_unlink_write_the_association_table()
	{
		$ben = RelPlayerRecord::finder()->findByPk(2);

		$this->assertSame(2, $ben->linkRelation('skills', [RelSkillRecord::finder()->findByPk(1), 3]));
		$this->assertSame(0, $ben->linkRelation('skills', 3));
		$this->assertSame(['pass', 'tackle'], $this->sorted($ben->skills()->all(), 'skill_name'));
		$this->assertSame(['ann', 'ben'], $this->sorted(RelSkillRecord::finder()->findByPk(1)->players()->all(), 'player_name'));

		$this->assertSame(1, $ben->unlinkRelation('skills', 1));
		$this->assertSame(['tackle'], $this->sorted($ben->skills()->all(), 'skill_name'));
		$this->assertSame(1, $ben->unlinkRelation('skills'));
		$this->assertSame(0, $ben->skills()->count());
		$this->assertSame(2, RelPlayerRecord::finder()->findByPk(1)->skills()->count());
		$this->assertSame(3, RelSkillRecord::query()->count());
	}

	public function test_sync_matches_the_association_rows_to_a_list()
	{
		$ann = RelPlayerRecord::finder()->findByPk(1);

		$result = $ann->syncRelation('skills', [2, RelSkillRecord::finder()->findByPk(3)]);

		$this->assertEquals(['linked' => [['skill_id' => 3]], 'unlinked' => [['skill_id' => 1]]], $result);
		$this->assertSame(['shoot', 'tackle'], $this->sorted($ann->skills()->all(), 'skill_name'));
		$this->assertSame(['shoot'], $this->sorted(RelPlayerRecord::finder()->findByPk(3)->skills()->all(), 'skill_name'));
		$this->assertEquals(['linked' => [], 'unlinked' => []], $ann->syncRelation('skills', [3, 2]));

		$result = $ann->syncRelation('skills', []);
		$this->assertCount(2, $result['unlinked']);
		$this->assertSame(0, $ann->skills()->count());
	}

	public function test_save_with_writes_the_related_records()
	{
		$team = new RelTeamRecord(['team_id' => 9, 'team_name' => 'golds']);
		$eve = new RelPlayerRecord(['player_id' => 9, 'player_name' => 'eve', 'score' => 5]);
		$eve->profile = new RelProfileRecord(['bio' => 'rookie']);
		$eve->skills = [RelSkillRecord::finder()->findByPk(1), new RelSkillRecord(['skill_id' => 9, 'skill_name' => 'dribble'])];
		$team->players = [$eve];

		$this->assertTrue($team->saveWith('players'));
		$this->assertEquals(9, $eve->team_id);
		$this->assertSame(['eve'], $this->sorted(RelTeamRecord::finder()->findByPk(9)->players()->all(), 'player_name'));
		$this->assertNull($eve->profile()->one(), 'The player states no cascade.');

		$this->assertTrue($eve->saveWith('profile', 'skills'));
		$this->assertSame('rookie', RelPlayerRecord::finder()->findByPk(9)->profile()->one()->bio);
		$this->assertSame(['dribble', 'pass'], $this->sorted($eve->skills()->all(), 'skill_name'));

		$eve->player_name = 'eva';
		$eve->profile->bio = 'regular';
		$this->assertTrue($team->saveWith('players'));
		$this->assertTrue($eve->saveWith('profile'));
		$this->assertSame('eva', RelPlayerRecord::finder()->findByPk(9)->player_name);
		$this->assertSame('regular', $eve->profile()->one()->bio);

		$fay = new RelPlayerRecord(['player_id' => 10, 'player_name' => 'fay']);
		$fay->team = new RelTeamRecord(['team_id' => 10, 'team_name' => 'pinks']);
		$this->assertTrue($fay->saveWith('team'));
		$this->assertEquals(10, $fay->team_id);
		$this->assertSame('pinks', RelPlayerRecord::finder()->findByPk(10)->team()->one()->team_name);
	}

	public function test_join_filters_and_orders_by_a_related_column()
	{
		$players = RelPlayerRecord::query()->join('team')->where('team.team_name', 'reds')->orderBy('player_name', 'desc')->all();
		$this->assertSame(['ben', 'ann'], array_map(fn ($p) => $p->player_name, $players));
		$this->assertContainsOnlyInstancesOf(RelPlayerRecord::class, $players);

		$ordered = RelPlayerRecord::query()->join('team')->orderBy('team.team_name')->orderBy('player_id')->all();
		$this->assertSame(['cat', 'ann', 'ben'], array_map(fn ($p) => $p->player_name, $ordered));

		$query = RelPlayerRecord::query()->join('team')->where('team.team_name', 'reds')->orderBy('player_name', 'desc');
		$this->assertSame('ben', $query->one()->player_name);
		$this->assertSame(['ann'], array_map(fn ($p) => $p->player_name, (clone $query)->limit(1)->offset(1)->all()));
		$this->assertSame(2, $query->count());
		$this->assertTrue($query->exists());
		$this->assertEquals(30, $query->sum('score'));
	}

	public function test_left_join_distinct_and_many_to_many_join()
	{
		$this->assertSame(['dan'], $this->sorted(RelPlayerRecord::query()->leftJoin('team')->whereNull('team.team_id')->all(), 'player_name'));
		$this->assertSame(['greens'], $this->sorted(RelTeamRecord::query()->leftJoin('players')->whereNull('players.player_id')->all(), 'team_name'));
		$this->assertSame(['greens'], $this->sorted(RelTeamRecord::query()->leftJoin('activePlayers')->whereNull('activePlayers.player_id')->all(), 'team_name'));

		$this->assertCount(3, RelTeamRecord::query()->join('players')->all());
		$teams = RelTeamRecord::query()->join('players')->distinct()->orderBy('team_id')->all();
		$this->assertSame(['reds', 'blues'], array_map(fn ($t) => $t->team_name, $teams));
		$this->assertSame(2, RelTeamRecord::query()->join('players')->distinct()->count());

		$shooters = RelPlayerRecord::query()->join('skills')->where('skills.skill_name', 'shoot')->orderBy('player_id')->all();
		$this->assertSame(['ann', 'cat'], array_map(fn ($p) => $p->player_name, $shooters));
		$this->assertSame(['ben', 'dan'], $this->sorted(RelPlayerRecord::query()->leftJoin('skills')->whereNull('skills.skill_id')->all(), 'player_name'));
	}

	public function test_group_by_over_a_join()
	{
		$query = RelTeamRecord::query()
			->leftJoin('players')
			->select('team_name')
			->selectAggregate('COUNT', 'players.player_id', 'players')
			->selectAggregate('MAX', 'players.score', 'best')
			->groupBy('team_name')
			->orderBy('team_name');

		$this->assertEquals(
			[
				['team_name' => 'blues', 'players' => 1, 'best' => 30],
				['team_name' => 'greens', 'players' => 0, 'best' => null],
				['team_name' => 'reds', 'players' => 2, 'best' => 20],
			],
			$query->rows()
		);
		$this->assertSame(3, $query->count());
		$busy = (clone $query)->havingAggregate('COUNT', 'players.player_id', '>=', 2);
		$this->assertEquals([['team_name' => 'reds', 'players' => 2, 'best' => 20]], $busy->rows());

		$rows = RelPlayerRecord::query()->join('team')->select('player_name', 'team.team_name')->orderBy('player_id')->limit(2)->rows();
		$this->assertSame([['player_name' => 'ann', 'team.team_name' => 'reds'], ['player_name' => 'ben', 'team.team_name' => 'reds']], $rows);
	}

	public function test_with_count_counts_the_related_rows_of_every_record()
	{
		$this->recordSql();
		$teams = RelTeamRecord::query()->orderBy('team_id')->withCount('players', 'activePlayers')->all();

		$this->assertCount(3, $this->sql);
		$this->assertSame([2, 1, 0], array_map(fn ($team) => $team->getRelationCount('players'), $teams));
		$this->assertSame([1, 1, 0], array_map(fn ($team) => $team->getRelationCount('activePlayers'), $teams));

		$players = RelPlayerRecord::query()->orderBy('player_id')->withCount('skills', 'team', 'profile')->all();
		$this->assertSame([2, 0, 1, 0], array_map(fn ($player) => $player->getRelationCount('skills'), $players));
		$this->assertSame([1, 1, 1, 0], array_map(fn ($player) => $player->getRelationCount('team'), $players));
		$this->assertSame([1, 0, 0, 0], array_map(fn ($player) => $player->getRelationCount('profile'), $players));

		$best = RelTeamRecord::query()->orderBy('team_id')->withCount(['players' => fn ($query) => $query->where('players.score', '>=', 20)])->all();
		$this->assertSame([1, 1, 0], array_map(fn ($team) => $team->getRelationCount('players'), $best));
	}

	public function test_has_many_through_reads_the_records_at_the_end_of_a_path()
	{
		$teams = RelTeamRecord::query()->orderBy('team_id')->all();
		$this->recordSql();

		$this->assertSame(['pass', 'shoot'], $this->sorted($teams[0]->skills, 'skill_name'));
		$this->assertSame(['shoot'], $this->sorted($teams[1]->skills, 'skill_name'));
		$this->assertSame([], $teams[2]->skills);
		$this->assertCount(2, $this->sql);

		$eager = RelTeamRecord::query()->where('team_id', 1)->with('skills')->one();
		$this->assertSame(['pass', 'shoot'], $this->sorted($eager->skills, 'skill_name'));
	}

	public function test_join_along_a_path_reads_columns_of_each_joined_table()
	{
		$expected = [];
		foreach (RelPlayerRecord::query()->with('profile')->orderBy('player_id')->all() as $player) {
			if ($player->team_id !== null && $player->profile !== null) {
				$expected[] = $player->player_name;
			}
		}
		$this->assertNotSame([], $expected);

		$rows = RelTeamRecord::query()
			->join('players.profile')
			->select('team_name', 'players.player_name')
			->whereNotNull('players.profile.player_id')
			->orderBy('players.player_id')
			->rows();
		$this->assertSame($expected, array_column($rows, 'players.player_name'));

		$teams = RelTeamRecord::query()->join('players.profile')->distinct()->all();
		$this->assertContainsOnlyInstancesOf(RelTeamRecord::class, $teams);
		$this->assertNotSame([], $teams);
	}

	public function test_rows_into_builds_typed_objects_from_the_values_of_the_driver()
	{
		$list = RelPlayerRecord::query()
			->leftJoin('team')
			->select('player_name', 'score', 'is_active', 'team.team_name')
			->orderBy('player_id')
			->rowsInto(RelPlayerSummary::class);

		$this->assertCount(4, $list);
		$this->assertSame(['ann', 10, true, 'reds'], [$list[0]->player_name, $list[0]->score, $list[0]->is_active, $list[0]->team_team_name]);
		$this->assertSame(['ben', 20, false, 'reds'], [$list[1]->player_name, $list[1]->score, $list[1]->is_active, $list[1]->team_team_name]);
		$this->assertSame(['dan', null, true, null], [$list[3]->player_name, $list[3]->score, $list[3]->is_active, $list[3]->team_team_name]);
	}

	public function test_session_gives_one_object_per_row()
	{
		\Prado\Data\ActiveRecord\TActiveRecord::session(function ($session) {
			$players = RelPlayerRecord::query()->orderBy('player_id')->with('team', 'skills')->all();
			$reds = RelTeamRecord::finder()->findByPk(1);

			$this->assertSame($reds, $players[0]->team);
			$this->assertSame($players[0]->team, $players[1]->team);
			$this->assertSame($players[0], RelPlayerRecord::finder()->findByPk(1));
			$this->assertSame($players[0], RelPlayerRecord::query()->where('player_name', 'ann')->one());
			$this->assertSame($players[0], $this->byName($reds->players, 'player_name')['ann']);
			$this->assertSame($session->get(RelPlayerRecord::finder(), 2), $players[1]);

			$shoot = $this->byName($players[0]->skills, 'skill_name')['shoot'];
			$this->assertSame($shoot, $this->byName($players[2]->skills, 'skill_name')['shoot']);
			$this->assertSame($shoot, RelSkillRecord::query()->where('skill_name', 'shoot')->one());

			RelPlayerRecord::query()->where('player_id', 1)->update(['score' => 77]);
			RelPlayerRecord::finder()->findByPk(1);
			$this->assertSame(77, $players[0]->score, 'An unmodified record takes the values of a new read.');
		});
		$this->assertNull(\Prado\Data\ActiveRecord\TActiveRecordManager::getInstance()->getSession());
	}

	/** @return array<string, object> the records by the value of a property. */
	private function byName(array $records, string $property): array
	{
		$named = [];
		foreach ($records as $record) {
			$named[$record->$property] = $record;
		}
		return $named;
	}
}
