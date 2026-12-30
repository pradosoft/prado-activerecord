<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Data\ActiveRecord\Migrations\TSchemaBuilder;
use Prado\Data\ActiveRecord\Migrations\TSchemaTable;
use Prado\Data\ActiveRecord\Scaffold\InputBuilder\IScaffoldInput;
use Prado\Data\ActiveRecord\Scaffold\InputBuilder\TScaffoldInputBase;
use Prado\Data\Common\TDbMetaData;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\ScaffoldTypeRecord;
use Prado\Web\UI\WebControls\TCheckBox;
use Prado\Web\UI\WebControls\TDataTypeValidator;
use Prado\Web\UI\WebControls\TDatePicker;
use Prado\Web\UI\WebControls\TDropDownList;
use Prado\Web\UI\WebControls\TLabel;
use Prado\Web\UI\WebControls\TPlaceHolder;
use Prado\Web\UI\WebControls\TRepeaterItem;
use Prado\Web\UI\WebControls\TTextBox;
use Prado\Web\UI\WebControls\TTextBoxMode;

/**
 * Covers the Scaffold input that the input builder of the driver creates for each
 * column type of the schema builder. The test creates the scaffold_types table with
 * the schema builder, reads its metadata from the server, and drops it.
 */
abstract class ScaffoldTypeTestCase extends ActiveRecordDbTestCase
{
	private const TABLE = 'scaffold_types';

	protected function getTestTables(): array
	{
		return [];
	}

	protected function getRecordClasses(): array
	{
		return [ScaffoldTypeRecord::class];
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->dropTable();
		(new TSchemaBuilder(static::$connection))->createTable(self::TABLE, function (TSchemaTable $table) {
			$table->id('item_id');
			$table->integer('n_int')->nullable();
			$table->bigInteger('n_big')->nullable();
			$table->string('t_str', 40)->nullable();
			$table->text('t_text')->nullable();
			$table->boolean('f_bool')->default(false);
			$table->decimal('n_dec', 8, 2)->nullable();
			$table->float('n_flt')->nullable();
			$table->date('d_date')->nullable();
			$table->dateTime('d_time')->nullable();
		});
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

	/**
	 * @return array{0: string, 1: string} the kind of input the builder of the driver creates
	 *   for a column, and the type name the metadata reports.
	 */
	private function inputKind(string $name): array
	{
		$record = new ScaffoldTypeRecord();
		$record->setDbConnection(static::$connection);
		$builder = TScaffoldInputBase::createInputBuilder($record);
		foreach (TDbMetaData::getInstance(static::$connection)->getTableInfo(self::TABLE)->getColumns() as $id => $column) {
			if (strcasecmp((string) $id, $name) !== 0) {
				continue;
			}
			$item = new TRepeaterItem();
			foreach (['_label' => new TLabel(), '_input' => new TPlaceHolder()] as $controlId => $control) {
				$control->setID($controlId);
				$item->getControls()->add($control);
				$item->registerObject($controlId, $control);
			}
			$parent = new class () {
				public function getRecordPk()
				{
					return null;
				}

				public function getValidationGroup()
				{
					return 'scaffold_types';
				}
			};
			$builder->createScaffoldInput($parent, $item, $column, $record);
			return [$this->kindOf($item), (string) $column->getDbType()];
		}
		$this->fail('The metadata of ' . self::TABLE . ' has no column ' . $name . '.');
	}

	private function kindOf(TRepeaterItem $item): string
	{
		$input = $item->_input->findControl(IScaffoldInput::DEFAULT_ID);
		if ($input instanceof TCheckBox) {
			return 'checkbox';
		}
		if ($input instanceof TDatePicker) {
			return $item->_input->findControl('scaffold_time_hour') !== null ? 'datetime' : 'date';
		}
		if ($input instanceof TDropDownList) {
			return 'list';
		}
		if ($input instanceof TTextBox) {
			if ($input->getTextMode() === TTextBoxMode::MultiLine) {
				return 'multiline';
			}
			foreach ($item->_input->getControls() as $control) {
				if ($control instanceof TDataTypeValidator) {
					return strtolower($control->getDataType());
				}
			}
			return 'text';
		}
		return $input === null ? 'none' : $input::class;
	}

	private function assertKind(array $expected, string $name): void
	{
		[$kind, $type] = $this->inputKind($name);
		$this->assertContains($kind, $expected, 'The metadata reports the type ' . var_export($type, true) . ' for ' . $name . '.');
	}

	public function test_integer_columns_get_an_integer_input()
	{
		$this->assertKind(['integer'], 'n_int');
		$this->assertKind(['integer'], 'n_big');
	}

	public function test_string_column_gets_a_text_input()
	{
		// The Firebird and DB2 builders give every character column a multi-line box.
		$this->assertKind(['text', 'multiline'], 't_str');
	}

	public function test_text_column_gets_a_multi_line_input()
	{
		$this->assertKind(['multiline'], 't_text');
	}

	public function test_boolean_column_gets_a_check_box()
	{
		if (in_array('boolean_column', $this->getUnsupportedFeatures(), true)) {
			$this->assertKind(['integer'], 'f_bool');
			return;
		}
		$this->assertKind(['checkbox'], 'f_bool');
	}

	public function test_decimal_column_gets_a_decimal_input()
	{
		$this->requireFeature('decimal_metadata', 'The metadata of this driver reports a decimal column as an integer type without its scale.');
		$this->assertKind(['float'], 'n_dec');
	}

	public function test_float_column_gets_a_decimal_input()
	{
		$this->assertKind(['float'], 'n_flt');
	}

	public function test_date_column_gets_a_date_input()
	{
		// An Oracle DATE holds a time of day.
		$this->assertKind(in_array('date_only', $this->getUnsupportedFeatures(), true) ? ['datetime'] : ['date'], 'd_date');
	}

	public function test_date_time_column_gets_a_date_and_time_input()
	{
		$this->assertKind(['datetime'], 'd_time');
	}
}
