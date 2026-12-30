<?php

/**
 * Builds docs/api.md, the class and method index of the package, from the classes
 * of config/classes.json and their docblocks.
 *
 *   php tests/test_tools/build_api_reference.php          writes docs/api.md
 *   php tests/test_tools/build_api_reference.php --print   prints the page
 *
 * `composer docs` runs it. DocumentationTest fails when docs/api.md differs from
 * the output, so a change of a public signature or of a summary line needs a new run.
 */

if (!class_exists(\Prado\Prado::class, false)) {
	require __DIR__ . '/phpunit_bootstrap.php';
}

/**
 * @return string the page text.
 */
function buildApiReference(string $root): string
{
	$guides = [
		'Prado\\Data\\ActiveRecord\\Attributes' => ['Mapping Attributes', 'attributes.md'],
		'Prado\\Data\\ActiveRecord\\Casts' => ['Mapping Attributes: Casts', 'attributes.md#casts'],
		'Prado\\Data\\ActiveRecord\\Relations' => ['Relations', 'relations.md'],
		'Prado\\Data\\ActiveRecord\\Scaffold' => ['Scaffold', 'scaffold.md'],
		'Prado\\Data\\ActiveRecord\\Scaffold\\InputBuilder' => ['Scaffold: Input Builders', 'scaffold.md#input-builders'],
		'Prado\\Data\\ActiveRecord\\Migrations' => ['Migrations', 'migrations.md'],
		'Prado\\Data\\ActiveRecord\\Exceptions' => ['Error Reference', 'errors.md'],
		'Prado\\Shell\\Actions' => ['Command Line', 'cli.md'],
	];
	$classGuides = [
		'TActiveRecord' => ['Record Classes', 'records.md'],
		'TActiveRecordConfig' => ['Prado Integration', 'integration.md'],
		'TActiveRecordManager' => ['Prado Integration', 'integration.md#tactiverecordmanager'],
		'TActiveRecordGateway' => ['Prado Integration', 'integration.md#tactiverecordgateway'],
		'TActiveRecordCriteria' => ['Finders', 'finders.md#tactiverecordcriteria'],
		'TActiveRecordQuery' => ['Queries', 'queries.md'],
		'TActiveRecordSession' => ['Identity Map Session', 'session.md'],
		'TActiveRecordDefinition' => ['Mapping Attributes', 'attributes.md#reading-a-definition'],
		'TActiveRecordChangeEventParameter' => ['Events', 'events.md'],
		'TActiveRecordInvalidFinderResult' => ['Record Classes', 'records.md#invalidfinderresult'],
		'TActiveRecordDeletedRows' => ['Timestamps and Soft Delete', 'timestamps.md'],
		'TActiveRecordMigrationAction' => ['Migrations', 'migrations.md#the-command'],
	];
	$order = [
		'Prado\\Data\\ActiveRecord' => 'Core',
		'Prado\\Data\\ActiveRecord\\Attributes' => 'Attributes',
		'Prado\\Data\\ActiveRecord\\Casts' => 'Casts',
		'Prado\\Data\\ActiveRecord\\Relations' => 'Relations',
		'Prado\\Data\\ActiveRecord\\Migrations' => 'Migrations',
		'Prado\\Data\\ActiveRecord\\Scaffold' => 'Scaffold',
		'Prado\\Data\\ActiveRecord\\Scaffold\\InputBuilder' => 'Scaffold Input Builders',
		'Prado\\Data\\ActiveRecord\\Exceptions' => 'Exceptions',
		'Prado\\Shell\\Actions' => 'Shell Actions',
	];

	$map = json_decode((string) file_get_contents($root . '/config/classes.json'), true);
	$groups = [];
	foreach ($map as $short => $fqcn) {
		$groups[substr($fqcn, 0, (int) strrpos($fqcn, '\\'))][$short] = $fqcn;
	}

	$out = [];
	$out[] = '[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> API Index';
	$out[] = '';
	$out[] = '# API Index';
	$out[] = '';
	$out[] = 'This page lists every class of the package with its constants and the public methods it declares. Each class links to the page that explains it. A method that a class inherits is listed under the class that declares it. The page is generated from the docblocks by `composer docs`; edit the docblock, not this page. It applies to version 2.0.';
	$out[] = '';
	$out[] = '| Group | Namespace | Classes |';
	$out[] = '|---|---|---|';
	foreach ($order as $namespace => $title) {
		if (isset($groups[$namespace])) {
			ksort($groups[$namespace]);
			$links = array_map(fn ($short) => '[`' . $short . '`](#' . strtolower($short) . ')', array_keys($groups[$namespace]));
			$out[] = '| [' . $title . '](#' . strtolower(str_replace(' ', '-', $title)) . ') | `' . $namespace . '` | ' . implode(', ', $links) . ' |';
		}
	}
	foreach ($order as $namespace => $title) {
		if (!isset($groups[$namespace])) {
			continue;
		}
		$out[] = '';
		$out[] = '---';
		$out[] = '';
		$out[] = '## ' . $title;
		$out[] = '';
		$out[] = 'Namespace `' . $namespace . '`.';
		foreach ($groups[$namespace] as $short => $fqcn) {
			$class = new ReflectionClass($fqcn);
			$out[] = '';
			$out[] = '### ' . $short;
			$out[] = '';
			$kind = $class->isInterface() ? 'Interface' : ($class->isEnum() ? 'Enum' : ($class->isAbstract() ? 'Abstract class' : ($class->isFinal() ? 'Final class' : 'Class')));
			if ($class->getAttributes(Attribute::class) !== []) {
				$kind = 'Attribute class';
			}
			$line = $kind;
			if (($parent = $class->getParentClass()) !== false) {
				$line .= ', extends `' . apiShortName($parent->getName()) . '`';
			}
			$interfaces = array_diff($class->getInterfaceNames(), $parent !== false ? $parent->getInterfaceNames() : []);
			$interfaces = array_filter($interfaces, fn ($name) => !in_array($name, ['UnitEnum', 'BackedEnum', 'Stringable', 'Traversable'], true));
			if ($interfaces !== []) {
				sort($interfaces);
				$line .= ', implements ' . implode(', ', array_map(fn ($name) => '`' . apiShortName($name) . '`', $interfaces));
			}
			$guide = $classGuides[$short] ?? $guides[$namespace] ?? null;
			$out[] = $line . '.' . ($guide !== null ? ' Guide: [' . $guide[0] . '](' . $guide[1] . ').' : '');
			$summary = apiSummary($class->getDocComment());
			if ($summary !== '') {
				$out[] = '';
				$out[] = $summary;
			}

			$constants = [];
			foreach ($class->getReflectionConstants() as $constant) {
				if ($constant->isPublic() && $constant->getDeclaringClass()->getName() === $fqcn) {
					$value = $constant->isEnumCase() ? ($constant->getValue() instanceof BackedEnum ? var_export($constant->getValue()->value, true) : 'case') : apiValue($constant->getValue());
					$constants[] = '| `' . $constant->getName() . '` | `' . $value . '` | ' . apiCell(apiSummary($constant->getDocComment())) . ' |';
				}
			}
			if ($constants !== []) {
				$out[] = '';
				$out[] = '| Constant | Value | Description |';
				$out[] = '|---|---|---|';
				array_push($out, ...$constants);
			}

			$methods = [];
			foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				$name = $method->getName();
				if ($method->getDeclaringClass()->getName() !== $fqcn || (str_starts_with($name, '__') && $name !== '__construct')) {
					continue;
				}
				if ($class->isEnum() && in_array($name, ['cases', 'from', 'tryFrom'], true)) {
					continue;
				}
				$methods[] = '| `' . ($method->isStatic() ? 'static ' : '') . apiSignature($method) . '` | ' . apiCell(apiMethodSummary($method)) . ' |';
			}
			if ($methods !== []) {
				$out[] = '';
				$out[] = '| Method | Description |';
				$out[] = '|---|---|';
				array_push($out, ...$methods);
			}
		}
	}
	$out[] = '';
	$out[] = '---';
	$out[] = '';
	$out[] = '[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> API Index';
	$out[] = '';
	$out[] = '## See Also';
	$out[] = '';
	$out[] = '- [ActiveRecord Documentation](README.md)';
	$out[] = '- [Error Reference](errors.md)';
	$out[] = '';
	return implode("\n", $out);
}

function apiShortName(string $name): string
{
	return str_starts_with($name, 'Prado\\') ? substr($name, (int) strrpos($name, '\\') + 1) : $name;
}

function apiValue(mixed $value): string
{
	if (is_array($value)) {
		$text = '[' . implode(', ', array_map('apiValue', $value)) . ']';
		return strlen($text) > 80 ? 'array of ' . count($value) : $text;
	}
	return str_replace("\n", '\n', var_export($value, true));
}

function apiCell(string $text): string
{
	return str_replace('|', '\\|', $text);
}

/**
 * @return string the description of a docblock up to its first blank line, table, list, or tag.
 */
function apiSummary(string|false $doc): string
{
	if ($doc === false) {
		return '';
	}
	$lines = [];
	foreach (preg_split('/\R/', $doc) ?: [] as $line) {
		$line = trim((string) preg_replace('#^\s*/?\*+/?\s?#', '', rtrim($line)));
		$line = rtrim($line, '/');
		$line = rtrim(rtrim($line, '*'));
		if ($line === '' || $line[0] === '@' || $line[0] === '|' || $line[0] === '-' || str_starts_with($line, '<code') || str_starts_with($line, '```')) {
			if ($lines !== []) {
				break;
			}
			if ($line !== '' && $line[0] === '@') {
				break;
			}
			continue;
		}
		if ($lines === [] && preg_match('/^[TI][A-Z]\w+ [\w ]*(class|interface|enum|trait)\.?$/i', $line) === 1) {
			// The title line of a class docblock; the description follows it.
			continue;
		}
		$lines[] = $line;
	}
	$text = implode(' ', $lines);
	$text = (string) preg_replace_callback('/\{@see\s+([^}\s]+)(?:\s+[^}]*)?\}/', fn ($m) => '`' . ltrim(apiShortName(rtrim($m[1], '()')), '\\') . (str_ends_with($m[1], '()') ? '()' : '') . '`', $text);
	$text = (string) preg_replace('/\{@link\s+([^}\s]+)[^}]*\}/', '$1', $text);
	return trim($text);
}

function apiMethodSummary(ReflectionMethod $method): string
{
	$doc = $method->getDocComment();
	$summary = apiSummary($doc);
	if ($summary === '' && $doc !== false) {
		if (($text = apiTagText($doc, 'return', false)) !== '') {
			$summary = 'Returns ' . $text;
		} elseif (($text = apiTagText($doc, 'param', true)) !== '') {
			$summary = 'Sets ' . $text;
		} elseif (($text = apiTagText($doc, 'throws', false)) !== '') {
			$summary = 'Throws ' . $text;
		}
		$summary = (string) preg_replace_callback('/\{@see\s+([^}\s]+)(?:\s+[^}]*)?\}/', fn ($m) => '`' . apiShortName($m[1]) . '`', $summary);
		if ($summary !== '' && !str_ends_with($summary, '.')) {
			$summary .= '.';
		}
	}
	return $summary;
}

/**
 * @return string the text of the first tag of a kind, without its type and variable name.
 */
function apiTagText(string $doc, string $tag, bool $hasVariable): string
{
	$lines = [];
	$found = false;
	foreach (preg_split('/\R/', $doc) ?: [] as $line) {
		$line = trim((string) preg_replace('#^\s*/?\*+/?\s?#', '', rtrim($line)));
		$line = rtrim(rtrim($line, '/'), '* ');
		if (!$found) {
			if (str_starts_with($line, '@' . $tag . ' ')) {
				$found = true;
				$lines[] = substr($line, strlen($tag) + 2);
			}
			continue;
		}
		if ($line === '' || $line[0] === '@' || $line[0] === '|' || $line[0] === '-') {
			break;
		}
		$lines[] = $line;
	}
	$text = trim(implode(' ', $lines));
	// The type ends at the first space outside <>, (), {} and [].
	$depth = 0;
	for ($i = 0, $length = strlen($text); $i < $length; $i++) {
		$char = $text[$i];
		if (str_contains('<({[', $char)) {
			$depth++;
		} elseif (str_contains('>)}]', $char)) {
			$depth--;
		} elseif ($char === ' ' && $depth === 0 && !in_array(rtrim(substr($text, 0, $i)), ['', 'callable'], true) && !str_ends_with(rtrim(substr($text, 0, $i)), ',') && !str_ends_with(rtrim(substr($text, 0, $i)), ':')) {
			break;
		}
	}
	$text = trim(substr($text, $i));
	if ($hasVariable) {
		$text = trim((string) preg_replace('/^(\.\.\.)?\$\w+\s*/', '', $text));
	}
	return $text;
}

function apiSignature(ReflectionMethod $method): string
{
	$self = $method->getDeclaringClass()->getName();
	$params = [];
	foreach ($method->getParameters() as $param) {
		$text = '';
		if ($param->hasType()) {
			$text .= apiType($param->getType(), $self) . ' ';
		}
		$text .= ($param->isVariadic() ? '...' : '') . ($param->isPassedByReference() ? '&' : '') . '$' . $param->getName();
		if ($param->isDefaultValueAvailable()) {
			$text .= ' = ' . ($param->isDefaultValueConstant() ? apiShortName((string) $param->getDefaultValueConstantName()) : apiValue($param->getDefaultValue()));
		}
		$params[] = $text;
	}
	$return = $method->hasReturnType() ? ': ' . apiType($method->getReturnType(), $self) : '';
	return $method->getName() . '(' . implode(', ', $params) . ')' . $return;
}

/**
 * Writes a type with short class names. `self` is written as the class, which is
 * how PHP 8.5 reports it; earlier versions report `self`.
 */
function apiType(?ReflectionType $type, string $self): string
{
	$name = fn (string $part) => apiShortName($part === 'self' ? $self : $part);
	return implode('|', array_map(fn ($part) => implode('&', array_map($name, explode('&', trim($part, '()')))), explode('|', (string) $type)));
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
	$root = dirname(__DIR__, 2);
	$page = buildApiReference($root);
	if (in_array('--print', $argv, true)) {
		echo $page;
	} else {
		file_put_contents($root . '/docs/api.md', $page);
		echo 'Wrote docs/api.md (' . substr_count($page, "\n") . " lines)\n";
	}
}
