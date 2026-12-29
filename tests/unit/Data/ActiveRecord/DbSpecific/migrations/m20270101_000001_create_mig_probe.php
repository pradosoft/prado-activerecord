<?php

use Prado\Data\ActiveRecord\Migrations\TMigration;

/** Fixture of MigrationTestCase: creates the mig_probe table. */
class m20270101_000001_create_mig_probe extends TMigration
{
	public function up(): void
	{
		$this->execute('CREATE TABLE mig_probe (probe_id INTEGER NOT NULL PRIMARY KEY, name VARCHAR(20))');
	}

	public function down(): void
	{
		$this->execute('DROP TABLE mig_probe');
	}
}
