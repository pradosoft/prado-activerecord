<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The rel_player_skills table: one row per skill of a player. The relation tests
 * write its rows through this class.
 */
#[TRecordTable('rel_player_skills')]
class RelPlayerSkillRecord extends TActiveRecord
{
	public ?int $player_id = null;
	public ?int $skill_id = null;
}
