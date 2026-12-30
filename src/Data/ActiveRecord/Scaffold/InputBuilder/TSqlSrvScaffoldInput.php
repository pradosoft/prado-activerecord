<?php

declare(strict_types=1);

/**
 * TSqlSrvScaffoldInput class file.
 *
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Scaffold\InputBuilder;

/**
 * TSqlSrvScaffoldInput class.
 *
 * Maps Microsoft SQL Server column types to Prado scaffold input controls for the
 * `sqlsrv` and `dblib` drivers and the `mssql` extension.
 *
 * | SQL Server type | control |
 * |---|---|
 * | `bit` | check box |
 * | `text`, `ntext`, `varchar(max)`, `nvarchar(max)` | multiline text box |
 * | `smallint`, `int`, `bigint`, `tinyint` | integer text box |
 * | `decimal`, `float`, `money`, `numeric`, `real`, `smallmoney` | float text box |
 * | `date` | date picker |
 * | `time` | time lists |
 * | `datetime`, `datetime2`, `smalldatetime` | date picker with time lists |
 * | any other | text box; disabled for an excluded column such as `timestamp` |
 *
 * @link https://github.com/pradosoft/prado
 * @since 1.1.0 of prado-activerecord
 */
class TSqlSrvScaffoldInput extends TScaffoldInputCommon
{
	protected function createControl($container, $column, $record)
	{
		switch (strtolower($column->getDbType())) {
			case 'bit':
				return $this->createBooleanControl($container, $column, $record);
			case 'text': case 'ntext':
				return $this->createMultiLineControl($container, $column, $record);
			case 'varchar': case 'nvarchar':
				// `varchar(max)` and `nvarchar(max)` report the length -1.
				if ($column->getColumnSize() === -1) {
					return $this->createMultiLineControl($container, $column, $record);
				}
				return $this->createDefaultControl($container, $column, $record);
			case 'smallint': case 'int': case 'bigint': case 'tinyint':
				return $this->createIntegerControl($container, $column, $record);
			case 'decimal': case 'float': case 'money': case 'numeric': case 'real': case 'smallmoney':
				return $this->createFloatControl($container, $column, $record);
			case 'date':
				return $this->createDateControl($container, $column, $record);
			case 'time':
				return $this->createTimeControl($container, $column, $record);
			case 'datetime': case 'datetime2': case 'smalldatetime':
				return $this->createDateTimeControl($container, $column, $record);
			default:
				$control = $this->createDefaultControl($container, $column, $record);
				if ($column->getIsExcluded()) {
					$control->setEnabled(false);
				}
				return $control;
		}
	}

	protected function getControlValue($container, $column, $record)
	{
		switch (strtolower($column->getDbType())) {
			case 'bit':
			case 'boolean':
				return $container->findControl(self::DEFAULT_ID)->getChecked();
			case 'date':
				return $container->findControl(self::DEFAULT_ID)->getDate();
			case 'time':
				return $this->getTimeValue($container, $column, $record);
			case 'datetime': case 'datetime2': case 'smalldatetime':
				return $this->getDateTimeValue($container, $column, $record);
			default:
				$value = $this->getDefaultControlValue($container, $column, $record);
				if (trim((string) $value) === '' && $column->getAllowNull()) {
					return null;
				} else {
					return $value;
				}
		}
	}
}
