<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

/**
 * A PDO that connects to nothing and keeps the statements given to `exec()`.
 */
class RecordingPdo extends \PDO
{
	/** @var string[] */
	public array $statements = [];

	public function __construct()
	{
	}

	public function exec(string $statement): int|false
	{
		$this->statements[] = $statement;
		return 0;
	}
}
