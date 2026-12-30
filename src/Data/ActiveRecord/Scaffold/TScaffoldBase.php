<?php

declare(strict_types=1);

/**
 * TScaffoldBase class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Scaffold;

/**
 * Include the base Active Record class.
 */
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\Common\TDbTableInfo;
use Prado\Exceptions\TConfigurationException;
use Prado\Prado;
use Prado\TComponentReflection;
use Prado\TPropertyValue;
use Prado\Web\UI\TTemplateControl;

/**
 * Base class for Active Record scaffold views.
 *
 * Provides common properties for all scaffold views (such as, TScaffoldListView,
 * TScaffoldEditView, TScaffoldListView and TScaffoldView).
 *
 * During the OnPrRender stage the default css style file (filename style.css)
 * is published and registered. To override the default style, provide your own stylesheet
 * file explicitly.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
abstract class TScaffoldBase extends TTemplateControl
{
	/**
	 * @var null|TActiveRecord record instance (may be new or retrieved from db)
	 */
	private $_record;

	/**
	 * @return TDbTableInfo table/view information
	 */
	protected function getTableInfo()
	{
		$finder = $this->getRecordFinder();
		$gateway = $finder->getRecordManager()->getRecordGateWay();
		return $gateway->getRecordTableInfo($finder);
	}

	/**
	 * @return string the columns the control shows, comma delimited, in the order it
	 *   shows them. Empty shows every column of the table in table order.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getColumns()
	{
		return $this->getViewState('Columns', '');
	}

	/**
	 * @param string $value column names, comma delimited.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setColumns($value)
	{
		$this->setViewState('Columns', TPropertyValue::ensureString($value), '');
	}

	/**
	 * @return string the columns the control leaves out, comma delimited.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getExcludedColumns()
	{
		return $this->getViewState('ExcludedColumns', '');
	}

	/**
	 * @param string $value column names, comma delimited.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setExcludedColumns($value)
	{
		$this->setViewState('ExcludedColumns', TPropertyValue::ensureString($value), '');
	}

	/**
	 * @return string the columns an edit view shows and does not write, comma delimited.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getReadOnlyColumns()
	{
		return $this->getViewState('ReadOnlyColumns', '');
	}

	/**
	 * @param string $value column names, comma delimited.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setReadOnlyColumns($value)
	{
		$this->setViewState('ReadOnlyColumns', TPropertyValue::ensureString($value), '');
	}

	/**
	 * @param string $column a column name, in any letter case.
	 * @return bool true when {@see getReadOnlyColumns()} names the column.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getIsColumnReadOnly($column): bool
	{
		return in_array(strtolower((string) $column), $this->parseColumnNames($this->getReadOnlyColumns()), true);
	}

	/**
	 * Returns the columns the control shows: those of {@see getColumns()} in that
	 * order, or every column of the table, without those of {@see getExcludedColumns()}.
	 * @throws TConfigurationException when a name of either list is no column of the table.
	 * @return array<string, \Prado\Data\Common\TDbTableColumn> column name => column.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getDisplayColumns(): array
	{
		$columns = [];
		$names = [];
		foreach ($this->getTableInfo()->getColumns() as $name => $column) {
			$columns[$name] = $column;
			$names[strtolower((string) $name)] = $name;
		}
		$included = $this->parseColumnNames($this->getColumns());
		$excluded = $this->parseColumnNames($this->getExcludedColumns());
		foreach (array_merge($included, $excluded, $this->parseColumnNames($this->getReadOnlyColumns())) as $name) {
			if (!isset($names[$name])) {
				throw new TConfigurationException('scaffold_invalid_column', $name, $this->getRecordClass(), $this->getID());
			}
		}
		$shown = [];
		foreach (count($included) > 0 ? $included : array_keys($names) as $name) {
			if (!in_array($name, $excluded, true)) {
				$shown[$names[$name]] = $columns[$names[$name]];
			}
		}
		return $shown;
	}

	/**
	 * @param string $value column names, comma delimited.
	 * @return string[] the names in lower case, without blanks.
	 */
	private function parseColumnNames($value): array
	{
		return array_values(array_filter(array_map(fn ($name) => strtolower(trim($name)), explode(',', (string) $value)), fn ($name) => $name !== ''));
	}

	/**
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record record instance
	 * @return array record property values
	 */
	protected function getRecordPropertyValues($record)
	{
		$data = [];
		foreach ($this->getDisplayColumns() as $name => $column) {
			$data[] = $this->getDisplayValue($record->getColumnValue($name));
		}
		return $data;
	}

	/**
	 * Returns a property value as the list shows it.
	 *
	 * | Value | Shown as |
	 * |---|---|
	 * | boolean | `true` or `false` |
	 * | date and time object | `Y-m-d H:i:s` |
	 * | backed enum | the value of the case |
	 * | any other enum | the name of the case |
	 * | array, or an object without a string form | JSON |
	 * | any other | the value |
	 * @param mixed $value a property value of a record.
	 * @return mixed the value to show: a scalar, a string, or null.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getDisplayValue($value)
	{
		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}
		if ($value instanceof \DateTimeInterface) {
			return $value->format('Y-m-d H:i:s');
		}
		if ($value instanceof \BackedEnum) {
			return $value->value;
		}
		if ($value instanceof \UnitEnum) {
			return $value->name;
		}
		if (is_array($value) || (is_object($value) && !$value instanceof \Stringable)) {
			return (string) json_encode($value);
		}
		return $value;
	}

	/**
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record record instance
	 * @return array record primary key values.
	 */
	protected function getRecordPkValues($record)
	{
		$data = [];
		foreach ($this->getTableInfo()->getColumns() as $name => $column) {
			if ($column->getIsPrimaryKey()) {
				$data[] = $record->getColumnValue($name);
			}
		}
		return $data;
	}

	/**
	 * Name of the Active Record class to be viewed or scaffolded.
	 * @return string Active Record class name.
	 */
	public function getRecordClass()
	{
		return $this->getViewState('RecordClass');
	}

	/**
	 * Name of the Active Record class to be viewed or scaffolded.
	 * @param string $value Active Record class name.
	 */
	public function setRecordClass($value)
	{
		$this->setViewState('RecordClass', $value);
	}

	/**
	 * Copy the view details from another scaffold view instance.
	 * A column list of the other view is copied when it is not empty.
	 * @param TScaffoldBase $obj scaffold view.
	 */
	protected function copyFrom(TScaffoldBase $obj)
	{
		$this->_record = $obj->_record;
		$this->setRecordClass($obj->getRecordClass());
		$this->setEnableDefaultStyle($obj->getEnableDefaultStyle());
		// An empty list of the source leaves the list this control was given.
		if ($obj->getColumns() !== '') {
			$this->setColumns($obj->getColumns());
		}
		if ($obj->getExcludedColumns() !== '') {
			$this->setExcludedColumns($obj->getExcludedColumns());
		}
		if ($obj->getReadOnlyColumns() !== '') {
			$this->setReadOnlyColumns($obj->getReadOnlyColumns());
		}
	}

	/**
	 * Unset the current record instance and table information.
	 */
	protected function clearRecordObject()
	{
		$this->_record = null;
	}

	/**
	 * Gets the current Active Record instance. Creates new instance if the
	 * primary key value is null otherwise the record is fetched from the db.
	 * @param null|array $pk primary key value
	 * @return TActiveRecord record instance
	 */
	protected function getRecordObject($pk = null)
	{
		if ($this->_record === null) {
			if ($pk !== null) {
				$this->_record = $this->getRecordFinder()->findByPk($pk);
				if ($this->_record === null) {
					throw new TConfigurationException(
						'scaffold_invalid_record_pk',
						$this->getRecordClass(),
						is_array($pk) ? implode(', ', $pk) : $pk
					);
				}
			} else {
				$class = $this->getRecordClass();
				if ($class !== null) {
					$this->_record = Prado::createComponent($class);
				} else {
					throw new TConfigurationException(
						'scaffold_invalid_record_class',
						$this->getRecordClass(),
						$this->getID()
					);
				}
			}
		}
		return $this->_record;
	}

	/**
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $value Active Record instance.
	 */
	protected function setRecordObject(TActiveRecord $value)
	{
		$this->_record = $value;
	}

	/**
	 * @return TActiveRecord Active Record finder instance
	 */
	protected function getRecordFinder()
	{
		return TActiveRecord::finder($this->getRecordClass());
	}

	/**
	 * @return string default scaffold stylesheet name
	 */
	public function getDefaultStyle()
	{
		return $this->getViewState('DefaultStyle', 'style');
	}

	/**
	 * @param string $value default scaffold stylesheet name
	 */
	public function setDefaultStyle($value)
	{
		$this->setViewState('DefaultStyle', TPropertyValue::ensureString($value), 'style');
	}

	/**
	 * @return bool enable default stylesheet, default is true.
	 */
	public function getEnableDefaultStyle()
	{
		return $this->getViewState('EnableDefaultStyle', true);
	}

	/**
	 * @param bool $value enable default stylesheet, default is true.
	 */
	public function setEnableDefaultStyle($value)
	{
		return $this->setViewState('EnableDefaultStyle', TPropertyValue::ensureBoolean($value), true);
	}

	/**
	 * Publish the default stylesheet file.
	 * The stylesheet is read from the directory of the control class when the file exists
	 * there, and from the directory of TScaffoldBase otherwise.
	 * @param mixed $param
	 */
	public function onPreRender($param)
	{
		parent::onPreRender($param);
		if ($this->getEnableDefaultStyle()) {
			$style = $this->getDefaultStyle() . '.css';
			$classFile = TComponentReflection::getReflectionClassByType($this)->getFileName();
			$className = is_file(dirname($classFile) . DIRECTORY_SEPARATOR . $style) ? $this::class : self::class;
			$url = $this->publishAsset($style, $className);
			$this->getPage()->getClientScript()->registerStyleSheetFile($url, $url);
		}
	}
}
