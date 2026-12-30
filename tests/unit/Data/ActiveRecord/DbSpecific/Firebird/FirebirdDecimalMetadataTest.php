<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Firebird;

use Prado\Data\Common\TDbMetaData;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;

/**
 * Reads the system table rows of fixed-point columns and the type that the metadata
 * reports for them. Firebird stores a NUMERIC or DECIMAL column in an integer field
 * and marks it with RDB$FIELD_SUB_TYPE. The test prints both to the error stream.
 */
class FirebirdDecimalMetadataTest extends ActiveRecordDbTestCase
{
	use FirebirdConnectionTrait;

	private const TABLE = 'fb_dec_probe';

	protected function getTestTables(): array
	{
		return [];
	}

	protected function getRecordClasses(): array
	{
		return [];
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->dropTable();
		static::$connection->createCommand('CREATE TABLE ' . self::TABLE . ' (n_int INTEGER, n_num NUMERIC(8,2), n_dec DECIMAL(8,2), n_small NUMERIC(4,2), n_big NUMERIC(18,4))')->execute();
	}

	protected function tearDown(): void
	{
		$this->dropTable();
		parent::tearDown();
	}

	private function dropTable(): void
	{
		try {
			static::$connection->createCommand('DROP TABLE ' . self::TABLE)->execute();
		} catch (\Throwable $e) {
			// The table does not exist.
		}
	}

	public function test_system_tables_mark_a_fixed_point_column_by_its_sub_type()
	{
		$sql = 'SELECT rf.RDB$FIELD_NAME AS F_NAME, f.RDB$FIELD_TYPE AS F_TYPE, f.RDB$FIELD_SUB_TYPE AS F_SUB,'
			. ' f.RDB$FIELD_SCALE AS F_SCALE, f.RDB$FIELD_PRECISION AS F_PREC, f.RDB$FIELD_LENGTH AS F_LEN'
			. ' FROM RDB$RELATION_FIELDS rf JOIN RDB$FIELDS f ON f.RDB$FIELD_NAME = rf.RDB$FIELD_SOURCE'
			. " WHERE rf.RDB\$RELATION_NAME = '" . strtoupper(self::TABLE) . "'";
		$raw = [];
		foreach (static::$connection->createCommand($sql)->queryAll() as $row) {
			$row = array_change_key_case($row, CASE_UPPER);
			$raw[strtolower(trim((string) $row['F_NAME']))] = [
				'type' => (int) $row['F_TYPE'],
				'sub' => (int) $row['F_SUB'],
				'scale' => (int) $row['F_SCALE'],
				'precision' => (int) $row['F_PREC'],
				'length' => (int) $row['F_LEN'],
			];
		}
		$reported = [];
		foreach (TDbMetaData::getInstance(static::$connection)->getTableInfo(self::TABLE)->getColumns() as $id => $column) {
			$reported[strtolower((string) $id)] = [
				'DbType' => $column->getDbType(),
				'PHPType' => $column->getPHPType(),
				'NumericPrecision' => $column->getNumericPrecision(),
				'NumericScale' => $column->getNumericScale(),
				'ColumnSize' => $column->getColumnSize(),
			];
		}
		foreach ($raw as $name => $row) {
			fwrite(STDERR, "\nFBPROBE " . $name . ' raw=' . json_encode($row) . ' metadata=' . json_encode($reported[$name] ?? null));
		}
		fwrite(STDERR, "\n");

		$expected = [
			'n_int' => ['type' => 8, 'sub' => 0, 'scale' => 0],
			'n_num' => ['type' => 8, 'sub' => 1, 'scale' => -2],
			'n_dec' => ['type' => 8, 'sub' => 2, 'scale' => -2],
			'n_small' => ['type' => 7, 'sub' => 1, 'scale' => -2],
			'n_big' => ['type' => 16, 'sub' => 1, 'scale' => -4],
		];
		foreach ($expected as $name => $codes) {
			$this->assertArrayHasKey($name, $raw);
			$this->assertSame($codes, array_intersect_key($raw[$name], $codes), $name);
		}

		// The metadata names the storage type until it reads the sub type.
		$this->assertSame('INTEGER', $reported['n_int']['DbType']);
		$this->assertContains($reported['n_num']['DbType'], ['INTEGER', 'NUMERIC']);
		$this->assertContains($reported['n_dec']['DbType'], ['INTEGER', 'DECIMAL']);
		$this->assertContains($reported['n_small']['DbType'], ['SMALLINT', 'NUMERIC']);
		$this->assertContains($reported['n_big']['DbType'], ['BIGINT', 'NUMERIC']);
	}
}
