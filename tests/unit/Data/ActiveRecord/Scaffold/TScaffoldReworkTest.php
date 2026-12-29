<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Scaffold;

use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordVersion;
use Prado\Data\ActiveRecord\Scaffold\TScaffoldEditView;
use Prado\Data\ActiveRecord\Scaffold\TScaffoldListView;
use Prado\Data\ActiveRecord\Scaffold\TScaffoldSaveEventParameter;
use Prado\Data\ActiveRecord\Scaffold\TScaffoldSearch;
use Prado\Data\ActiveRecord\Scaffold\TScaffoldView;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TConfigurationException;
use Prado\Web\UI\WebControls\TRepeaterItem;

/**
 * A table with the inputs that always hold a value: a check box, a date, and text with a default.
 */
#[TRecordTable('scaffold_tasks')]
class ScaffoldTaskRecord extends TActiveRecord
{
	public $id;
	public $title;
	public $done;
	public $due;
	public $memo;
	public $label;

	#[TRecordVersion]
	public $version;

	public static ?TDbConnection $conn = null;
	public static bool $refuse = false;

	public static function reset(): void
	{
		if (self::$conn === null) {
			self::$conn = new TDbConnection('sqlite::memory:');
			self::$conn->setActive(true);
			self::$conn->createCommand(
				"CREATE TABLE scaffold_tasks (
					id INTEGER PRIMARY KEY,
					title VARCHAR(20) NOT NULL,
					done BOOLEAN,
					due DATE,
					memo VARCHAR(20),
					label VARCHAR(20) DEFAULT 7,
					version INTEGER
				)"
			)->execute();
		}
		self::$refuse = false;
		self::$conn->createCommand('DELETE FROM scaffold_tasks')->execute();
		self::$conn->createCommand("INSERT INTO scaffold_tasks VALUES (1, 'first', NULL, NULL, NULL, NULL, 1)")->execute();
		self::$conn->createCommand("INSERT INTO scaffold_tasks VALUES (2, 'second', 1, '2024-05-06', '', 'red', 1)")->execute();
	}

	public function getDbConnection()
	{
		return self::$conn;
	}

	public function onSaving($param)
	{
		parent::onSaving($param);
		if (self::$refuse) {
			$param->setIsValid(false);
		}
	}
}

/**
 * Covers the column lists, the null inputs, and the handling of the save() result.
 */
class TScaffoldReworkTest extends ScaffoldTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		ScaffoldTaskRecord::reset();
	}

	private function newEditView(?int $pk = null): TScaffoldEditView
	{
		$edit = new TScaffoldEditView();
		$edit->setID('edit');
		$edit->setRecordClass(ScaffoldTaskRecord::class);
		if ($pk !== null) {
			$edit->setRecordPk($pk);
		}
		$this->add($edit);
		return $edit;
	}

	private function display(): void
	{
		$this->page->runInit();
		$this->page->runLoad();
	}

	private function item(TScaffoldEditView $edit, string $column): TRepeaterItem
	{
		foreach ($edit->_repeater->getItems() as $item) {
			if ($item->getCustomData() === $column) {
				return $item;
			}
		}
		$this->fail("No input for {$column}");
	}

	private function columns(TScaffoldEditView $edit): array
	{
		$columns = [];
		foreach ($edit->_repeater->getItems() as $item) {
			$columns[] = $item->getCustomData();
		}
		return $columns;
	}

	private function save(TScaffoldEditView $edit): bool
	{
		$this->page->validate($edit->getValidationGroup());
		return $edit->bubbleEvent($edit->getSaveButton(), $this->command('save'));
	}

	private function row(int $id): array
	{
		return ScaffoldTaskRecord::$conn->createCommand('SELECT * FROM scaffold_tasks WHERE id = ' . $id)->queryRow();
	}

	// ----- column lists

	public function testColumns_editViewShowsTheNamedColumnsInOrder()
	{
		$edit = $this->newEditView(2);
		$edit->setColumns('memo, Title, due');
		$edit->setExcludedColumns('due');
		$this->display();

		$this->assertSame(['memo', 'title'], $this->columns($edit));
	}

	public function testColumns_anExcludedColumnKeepsItsValueOnSave()
	{
		$edit = $this->newEditView(2);
		$edit->setExcludedColumns('label, version');
		$this->display();
		$this->item($edit, 'title')->_input->findControl('scaffold_input')->setText('renamed');

		$this->assertFalse($this->save($edit));
		$this->assertSame('renamed', $this->row(2)['title']);
		$this->assertSame('red', $this->row(2)['label']);
	}

	public function testColumns_unknownNameThrows()
	{
		$edit = $this->newEditView();
		$edit->setReadOnlyColumns('nowhere');

		try {
			$this->display();
			$this->fail('nowhere is no column.');
		} catch (TConfigurationException $e) {
			$this->assertSame('scaffold_invalid_column', $e->getErrorCode());
			$this->assertStringContainsString('nowhere', $e->getMessage());
		}
	}

	public function testReadOnlyColumns_showsTheValueAndDoesNotWriteIt()
	{
		$edit = $this->newEditView(2);
		$edit->setReadOnlyColumns('title');
		$this->display();
		$input = $this->item($edit, 'title')->_input->findControl('scaffold_input');
		$this->assertFalse($input->getEnabled());
		$this->assertSame('second', $input->getText());
		$this->assertTrue($edit->getIsColumnReadOnly('TITLE'));

		$input->setText('forged');
		$this->item($edit, 'label')->_input->findControl('scaffold_input')->setText('blue');
		$this->assertFalse($this->save($edit));

		$this->assertSame('second', $this->row(2)['title']);
		$this->assertSame('blue', $this->row(2)['label']);
	}

	public function testColumns_listViewShowsHeadersSortsAndFieldsOfTheNamedColumns()
	{
		$list = new TScaffoldListView();
		$list->setID('list');
		$list->setRecordClass(ScaffoldTaskRecord::class);
		$list->setColumns('title, label');
		$this->add($list);
		$this->page->setIsPostBack(false);
		$this->page->runInit();
		$this->page->runLoad();
		$this->page->runPreRender();

		$headers = [];
		foreach ($list->getHeader()->getItems() as $item) {
			$headers[] = $item->getData();
		}
		$this->assertSame(['Title', 'Label'], $headers);
		$this->assertCount(2 + 4, $list->getSort()->getItems());
		$fields = [];
		foreach ($list->getList()->getItems()->itemAt(1)->_properties->getItems() as $item) {
			$fields[] = $item->getData();
		}
		$this->assertSame(['second', 'red'], $fields);
		$this->assertSame([2], array_map('intval', $list->getList()->getItems()->itemAt(1)->getCustomData()), 'The key is kept when its column is not shown.');
	}

	public function testColumns_scaffoldViewPassesTheListsToItsParts()
	{
		$view = new TScaffoldView();
		$view->setID('view');
		$view->setRecordClass(ScaffoldTaskRecord::class);
		$view->setColumns('title, memo');
		$view->setExcludedColumns('memo');
		$view->setReadOnlyColumns('title');
		$this->add($view);
		$view->getListView()->setExcludedColumns('version');
		$this->page->setIsPostBack(false);
		$this->page->runInit();
		$this->page->runLoad();
		$this->page->runPreRender();

		foreach ([$view->getListView(), $view->getEditView(), $view->getSearchControl()] as $part) {
			$this->assertSame('title, memo', $part->getColumns());
			$this->assertSame('memo', $part->getExcludedColumns());
			$this->assertSame('title', $part->getReadOnlyColumns());
		}
	}

	public function testColumns_searchCoversTheShownColumns()
	{
		$list = new TScaffoldListView();
		$list->setID('list');
		$list->setRecordClass(ScaffoldTaskRecord::class);
		$this->add($list);
		$search = new TScaffoldSearch();
		$search->setID('search');
		$search->setRecordClass(ScaffoldTaskRecord::class);
		$search->setListViewID('list');
		$search->setColumns('title');
		$this->add($search);
		$this->page->runInit();
		$this->page->runLoad();
		$search->getSearchText()->setText('red');
		$search->bubbleEvent($search->getSearchButton(), $this->command('search'));

		$this->assertStringContainsString('title', $list->getSearchExpression());
		$this->assertStringNotContainsString('label', $list->getSearchExpression());
	}

	// ----- null inputs

	public function testNullInputs_checkBoxAndDateOfANullableColumnGetANullBox()
	{
		$edit = $this->newEditView(1);
		$this->display();

		$this->assertTrue($this->item($edit, 'done')->_input->findControl('scaffold_null')->getChecked());
		$this->assertTrue($this->item($edit, 'due')->_input->findControl('scaffold_null')->getChecked());
		$this->assertNull($this->item($edit, 'memo')->_input->findControl('scaffold_null'), 'A text box shows a blank.');
		$this->assertNull($this->item($edit, 'title')->_input->findControl('scaffold_null'), 'The column does not allow null.');
	}

	public function testNullInputs_aSaveKeepsTheNullValuesOfTheRow()
	{
		$edit = $this->newEditView(1);
		$this->display();
		$this->assertSame('', $this->item($edit, 'label')->_input->findControl('scaffold_input')->getText(), 'The row holds null, not the default.');
		$this->item($edit, 'title')->_input->findControl('scaffold_input')->setText('renamed');

		$this->assertFalse($this->save($edit));

		$row = $this->row(1);
		$this->assertSame('renamed', $row['title']);
		$this->assertNull($row['done']);
		$this->assertNull($row['due']);
		$this->assertNull($row['memo']);
		$this->assertNull($row['label']);
	}

	public function testNullInputs_uncheckedBoxWritesTheInputAndCheckedBoxWritesNull()
	{
		$edit = $this->newEditView(1);
		$this->display();
		$this->item($edit, 'done')->_input->findControl('scaffold_null')->setChecked(false);
		$this->item($edit, 'done')->_input->findControl('scaffold_input')->setChecked(true);
		$this->assertFalse($this->save($edit));
		$this->assertSame(1, (int) $this->row(1)['done']);

		$this->tearDown();
		$this->setUp();
		$edit = $this->newEditView(2);
		$this->display();
		$this->assertFalse($this->item($edit, 'done')->_input->findControl('scaffold_null')->getChecked());
		$this->assertFalse($this->item($edit, 'due')->_input->findControl('scaffold_null')->getChecked());
		$this->item($edit, 'due')->_input->findControl('scaffold_null')->setChecked(true);
		$this->assertFalse($this->save($edit));
		$this->assertNull($this->row(2)['due']);
		$this->assertSame(1, (int) $this->row(2)['done']);
	}

	public function testNullInputs_blankTextKeepsAnEmptyStringAndClearsToNull()
	{
		$edit = $this->newEditView(2);
		$this->display();
		$this->item($edit, 'label')->_input->findControl('scaffold_input')->setText('');
		$this->assertFalse($this->save($edit));

		$this->assertSame('', $this->row(2)['memo'], 'The row held an empty string.');
		$this->assertNull($this->row(2)['label'], 'A cleared value is null.');
	}

	public function testNullInputs_newRecordShowsTheDefaultAndWritesNullForBlankText()
	{
		$edit = $this->newEditView();
		$this->display();
		$this->assertSame('7', (string) $this->item($edit, 'label')->_input->findControl('scaffold_input')->getText());
		$this->assertTrue($this->item($edit, 'due')->_input->findControl('scaffold_null')->getChecked());
		$this->item($edit, 'title')->_input->findControl('scaffold_input')->setText('third');

		$this->assertFalse($this->save($edit));

		$row = ScaffoldTaskRecord::$conn->createCommand("SELECT * FROM scaffold_tasks WHERE title = 'third'")->queryRow();
		$this->assertSame('7', (string) $row['label']);
		$this->assertNull($row['memo']);
		$this->assertNull($row['due']);
		$this->assertNull($row['done']);
	}

	public function testNullInputs_offBuildsTheVersionOneForm()
	{
		$edit = $this->newEditView(1);
		$edit->setNullInputs(false);
		$this->assertFalse($edit->getNullInputs());
		$this->display();

		$this->assertNull($this->item($edit, 'done')->_input->findControl('scaffold_null'));
		$this->assertSame('7', (string) $this->item($edit, 'label')->_input->findControl('scaffold_input')->getText());
		$this->assertFalse($this->save($edit));
		$this->assertSame('', $this->row(1)['memo']);
		$this->assertNotNull($this->row(1)['due']);
	}

	// ----- save result

	public function testSave_raisesOnSavedWithTheRecord()
	{
		$edit = $this->newEditView(2);
		$events = [];
		$edit->OnSaved[] = function ($sender, $param) use (&$events) {
			$events[] = $param;
		};
		$edit->OnSaveFailed[] = fn () => $this->fail('The record is saved.');
		$this->display();
		$this->item($edit, 'title')->_input->findControl('scaffold_input')->setText('renamed');

		$this->assertFalse($this->save($edit));

		$this->assertCount(1, $events);
		$this->assertInstanceOf(TScaffoldSaveEventParameter::class, $events[0]);
		$this->assertSame('renamed', $events[0]->getRecord()->title);
		$this->assertNull($events[0]->getException());
		$this->assertFalse($edit->getMessageLabel()->getVisible(false));
	}

	public function testSave_aRefusedSaveKeepsTheFormAndShowsTheMessage()
	{
		$edit = $this->newEditView(2);
		$edit->setSaveFailedMessage('Not saved.');
		$failed = [];
		$edit->OnSaveFailed[] = function ($sender, $param) use (&$failed) {
			$failed[] = $param;
		};
		$this->display();
		$this->item($edit, 'title')->_input->findControl('scaffold_input')->setText('renamed');
		ScaffoldTaskRecord::$refuse = true;

		$this->assertTrue($this->save($edit), 'The command does not bubble, so the form stays.');

		$this->assertSame('second', $this->row(2)['title']);
		$this->assertCount(1, $failed);
		$this->assertNull($failed[0]->getException());
		$this->assertSame('Not saved.', $edit->getMessageLabel()->getText());
		$this->assertTrue($edit->getMessageLabel()->getVisible(false));
	}

	public function testSave_aStaleRowKeepsTheFormAndShowsTheStaleMessage()
	{
		$edit = $this->newEditView(2);
		$failed = [];
		$edit->OnSaveFailed[] = function ($sender, $param) use (&$failed) {
			$failed[] = $param;
		};
		$this->display();
		$this->item($edit, 'title')->_input->findControl('scaffold_input')->setText('renamed');
		ScaffoldTaskRecord::$conn->createCommand('UPDATE scaffold_tasks SET version = 2 WHERE id = 2')->execute();

		$this->assertTrue($this->save($edit));

		$this->assertSame('second', $this->row(2)['title']);
		$this->assertInstanceOf(TActiveRecordStaleException::class, $failed[0]->getException());
		$this->assertSame($edit->getStaleMessage(), $edit->getMessageLabel()->getText());
	}
}
