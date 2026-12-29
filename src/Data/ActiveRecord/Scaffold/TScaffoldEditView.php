<?php

declare(strict_types=1);

/**
 * TScaffoldEditView class and IScaffoldEditRenderer interface file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Scaffold;

/**
 * Load scaffold base.
 */
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\Scaffold\InputBuilder\TScaffoldInputBase;
use Prado\Exceptions\TConfigurationException;
use Prado\Prado;
use Prado\TPropertyValue;
use Prado\Web\UI\WebControls\TButton;
use Prado\Web\UI\WebControls\TListItemType;
use Prado\Web\UI\WebControls\TRepeater;

/**
 * Template control for editing an Active Record instance.
 * The <b>RecordClass</b> determines the Active Record class to be edited.
 * A particular record can be edited by specifying the {@see setRecordPk RecordPk}
 * value (may be an array for composite keys).
 *
 * The default editor input controls are created based on the column types.
 * The editor layout can be specified by a renderer by set the value
 * of the {@see setEditRenderer EditRenderer} property to the class name of a
 * class that implements TScaffoldEditRenderer. A renderer is an external
 * template control that implements IScaffoldEditRenderer.
 *
 * The <b>Data</b> of the IScaffoldEditRenderer will be set as the current Active
 * Record to be edited. The <b>UpdateRecord()</b> method of IScaffoldEditRenderer
 * is called when request to save the record is requested.
 *
 * Validators in the custom external editor template should have the
 * {@see \Prado\Web\UI\WebControls\TBaseValidator::setValidationGroup ValidationGroup} property set to the
 * value of the {@see getValidationGroup} of the TScaffoldEditView instance
 * (the edit view instance is the <b>Parent</b> of the IScaffoldEditRenderer in most
 * cases.
 *
 * Cosmetic changes to the default editor should be done using Cascading Stylesheets.
 * For example, a particular field/property can be hidden by specifying "display:none" for
 * the corresponding style (each field/property has unique Css class name as "property_xxx", where
 * xxx is the property name).
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TScaffoldEditView extends TScaffoldBase
{
	/**
	 * @var IScaffoldEditRenderer custom scaffold edit renderer
	 */
	private $_editRenderer;

	/**
	 * Initialize the editor form if it is Visible.
	 * @param mixed $param
	 */
	public function onLoad($param)
	{
		if ($this->getVisible()) {
			$this->initializeEditForm();
		}
	}

	/**
	 * @return string the class name for scaffold editor. Defaults to empty, meaning not set.
	 */
	public function getEditRenderer()
	{
		return $this->getViewState('EditRenderer', '');
	}

	/**
	 * @param string $value the class name for scaffold editor. Defaults to empty, meaning not set.
	 */
	public function setEditRenderer($value)
	{
		$this->setViewState('EditRenderer', $value, '');
	}

	/**
	 * @param null|array|int|string $value Active Record primary key value to be edited; null for a new record.
	 */
	public function setRecordPk($value)
	{
		$this->clearRecordObject();
		$val = TPropertyValue::ensureArray($value);
		$this->setViewState('PK', count($val) > 0 ? $val : null);
	}

	/**
	 * @return array Active Record primary key value.
	 */
	public function getRecordPk()
	{
		return $this->getViewState('PK');
	}

	/**
	 * @return TActiveRecord current Active Record instance
	 */
	protected function getCurrentRecord()
	{
		return $this->getRecordObject($this->getRecordPk());
	}

	/**
	 * Initialize the editor form
	 */
	public function initializeEditForm()
	{
		$record = $this->getCurrentRecord();
		$classPath = $this->getEditRenderer();
		if ($classPath === '') {
			$this->getInputRepeater()->setDataSource($this->getDisplayColumns());
			$this->getInputRepeater()->dataBind();
		} else {
			if ($this->_editRenderer === null) {
				$this->createEditRenderer($record, $classPath);
			} else {
				$this->_editRenderer->setData($record);
			}
		}
	}

	/**
	 * Instantiate the external edit renderer.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record record to be edited
	 * @param string $classPath external edit renderer class name.
	 * @throws TConfigurationException raised when renderer is not an
	 * instance of IScaffoldEditRenderer.
	 */
	protected function createEditRenderer($record, $classPath)
	{
		$this->_editRenderer = Prado::createComponent($classPath);
		if ($this->_editRenderer instanceof IScaffoldEditRenderer) {
			$index = $this->getControls()->remove($this->getInputRepeater());
			$this->getControls()->insertAt($index, $this->_editRenderer);
			$this->_editRenderer->setData($record);
		} else {
			throw new TConfigurationException(
				'scaffold_invalid_edit_renderer',
				$this->getID(),
				$record::class
			);
		}
	}

	/**
	 * Initialize the default editor using the scaffold input builder.
	 * @param mixed $sender
	 * @param mixed $param
	 */
	protected function createRepeaterEditItem($sender, $param)
	{
		$type = $param->getItem()->getItemType();
		if ($type == TListItemType::Item || $type == TListItemType::AlternatingItem) {
			$item = $param->getItem();
			$column = $item->getData();
			if ($column === null) {
				return;
			}

			$record = $this->getCurrentRecord();
			$builder = $this->getScaffoldInputBuilder($record);
			$builder->createScaffoldInput($this, $item, $column, $record);
		}
	}

	/**
	 * Bubble the command name event. Stops bubbling when the page validator false.
	 * Otherwise, the bubble event is continued.
	 * @param mixed $sender
	 * @param mixed $param
	 */
	public function bubbleEvent($sender, $param)
	{
		switch (strtolower($param->getCommandName())) {
			case 'save':
				return $this->doSave() ? false : true;
			case 'clear':
				$this->setRecordPk(null);
				$this->initializeEditForm();
				return false;
			default:
				return false;
		}
	}

	/**
	 * Check the validators, then tries to save the record.
	 * @return bool true if the validators are true, false otherwise.
	 */
	protected function doSave()
	{
		if ($this->getPage()->getIsValid()) {
			$record = $this->getCurrentRecord();
			if ($this->_editRenderer === null) {
				$table = $this->getTableInfo();
				$builder = $this->getScaffoldInputBuilder($record);
				foreach ($this->getInputRepeater()->getItems() as $item) {
					$column = $table->getColumn($item->getCustomData());
					$builder->loadScaffoldInput($this, $item, $column, $record);
				}
			} else {
				$this->_editRenderer->updateRecord($record);
			}
			return $this->saveRecord($record);
		} elseif ($this->_editRenderer !== null) {
			//preserve the form data.
			$this->_editRenderer->updateRecord($this->getCurrentRecord());
		}

		return false;
	}

	/**
	 * Saves the record and reports the result.
	 *
	 * | Result of `save()` | Event | Message |
	 * |---|---|---|
	 * | true | `OnSaved` | hidden |
	 * | false | `OnSaveFailed` | {@see getSaveFailedMessage()} |
	 * | {@see TActiveRecordStaleException} | `OnSaveFailed`, with the exception | {@see getStaleMessage()} |
	 *
	 * Any other exception passes to the caller.
	 * @param TActiveRecord $record the record that holds the input values.
	 * @return bool true when the record is saved.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function saveRecord($record): bool
	{
		$exception = null;
		try {
			$saved = (bool) $record->save();
		} catch (TActiveRecordStaleException $e) {
			$saved = false;
			$exception = $e;
		}
		$this->showMessage($saved ? '' : ($exception === null ? $this->getSaveFailedMessage() : $this->getStaleMessage()));
		$param = new TScaffoldSaveEventParameter($record, $exception);
		if ($saved) {
			$this->onSaved($param);
		} else {
			$this->onSaveFailed($param);
		}
		return $saved;
	}

	/**
	 * Raises `OnSaved` after the record is saved.
	 * @param TScaffoldSaveEventParameter $param the record.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function onSaved($param)
	{
		$this->raiseEvent('OnSaved', $this, $param);
	}

	/**
	 * Raises `OnSaveFailed` when `save()` returns false or the row has changed since
	 * the record read it. The edit form stays open.
	 * @param TScaffoldSaveEventParameter $param the record and the stale exception, if any.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function onSaveFailed($param)
	{
		$this->raiseEvent('OnSaveFailed', $this, $param);
	}

	/**
	 * @param string $text the text of the message label; empty hides the label.
	 */
	private function showMessage(string $text): void
	{
		if (($label = $this->getMessageLabel()) !== null) {
			$label->setText($text);
			$label->setVisible($text !== '');
		}
	}

	/**
	 * @return ?\Prado\Web\UI\WebControls\TLabel the label that shows why a save failed; null
	 *   when a custom template has no `_message` control.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getMessageLabel()
	{
		$this->ensureChildControls();
		return $this->getRegisteredObject('_message');
	}

	/**
	 * @return string the message shown when `save()` returns false.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getSaveFailedMessage()
	{
		return $this->getViewState('SaveFailedMessage', 'The record was not saved.');
	}

	/**
	 * @param string $value the message shown when `save()` returns false.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setSaveFailedMessage($value)
	{
		$this->setViewState('SaveFailedMessage', TPropertyValue::ensureString($value), 'The record was not saved.');
	}

	/**
	 * @return string the message shown when the row has changed since the record read it.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getStaleMessage()
	{
		return $this->getViewState('StaleMessage', 'The record was changed by someone else and was not saved.');
	}

	/**
	 * @param string $value the message shown when the row has changed since the record read it.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setStaleMessage($value)
	{
		$this->setViewState('StaleMessage', TPropertyValue::ensureString($value), 'The record was changed by someone else and was not saved.');
	}

	/**
	 * @return bool whether the inputs keep a null value apart from an empty one; default true.
	 *
	 * | Input | With null inputs | Without |
	 * |---|---|---|
	 * | check box, date, time, and year of a column that allows null | a `null` check box beside it; checked writes null | no way to write null |
	 * | blank text of a column that allows null | null, or an empty string when the record holds one | null for a number, an empty string for text |
	 * | null value of a loaded record in a column with a default | shown as null | shown as the default |
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getNullInputs()
	{
		return $this->getViewState('NullInputs', true);
	}

	/**
	 * @param bool $value whether the inputs keep a null value apart from an empty one.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setNullInputs($value)
	{
		$this->setViewState('NullInputs', TPropertyValue::ensureBoolean($value), true);
	}

	/**
	 * @return TRepeater default editor input controls repeater
	 */
	protected function getInputRepeater()
	{
		$this->ensureChildControls();
		return $this->getRegisteredObject('_repeater');
	}

	/**
	 * @return TButton Button triggered to save the Active Record.
	 */
	public function getSaveButton()
	{
		$this->ensureChildControls();
		return $this->getRegisteredObject('_save');
	}

	/**
	 * @return TButton Button to clear the editor inputs.
	 */
	public function getClearButton()
	{
		$this->ensureChildControls();
		return $this->getRegisteredObject('_clear');
	}

	/**
	 * @return TButton Button to cancel the edit action (e.g. hide the edit view).
	 */
	public function getCancelButton()
	{
		$this->ensureChildControls();
		return $this->getRegisteredObject('_cancel');
	}

	/**
	 * Create the default scaffold editor control factory.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $record record instance.
	 * @return TScaffoldInputBase scaffold editor control factory.
	 */
	protected function getScaffoldInputBuilder($record)
	{
		static $_builders = [];
		$class = $record::class;
		if (!isset($_builders[$class])) {
			$_builders[$class] = TScaffoldInputBase::createInputBuilder($record);
		}
		return $_builders[$class];
	}

	/**
	 * @return string editor validation group name.
	 */
	public function getValidationGroup()
	{
		return 'group_' . $this->getUniqueID();
	}
}
