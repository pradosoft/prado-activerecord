<?php

declare(strict_types=1);

/**
 * TScaffoldInputBase class file.
 *
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Scaffold\InputBuilder;

use Prado\Data\ActiveRecord\Scaffold\TScaffoldBase;
use Prado\Data\ActiveRecord\Scaffold\TScaffoldEditView;
use Prado\Web\UI\WebControls\TCheckBox;
use Prado\Web\UI\WebControls\TDatePicker;
use Prado\Web\UI\WebControls\TDropDownList;
use Prado\Data\ActiveRecord\Scaffold\InputBuilder\IScaffoldInput;
use Prado\Data\Common\TDbTableColumn;
use Prado\Data\TDbDriver;
use Prado\Exceptions\TConfigurationException;

/**
 * TScaffoldInputBase class.
 *
 * TScaffoldInputBase is the base class for creating scaffold input builders
 * that generate appropriate input controls for active record columns based on
 * the database driver.  It implements {@see IScaffoldInput}, the common
 * interface that all scaffold input builders must satisfy.
 *
 * This class provides the foundation for database-specific input builder implementations
 * (e.g., TMysqlScaffoldInput, TSqliteScaffoldInput, TOracleScaffoldInput, etc.) that map database
 * column types to appropriate Prado web controls like TTextBox, TCheckBox, TDropDownList,
 * TDatePicker, etc.
 *
 * The input builders are created via the static {@see createInputBuilder} method. It first
 * raises the {@see fxActiveRecordScaffoldInputClass} global event on the connection, so a
 * handler supplies the builder for any connection, including one whose driver name is built in.
 * When no handler returns a class, the database driver selects the built-in builder.
 *
 * Example usage:
 * ```php
 * $builder = TScaffoldInputBase::createInputBuilder($record);
 * $builder->createScaffoldInput($parent, $item, $column, $record);
 * ```
 */
class TScaffoldInputBase implements IScaffoldInput
{
	/**
	 * @var array<int, string> the text of the default streams read so far, by resource id.
	 */
	private static array $_streamDefaults = [];

	public const DEFAULT_ID = IScaffoldInput::DEFAULT_ID;

	/**
	 * The ID of the `null` check box of an input.
	 * @since 2.0.0 of prado-activerecord
	 */
	public const NULL_ID = 'scaffold_null';
	private $_parent;

	/**
	 * Gets the parent scaffold configuration.
	 *
	 * @return mixed the parent scaffold configuration.
	 */
	protected function getParent()
	{
		return $this->_parent;
	}

	/**
	 * Creates a database-specific scaffold input builder based on the active record's database driver.
	 *
	 * The {@see fxActiveRecordScaffoldInputClass} global event is raised on the connection first,
	 * with the driver name as the parameter. Handlers return a fully-qualified class name
	 * implementing {@see IScaffoldInput}, or null to decline. The first returned value wins.
	 * When no handler returns a value, the driver name selects the built-in input builder.
	 *
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 * @throws TConfigurationException if no builder can be created for the driver.
	 * @return IScaffoldInput the appropriate input builder for the database driver.
	 */
	public static function createInputBuilder($record)
	{
		$connection = $record->getDbConnection();
		$connection->setActive(true); //must be connected before retrieving driver name!
		$driver = $connection->getDriverName();
		$inputClasses = ($connection instanceof \Prado\TComponent)
			? $connection->raiseEvent('fxActiveRecordScaffoldInputClass', $connection, $driver)
			: [];
		if (!empty($inputClasses)) {
			$class = $inputClasses[0];
			if (!is_string($class) || !is_a($class, IScaffoldInput::class, true)) {
				// @todo v4.4 TActiveRecordConfigurationException, move message
				throw new TConfigurationException('ar_not_input_base', is_string($class) ? $class : get_debug_type($class), IScaffoldInput::class);
			}
			return new $class();
		}
		switch (strtolower($driver)) {
			case TDbDriver::DRIVER_SQLITE: //sqlite 3
			case TDbDriver::DRIVER_SQLITE2: //sqlite 2
				require_once(__DIR__ . '/TSqliteScaffoldInput.php');
				return new TSqliteScaffoldInput();
			case TDbDriver::EXTENSION_MYSQLI:
			case TDbDriver::DRIVER_MYSQL:
				require_once(__DIR__ . '/TMysqlScaffoldInput.php');
				return new TMysqlScaffoldInput();
			case TDbDriver::DRIVER_PGSQL:
				require_once(__DIR__ . '/TPgsqlScaffoldInput.php');
				return new TPgsqlScaffoldInput();
			case TDbDriver::EXTENSION_MSSQL:
			case TDbDriver::DRIVER_SQLSRV:
			case TDbDriver::DRIVER_DBLIB:
				require_once(__DIR__ . '/TSqlSrvScaffoldInput.php');
				return new TSqlSrvScaffoldInput();
			case TDbDriver::DRIVER_IBM:
				require_once(__DIR__ . '/TIbmScaffoldInput.php');
				return new TIbmScaffoldInput();
			case TDbDriver::DRIVER_FIREBIRD:
			case TDbDriver::DRIVER_INTERBASE:
				require_once(__DIR__ . '/TFirebirdScaffoldInput.php');
				return new TFirebirdScaffoldInput();
			case TDbDriver::DRIVER_OCI:
				require_once(__DIR__ . '/TOracleScaffoldInput.php');
				return new TOracleScaffoldInput();
			default:
				// @todo v4.4 TActiveRecordConfigurationException, move message
				throw new TConfigurationException('ar_invalid_database_driver', $driver);
		}
	}

	/**
	 * Creates the scaffold input control and label for a given column.
	 *
	 * This method sets up the input control for the specified column and creates
	 * a corresponding label if an input control with the default ID is found.
	 *
	 * @param mixed $parent the parent scaffold configuration.
	 * @param mixed $item the scaffold input item container.
	 * @param \Prado\Data\Common\TDbTableColumn $column the column metadata.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 */
	public function createScaffoldInput($parent, $item, $column, $record)
	{
		$this->_parent = $parent;
		$item->setCustomData($column->getColumnId());
		$this->createControl($item->_input, $column, $record);
		if ($this->getHasNullControl($item->_input, $column, $record)) {
			$this->createNullControl($item->_input, $column, $record);
		}
		if ($item->_input->findControl(self::DEFAULT_ID)) {
			$this->createControlLabel($item->_label, $column, $record);
		}
	}

	/**
	 * Creates a label for the input control.
	 *
	 * @param mixed $label the label control.
	 * @param \Prado\Data\Common\TDbTableColumn $column the column metadata.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 */
	protected function createControlLabel($label, $column, $record)
	{
		$fieldname = ucwords(str_replace('_', ' ', $column->getColumnId())) . ':';
		$label->setText($fieldname);
		$label->setForControl(self::DEFAULT_ID);
	}

	/**
	 * Loads the input control value back into the active record.
	 *
	 * @param mixed $parent the parent scaffold configuration.
	 * @param mixed $item the scaffold input item container.
	 * @param \Prado\Data\Common\TDbTableColumn $column the column metadata.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 */
	public function loadScaffoldInput($parent, $item, $column, $record)
	{
		$this->_parent = $parent;
		if ($this->getIsEnabled($column, $record)) {
			$prop = $column->getColumnId();
			$null = $item->_input->findControl(self::NULL_ID);
			$value = $null instanceof TCheckBox && $null->getChecked() ? null : $this->getControlValue($item->_input, $column, $record);
			$record->setColumnValue($prop, $value);
		}
	}

	/**
	 * @return bool whether the edit view keeps a null value apart from an empty one
	 *   ({@see \Prado\Data\ActiveRecord\Scaffold\TScaffoldEditView::getNullInputs()}).
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getIsNullPreserved(): bool
	{
		$parent = $this->getParent();
		return $parent instanceof TScaffoldEditView && $parent->getNullInputs();
	}

	/**
	 * Returns whether the input gets a `null` check box: the column allows null, the
	 * input is enabled, and its control always holds a value, as a check box, a date
	 * picker, and a drop down list do.
	 * @param \Prado\Web\UI\TControl $container the input container.
	 * @param \Prado\Data\Common\TDbTableColumn $column the column.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the record.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getHasNullControl($container, $column, $record): bool
	{
		if (!$this->getIsNullPreserved() || !$column->getAllowNull() || !$this->getIsEnabled($column, $record)) {
			return false;
		}
		$control = $container->findControl(self::DEFAULT_ID);
		return $control instanceof TCheckBox || $control instanceof TDatePicker || $control instanceof TDropDownList;
	}

	/**
	 * Adds the `null` check box of an input. It is checked when the record holds null
	 * and the input does not show the column default.
	 * @param \Prado\Web\UI\TControl $container the input container.
	 * @param \Prado\Data\Common\TDbTableColumn $column the column.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the record.
	 * @return TCheckBox the check box, with the ID {@see NULL_ID}.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function createNullControl($container, $column, $record)
	{
		$control = new TCheckBox();
		$control->setID(self::NULL_ID);
		$control->setText('null');
		$control->setCssClass('null-checkbox');
		$control->setChecked($this->getRecordPropertyValue($column, $record) === null);
		$container->getControls()->add($control);
		return $control;
	}

	/**
	 * Determines if the input control should be enabled for editing.
	 *
	 * Primary key columns with sequences are disabled (auto-generated).
	 *
	 * @param \Prado\Data\Common\TDbTableColumn $column the column metadata.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 * @return bool whether the control should be enabled.
	 */
	protected function getIsEnabled($column, $record)
	{
		$parent = $this->getParent();
		if ($parent instanceof TScaffoldBase && $parent->getIsColumnReadOnly($column->getColumnId())) {
			return false;
		}
		return !($parent->getRecordPk() !== null
				&& $column->getIsPrimaryKey() || $column->hasSequence());
	}

	/**
	 * Gets the record property value with default handling.
	 *
	 * @param \Prado\Data\Common\TDbTableColumn $column the column metadata.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 * @return mixed the property value or the default value.
	 */
	protected function getRecordPropertyValue($column, $record)
	{
		$value = $record->getColumnValue($column->getColumnId());
		if (is_bool($value)) {
			// A text input of a numeric column shows a boolean property as the column stores it.
			$value = (int) $value;
		}
		if ($value === null && $this->getIsNullPreserved() && $column->getAllowNull() && $this->getParent()->getRecordPk() !== null) {
			// The row holds null; the input shows that and not the column default.
			return null;
		}
		if ($column->getDefaultValue() !== TDbTableColumn::UNDEFINED_VALUE && $value === null) {
			return $this->getColumnDefaultValue($column);
		} else {
			return $value;
		}
	}

	/**
	 * Returns the default of a column as a value for its input. Several drivers
	 * report a default as the SQL text of its declaration.
	 *
	 * | Default the metadata reports | Value |
	 * |---|---|
	 * | text in single quotes, such as `'draft'` or `N'draft'` | the text without the quotes: `draft` |
	 * | text in single quotes with a type, such as `'draft'::character varying` | the text without the quotes and the type: `draft` |
	 * | a value in parentheses, such as `((3))` or `('draft')` | the value inside: `3`, `draft` |
	 * | `NULL`, or `NULL` with a type, such as `NULL::character varying` | null |
	 * | a stream, as DB2 reports every default | the text of the stream, read as the rows above |
	 * | an SQL expression, see {@see getIsDefaultExpression()} | null; the server computes the value when the row is inserted |
	 * | any other | the default as it is |
	 * @param \Prado\Data\Common\TDbTableColumn $column the column metadata.
	 * @return mixed the default value.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getColumnDefaultValue($column)
	{
		$default = $column->getDefaultValue();
		if (is_resource($default)) {
			$default = $this->getStreamDefault($default);
		}
		if (!is_string($default)) {
			return $default;
		}
		$type = '(?:::[A-Za-z_"][A-Za-z0-9_ ."()\[\],]*)?';
		$text = trim($default);
		$wrapped = false;
		while (strlen($text) >= 2 && $text[0] === '(' && $this->getClosingParenthesis($text) === strlen($text) - 1) {
			$text = trim(substr($text, 1, -1));
			$wrapped = true;
		}
		if (preg_match('/^N?\'((?:[^\']|\'\')*)\'' . $type . '\z/s', $text, $match) === 1) {
			return str_replace("''", "'", $match[1]);
		}
		if (preg_match('/^NULL' . $type . '\z/i', $text) === 1) {
			return null;
		}
		if ($this->getIsDefaultExpression($text)) {
			return null;
		}
		if ($wrapped) {
			return is_numeric($text) ? $text : null;
		}
		return $default;
	}

	/**
	 * Reads a default that the metadata reports as a stream. The text is kept by
	 * the stream, because the stream of cached metadata is read once.
	 * @param resource $stream the default value of a column.
	 * @return string the text of the stream.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getStreamDefault($stream): string
	{
		$id = get_resource_id($stream);
		if (!isset(self::$_streamDefaults[$id])) {
			self::$_streamDefaults[$id] = (string) stream_get_contents($stream);
		}
		return self::$_streamDefaults[$id];
	}

	/**
	 * Tells whether the default of a column is an SQL expression that the server
	 * computes, which an input cannot show as a value.
	 *
	 * | Default | Result |
	 * |---|---|
	 * | a function call, such as `now()`, `getdate()`, `uuid()`, `CURRENT_TIMESTAMP(6)`, also with a type as `now()::date` | true |
	 * | a group in parentheses with a type, such as `('now'::text)::date` | true |
	 * | `CURRENT_TIMESTAMP`, `CURRENT_DATE`, `CURRENT_TIME`, `LOCALTIME`, `LOCALTIMESTAMP`, `SYSDATE`, `SYSTIMESTAMP` | true |
	 * | `CURRENT TIMESTAMP`, `CURRENT DATE`, `CURRENT TIME`, as DB2 writes them | true |
	 * | `CURRENT_USER`, `SESSION_USER`, `SYSTEM_USER`, `USER` | true |
	 * | any other | false |
	 *
	 * MySQL reports a text default without quotes, so a text default that reads as
	 * one of these is taken as the expression.
	 * @param string $default the default as the metadata reports it, without enclosing parentheses.
	 * @return bool true when the default is an expression.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getIsDefaultExpression(string $default): bool
	{
		$default = trim($default);
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_.]*\s*\(.*\)(?:::[A-Za-z_"][A-Za-z0-9_ ."()\[\],]*)?\z/s', $default) === 1) {
			return true;
		}
		if (str_starts_with($default, '(') && ($close = $this->getClosingParenthesis($default)) !== null) {
			// A group with a type, as PostgreSQL writes `('now'::text)::date`.
			return preg_match('/^::[A-Za-z_"][A-Za-z0-9_ ."()\[\],]*\z/', substr($default, $close + 1)) === 1;
		}
		$keyword = strtoupper((string) preg_replace('/\s+/', ' ', $default));
		return in_array($keyword, [
			'CURRENT_TIMESTAMP', 'CURRENT_DATE', 'CURRENT_TIME', 'LOCALTIME', 'LOCALTIMESTAMP', 'SYSDATE', 'SYSTIMESTAMP',
			'CURRENT TIMESTAMP', 'CURRENT DATE', 'CURRENT TIME',
			'CURRENT_USER', 'SESSION_USER', 'SYSTEM_USER', 'USER',
		], true);
	}

	/**
	 * Finds the parenthesis that closes the one a text starts with. Parentheses
	 * inside a quoted SQL string do not count.
	 * @param string $text SQL text that starts with `(`.
	 * @return ?int the offset of the closing parenthesis; null when the text has none.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getClosingParenthesis(string $text): ?int
	{
		$depth = 0;
		$quoted = false;
		for ($i = 0, $length = strlen($text); $i < $length; $i++) {
			$char = $text[$i];
			if ($char === "'") {
				$quoted = !$quoted;
			} elseif (!$quoted && $char === '(') {
				$depth++;
			} elseif (!$quoted && $char === ')' && --$depth === 0) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * Sets the record property value from the input control.
	 *
	 * @param mixed $item the scaffold input item.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 * @param mixed $input the input control.
	 */
	protected function setRecordPropertyValue($item, $record, $input)
	{
		$record->setColumnValue($item->getCustomData(), $input->getText());
	}

	/**
	 * Creates the input control for the column.
	 *
	 * Subclasses should override this method to create database-specific controls.
	 *
	 * @param mixed $container the container control.
	 * @param \Prado\Data\Common\TDbTableColumn $column the column metadata.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 * @return mixed the created control.
	 */
	protected function createControl($container, $column, $record)
	{
	}

	/**
	 * Gets the value from the input control.
	 *
	 * Subclasses should override this method to return the appropriate value.
	 *
	 * @param mixed $container the container control.
	 * @param \Prado\Data\Common\TDbTableColumn $column the column metadata.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record the active record instance.
	 * @return mixed the control value.
	 */
	protected function getControlValue($container, $column, $record)
	{
	}
}
