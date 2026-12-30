<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TRecordConnection;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordConfigurationException;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordConfig;
use Prado\Data\ActiveRecord\TActiveRecordDefinition;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDataSourceConfig;
use Prado\Data\TDbConnection;
use Prado\Prado;
use Prado\Test\Unit\PradoUnit;

#[TRecordTable('cn_customer')]
class CnCustomer extends TActiveRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var CnSale[] */
	#[THasMany(CnSale::class, 'customer_id')]
	public array $sales;
}

#[TRecordConnection('Reporting')]
#[TRecordTable('cn_sale')]
class CnSale extends TActiveRecord
{
	public ?int $id = null;
	public ?int $customer_id = null;
	public ?int $amount = null;

	#[TBelongsTo(CnCustomer::class, 'customer_id')]
	public ?CnCustomer $customer;
}

class CnBigSale extends CnSale
{
}

#[TRecordConnection('nowhere')]
#[TRecordTable('cn_sale')]
class CnLost extends TActiveRecord
{
	public ?int $id = null;
}

#[TRecordConnection('')]
#[TRecordTable('cn_customer')]
class CnUnnamed extends TActiveRecord
{
	public ?int $id = null;
	public ?string $name = null;
}

/**
 * Covers the named connections of the record manager and the record classes that use them.
 */
class TActiveRecordConnectionTest extends TestCase
{
	private TActiveRecordManager $previous;
	private TActiveRecordManager $manager;
	private TDbConnection $main;
	private TDbConnection $reporting;
	private array $modules = [];

	protected function setUp(): void
	{
		$this->previous = TActiveRecordManager::getInstance();
		$this->manager = new TActiveRecordManager();
		TActiveRecordManager::getInstance($this->manager);
		$this->modules = PradoUnit::getProp(Prado::getApplication(), '_modules');

		$this->main = new TDbConnection('sqlite::memory:');
		$this->main->setActive(true);
		$this->main->getPdoInstance()->exec("CREATE TABLE cn_customer (id integer PRIMARY KEY, name varchar(20)); INSERT INTO cn_customer VALUES (1, 'ann'); INSERT INTO cn_customer VALUES (2, 'ben');");
		$this->reporting = new TDbConnection('sqlite::memory:');
		$this->reporting->setActive(true);
		$this->reporting->getPdoInstance()->exec('CREATE TABLE cn_sale (id integer PRIMARY KEY, customer_id integer, amount integer); INSERT INTO cn_sale VALUES (1, 1, 10); INSERT INTO cn_sale VALUES (2, 1, 20); INSERT INTO cn_sale VALUES (3, 2, 30);');
		$this->manager->setDbConnection($this->main);
		$this->manager->addConnection('reporting', $this->reporting);
	}

	protected function tearDown(): void
	{
		PradoUnit::setProp(Prado::getApplication(), '_modules', $this->modules);
		TActiveRecordManager::getInstance($this->previous);
	}

	private function assertCode(string $code, callable $call): void
	{
		try {
			$call();
			$this->fail($code);
		} catch (TActiveRecordException $e) {
			$this->assertSame($code, $e->getErrorCode());
		}
	}

	public function testManager_holdsConnectionsByName()
	{
		$this->assertTrue($this->manager->hasConnection('REPORTING'));
		$this->assertFalse($this->manager->hasConnection('archive'));
		$this->assertSame($this->reporting, $this->manager->getConnection('Reporting'));
		$this->assertSame(['reporting'], $this->manager->getConnectionNames());

		$this->manager->removeConnection('Reporting');
		$this->assertFalse($this->manager->hasConnection('reporting'));
		$this->assertSame([], $this->manager->getConnectionNames());
		$this->assertTrue($this->reporting->getActive(), 'A removed connection stays open.');
	}

	public function testManager_functionCreatesTheConnectionAtFirstUse()
	{
		$calls = 0;
		$archive = new TDbConnection('sqlite::memory:');
		$this->manager->addConnection('archive', function () use (&$calls, $archive) {
			$calls++;
			return $archive;
		});

		$this->assertTrue($this->manager->hasConnection('archive'));
		$this->assertSame(0, $calls);
		$this->assertFalse($archive->getActive());
		$this->assertSame($archive, $this->manager->getConnection('archive'));
		$this->assertTrue($archive->getActive(), 'A connection is returned active.');
		$this->assertSame($archive, $this->manager->getConnection('ARCHIVE'));
		$this->assertSame(1, $calls);
		$this->assertSame(['reporting', 'archive'], $this->manager->getConnectionNames());
	}

	public function testManager_errors()
	{
		$this->assertCode('ar_connection_unknown', fn () => $this->manager->getConnection('archive'));
		$this->assertCode('ar_connection_invalid', fn () => $this->manager->addConnection('bad', 'not a connection'));
		$this->assertFalse($this->manager->hasConnection('bad'));
		$this->manager->addConnection('empty', fn () => null);
		$this->assertCode('ar_connection_invalid', fn () => $this->manager->getConnection('empty'));
		try {
			$this->manager->getConnection('archive');
		} catch (TActiveRecordConfigurationException $e) {
			$this->assertStringContainsString('reporting, empty', $e->getMessage());
		}
	}

	public function testRecordClass_usesTheConnectionItNames()
	{
		$this->assertSame('Reporting', TActiveRecordDefinition::of(CnSale::class)->getConnectionName());
		$this->assertSame('Reporting', TActiveRecordDefinition::of(CnBigSale::class)->getConnectionName(), 'A subclass inherits the name.');
		$this->assertNull(TActiveRecordDefinition::of(CnCustomer::class)->getConnectionName());
		$this->assertNull(TActiveRecordDefinition::of(CnUnnamed::class)->getConnectionName());

		$this->assertSame($this->reporting, CnSale::finder()->getDbConnection());
		$this->assertSame($this->reporting, (new CnBigSale())->getDbConnection());
		$this->assertSame($this->main, CnCustomer::finder()->getDbConnection());
		$this->assertSame($this->main, (new CnUnnamed())->getDbConnection());

		$this->assertSame(3, CnSale::finder()->count());
		$this->assertSame(60, (int) CnSale::query()->sum('amount'));
		$this->assertSame(['ann', 'ben'], array_map(fn ($customer) => $customer->name, CnCustomer::query()->orderBy('id')->all()));
		$this->assertCode('ar_connection_unknown', fn () => CnLost::finder()->findAll());
	}

	public function testRecord_writesToItsConnection()
	{
		$sale = new CnSale(['customer_id' => 2, 'amount' => 5]);
		$this->assertTrue($sale->save());

		$this->assertEquals(4, $this->reporting->createCommand('SELECT COUNT(*) FROM cn_sale')->queryScalar());
		$sale->amount = 6;
		$sale->save();
		$this->assertEquals(6, $this->reporting->createCommand('SELECT amount FROM cn_sale WHERE id = ' . $sale->id)->queryScalar());
		$sale->delete();
		$this->assertEquals(3, $this->reporting->createCommand('SELECT COUNT(*) FROM cn_sale')->queryScalar());
	}

	public function testRecord_ownConnectionComesFirstAndTheDefaultFollowsTheManager()
	{
		$other = new TDbConnection('sqlite::memory:');
		$other->setActive(true);
		$other->getPdoInstance()->exec('CREATE TABLE cn_sale (id integer PRIMARY KEY, customer_id integer, amount integer); CREATE TABLE cn_customer (id integer PRIMARY KEY, name varchar(20));');
		$sale = new CnSale();
		$sale->setDbConnection($other);
		$this->assertSame($other, $sale->getDbConnection());

		$this->manager->setDbConnection($other);
		$this->assertSame($other, CnCustomer::finder()->getDbConnection());
		$this->assertSame($this->reporting, CnSale::finder()->getDbConnection());
		$this->assertSame(0, CnCustomer::finder()->count());

		$this->manager->addConnection('reporting', $other);
		$this->assertSame($other, CnSale::finder()->getDbConnection(), 'A name that is added again takes the new connection.');
	}

	public function testRelations_loadAcrossConnectionsAndJoinsDoNot()
	{
		$customers = CnCustomer::query()->with('sales')->orderBy('id')->all();
		$this->assertSame([[10, 20], [30]], array_map(fn ($customer) => array_map(fn ($sale) => $sale->amount, $customer->sales), $customers));
		$this->assertSame('ann', CnSale::finder()->findByPk(1)->customer->name);
		$this->assertSame(2, $customers[0]->sales()->count());

		$this->assertCode('ar_query_join_connection', fn () => CnCustomer::query()->join('sales')->all());
		$this->assertCode('ar_query_join_connection', fn () => CnSale::query()->leftJoin('customer')->all());
		$this->assertCode('ar_query_join_connection', fn () => CnCustomer::query()->withCount('sales')->all());
	}

	public function testTransaction_runsOnTheConnectionOfTheClass()
	{
		try {
			CnSale::transaction(function ($connection) {
				$this->assertSame($this->reporting, $connection);
				(new CnSale(['customer_id' => 1, 'amount' => 99]))->save();
				(new CnCustomer(['name' => 'kept']))->save();
				throw new \RuntimeException('undo');
			});
			$this->fail('The function throws.');
		} catch (\RuntimeException $e) {
			$this->assertSame('undo', $e->getMessage());
		}
		$this->assertEquals(3, $this->reporting->createCommand('SELECT COUNT(*) FROM cn_sale')->queryScalar());
		$this->assertEquals(3, $this->main->createCommand('SELECT COUNT(*) FROM cn_customer')->queryScalar(), 'A transaction covers one connection.');

		CnCustomer::transaction(fn ($connection) => $this->assertSame($this->main, $connection));
	}

	public function testConfig_connectionsProperty()
	{
		$config = new TActiveRecordConfig();
		$this->assertSame('', $config->getConnections());
		$this->assertSame([], $config->getConnectionModules());

		$config->setConnections(' reporting = reportdb , archive=archivedb, ');
		$this->assertSame(' reporting = reportdb , archive=archivedb, ', $config->getConnections());
		$this->assertSame(['reporting' => 'reportdb', 'archive' => 'archivedb'], $config->getConnectionModules());

		foreach (['reporting', 'reporting=', '=reportdb', 'a=b=c'] as $value) {
			$config->setConnections($value);
			$this->assertCode('ar_connections_invalid', fn () => $config->getConnectionModules());
		}
	}

	public function testConfig_initAddsTheConnectionsOfTheModules()
	{
		$app = Prado::getApplication();
		$source = new TDataSourceConfig();
		$source->getDbConnection()->setConnectionString('sqlite::memory:');
		$app->setModule('cn-reportdb', $source);

		$config = new TActiveRecordConfig();
		$config->getDbConnection()->setConnectionString('sqlite::memory:');
		$config->setConnections('reporting=cn-reportdb, missing=cn-nothing');
		$app->setModule('cn-activerecord', $config);
		$config->init(null);

		$manager = TActiveRecordManager::getInstance();
		$this->assertNotSame($this->manager, $manager);
		$this->assertSame(['reporting', 'missing'], $manager->getConnectionNames());
		$this->assertFalse($source->getDbConnection()->getActive(), 'A connection opens at its first use.');
		$this->assertSame($source->getDbConnection(), $manager->getConnection('reporting'));
		$this->assertTrue($source->getDbConnection()->getActive());
		$this->expectException(\Prado\Exceptions\TConfigurationException::class);
		$manager->getConnection('missing');
	}
}
