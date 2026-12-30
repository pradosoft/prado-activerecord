[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Scaffold

# Scaffold

The Scaffold controls build list, search, and edit views from a record class and its table metadata. They are template controls in `Prado\Data\ActiveRecord\Scaffold`; the short names (`<com:TScaffoldView>`) resolve through the package class map. The controls cover prototyping and administration pages. For a page with its own layout and validation, write the templates with `TDataGrid`, `TRepeater`, and the finder methods.

```xml
<com:TScaffoldView RecordClass="UserRecord" />
```

That one tag lists the rows of `UserRecord` with paging and sorting, a search box, an "Add new record" button, and per-row Edit and Delete buttons.

---

## Requirements

- A `TActiveRecordConfig` module, or a record class that overrides `getDbConnection()`.
- A table with a primary key. Edit and Delete work through `findByPk()` and `deleteByPk()`.
- A database with an input builder (see [Input Builders](#input-builders)) when `TScaffoldEditView` or `TScaffoldView` is used. `TScaffoldListView` and `TScaffoldSearch` work on every database Active Record supports.

---

## Common Properties

Every scaffold control extends `TScaffoldBase`.

| Property | Type | Default | Description |
|---|---|---|---|
| `RecordClass` | string | | Record class name. Required. |
| `EnableDefaultStyle` | bool | `true` | Publish and register the bundled stylesheet during `onPreRender()`. |
| `DefaultStyle` | string | `style` | Base name of the stylesheet file in the package's `Scaffold` directory. |
| `Columns` (2.0) | string | | Column names, comma delimited. The control shows these columns in this order. Empty shows every column in table order. |
| `ExcludedColumns` (2.0) | string | | Column names, comma delimited. The control leaves these columns out. |
| `ReadOnlyColumns` (2.0) | string | | Column names, comma delimited. An edit view shows these columns disabled and does not write them. |

The column lists act on each control this way:

| Control | `Columns` and `ExcludedColumns` | `ReadOnlyColumns` |
|---|---|---|
| `TScaffoldListView` | the headers, the sort choices, and the fields of each row | none |
| `TScaffoldEditView` | the inputs; a column without an input keeps its value on save | the input is disabled; a posted value is not written |
| `TScaffoldSearch` | the columns searched when `SearchableFields` is empty | none |
| `TScaffoldView` | passes each list that is not empty to its three parts | passes it to its three parts |

- Names match in any letter case.
- A name that is no column of the table → `TConfigurationException` `scaffold_invalid_column`.
- The primary key of a row is kept for the edit and delete commands when its column is not shown.
- A part of a `TScaffoldView` can take its own list, as in `ListView.Columns`, when the view's list is empty.
- A new record needs a value for every `NOT NULL` column without a default, so leave such a column in the edit view.

Missing `RecordClass` → `TConfigurationException` `scaffold_invalid_record_class`.

---

## TScaffoldView

**Class:** `Prado\Data\ActiveRecord\Scaffold\TScaffoldView`

A composite of the three other controls. Its template holds a `TScaffoldSearch`, a `TScaffoldListView`, an "Add new record" `TButton`, and a hidden `TScaffoldEditView`. `onPreRender()` copies `RecordClass` and `EnableDefaultStyle` to the three children.

| Property | Returns |
|---|---|
| `ListView` | the `TScaffoldListView` |
| `EditView` | the `TScaffoldEditView` |
| `SearchControl` | the `TScaffoldSearch` |
| `AddButton` | the `TButton` with `CommandName="new"` |

Commands that bubble up to the view:

| Command | Source | Result |
|---|---|---|
| `edit` | a row's Edit button | list hidden, edit view shown with that row, Cancel button visible |
| `new` | the Add button | edit view shown with an empty record |
| any other (`save` after a successful save, `cancel`, `search`) | | list shown, edit view hidden |

Subproperties reach the children from the template:

```xml
<com:TScaffoldView RecordClass="UserRecord">
    <prop:ListView.List.ItemTemplate>
        <%# htmlspecialchars((string) $this->Data->username) %>
        <com:TLinkButton Text="Edit" CommandName="edit" />
    </prop:ListView.List.ItemTemplate>
</com:TScaffoldView>
```

---

## TScaffoldListView

**Class:** `Prado\Data\ActiveRecord\Scaffold\TScaffoldListView`

Lists records with a sort drop-down, a header row, and a pager.

A field shows the property value as text: a boolean as `true` or `false`, a date and time object as `Y-m-d H:i:s`, an enum as the value or the name of its case, and an array as JSON.

| Property | Type | Description |
|---|---|---|
| `SearchCondition` | string | `Condition` of the `TActiveRecordCriteria` used for the count and the page query. |
| `SearchExpression` | string | SQL expression of the search terms, set by `TScaffoldSearch`. The list shows the records that match `SearchCondition` and `SearchExpression`. |
| `SearchParameters` | array | `Parameters` of that criteria. |
| `EditViewID` | string | ID of a `TScaffoldEditView` under the same parent. When set, each row shows an Edit button. |
| `List` | `TRepeater` | One item per record. `PageSize` defaults to 10. |
| `Header` | `TRepeater` | Column names, with underscores replaced by spaces and words capitalized. |
| `Sort` | `TDropDownList` | `<column> ASC` and `<column> DESC` for every column; posts back on change. |
| `Pager` | `TPager` | Numeric pager for `List`, 10 page buttons. |

`onPreRender()` runs `count()` with the search criteria, sets `VirtualItemCount`, then runs `findAll()` with `Limit`, `Offset`, and `OrdersBy` from the pager and sort state.

Commands the list handles:

| Command | Result |
|---|---|
| `delete` | `deleteByPk()` with the row's primary key values, which are stored in the item's `CustomData`. The default button asks for confirmation in the browser. |
| `edit` | `EditViewID` set → `RecordPk` of the edit view is set and its form is initialized. The command then bubbles on. |

The default item template renders every column through `htmlspecialchars()` in a `<span class="field field_<index>">`. Replace it with `List.ItemTemplate` or `List.AlternatingItemTemplate`; `$this->Data` is the record.

```xml
<com:TScaffoldEditView ID="editView" RecordClass="UserRecord" />
<com:TScaffoldListView RecordClass="UserRecord" EditViewID="editView"
    SearchCondition="active = ?" SearchParameters="1">
    <prop:List.ItemTemplate>
        <strong><%# htmlspecialchars((string) $this->Data->username) %></strong> <%# htmlspecialchars((string) $this->Data->email) %>
        <com:TButton Text="Edit" CommandName="edit" CausesValidation="false" />
        <com:TButton Text="Delete" CommandName="delete" CausesValidation="false" />
    </prop:List.ItemTemplate>
</com:TScaffoldListView>
```

`EditViewID` that matches no control → `TConfigurationException` `scaffold_unable_to_find_edit_view`.

---

## TScaffoldEditView

**Class:** `Prado\Data\ActiveRecord\Scaffold\TScaffoldEditView`

Edits one record. With `RecordPk` set, the record is loaded with `findByPk()`; without it, a new record is created with `Prado::createComponent(RecordClass)`.

| Property | Type | Description |
|---|---|---|
| `RecordPk` | array or scalar | Primary key of the record to edit. `null` for a new record. Setting it discards the current record object. |
| `EditRenderer` | string | Class name of a custom renderer. Empty (default) uses the generated inputs. |
| `ValidationGroup` | string | `group_` followed by the control's `UniqueID`. Every generated validator and the Save button use it. |
| `SaveButton`, `ClearButton`, `CancelButton` | `TButton` | The three buttons. Cancel is hidden until `TScaffoldView` shows the edit view. |
| `NullInputs` (2.0) | bool | Default `true`. The inputs keep a null value apart from an empty one; see [Null values](#null-values). |
| `SaveFailedMessage` (2.0) | string | Text of the message label when `save()` returns false. Default `The record was not saved.` |
| `StaleMessage` (2.0) | string | Text of the message label when the row changed since the record read it. |
| `MessageLabel` (2.0) | `TLabel` | The label with the ID `_message` and the CSS class `save-message`. Hidden until a save fails. |

```xml
<com:TScaffoldEditView RecordClass="UserRecord" RecordPk="admin" />
```

Commands:

| Command | Result |
|---|---|
| `save` | `Page->IsValid` is `true` → every input value is written into the record and `save()` is called. `false` → nothing is saved and the command stops. The result of `save()` decides what follows; see the next table. |
| `clear` | `RecordPk` is set to `null` and an empty form is built. |
| `cancel` | Bubbles on. `TScaffoldView` answers it by showing the list. |

Result of `save()` (2.0):

| Result | Event | Command | Message label |
|---|---|---|---|
| true | `OnSaved` | bubbles on; `TScaffoldView` shows the list | hidden |
| false, as when an `OnSaving`, `OnInsert`, or `OnUpdate` handler refuses the write | `OnSaveFailed` | stops; the form stays with its values | `SaveFailedMessage` |
| `TActiveRecordStaleException`, from a record class with `#[TRecordVersion]` | `OnSaveFailed` | stops; the form stays with its values | `StaleMessage` |
| any other exception | none | the exception passes to the page | unchanged |

The parameter of both events is a `TScaffoldSaveEventParameter`. `getRecord()` returns the record with the input values. `getException()` returns the stale exception or null.

```php
$this->EditView->OnSaveFailed[] = function ($sender, $param) {
    Prado::log('not saved: ' . $param->getRecord()::class, TLogger::WARNING, 'App');
};
```

Version 1 ignored the result of `save()` and always closed the form.

A `RecordPk` that matches no row → `TConfigurationException` `scaffold_invalid_record_pk`.

### Generated inputs

For each column the view creates a label, an input, and validators. The input builder for the connection's driver chooses the control from the column type.

| Condition | Result |
|---|---|
| Column has a sequence | input disabled, value not written back |
| Editing an existing record and the column is a primary key | input disabled, value not written back |
| Column is `NOT NULL` without a sequence | `TRequiredFieldValidator` (not for check boxes or time lists) |
| Integer type | `TDataTypeValidator` for integers |
| Decimal type | `TDataTypeValidator` for floats; `TRangeValidator` when the column reports a maximum |
| Column has a default value and the record value is `null` | input shows the default; a default that the metadata reports as SQL text, as SQLite (`'draft'`) and PostgreSQL (`'draft'::character varying`) do, is shown without the quotes and the type; SQL Server's parentheses, as in `((3))`, are removed; a default that DB2 reports as a stream is not shown |
| Column default is an SQL expression, such as `now()`, `getdate()`, `CURRENT_TIMESTAMP`, or `SYSDATE` | input stays empty, and a date or time input shows the current time; the default showed as that text |
| The property holds a boolean and the input is no check box | input shows `1` or `0`, as the column stores it |
| Column is in `ReadOnlyColumns` | every part of the input is disabled, the time lists included |
| Text box left blank, column allows null, and its PHP type is not `string` (integer, decimal, boolean) | `NULL` is saved |

Each item carries the CSS classes `edit-item`, `input_<index>`, and `property_<column>`, so a column can be hidden or restyled from a stylesheet.

### Null values

With `NullInputs` true (2.0, the default) an edit of a row writes null back where the row holds null.

| Input of a column that allows null | Shows | Writes |
|---|---|---|
| check box, date, date and time, time, and year list | a `null` check box beside it (ID `scaffold_null`, CSS class `null-checkbox`), checked when the value is null | null when the box is checked; the input value otherwise |
| text box, blank | | null; an empty string when the record holds an empty string |
| any input of a loaded record whose value is null, in a column with a default | null | |
| any input of a new record, in a column with a default | the default | |

- A disabled input and a column that does not allow null get no `null` check box.
- A new record starts with the `null` box checked for a column without a default. Uncheck it to write the input.
- An enum radio list with no selection writes null, as before.

`NullInputs="false"` builds the version 1 form: no `null` check box, a blank text box of a string column writes an empty string, and a null value shows the column default. That form writes the current date, `false`, or the default over a null when a row is saved.

### Custom edit renderers

`EditRenderer` names a template control that implements `IScaffoldEditRenderer`:

```php
namespace Prado\Data\ActiveRecord\Scaffold;

interface IScaffoldEditRenderer extends \Prado\IDataRenderer
{
    public function updateRecord($record);
}
```

| Method | Called |
|---|---|
| `setData($record)` | when the form is initialized, with the record to edit |
| `getData()` | by the renderer's own template |
| `updateRecord($record)` | before `save()`, and after a failed validation to keep the entered values |

The renderer replaces the generated input repeater at the same position in the edit view. Validators in the renderer template set `ValidationGroup` to the edit view's `ValidationGroup`; the edit view is the renderer's `Parent`.

```php
class UserEditor extends TTemplateControl implements IScaffoldEditRenderer
{
    private $_record;

    public function getData()
    {
        return $this->_record;
    }

    public function setData($value)
    {
        $this->_record = $value;
        $this->username->Text = $value->username;
        $this->email->Text = $value->email;
    }

    public function updateRecord($record)
    {
        $record->username = $this->username->Text;
        $record->email = $this->email->Text;
    }
}
```

```xml
<!-- UserEditor.tpl -->
<com:TTextBox ID="username" />
<com:TRequiredFieldValidator ControlToValidate="username"
    ValidationGroup=<%= $this->Parent->ValidationGroup %> ErrorMessage="Required" />
<com:TTextBox ID="email" />
```

```xml
<com:TScaffoldEditView RecordClass="UserRecord" EditRenderer="Application.controls.UserEditor" />
```

A renderer class that does not implement the interface → `TConfigurationException` `scaffold_invalid_edit_renderer`.

---

## TScaffoldSearch

**Class:** `Prado\Data\ActiveRecord\Scaffold\TScaffoldSearch`

A text box and a Search button that set the `SearchExpression` of a `TScaffoldListView`. The `SearchCondition` of the list view stays as the page set it, so a search narrows the page's own filter.

| Property | Type | Description |
|---|---|---|
| `ListViewID` | string | ID of the `TScaffoldListView` under the same parent. |
| `SearchableFields` | string | Comma-separated column names to search. Empty (default) searches every column. |
| `SearchText` | `TTextBox` | The text box. |
| `SearchButton` | `TButton` | The button, `CommandName="search"`. |

The condition comes from the command builder's `getSearchExpression()`: the text is split on whitespace, each word must match each searched column with `LIKE '%word%'`, and the columns are combined with `OR`. An empty text box clears the condition.

```xml
<com:TScaffoldSearch ListViewID="list" SearchableFields="username, email" />
<com:TScaffoldListView ID="list" RecordClass="UserRecord" />
```

`ListViewID` that matches no control → `TConfigurationException` `scaffold_unable_to_find_list_view`.

---

## Input Builders

**Namespace:** `Prado\Data\ActiveRecord\Scaffold\InputBuilder`

`TScaffoldInputBase::createInputBuilder($record)` opens the record's connection, reads the PDO driver name, and returns the builder for it.

| Driver name | Builder |
|---|---|
| `mysql`, `mysqli` | `TMysqlScaffoldInput` |
| `sqlite`, `sqlite2` | `TSqliteScaffoldInput` |
| `pgsql` | `TPgsqlScaffoldInput` |
| `mssql`, `sqlsrv`, `dblib` | `TSqlSrvScaffoldInput` |
| `ibm` | `TIbmScaffoldInput` |
| `firebird`, `interbase` | `TFirebirdScaffoldInput` |
| `oci` | `TOracleScaffoldInput` |

Another driver has no builder. The edit view raises `TConfigurationException` `ar_invalid_database_driver` unless a handler supplies one (see below).

Every builder extends `TScaffoldInputCommon`, which creates the controls. `TMysqlScaffoldInput` maps column types as follows; the other builders map their database's type names to the same controls.

| MySQL column type | Control |
|---|---|
| `tinyint(1)` | `TCheckBox` |
| `int`, `integer`, `tinyint`, `smallint`, `mediumint`, `bigint` | `TTextBox` with an integer validator |
| `decimal`, `double`, `float` | `TTextBox` with a float validator |
| `date` | `TDatePicker` (drop-down lists, `yyyy-MM-dd`) |
| `time` | three `TDropDownList` controls for hour, minute, second |
| `datetime`, `timestamp` | `TDatePicker` plus the three time lists |
| `year` | `TDropDownList`, current year ±10 |
| `text`, `tinytext`, `mediumtext`, `longtext`, `blob` variants | multi-line `TTextBox` |
| `enum` | `TRadioButtonList` of the declared values |
| `set` | `TCheckBoxList` of the declared values |
| anything else | `TTextBox`, `MaxLength` from the column size |

The other builders compare the column type name reported by their database:

| Builder | Check box | Integer | Decimal | Date | Time | Date and time | Multi-line |
|---|---|---|---|---|---|---|---|
| `TSqliteScaffoldInput` | `boolean`, `bool` | `int`, `integer`, `tinyint`, `smallint`, `mediumint`, `bigint` | `decimal`, `numeric`, `double`, `double precision`, `float`, `real` | `date` | `time` | `datetime`, `timestamp` | `text` and `blob` variants; `year` gives the year list |
| `TPgsqlScaffoldInput` | `boolean` | `smallint`, `integer`, `bigint` | `decimal`, `numeric`, `real`, `double precision` | `date` | `time without time zone` | `timestamp without time zone` | `text` |
| `TSqlSrvScaffoldInput` | `bit` | `smallint`, `int`, `bigint`, `tinyint` | `decimal`, `float`, `money`, `numeric`, `real`, `smallmoney` | `date` | `time` | `datetime`, `datetime2`, `smalldatetime` | `text`, `ntext`, `varchar(max)`, `nvarchar(max)` |
| `TIbmScaffoldInput` | `boolean` | `smallint`, `integer`, `bigint` | `decimal`, `numeric`, `real`, `float`, `double`, `decfloat` | `date` | `time` | `timestamp` | `char`, `varchar`, `long varchar`, `clob`, `dbclob` |
| `TFirebirdScaffoldInput` | `BOOLEAN` | `SMALLINT`, `INTEGER`, `BIGINT`, `INT128` | `FLOAT`, `DOUBLE PRECISION`, `DECIMAL`, `NUMERIC`, `DECFLOAT(16)`, `DECFLOAT(34)` | `DATE` | `TIME`, `TIME WITH TIME ZONE` | `TIMESTAMP`, `TIMESTAMP WITH TIME ZONE` | `CHAR`, `VARCHAR`, `TEXT`, `BLOB` |
| `TOracleScaffoldInput` | `BOOLEAN` | `INTEGER`, `INT`, `SMALLINT`; `NUMBER`, `DECIMAL`, `NUMERIC` with scale 0 | `NUMBER`, `DECIMAL`, `NUMERIC` with another or no scale; `FLOAT`, `BINARY_FLOAT`, `BINARY_DOUBLE`, `REAL`, `DOUBLE PRECISION` | | | `DATE`, `TIMESTAMP`, `TIMESTAMP WITH TIME ZONE`, `TIMESTAMP WITH LOCAL TIME ZONE` | `CLOB`, `NCLOB`, `LONG`, `BLOB` |

Any other type gives the plain `TTextBox`. `TSqlSrvScaffoldInput` disables the text box for excluded columns and stores a blank text box as `NULL` for any column that allows it, string columns included.

The primary input of each item has the ID `scaffold_input` (`IScaffoldInput::DEFAULT_ID`) and the label's `ForControl` points at it.

### Supplying a builder for another driver or connection

Before it selects a built-in builder, `createInputBuilder()` raises the global event `fxActiveRecordScaffoldInputClass` on the connection. The sender is the connection and the parameter is the driver name. A handler returns the fully qualified name of a class that implements `IScaffoldInput`, or null for a connection it does not serve. The first non-null return value is instantiated.

| Handler results | Builder |
|---|---|
| a class implementing `IScaffoldInput` | that class, for any driver name |
| a value that is not such a class | `TConfigurationException` `ar_not_input_base` |
| none, built-in driver | the built-in builder for the driver |
| none, other driver | `TConfigurationException` `ar_invalid_database_driver` |

A data plugin whose connection reuses a built-in driver name (`mysqli`, `sqlsrv`) supplies its own builder this way. Its handler checks the sender's class, so other connections with that driver name keep the built-in builder.

```php
use Prado\Data\ActiveRecord\Scaffold\InputBuilder\TScaffoldInputCommon;

class TOdbcScaffoldInput extends TScaffoldInputCommon
{
    protected function createControl($container, $column, $record)
    {
        switch (strtolower($column->getDbType())) {
            case 'bit':
                return $this->createBooleanControl($container, $column, $record);
            case 'integer':
                return $this->createIntegerControl($container, $column, $record);
            default:
                return $this->createDefaultControl($container, $column, $record);
        }
    }

    protected function getControlValue($container, $column, $record)
    {
        return $this->getDefaultControlValue($container, $column, $record);
    }
}
```

A global event reaches every `TComponent` that listens for it. Register the handler on a listening component, or directly on the connection:

```php
// Option 1: a component that listens to global events
class ScaffoldInputProvider extends \Prado\TComponent
{
    public function fxActiveRecordScaffoldInputClass($sender, $driver)
    {
        return $driver === 'odbc' ? TOdbcScaffoldInput::class : null;
    }
}
$provider = new ScaffoldInputProvider();
$provider->listen();

// Option 2: a handler on the connection the records use
$conn->attachEventHandler('fxActiveRecordScaffoldInputClass', function ($sender, $driver) {
    return $driver === 'odbc' ? TOdbcScaffoldInput::class : null;
});
```

`IScaffoldInput` declares `createScaffoldInput($parent, $item, $column, $record)` and `loadScaffoldInput($parent, $item, $column, $record)`. `TScaffoldInputBase` implements both and calls the protected `createControl()` and `getControlValue()`, which a builder overrides.

---

## Stylesheet

Each scaffold control publishes `style.css` from the package's `Scaffold` directory through `publishAsset()` during `onPreRender()` and registers it with the page's client script manager. The file styles the list rows, header, pager, edit items, buttons, and validator states.

| Selector | Element |
|---|---|
| `.scaffold_view`, `.scaffold_list_view`, `.scaffold_edit_view`, `.scaffold_search` | the four controls |
| `.item-header`, `.item`, `.item_0`, `.item_1` | header row, data rows, alternating rows |
| `.field`, `.field_<index>` | one column value in a row |
| `.pager` | the pager |
| `.edit-item`, `.item-label`, `.item-input`, `.scaffold_input`, `.multiline-textbox` | edit form items |
| `.required`, `.required-input`, `.required-input2`, `.required-input3` | validator message and the input it marks |
| `.edit-button`, `.delete-button`, `.new-button`, `.edit-page-buttons` | buttons |

Colors follow the `color-scheme` the application declares. Each color is written twice: a plain light value, then a `light-dark()` pair that browsers with `light-dark()` support use for the dark scheme. An application that declares no color scheme renders the light values.

To use another stylesheet, set `EnableDefaultStyle="false"` and register your own. `DefaultStyle` selects a different file name inside the package directory and is not a path to an application file.

```xml
<com:TScaffoldView RecordClass="UserRecord" EnableDefaultStyle="false" />
```

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Scaffold

## See Also

- [Record Classes](records.md): the record class a scaffold control renders
- [Finders](finders.md): `SearchCondition` and `SearchParameters` are a `TActiveRecordCriteria`
- [Prado Integration](integration.md): the module and connection the controls use
- [Database Support](databases.md#scaffold-inputs): the control per column type and database
- [Security](security.md#scaffold-column-lists): the column lists and authorization
