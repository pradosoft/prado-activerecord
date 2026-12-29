<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use Prado\Data\TDbConnection;

/**
 * An in-memory SQLite connection that reports another driver name, so a test reads
 * the SQL the package builds for that driver. With `$recorder` set, the statements
 * the package sends through the PDO instance go to the recorder. `$commands` holds
 * the SQL of every command, also of one that SQLite rejects.
 */
class DriverNameConnection extends TDbConnection
{
	public ?RecordingPdo $recorder = null;
	/** @var string[] */
	public array $commands = [];

	public function __construct(private string $_driver)
	{
		parent::__construct('sqlite::memory:');
	}

	public function getDriverName()
	{
		return $this->_driver;
	}

	public function getPdoInstance()
	{
		return $this->recorder ?? parent::getPdoInstance();
	}

	public function createCommand($sql)
	{
		$this->commands[] = (string) $sql;
		return parent::createCommand($sql);
	}
}
