<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Firebird;

/**
 * Connects the shared cases to the Firebird database named by FIREBIRD_DB_PATH through PradoUnit::setupFirebirdConnection().
 */
trait FirebirdConnectionTrait
{
	protected function getPradoUnitSetup(): ?string
	{
		return 'setupFirebirdConnection';
	}

	protected function getDatabaseName(): ?string
	{
		return null;
	}

	protected function getUnsupportedFeatures(): array
	{
		// The metadata reports DECIMAL and NUMERIC by their integer storage type, without the scale.
		return ['composite_pk_in', 'merge_transaction', 'row_lock_timeout', 'decimal_metadata'];
	}

}
