<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasOne;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The rel_players table: a player that belongs to a team through a nullable foreign
 * key, has one profile, and has skills through the rel_player_skills table.
 */
#[TRecordTable('rel_players')]
class RelPlayerRecord extends TActiveRecord
{
	public ?int $player_id = null;
	public ?int $team_id = null;
	public ?string $player_name = null;
	public int $is_active = 1;
	public ?int $score = null;

	#[TBelongsTo(RelTeamRecord::class, 'team_id')]
	public ?RelTeamRecord $team = null;

	#[THasOne(RelProfileRecord::class)]
	public ?RelProfileRecord $profile = null;

	/** @var RelSkillRecord[] */
	#[TManyToMany(RelSkillRecord::class, 'rel_player_skills')]
	public array $skills = [];
}
