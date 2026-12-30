<?php

declare(strict_types=1);

/**
 * TActiveRecordDefinition class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordConnection;
use Prado\Data\ActiveRecord\Attributes\TRecordRelation;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordCreatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordCreatedBy;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordEventHandler;
use Prado\Data\ActiveRecord\Attributes\TRecordGenerated;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedBy;
use Prado\Data\ActiveRecord\Attributes\TRecordUuid;
use Prado\Data\ActiveRecord\Attributes\TRecordVersion;
use Prado\Data\ActiveRecord\Casts\IRecordCast;
use Prado\Data\ActiveRecord\Casts\TDateTimeCast;
use Prado\Data\ActiveRecord\Casts\TEnumCast;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordConfigurationException;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\TComponentReflection;
use ReflectionProperty;

/**
 * TActiveRecordDefinition class
 *
 * TActiveRecordDefinition holds what a {@see TActiveRecord} class states about itself:
 * its table, its column to property mapping, and its relations. It reads the mapping
 * attributes and the class members that version 1 records declare.
 *
 * | Part | Attribute | Version 1 member | Precedence |
 * |---|---|---|---|
 * | table | {@see TRecordTable} on the class or a parent | `TABLE` constant, `table()` method | TRecordTable, then the gateway reads the members |
 * | column mapping | {@see TRecordColumn} on a public property | `$COLUMN_MAPPING` | `$COLUMN_MAPPING` over TRecordColumn over the property name |
 * | relations | {@see TRecordRelation} subclasses on a public property | `$RELATIONS` | the attribute over a `$RELATIONS` entry of the same name |
 * | casts | {@see TRecordColumn} `cast`, or the property type | none | the attribute over the type ({@see createCast()}) |
 *
 * {@see of()} builds one definition per class and keeps it for the process. The table
 * metadata of the database is separate: {@see TActiveRecordGateway::getRecordTableInfo()}
 * reads it from the connection.
 *
 * ```php
 * $definition = TActiveRecordDefinition::of(UserRecord::class);
 * $definition->getTableName();        // 'users', or null without TRecordTable
 * $definition->getColumnMapping();    // ['id' => 'id', 'email_address' => 'email', ...]
 * $definition->getRelations();        // ['orders' => ['orders', [TActiveRecord::HAS_MANY, OrderRecord::class]]]
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordDefinition
{
	/**
	 * @var array<class-string, TActiveRecordDefinition> the definitions built so far, by class name.
	 */
	private static array $_definitions = [];

	private string $_className;
	private ?string $_tableName = null;
	/** @var string[] */
	private array $_propertyNames = [];
	/** @var array<string, string> */
	private array $_scalarPropertyTypes = [];
	private ?string $_connectionName = null;
	/** @var array<string, bool> property name => whether an update reads it too */
	private array $_generatedProperties = [];
	/** @var array<string, int> property name => UUID version */
	private array $_uuidProperties = [];
	/** @var array<string, string[]> lower case event name => method names */
	private array $_eventHandlers = [];
	/** @var array<string, string> */
	private array $_columnMapping = [];
	/** @var array<string, array{0: string, 1: array}> */
	private array $_relations = [];
	/** @var string[] */
	private array $_lazyRelationProperties = [];
	/** @var string[] the relation properties that `save()` cascades to. */
	private array $_cascadeRelations = [];
	/** @var array<string, true> */
	private array $_uninitializedProperties = [];
	/** @var array<string, IRecordCast> */
	private array $_casts = [];
	/** @var ?string the name of the property with {@see TRecordVersion}. */
	private ?string $_versionProperty = null;
	/** @var array<string, string> attribute class => the name of the property with {@see TRecordCreatedAt}, {@see TRecordUpdatedAt}, or {@see TRecordDeletedAt}. */
	private array $_timeProperties = [];

	/**
	 * Returns the definition of a record class, built on the first call for the class.
	 * @param class-string<TActiveRecord> $className the record class.
	 * @return TActiveRecordDefinition the definition of the class.
	 */
	public static function of(string $className): self
	{
		return self::$_definitions[$className] ??= new self($className);
	}

	/**
	 * Reads the definition from the class.
	 * @param class-string<TActiveRecord> $className the record class.
	 */
	protected function __construct(string $className)
	{
		$this->_className = $className;
		$class = TComponentReflection::getReflectionClassByType($className);
		$tables = TComponentReflection::getClassAttributesByType($className, TRecordTable::class);
		if (isset($tables[0])) {
			$this->_tableName = $tables[0]->getName();
		}
		$connections = TComponentReflection::getClassAttributesByType($className, TRecordConnection::class);
		if (isset($connections[0]) && $connections[0]->getName() !== '') {
			$this->_connectionName = $connections[0]->getName();
		}

		$attributeColumns = [];
		$attributeRelations = [];
		foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
			if ($property->isStatic()) {
				continue;
			}
			$name = $property->getName();
			$this->_propertyNames[] = $name;
			$this->_columnMapping[strtolower($name)] = $name;
			if ($property->hasType() && !$property->hasDefaultValue()) {
				$this->_uninitializedProperties[$name] = true;
			}
			$type = $property->getType();
			if ($type instanceof \ReflectionNamedType && in_array($type->getName(), ['int', 'float', 'bool', 'string'], true)) {
				$this->_scalarPropertyTypes[$name] = $type->getName();
			}
			$cast = null;
			foreach ($property->getAttributes(TRecordColumn::class) as $attribute) {
				$column = $attribute->newInstance();
				if ($column->getName() !== null) {
					$attributeColumns[strtolower($column->getName())] = $name;
				}
				$cast = $column->getCast() ?? $cast;
			}
			if (count($property->getAttributes(TRecordVersion::class)) > 0) {
				if ($this->_versionProperty !== null) {
					throw new TActiveRecordConfigurationException('ar_version_multiple', $className, $this->_versionProperty, $name);
				}
				$this->_versionProperty = $name;
			}
			foreach ($property->getAttributes(TRecordGenerated::class) as $attribute) {
				$this->_generatedProperties[$name] = $attribute->newInstance()->getUpdate();
			}
			foreach ($property->getAttributes(TRecordUuid::class) as $attribute) {
				$version = $attribute->newInstance()->getVersion();
				if ($version !== 4 && $version !== 7) {
					throw new TActiveRecordConfigurationException('ar_uuid_version', $className, $name, $version);
				}
				$this->_uuidProperties[$name] = $version;
			}
			foreach ([TRecordCreatedAt::class, TRecordUpdatedAt::class, TRecordDeletedAt::class, TRecordCreatedBy::class, TRecordUpdatedBy::class] as $attributeClass) {
				if (count($property->getAttributes($attributeClass)) > 0) {
					if (isset($this->_timeProperties[$attributeClass])) {
						throw new TActiveRecordConfigurationException('ar_time_property_multiple', $className, substr((string) strrchr($attributeClass, '\\'), 1), $this->_timeProperties[$attributeClass], $name);
					}
					$this->_timeProperties[$attributeClass] = $name;
				}
			}
			$isRelation = false;
			foreach ($property->getAttributes(TRecordRelation::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
				$relation = $attribute->newInstance();
				$attributeRelations[strtolower($name)] = [$name, $relation->toRelationArray($className)];
				$isRelation = true;
				if ($relation->getCascade()) {
					$this->_cascadeRelations[] = $name;
				}
				if (isset($this->_uninitializedProperties[$name])) {
					$this->_lazyRelationProperties[] = $name;
				}
			}
			if (!$isRelation && ($cast = $this->createCast($property, $cast)) !== null) {
				$this->_casts[$name] = $cast;
			}
		}
		foreach ($attributeColumns as $column => $name) {
			$this->_columnMapping[$column] = $name;
		}
		$events = array_change_key_case(array_combine(TRecordEventHandler::EVENTS, TRecordEventHandler::EVENTS));
		$methods = [];
		foreach ($class->getMethods() as $method) {
			$attributes = $method->getAttributes(TRecordEventHandler::class);
			if (count($attributes) === 0) {
				continue;
			}
			if ($method->isStatic() || $method->isPrivate() || $method->isAbstract()) {
				throw new TActiveRecordConfigurationException('ar_event_handler_method', $className, $method->getName());
			}
			// The methods of a parent class come first.
			$depth = 0;
			for ($parent = $method->getDeclaringClass(); $parent = $parent->getParentClass();) {
				$depth++;
			}
			foreach ($attributes as $attribute) {
				$event = strtolower($attribute->newInstance()->getEvent());
				if (!isset($events[$event])) {
					throw new TActiveRecordConfigurationException('ar_event_handler_unknown', $className, $method->getName(), $attribute->newInstance()->getEvent(), implode(', ', TRecordEventHandler::EVENTS));
				}
				$methods[$event][] = [$depth, count($methods[$event] ?? []), $method->getName()];
			}
		}
		foreach ($methods as $event => $list) {
			usort($list, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
			$this->_eventHandlers[$event] = array_column($list, 2);
		}
		foreach ($class->getStaticPropertyValue('COLUMN_MAPPING') as $column => $name) {
			$this->_columnMapping[strtolower($column)] = $name;
		}
		foreach ($class->getStaticPropertyValue('RELATIONS') as $name => $relation) {
			$this->_relations[strtolower($name)] = [$name, $relation];
		}
		foreach ($attributeRelations as $key => $relation) {
			$this->_relations[$key] = $relation;
		}
		foreach ($this->_relations as [$name, $relation]) {
			if (isset($relation[5]) && $relation[5] !== '' && !in_array($relation[0] ?? null, [TActiveRecord::HAS_MANY, TActiveRecord::HAS_ONE], true)) {
				throw new TActiveRecordConfigurationException('ar_relation_inverse_type', $name, $className);
			}
		}
	}

	/**
	 * Returns the cast of a property: the one its {@see TRecordColumn} names, else the one
	 * its type selects.
	 *
	 * | Property type | Cast |
	 * |---|---|
	 * | a backed enum | {@see TEnumCast} of the enum |
	 * | a class that implements `DateTimeInterface`, or the interface | {@see TDateTimeCast} of the class |
	 * | any other | none |
	 * @param ReflectionProperty $property the property.
	 * @param null|IRecordCast|string $cast the cast or cast class name of the attribute.
	 * @throws TActiveRecordException when the named class is not an {@see IRecordCast}.
	 * @return ?IRecordCast the cast, or null when the value is stored as it is.
	 */
	protected function createCast(ReflectionProperty $property, null|IRecordCast|string $cast): ?IRecordCast
	{
		if ($cast instanceof IRecordCast) {
			return $cast;
		}
		if (is_string($cast)) {
			if (!is_a($cast, IRecordCast::class, true) || !class_exists($cast)) {
				throw new TActiveRecordException('ar_cast_class_invalid', $cast, $this->getClassName(), $property->getName(), IRecordCast::class);
			}
			return new $cast();
		}
		$type = $property->getType();
		if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
			$typeName = $type->getName();
			if (is_subclass_of($typeName, \BackedEnum::class)) {
				return new TEnumCast($typeName);
			}
			if (is_a($typeName, \DateTimeInterface::class, true)) {
				return new TDateTimeCast($typeName);
			}
		}
		return null;
	}

	/**
	 * @return ?string the name of the property with {@see TRecordVersion}; null when the
	 *   record class has no optimistic locking.
	 */
	public function getVersionProperty(): ?string
	{
		return $this->_versionProperty;
	}

	/**
	 * @return ?string the name of the property with {@see TRecordCreatedAt}; null when the class has none.
	 */
	public function getCreatedAtProperty(): ?string
	{
		return $this->_timeProperties[TRecordCreatedAt::class] ?? null;
	}

	/**
	 * @return ?string the name of the property with {@see TRecordUpdatedAt}; null when the class has none.
	 */
	public function getUpdatedAtProperty(): ?string
	{
		return $this->_timeProperties[TRecordUpdatedAt::class] ?? null;
	}

	/**
	 * @return ?string the name of the property with {@see TRecordDeletedAt}; null when
	 *   the class does not soft-delete.
	 */
	public function getDeletedAtProperty(): ?string
	{
		return $this->_timeProperties[TRecordDeletedAt::class] ?? null;
	}

	/**
	 * @return array<string, IRecordCast> property name => cast, for the column properties
	 *   whose value is converted.
	 */
	public function getCasts(): array
	{
		return $this->_casts;
	}

	/**
	 * @return class-string<TActiveRecord> the record class.
	 */
	public function getClassName(): string
	{
		return $this->_className;
	}

	/**
	 * @return ?string the table name that {@see TRecordTable} states; null when the class and its
	 *   parents have no TRecordTable, and the gateway reads the `TABLE` constant or `table()` method.
	 */
	public function getTableName(): ?string
	{
		return $this->_tableName;
	}

	/**
	 * @return array<string, string> property name => `int`, `float`, `bool`, or `string`, for
	 *   every public instance property declared with that type, nullable or not.
	 */
	public function getScalarPropertyTypes(): array
	{
		return $this->_scalarPropertyTypes;
	}

	/**
	 * @return ?string the name of the connection that {@see TRecordConnection} gives the
	 *   class or a parent; null for the default connection.
	 */
	public function getConnectionName(): ?string
	{
		return $this->_connectionName;
	}

	/**
	 * @return array<string, bool> property name => whether an update reads the value
	 *   too, for the properties with {@see TRecordGenerated}.
	 */
	public function getGeneratedProperties(): array
	{
		return $this->_generatedProperties;
	}

	/**
	 * @return array<string, int> property name => UUID version, for the properties with {@see TRecordUuid}.
	 */
	public function getUuidProperties(): array
	{
		return $this->_uuidProperties;
	}

	/**
	 * @return ?string the property with {@see TRecordCreatedBy}.
	 */
	public function getCreatedByProperty(): ?string
	{
		return $this->_timeProperties[TRecordCreatedBy::class] ?? null;
	}

	/**
	 * @return ?string the property with {@see TRecordUpdatedBy}.
	 */
	public function getUpdatedByProperty(): ?string
	{
		return $this->_timeProperties[TRecordUpdatedBy::class] ?? null;
	}

	/**
	 * @return array<string, string[]> lower case event name => the methods that
	 *   {@see TRecordEventHandler} marks for the event, in the order they are called.
	 */
	public function getEventHandlers(): array
	{
		return $this->_eventHandlers;
	}

	/**
	 * @return string[] the public instance properties, in declaration order.
	 */
	public function getPropertyNames(): array
	{
		return $this->_propertyNames;
	}

	/**
	 * @return array<string, string> lower case column name => property name: every public
	 *   instance property, then the {@see TRecordColumn} names, then the `$COLUMN_MAPPING` entries.
	 */
	public function getColumnMapping(): array
	{
		return $this->_columnMapping;
	}

	/**
	 * @return array<string, array{0: string, 1: array}> lower case relation name => the declared
	 *   name and the relation as a `$RELATIONS` entry.
	 */
	public function getRelations(): array
	{
		return $this->_relations;
	}

	/**
	 * @return string[] the relation properties whose attribute states `cascade: true`:
	 *   {@see TActiveRecord::save()} saves their related records with the record.
	 */
	public function getCascadeRelations(): array
	{
		return $this->_cascadeRelations;
	}

	/**
	 * @return string[] the relation properties that load on the first read: those a
	 *   {@see TRecordRelation} attribute declares on a typed property without a default value.
	 */
	public function getLazyRelationProperties(): array
	{
		return $this->_lazyRelationProperties;
	}

	/**
	 * @param string $name a property name.
	 * @return bool true when the property is typed and has no default value, so it is
	 *   uninitialized until it is assigned.
	 */
	public function getIsUninitializedProperty(string $name): bool
	{
		return isset($this->_uninitializedProperties[$name]);
	}
}
