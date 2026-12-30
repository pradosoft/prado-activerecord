[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Tutorial

# Tutorial: A Notes Application

This tutorial builds a small PRADO 4.4 application that stores notes and their authors in SQLite. It installs the package, creates the tables with a migration, declares two record classes, reads and writes records in a page, and adds a Scaffold view. It needs PHP 8.2 or later with the `pdo_sqlite` extension, and Composer. It applies to version 2.0.

---

## 1. Create the Project

Create the project directory and the directories of the application.

```sh
mkdir notes-app
cd notes-app
mkdir -p assets protected/data protected/pages protected/records protected/runtime
```

Create `composer.json`. PRADO takes its JavaScript libraries from the Asset Packagist repository.

```json
{
	"repositories": [
		{ "type": "composer", "url": "https://asset-packagist.org" }
	]
}
```

Install the framework and the package.

```sh
composer require pradosoft/prado:dev-master pradosoft/prado-activerecord:2.x-dev
```

`2.x-dev` is the development branch of version 2.0. After 2.0.0 is tagged, the constraint of the package is `^2.0`.

Create `index.php`, the entry script.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

$application = new \Prado\TApplication(__DIR__ . '/protected');
$application->run();
```

Run every command of this tutorial from `notes-app/`.

---

## 2. Configure the Application

Create `protected/application.xml`.

```xml
<?xml version="1.0" encoding="utf-8"?>
<application id="notes" mode="Debug">
	<paths>
		<using namespace="Application.records.*" />
	</paths>
	<modules>
		<module id="db" class="Prado\Data\TDataSourceConfig">
			<database ConnectionString="sqlite:protected/data/notes.db" />
		</module>
		<module id="activerecord" class="TActiveRecordConfig" ConnectionID="db" />
	</modules>
	<services>
		<service id="page" class="TPageService" DefaultPage="Home" />
	</services>
</application>
```

| Setting | Meaning |
|---|---|
| `mode="Debug"` | PRADO shows detailed errors. |
| `<using namespace="Application.records.*" />` | Record classes load from `protected/records/`. |
| `id="db"` | The ID of the connection module. |
| `ConnectionString` | The PDO DSN. SQLite creates the file on first use. The relative path starts at the current directory. |
| `class="TActiveRecordConfig"` | The module of this package. The short name resolves through the package class map. |
| `ConnectionID="db"` | Active Record uses the connection of the `db` module. |
| `DefaultPage="Home"` | The page of a request that names no page. |

The `activerecord` module also adds the `migrate` and `activerecord` commands to `prado-cli`. See [Prado Integration](integration.md) for the other properties.

---

## 3. Create the Tables

Create a migration.

```sh
php vendor/bin/prado-cli migrate/create create_authors
```

```
  Command line tools for Prado 4.4.0.
  Created /path/to/notes-app/protected/migrations/m20261230_035652_create_authors.php
```

The file name starts with the date and time of its creation, so your name differs. Fill in `up()` and `down()`. Keep the class name that the command wrote.

```php
<?php

use Prado\Data\ActiveRecord\Migrations\TMigration;
use Prado\Data\ActiveRecord\Migrations\TSchemaTable;

class m20261230_035652_create_authors extends TMigration
{
	public function up(): void
	{
		$schema = $this->getSchema();

		$schema->createTable('authors', function (TSchemaTable $table) {
			$table->id();
			$table->string('name', 60)->unique();
		});

		$schema->createTable('notes', function (TSchemaTable $table) {
			$table->id();
			$table->integer('author_id');
			$table->string('title', 120);
			$table->text('body')->nullable();
			$table->boolean('pinned')->default(false);
			$table->string('state', 10)->default('draft');
			$table->integer('rating')->default(3);
			$table->timestamps();
			$table->index('author_id');
			$table->foreign('author_id', 'authors', 'id', 'cascade');
		});
	}

	public function down(): void
	{
		$schema = $this->getSchema();
		$schema->dropTable('notes');
		$schema->dropTable('authors');
	}
}
```

A column is `NOT NULL` unless it is `nullable()`. `timestamps()` adds the nullable columns `created_at` and `updated_at`.

List the migrations, apply them, take them back, and apply them again.

```sh
php vendor/bin/prado-cli migrate/status
php vendor/bin/prado-cli migrate/up
php vendor/bin/prado-cli migrate/down
php vendor/bin/prado-cli migrate/up
```

```
  Command line tools for Prado 4.4.0.
  pending              m20261230_035652_create_authors
  0 applied, 1 pending
  Command line tools for Prado 4.4.0.
  Applied m20261230_035652_create_authors
  1 applied
  Command line tools for Prado 4.4.0.
  Took back m20261230_035652_create_authors
  1 taken back
  Command line tools for Prado 4.4.0.
  Applied m20261230_035652_create_authors
  1 applied
```

After `migrate/up`, `migrate/status` shows the time of the run.

```
  Command line tools for Prado 4.4.0.
  2026-12-30 03:57:04  m20261230_035652_create_authors
  1 applied, 0 pending
```

See [Migrations](migrations.md) for the schema builder.

---

## 4. Declare the Record Classes

Generate a class for each table.

```sh
php vendor/bin/prado-cli activerecord/generate authors Application.records.AuthorRecord --attributes
php vendor/bin/prado-cli activerecord/generate notes Application.records.NoteRecord --attributes
```

```
  Command line tools for Prado 4.4.0.
  Writing class AuthorRecord to file /path/to/notes-app/protected/records/AuthorRecord.php
  Command line tools for Prado 4.4.0.
  Writing class NoteRecord to file /path/to/notes-app/protected/records/NoteRecord.php
```

The generated `NoteRecord` has one nullable property per column.

```php
#[TRecordTable('notes')]
class NoteRecord extends TActiveRecord
{
	public ?int $id = null;
	public ?int $author_id = null;
	public ?string $title = null;
	public ?string $body = null;
	public ?int $pinned = null;
	public ?string $state = null;
	public ?int $rating = null;
	public ?string $created_at = null;
	public ?string $updated_at = null;
}
```

SQLite stores a boolean as `INTEGER`, so `pinned` is an `int` here. Add the property types, the time attributes, and the relations by hand. Replace `protected/records/NoteRecord.php` with this class.

```php
<?php

use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\TRecordCreatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordGenerated;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedAt;
use Prado\Data\ActiveRecord\TActiveRecord;

#[TRecordTable('notes')]
class NoteRecord extends TActiveRecord
{
	public ?int $id = null;
	public ?int $author_id = null;
	public ?string $title = null;
	public ?string $body = null;
	public bool $pinned = false;

	#[TRecordGenerated]
	public ?string $state = null;

	#[TRecordGenerated]
	public ?int $rating = null;

	#[TRecordCreatedAt]
	public ?DateTimeImmutable $created_at = null;

	#[TRecordUpdatedAt]
	public ?DateTimeImmutable $updated_at = null;

	#[TBelongsTo(AuthorRecord::class, 'author_id')]
	public ?AuthorRecord $author;
}
```

Replace `protected/records/AuthorRecord.php` with this class.

```php
<?php

use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;

#[TRecordTable('authors')]
class AuthorRecord extends TActiveRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var NoteRecord[] */
	#[THasMany(NoteRecord::class, 'author_id')]
	public array $notes;
}
```

| Declaration | Effect |
|---|---|
| `TRecordTable` | Names the table. |
| `bool $pinned` | The column value is converted to `bool`. |
| `TRecordGenerated` | The record reads back the value that the database sets: `draft` and `3`. |
| `TRecordCreatedAt`, `TRecordUpdatedAt` | `save()` sets the times. |
| `DateTimeImmutable` | The column text is converted to a date object. |
| `TBelongsTo`, `THasMany` | Declare the relation. A property without a default value loads on its first read. |

See [Mapping Attributes](attributes.md) and [Timestamps and Soft Delete](timestamps.md).

---

## 5. Work with Records in a Page

Create `protected/pages/Report.page`.

```xml
<!DOCTYPE html>
<html>
<com:THead Title="Report" />
<body>
<h1>Report</h1>
<pre><%= htmlspecialchars($this->getReport(), ENT_NOQUOTES) %></pre>
<p><a href="?page=Home">Notes</a></p>
</body>
</html>
```

Create `protected/pages/Report.php`. The page deletes all rows of both tables at the start of each request, so each request prints the same report.

```php
<?php

use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Web\UI\TPage;

class Report extends TPage
{
	public function getReport(): string
	{
		// Empty both tables, so each request prints the same report.
		NoteRecord::finder()->deleteAllRecords();
		AuthorRecord::finder()->deleteAllRecords();

		$out = [];

		// Create
		$ann = new AuthorRecord(['name' => 'Ann']);
		$ann->save();
		$first = new NoteRecord(['author_id' => $ann->id, 'title' => 'Buy milk']);
		$first->save();
		$second = new NoteRecord(['author_id' => $ann->id, 'title' => 'Call Ben', 'pinned' => true]);
		$second->save();
		$out[] = sprintf('created "%s": state %s, rating %d', $first->title, $first->state, $first->rating);

		// Find
		$note = NoteRecord::finder()->findByPk($second->id);
		$out[] = sprintf('findByPk: %s, pinned %s', $note->title, var_export($note->pinned, true));
		$note = NoteRecord::finder()->findByTitle('Buy milk');
		$out[] = sprintf('findByTitle: %s, created %s', $note->title, get_class($note->created_at));
		$notes = NoteRecord::query()->where('author_id', $ann->id)->orderBy('title', 'desc')->all();
		foreach ($notes as $item) {
			$out[] = 'query: ' . $item->title;
		}

		// Update
		$statements = 0;
		$gateway = TActiveRecord::getRecordManager()->getRecordGateway();
		$gateway->OnExecuteCommand[] = function () use (&$statements) {
			$statements++;
		};
		$note->save();
		$out[] = sprintf('save without a change: %d statements', $statements);
		$note->rating = 5;
		$out[] = 'modified: ' . implode(', ', $note->getModifiedPropertyNames());
		$note->save();
		$out[] = sprintf('save with a change: %d statement', $statements);

		// Relations
		foreach (NoteRecord::query()->with('author')->orderBy('id')->all() as $item) {
			$out[] = sprintf('"%s" is by %s', $item->title, $item->author->name);
		}
		foreach (AuthorRecord::query()->withCount('notes')->all() as $author) {
			$out[] = sprintf('%s has %d notes', $author->name, $author->getRelationCount('notes'));
		}

		// Delete
		$second->delete();
		$out[] = sprintf('after delete: %d note', NoteRecord::finder()->count());

		// Transaction
		try {
			NoteRecord::transaction(function () use ($ann) {
				(new NoteRecord(['author_id' => $ann->id, 'title' => 'Draft']))->save();
				throw new RuntimeException('cancelled');
			});
		} catch (RuntimeException $e) {
			$out[] = sprintf('transaction %s: %d note', $e->getMessage(), NoteRecord::finder()->count());
		}

		return implode("\n", $out);
	}
}
```

Start the PHP built-in server.

```sh
php -S 127.0.0.1:8931 -t .
```

Request the page from a second terminal, or open the address in a browser.

```sh
curl 'http://127.0.0.1:8931/?page=Report'
```

The `<pre>` element of the response holds this text.

```
created "Buy milk": state draft, rating 3
findByPk: Call Ben, pinned true
findByTitle: Buy milk, created DateTimeImmutable
query: Call Ben
query: Buy milk
save without a change: 0 statements
modified: rating
save with a change: 1 statement
"Buy milk" is by Ann
"Call Ben" is by Ann
Ann has 2 notes
after delete: 1 note
transaction cancelled: 1 note
```

| Code | Result |
|---|---|
| `save()` of a new record | An `INSERT`. The record receives its `id`. |
| `save()` of a loaded record | An `UPDATE` of the modified columns. It runs no statement when no column is modified. |
| `with('author')` | Loads the authors of all the notes with one query. |
| `withCount('notes')` | Counts the notes of each author. |
| `transaction()` | Commits when the function returns. Rolls back when it throws. |

See [Finders](finders.md), [Queries](queries.md), [Relations](relations.md), and [Transactions](transactions.md).

The built-in server is for development. It serves every file of the directory, `protected/data/notes.db` included. Configure a production web server to deny requests to `protected/`.

---

## 6. Add a Scaffold View

Create `protected/pages/Home.page`.

```xml
<!DOCTYPE html>
<html>
<com:THead Title="Notes" />
<body>
<com:TForm>
<h1>Notes</h1>
<p><a href="?page=Report">Report</a></p>
<com:TScaffoldView RecordClass="NoteRecord" ReadOnlyColumns="created_at, updated_at" />
</com:TForm>
</body>
</html>
```

Open `http://127.0.0.1:8931/` in a browser, or request it with `curl`.

```sh
curl 'http://127.0.0.1:8931/'
```

The page holds a search box, a header with one field per column (`Id`, `Author Id`, `Title`, `Body`, `Pinned`, `State`, `Rating`, `Created At`, `Updated At`), a sort list, the note that the report left, and the **Add new record** button.

| Part | Use |
|---|---|
| Search | Lists the rows that match the words. |
| Sort list | Orders the rows by one column. |
| **Edit**, **Delete** | Each row has both. **Delete** asks for confirmation. |
| **Add new record** | Opens a form for a new note. |

- The `Author Id` field takes the `id` of an author. The `Id` column of the list shows note ids, and the `Author Id` column shows author ids.
- The `Pinned` field is a text box that takes `0` or `1`, because the column is `INTEGER` in SQLite.
- `ReadOnlyColumns` disables the inputs of the two time columns. The record sets them.
- A visit to the report page replaces the data.

See [Scaffold](scaffold.md) for column lists, search fields, and custom edit forms. The Scaffold controls have no access control of their own, so restrict the page in a real application.

---

## Next Steps

- [Mapping Attributes](attributes.md): columns, casts, change tracking, optimistic locking
- [Record Classes](records.md): record state, primary keys, `insertOrIgnore()` and `upsert()`
- [Finders](finders.md): `find()`, `findAll()`, criteria, dynamic finders
- [Queries](queries.md): conditions, joins, eager loading, large results
- [Relations](relations.md): relation types, lazy loading, saving related records
- [Events](events.md): handlers before and after a write
- [Timestamps and Soft Delete](timestamps.md): time attributes, `delete()` that keeps the row
- [Identity Map Session](session.md): one object per row
- [Transactions](transactions.md): savepoints, retries, row locks
- [Scaffold](scaffold.md): list, edit, and search controls
- [Command Line](cli.md): `activerecord/generate` and `generate-all`
- [Migrations](migrations.md): the schema builder and the `migrate` command
- [Prado Integration](integration.md): connections, caching, the manager

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Tutorial
