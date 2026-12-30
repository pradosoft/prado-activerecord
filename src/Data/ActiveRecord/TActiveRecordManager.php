<?php

declare(strict_types=1);

/**
 * TActiveRecordManager class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use Prado\Prado;
use Prado\Caching\ICache;
use Prado\TPropertyValue;

/**
 * TActiveRecordManager class
 *
 * TActiveRecordManager provides the default DB connection,
 * default active record gateway, and table meta data inspector.
 *
 * The default connection can be set as follows:
 * ```php
 * TActiveRecordManager::getInstance()->setDbConnection($conn);
 * ```
 * All new active record created after setting the
 * {@see DbConnection setDbConnection()} will use that connection unless
 * the custom ActiveRecord class overrides the ActiveRecord::getDbConnection().
 *
 * Set the {@see setCache Cache} property to an ICache object to allow
 * the active record gateway to cache the table meta data information.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TActiveRecordManager extends \Prado\TComponent
{
	/**
	 * The gateway class the manager creates when `GatewayClass` is not set.
	 */
	public const DEFAULT_GATEWAY_CLASS = \Prado\Data\ActiveRecord\TActiveRecordGateway::class;

	/**
	 * Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordManager::DEFAULT_GATEWAY_CLASS DEFAULT_GATEWAY_CLASS}
	 * @var string
	 */
	private $_gatewayClass = self::DEFAULT_GATEWAY_CLASS;

	private $_gateway;
	private $_connection;

	private $_cache;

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

	private ?TActiveRecordSession $_session = null;

	/** @var array<string, callable|\Prado\Data\IDataConnection> the named connections, or the functions that create them */
	private array $_connections = [];

	/** @var ?callable */
	private $_userIdProvider;

	/**
	 * @return ICache application cache.
	 */
	public function getCache()
	{
		return $this->_cache;
	}

	/**
	 * @param ICache $value application cache
	 */
	public function setCache($value)
	{
		$this->_cache = $value;
	}

	/**
	 * @param \Prado\Data\TDbConnection $conn default database connection
	 */
	public function setDbConnection($conn)
	{
		$this->_connection = $conn;
	}

	/**
	 * @return \Prado\Data\TDbConnection default database connection
	 */
	public function getDbConnection()
	{
		return $this->_connection;
	}

	/**
	 * Adds a connection under a name. A record class with
	 * {@see Attributes\TRecordConnection} of the name uses it.
	 * ```php
	 * $manager->addConnection('reporting', new TDbConnection($dsn, $user, $password));
	 * $manager->addConnection('archive', fn () => Prado::getApplication()->getModule('archivedb')->getDbConnection());
	 * ```
	 * @param string $name the name; names match without regard to case.
	 * @param callable|\Prado\Data\IDataConnection $connection the connection, or a function
	 *   without arguments that returns it. The function runs at the first use.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function addConnection(string $name, $connection): void
	{
		if (!$connection instanceof \Prado\Data\IDataConnection && !is_callable($connection)) {
			throw new Exceptions\TActiveRecordConfigurationException('ar_connection_invalid', $name);
		}
		$this->_connections[strtolower($name)] = $connection;
	}

	/**
	 * @param string $name the name of a connection.
	 * @return bool true when {@see addConnection()} added a connection of the name.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function hasConnection(string $name): bool
	{
		return isset($this->_connections[strtolower($name)]);
	}

	/**
	 * Returns a named connection, active.
	 * @param string $name the name of a connection.
	 * @throws Exceptions\TActiveRecordConfigurationException when no connection has the name
	 *   (`ar_connection_unknown`), or its function returns no connection (`ar_connection_invalid`).
	 * @return \Prado\Data\IDataConnection the connection.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getConnection(string $name)
	{
		$key = strtolower($name);
		if (!isset($this->_connections[$key])) {
			throw new Exceptions\TActiveRecordConfigurationException('ar_connection_unknown', $name, implode(', ', $this->getConnectionNames()));
		}
		$connection = $this->_connections[$key];
		if (!$connection instanceof \Prado\Data\IDataConnection) {
			$connection = $connection();
			if (!$connection instanceof \Prado\Data\IDataConnection) {
				throw new Exceptions\TActiveRecordConfigurationException('ar_connection_invalid', $name);
			}
			$this->_connections[$key] = $connection;
		}
		$connection->setActive(true);
		return $connection;
	}

	/**
	 * Removes a named connection. The connection stays open.
	 * @param string $name the name of a connection.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function removeConnection(string $name): void
	{
		unset($this->_connections[strtolower($name)]);
	}

	/**
	 * @return string[] the names of the connections, in lower case.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getConnectionNames(): array
	{
		return array_map('strval', array_keys($this->_connections));
	}

	/**
	 * @param null|mixed $self
	 * @return TActiveRecordManager static instance of record manager.
	 */
	public static function getInstance($self = null)
	{
		static $instance;
		if ($self !== null) {
			$instance = $self;
		} elseif ($instance === null) {
			$instance = new self();
		}
		return $instance;
	}

	/**
	 * @return TActiveRecordGateway record gateway.
	 */
	public function getRecordGateway()
	{
		if ($this->_gateway === null) {
			$this->_gateway = $this->createRecordGateway();
		}
		return $this->_gateway;
	}

	/**
	 * @return TActiveRecordGateway default record gateway.
	 */
	protected function createRecordGateway()
	{
		return Prado::createComponent($this->getGatewayClass(), $this);
	}

	/**
	 * Set implementation class of ActiveRecordGateway
	 * @param string $value
	 */
	public function setGatewayClass($value)
	{
		$this->_gateway = null;
		$this->_gatewayClass = (string) $value;
	}

	/**
	 * @return string the implementation class of ActiveRecordGateway. Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordManager::DEFAULT_GATEWAY_CLASS DEFAULT_GATEWAY_CLASS}
	 */
	public function getGatewayClass()
	{
		return $this->_gatewayClass;
	}

	/**
	 * @return string|TActiveRecordInvalidFinderResult Defaults to '{@see \Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::Exception Exception}'.
	 * @since 3.1.5
	 * @see setInvalidFinderResult
	 */
	public function getInvalidFinderResult()
	{
		return $this->_invalidFinderResult;
	}

	/**
	 * Define the way an active record finder react if an invalid magic-finder invoked
	 * @param string|TActiveRecordInvalidFinderResult $value * @since 3.1.5
	 * @see getInvalidFinderResult
	 */
	public function setInvalidFinderResult($value)
	{
		$this->_invalidFinderResult = TPropertyValue::ensureEnum($value, \Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::class);
	}

	/**
	 * @return ?callable the function that returns the identity of the current user.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getUserIdProvider(): ?callable
	{
		return $this->_userIdProvider;
	}

	/**
	 * Sets the function that names the current user for the properties with
	 * {@see Attributes\TRecordCreatedBy} and {@see Attributes\TRecordUpdatedBy}.
	 * ```php
	 * TActiveRecordManager::getInstance()->setUserIdProvider(fn () => $session['user_id'] ?? null);
	 * ```
	 * @param ?callable $value a function without arguments that returns the identity or
	 *   null; null restores the application user.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setUserIdProvider(?callable $value): void
	{
		$this->_userIdProvider = $value;
	}

	/**
	 * Returns the identity of the current user.
	 *
	 * | Source | Identity |
	 * |---|---|
	 * | {@see setUserIdProvider()} was given a function | what the function returns |
	 * | the application has a user who is not a guest | the name of the user |
	 * | any other | null |
	 * @return mixed the identity, or null when there is no user.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getCurrentUserId(): mixed
	{
		if (($provider = $this->getUserIdProvider()) !== null) {
			return $provider();
		}
		$user = Prado::getApplication()?->getUser();
		if ($user instanceof \Prado\Security\IUser && !$user->getIsGuest()) {
			return $user->getName();
		}
		return null;
	}

	/**
	 * @return ?TActiveRecordSession the identity map that the finders read and fill;
	 *   null, the default, when every read builds new records.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getSession(): ?TActiveRecordSession
	{
		return $this->_session;
	}

	/**
	 * Sets the identity map of the finders. A session that is set for a whole request
	 * gives one object per row for that request; {@see TActiveRecord::session()}
	 * sets one for the time of a function.
	 * @param ?TActiveRecordSession $value the session, or null for none.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setSession(?TActiveRecordSession $value): void
	{
		$this->_session = $value;
	}

	/**
	 * @return string|TActiveRecordLazyLoading what the first read of a relation property does for a
	 *   record that was read with other records. Defaults to
	 *   '{@see \Prado\Data\ActiveRecord\TActiveRecordLazyLoading::Batch Batch}'.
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
