<?php

use Prado\Data\ActiveRecord\Migrations\TMigration;

/** Fixture of MigrationTestCase: writes a row and then fails on a duplicate key. */
class m20270101_000003_fail_mig_probe extends TMigration
{
	public static bool $fail = true;

	public function up(): void
	{
		$this->execute('INSERT INTO mig_probe (probe_id, name) VALUES (3, \'third\')');
		if (self::$fail) {
			$this->execute('INSERT INTO mig_probe (probe_id, name) VALUES (1, \'again\')');
		}
	}
}
