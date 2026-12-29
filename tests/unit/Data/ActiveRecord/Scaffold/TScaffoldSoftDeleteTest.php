<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Scaffold;

use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Scaffold\TScaffoldEditView;
use Prado\Data\ActiveRecord\Scaffold\TScaffoldListView;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Web\UI\WebControls\TButton;

/**
 * The scaffold_items table as a soft-deleting class: the notes column holds the time
 * of the delete.
 */
#[TRecordTable('scaffold_items')]
class ScaffoldSoftItemRecord extends TActiveRecord
{
	public $id;
	public $item_name;

	#[TRecordDeletedAt]
	public $notes;

	public $price;

	public function getDbConnection()
	{
		return ScaffoldFixture::getConnection();
	}
}

/**
 * Covers the Scaffold controls over a record class with TRecordDeletedAt: the list
 * shows and counts the rows that are not deleted, its delete command keeps the row,
 * and the edit view loads no deleted row.
 */
class TScaffoldSoftDeleteTest extends ScaffoldTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		// Rows 2 and 4 are deleted; the others are not.
		ScaffoldFixture::getConnection()->createCommand("UPDATE scaffold_items SET notes = CASE WHEN id IN (2, 4) THEN '2024-01-01 00:00:00' ELSE NULL END")->execute();
	}

	private function display(): TScaffoldListView
	{
		$list = new TScaffoldListView();
		$list->setID('list');
		$list->setRecordClass(ScaffoldSoftItemRecord::class);
		$this->add($list);
		$this->page->setIsPostBack(false);
		$this->page->runInit();
		$this->page->runLoad();
		$this->page->runPreRender();
		return $list;
	}

	private function shownNames(TScaffoldListView $list): array
	{
		$names = [];
		foreach ($list->getList()->getItems() as $item) {
			$names[] = $item->getData()->item_name;
		}
		return $names;
	}

	public function testList_showsAndCountsTheRowsThatAreNotDeleted()
	{
		$list = $this->display();

		$this->assertSame(ScaffoldFixture::ROWS - 2, $list->getList()->getVirtualItemCount());
		$names = $this->shownNames($list);
		$this->assertSame(['item 01', 'item 03', 'item 05'], array_slice($names, 0, 3));
		$this->assertNotContains('item 02', $names);
	}

	public function testDeleteCommand_marksTheRowAndTheListLeavesItOut()
	{
		$list = $this->display();
		$item = $list->getList()->getItems()->itemAt(1);
		$this->assertSame('item 03', $item->getData()->item_name);
		foreach ($item->findControlsByType(TButton::class) as $button) {
			if ($button->getCommandName() === 'delete') {
				$button->onCommand($this->command('delete'));
			}
		}

		$this->assertCount(ScaffoldFixture::ROWS, ScaffoldFixture::names(), 'The row is kept.');
		$this->assertCount(ScaffoldFixture::ROWS - 3, ScaffoldFixture::names('notes IS NULL'));
		$this->assertNotContains('item 03', ScaffoldFixture::names('notes IS NULL'));

		$list->onPreRender(null);
		$this->assertSame(ScaffoldFixture::ROWS - 3, $list->getList()->getVirtualItemCount());
		$this->assertNotContains('item 03', $this->shownNames($list));
	}

	public function testEditView_loadsNoDeletedRow()
	{
		$finder = ScaffoldSoftItemRecord::finder();
		$previous = $finder->getInvalidFinderResult();
		$finder->setInvalidFinderResult('Null');
		try {
			$edit = new TScaffoldEditView();
			$edit->setID('edit');
			$edit->setRecordClass(ScaffoldSoftItemRecord::class);
			$this->add($edit);

			$edit->setRecordPk([1]);
			$this->assertSame('item 01', $this->currentRecord($edit)?->item_name);

			$edit->setRecordPk([2]);
			try {
				$this->currentRecord($edit);
				$this->fail('Row 2 is deleted, so the edit view finds no record.');
			} catch (\Prado\Exceptions\TConfigurationException $e) {
				$this->assertSame('scaffold_invalid_record_pk', $e->getErrorCode());
			}
		} finally {
			$finder->setInvalidFinderResult($previous);
		}
	}

	private function currentRecord(TScaffoldEditView $edit)
	{
		$method = new \ReflectionMethod($edit, 'getCurrentRecord');
		return $method->invoke($edit);
	}
}
