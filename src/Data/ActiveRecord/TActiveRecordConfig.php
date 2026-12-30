<?php

declare(strict_types=1);

/**
 * TActiveRecordConfig class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use Prado\Data\TDataSourceConfig;
use Prado\IModuleDependency;
use Prado\Prado;
use Prado\Shell\Actions\TActiveRecordAction;
use Prado\Shell\Actions\TActiveRecordMigrationAction;
use Prado\Shell\TShellApplication;
use Prado\TPropertyValue;

/**
 * TActiveRecordConfig module configuration class.
 *
 * Database configuration for the default ActiveRecord manager instance.
 *
 * XML configuration style:
 * ```xml
 * <modules>
 * 	<module class="Prado\Data\ActiveRecord\TActiveRecordConfig" EnableCache="true">
 * 		<database ConnectionString="mysql:host=localhost;dbname=test"
 * 			Username="dbuser" Password="dbpass" />
 * 	</module>
 * </modules>
 * ```
 *
 * PHP configuration style:
 * ```php
 * return [
 *     'modules' => [
 *         'activerecord' => [
 *             'class' => 'Prado\Data\ActiveRecord\TActiveRecordConfig',
 *             'properties' => [
 *                 'EnableCache' => 'true',
 *             ],
 *             'database' => [
 *                 'ConnectionString' => 'mysql:host=localhost;dbname=test',
 *                 'Username' => 'dbuser',
 *                 'Password' => 'dbpass',
 *             ],
 *         ],
 *     ],
 * ];
 * ```
 *
 * MySQL database definition:
 * ```sql
 * CREATE TABLE `blogs` (
 *  `blog_id` int(10) unsigned NOT NULL auto_increment,
 *  `blog_name` varchar(255) NOT NULL,
 *  `blog_author` varchar(255) NOT NULL,
 *  PRIMARY KEY  (`blog_id`)
 * ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
 * ```
 *
 * Record php class:
 * ```php
 * class Blogs extends TActiveRecord
 * {
 * 	public $blog_id;
 *	public $blog_name;
 *	public $blog_author;
 *
 *	public static function finder($className=__CLASS__)
 *	{
 *		return parent::finder($className);
 *	}
 * }
 * ```
 *
 * Usage example:
 * ```php
 * class Home extends TPage
 * {
 * 	function onLoad($param)
 * 	{
 * 		$blogs = Blogs::finder()->findAll();
 *      print_r($blogs);
 * 	}
 * }
 * ```
 *
 * Command line:
 * When the application is a {@see \Prado\Shell\TShellApplication}, {@see init()} registers
 * {@see \Prado\Shell\Actions\TActiveRecordAction}, which adds the `activerecord/generate` and
 * `activerecord/generate-all` commands to `prado-cli`.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TActiveRecordConfig extends TDataSourceConfig implements IModuleDependency
{
	/**
	 * The manager class the module creates when `ManagerClass` is not set.
	 */
	public const DEFAULT_MANAGER_CLASS = \Prado\Data\ActiveRecord\TActiveRecordManager::class;
	/**
	 * The gateway class the manager creates when `GatewayClass` is not set.
	 */
	public const DEFAULT_GATEWAY_CLASS = \Prado\Data\ActiveRecord\TActiveRecordGateway::class;

	/**
	 * The default directory of the migration files, as a dot namespace.
	 * @since 2.0.0 of prado-activerecord
	 */
	public const DEFAULT_MIGRATION_PATH = 'Application.migrations';

	private string $_migrationPath = self::DEFAULT_MIGRATION_PATH;
	private string $_connections = '';

	private string $_migrationTable = \Prado\Data\ActiveRecord\Migrations\TMigrationManager::DEFAULT_TABLE;

	/**
	 * @return string the directory of the migration files that `prado-cli migrate` runs,
	 *   as a dot namespace or a path. Defaults to `Application.migrations`.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getMigrationPath(): string
	{
		return $this->_migrationPath;
	}

	/**
	 * @param string $value the directory of the migration files, as a dot namespace or a path.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setMigrationPath($value): void
	{
		$this->_migrationPath = TPropertyValue::ensureString($value);
	}

	/**
	 * @return string the version table of `prado-cli migrate`. Defaults to `ar_migrations`.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getMigrationTable(): string
	{
		return $this->_migrationTable;
	}

	/**
	 * @param string $value the version table.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setMigrationTable($value): void
	{
		$this->_migrationTable = TPropertyValue::ensureString($value);
	}

	/**
	 * Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordConfig::DEFAULT_GATEWAY_CLASS DEFAULT_MANAGER_CLASS}
	 * @var string
	 */
	private $_managerClass = self::DEFAULT_MANAGER_CLASS;

	/**
	 * Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordConfig::DEFAULT_GATEWAY_CLASS DEFAULT_GATEWAY_CLASS}
	 * @var string
	 */
	private $_gatewayClass = self::DEFAULT_GATEWAY_CLASS;

	/**
	 * @var TActiveRecordManager
	 */
	private $_manager;

	private $_enableCache = false;

	/**
	 * Defaults to '{@see \Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::Exception Exception}'
	 * since 2.0.0 of prado-activerecord; version 1 defaulted to 'Null'.
	 *
	 * @var string|TActiveRecordInvalidFinderResult
	 * @since 3.1.5
	 */
	private $_invalidFinderResult = TActiveRecordInvalidFinderResult::Exception;

	/**
	 * @var string|TActiveRecordLazyLoading
	 * @since 2.0.0 of prado-activerecord
	 */
	private $_lazyLoading = TActiveRecordLazyLoading::Batch;

	/**
	 * Initialize the active record manager.
	 * @param \Prado\Xml\TXmlDocument $xml xml configuration.
	 */
	public function init($xml)
	{
		parent::init($xml);
		$manager = $this->getManager();
		if ($this->getEnableCache() && ($cache = $this->getApplication()?->getCache())) {
			$manager->setCache($cache);
		}
		$manager->setDbConnection($this->getDbConnection());
		$manager->setInvalidFinderResult($this->getInvalidFinderResult());
		$manager->setLazyLoading($this->getLazyLoading());
		$manager->setGatewayClass($this->getGatewayClass());
		foreach ($this->getConnectionModules() as $name => $moduleID) {
			$manager->addConnection($name, fn () => $this->findConnectionByID($moduleID));
		}
		$this->installShellAction();
	}

	/**
	 * @return string the named connections, as `name=moduleID` pairs delimited by commas.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getConnections(): string
	{
		return $this->_connections;
	}

	/**
	 * Names more connections for record classes with
	 * {@see \Prado\Data\ActiveRecord\Attributes\TRecordConnection}. Each pair gives a name
	 * and the ID of a {@see TDataSourceConfig} module:
	 * ```xml
	 * <module id="reportdb" class="TDataSourceConfig"> ... </module>
	 * <module class="TActiveRecordConfig" ConnectionID="db" Connections="reporting=reportdb, archive=archivedb" />
	 * ```
	 * A connection opens at its first use.
	 * @param string $value `name=moduleID` pairs delimited by commas.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setConnections($value): void
	{
		$this->_connections = TPropertyValue::ensureString($value);
	}

	/**
	 * @throws Exceptions\TActiveRecordConfigurationException when a pair has no name or no module ID.
	 * @return array<string, string> connection name => module ID, from {@see getConnections()}.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getConnectionModules(): array
	{
		$modules = [];
		foreach (explode(',', $this->getConnections()) as $pair) {
			if (trim($pair) === '') {
				continue;
			}
			$parts = array_map('trim', explode('=', $pair));
			if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
				throw new Exceptions\TActiveRecordConfigurationException('ar_connections_invalid', trim($pair));
			}
			$modules[$parts[0]] = $parts[1];
		}
		return $modules;
	}

	/**
	 * Registers {@see \Prado\Shell\Actions\TActiveRecordAction} with the application when it
	 * is a {@see \Prado\Shell\TShellApplication}, so `prado-cli activerecord/generate` and
	 * `activerecord/generate-all` are available whenever this module is configured. An action
	 * that is already registered is kept.
	 * @since 1.0.0 of prado-activerecord
	 */
	protected function installShellAction(): void
	{
		$app = $this->getApplication();
		if ($app instanceof TShellApplication && !$app->hasShellActionClass(TActiveRecordAction::class)) {
			$app->addShellActionClass(TActiveRecordAction::class);
		}
		if ($app instanceof TShellApplication && !$app->hasShellActionClass(TActiveRecordMigrationAction::class)) {
			$app->addShellActionClass(TActiveRecordMigrationAction::class);
		}
	}

	/**
	 * Returns the forwarding ConnectionID that init() depends on, when set.
	 * init() eagerly materializes the connection via setDbConnection(); a
	 * forwarded TDataSourceConfig must have applied its <database> element
	 * first. Empty ConnectionID means the local <database> element configures
	 * the connection.
	 * @param bool $isPreInit true for the dyPreInit pass, false for the init() pass
	 * @return null|string the forwarding ConnectionID (empty if unset), or null for pre-init
	 * @since 4.4.0
	 */
	public function getModuleDependencies(bool $isPreInit): null|string|array
	{
		return $this->getConnectionID();
	}

	/**
	 * Returns the record manager of the module. The first call creates an instance of
	 * `ManagerClass` and makes it the manager that `TActiveRecordManager::getInstance()` returns.
	 * @return TActiveRecordManager the record manager.
	 */
	public function getManager()
	{
		if ($this->_manager === null) {
			$this->_manager = Prado::createComponent($this->getManagerClass());
		}
		return TActiveRecordManager::getInstance($this->_manager);
	}

	/**
	 * Set implementation class of ActiveRecordManager
	 * @param string $value
	 */
	public function setManagerClass($value)
	{
		$this->_managerClass = TPropertyValue::ensureString($value);
	}

	/**
	 * @return string the implementation class of ActiveRecordManager. Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordConfig::DEFAULT_GATEWAY_CLASS DEFAULT_MANAGER_CLASS}
	 */
	public function getManagerClass()
	{
		return $this->_managerClass;
	}

	/**
	 * Set implementation class of ActiveRecordGateway
	 * @param string $value
	 */
	public function setGatewayClass($value)
	{
		$this->_gatewayClass = TPropertyValue::ensureString($value);
	}

	/**
	 * @return string the implementation class of ActiveRecordGateway. Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordConfig::DEFAULT_GATEWAY_CLASS DEFAULT_GATEWAY_CLASS}
	 */
	public function getGatewayClass()
	{
		return $this->_gatewayClass;
	}

	/**
	 * Set true to cache the table meta data.
	 * @param bool $value true to cache the table meta data.
	 */
	public function setEnableCache($value)
	{
		$this->_enableCache = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return bool true if table meta data should be cached, false otherwise.
	 */
	public function getEnableCache()
	{
		return $this->_enableCache;
	}

	/**
	 * @return TActiveRecordInvalidFinderResult Defaults to '{@see \Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::Exception Exception}'.
	 * @see setInvalidFinderResult
	 * @since 3.1.5
	 */
	public function getInvalidFinderResult()
	{
		return $this->_invalidFinderResult;
	}

	/**
	 * Define the way an active record finder react if an invalid magic-finder invoked
	 *
	 * @param TActiveRecordInvalidFinderResult $value * @see getInvalidFinderResult
	 * @since 3.1.5
	 */
	public function setInvalidFinderResult($value)
	{
		$this->_invalidFinderResult = TPropertyValue::ensureEnum($value, \Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::class);
	}

	/**
	 * @return string|TActiveRecordLazyLoading what the first read of a relation property does for a
	 *   record that was read with other records. Defaults to
	 *   '{@see \Prado\Data\ActiveRecord\TActiveRecordLazyLoading::Batch Batch}'.
	 * @see TActiveRecordManager::getLazyLoading
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getLazyLoading()
	{
		return $this->_lazyLoading;
	}

	/**
	 * @param string|TActiveRecordLazyLoading $value Batch, Single, Log, or Exception.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setLazyLoading($value)
	{
		$this->_lazyLoading = TPropertyValue::ensureEnum($value, TActiveRecordLazyLoading::class);
	}
}
