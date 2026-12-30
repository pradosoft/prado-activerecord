<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Data\ActiveRecord\Scaffold\InputBuilder\TScaffoldInputBase;
use Prado\Data\Common\TDbMetaData;
use Prado\Data\Common\TDbTableColumn;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;

/**
 * Covers the column defaults a server's metadata reports and the value a Scaffold
 * input shows for each. The default_items table declares a text default, a text
 * default with a quote, an integer default, a negative decimal default, a default
 * that is the server's current time expression, and a column without a default.
 * DB2 reports each default as a stream; the input shows nothing for it.
 */
abstract class ColumnDefaultTestCase extends ActiveRecordDbTestCase
{
	protected function getTestTables(): array
	{
		return ['default_items'];
	}

	protected function getRecordClasses(): array
	{
		return [];
	}

	/**
	 * @return array{0: mixed, 1: mixed} the default the metadata reports and the value an input shows.
	 */
	private function columnDefault(string $name): array
	{
		$probe = new class () extends TScaffoldInputBase {
			public function inputDefault($column)
			{
				return $this->getColumnDefaultValue($column);
			}
		};
		foreach (TDbMetaData::getInstance(static::$connection)->getTableInfo('default_items')->getColumns() as $id => $column) {
			if (strcasecmp((string) $id, $name) === 0) {
				$raw = $column->getDefaultValue();
				return [$raw, $raw === TDbTableColumn::UNDEFINED_VALUE ? null : $probe->inputDefault($column)];
			}
		}
		$this->fail('The metadata of default_items has no column ' . $name . '.');
	}

	private function describe(mixed $raw): string
	{
		return 'The metadata reports ' . (is_resource($raw) ? 'a stream' : var_export($raw, true)) . '.';
	}

	public function test_text_default_shows_without_sql_quotes()
	{
		$this->requireFeature('default_text', 'The metadata of this driver reports a column default as a stream.');
		[$raw, $value] = $this->columnDefault('label');
		$this->assertSame('draft', $value, $this->describe($raw));
	}

	public function test_text_default_with_a_quote_shows_one_quote()
	{
		$this->requireFeature('default_text', 'The metadata of this driver reports a column default as a stream.');
		[$raw, $value] = $this->columnDefault('quoted_label');
		$this->assertSame("it's", $value, $this->describe($raw));
	}

	public function test_integer_default_shows_the_number()
	{
		$this->requireFeature('default_text', 'The metadata of this driver reports a column default as a stream.');
		[$raw, $value] = $this->columnDefault('amount');
		$this->assertTrue(is_numeric($value), $this->describe($raw));
		$this->assertSame(3, (int) $value, $this->describe($raw));
		$this->assertSame('3', (string) (int) $value);
	}

	public function test_negative_decimal_default_shows_the_number()
	{
		$this->requireFeature('default_text', 'The metadata of this driver reports a column default as a stream.');
		[$raw, $value] = $this->columnDefault('price');
		$this->assertTrue(is_numeric($value), $this->describe($raw));
		$this->assertSame(-1.5, (float) $value, $this->describe($raw));
	}

	public function test_expression_default_shows_nothing()
	{
		$this->requireFeature('default_text', 'The metadata of this driver reports a column default as a stream.');
		[$raw, $value] = $this->columnDefault('made_at');
		$this->assertNotSame(TDbTableColumn::UNDEFINED_VALUE, $raw, 'The metadata reports the expression default.');
		$this->assertNull($value, $this->describe($raw));
	}

	public function test_stream_default_shows_nothing_and_is_not_read()
	{
		$streams = 0;
		foreach (['label', 'quoted_label', 'amount', 'price', 'made_at'] as $name) {
			[$raw, $value] = $this->columnDefault($name);
			if (is_resource($raw)) {
				$streams++;
				$this->assertNull($value, $name);
			}
		}
		$this->assertSame(in_array('default_text', $this->getUnsupportedFeatures(), true) ? 5 : 0, $streams);
	}

	public function test_column_without_default_shows_nothing()
	{
		[$raw, $value] = $this->columnDefault('plain_note');
		$this->assertNull($value, $this->describe($raw));
	}
}
