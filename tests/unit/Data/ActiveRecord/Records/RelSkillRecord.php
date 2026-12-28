<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The rel_skills table: a skill, with the players that have it through the
 * rel_player_skills table.
 */
#[TRecordTable('rel_skills')]
class RelSkillRecord extends TActiveRecord
{
	public ?int $skill_id = null;
	public ?string $skill_name = null;

	/** @var RelPlayerRecord[] */
	#[TManyToMany(RelPlayerRecord::class, 'rel_player_skills')]
	public array $players = [];
}
