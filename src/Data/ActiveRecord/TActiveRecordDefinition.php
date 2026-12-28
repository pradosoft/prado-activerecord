<?php

/**
 * TActiveRecordDefinition class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordRelation;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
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
	private array $_columnMapping = [];
	/** @var array<string, array{0: string, 1: array}> */
	private array $_relations = [];
	/** @var string[] */
	private array $_lazyRelationProperties = [];
	/** @var array<string, true> */
	private array $_uninitializedProperties = [];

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
			foreach ($property->getAttributes(TRecordColumn::class) as $attribute) {
				$attributeColumns[strtolower($attribute->newInstance()->getName())] = $name;
			}
			foreach ($property->getAttributes(TRecordRelation::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
				$attributeRelations[strtolower($name)] = [$name, $attribute->newInstance()->toRelationArray()];
				if (isset($this->_uninitializedProperties[$name])) {
					$this->_lazyRelationProperties[] = $name;
				}
			}
		}
		foreach ($attributeColumns as $column => $name) {
			$this->_columnMapping[$column] = $name;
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
