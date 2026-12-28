<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The rel_profiles table: the profile of one player, keyed by the player.
 */
#[TRecordTable('rel_profiles')]
class RelProfileRecord extends TActiveRecord
{
	public ?int $player_id = null;
	public ?string $bio = null;
}
