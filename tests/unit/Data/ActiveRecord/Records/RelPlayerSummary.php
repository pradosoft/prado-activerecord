<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

/**
 * The object that the relation cases read rows into.
 */
final class RelPlayerSummary
{
	public function __construct(
		public readonly string $player_name,
		public readonly ?int $score,
		public readonly bool $is_active,
		public readonly ?string $team_team_name = null
	) {
	}
}
