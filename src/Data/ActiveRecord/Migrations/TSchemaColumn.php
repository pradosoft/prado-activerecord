<?php

declare(strict_types=1);

/**
 * TSchemaColumn class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Migrations;

/**
 * TSchemaColumn class.
 *
 * Describes one column for {@see TSchemaBuilder}. {@see TSchemaTable} creates it,
 * and its methods return the column so that they chain:
 *
 * ```php
 * $table->string('email', 120)->unique();
 * $table->integer('visits')->default(0);
 * $table->dateTime('seen_at')->nullable();
 * ```
 *
 * A column is `NOT NULL` unless {@see nullable()} is called.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TSchemaColumn
{
	private bool $_nullable = false;
	private bool $_hasDefault = false;
	private mixed $_default = null;
	private bool $_unique = false;
	private bool $_primary = false;

	/**
	 * @param string $name the column name.
	 * @param string $type a type of {@see TSchemaBuilder::TYPES}.
	 * @param ?int $length the length of a `string` column, or the precision of a `decimal` column.
	 * @param ?int $scale the scale of a `decimal` column.
	 */
	public function __construct(private readonly string $name, private readonly string $type, private readonly ?int $length = null, private readonly ?int $scale = null)
	{
	}

	/**
	 * @return string the column name.
	 */
	public function getName(): string
	{
		return $this->name;
	}

	/**
	 * @return string the type, one of {@see TSchemaBuilder::TYPES}.
	 */
	public function getType(): string
	{
		return $this->type;
	}

	/**
	 * @return ?int the length of a `string` column, or the precision of a `decimal` column.
	 */
	public function getLength(): ?int
	{
		return $this->length;
	}

	/**
	 * @return ?int the scale of a `decimal` column.
	 */
	public function getScale(): ?int
	{
		return $this->scale;
	}

	/**
	 * Lets the column hold NULL.
	 * @param bool $value false makes the column `NOT NULL` again.
	 * @return $this
	 */
	public function nullable(bool $value = true): static
	{
		$this->_nullable = $value;
		return $this;
	}

	/**
	 * @return bool true when the column holds NULL. A primary key column never does.
	 */
	public function getNullable(): bool
	{
		return $this->_nullable && !$this->_primary;
	}

	/**
	 * Sets the default value of the column.
	 * @param null|bool|float|int|string $value the value; null is `DEFAULT NULL`.
	 * @return $this
	 */
	public function default(null|bool|float|int|string $value): static
	{
		$this->_hasDefault = true;
		$this->_default = $value;
		return $this;
	}

	/**
	 * @return bool true when {@see default()} gave the column a default.
	 */
	public function getHasDefault(): bool
	{
		return $this->_hasDefault;
	}

	/**
	 * @return null|bool|float|int|string the default value.
	 */
	public function getDefault(): null|bool|float|int|string
	{
		return $this->_default;
	}

	/**
	 * Gives the column a unique index of its own.
	 * @return $this
	 */
	public function unique(): static
	{
		$this->_unique = true;
		return $this;
	}

	/**
	 * @return bool true when the column has a unique index of its own.
	 */
	public function getUnique(): bool
	{
		return $this->_unique;
	}

	/**
	 * Makes the column part of the primary key of the table.
	 * @return $this
	 */
	public function primary(): static
	{
		$this->_primary = true;
		return $this;
	}

	/**
	 * @return bool true when the column is part of the primary key.
	 */
	public function getPrimary(): bool
	{
		return $this->_primary;
	}
}
