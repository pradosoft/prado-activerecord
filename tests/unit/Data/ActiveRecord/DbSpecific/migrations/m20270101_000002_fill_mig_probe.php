<?php

use Prado\Data\ActiveRecord\Migrations\TMigration;

/** Fixture of MigrationTestCase: writes two rows into mig_probe. */
class m20270101_000002_fill_mig_probe extends TMigration
{
	public function up(): void
	{
		$this->execute('INSERT INTO mig_probe (probe_id, name) VALUES (?, ?)', [1, 'first']);
		$this->execute('INSERT INTO mig_probe (probe_id, name) VALUES (:id, :name)', [':id' => 2, ':name' => 'second']);
	}

	public function down(): void
	{
		$this->execute('DELETE FROM mig_probe');
	}
}
