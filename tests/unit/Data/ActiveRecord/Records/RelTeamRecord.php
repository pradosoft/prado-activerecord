<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\THasManyThrough;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The rel_teams table: a team with its players. The `players` property loads on the
 * first read; `activePlayers` declares a condition and loads through `with()`.
 */
#[TRecordTable('rel_teams')]
class RelTeamRecord extends TActiveRecord
{
	public ?int $team_id = null;
	public ?string $team_name = null;

	/** @var RelPlayerRecord[] */
	#[THasMany(RelPlayerRecord::class, 'team_id')]
	public array $players;

	/** @var RelPlayerRecord[] */
	#[THasMany(RelPlayerRecord::class, 'team_id', 'is_active = ?', [1])]
	public array $activePlayers = [];

	/** @var RelSkillRecord[] the skills of the team's players */
	#[THasManyThrough(RelSkillRecord::class, 'players.skills')]
	public array $skills;
}
