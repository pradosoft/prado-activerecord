<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Docs;

use PHPUnit\Framework\TestCase;

/**
 * Keeps the pages under docs/ in step with the code: the generated API index, the
 * error reference, the links between pages, and the PHP of the examples.
 */
class DocumentationTest extends TestCase
{
	private static function root(): string
	{
		return dirname(__DIR__, 5);
	}

	/**
	 * @return array<string, string> page path relative to the repository => text.
	 */
	private static function pages(): array
	{
		$pages = ['README.md' => (string) file_get_contents(self::root() . '/README.md')];
		foreach (glob(self::root() . '/docs/*.md') ?: [] as $file) {
			$pages['docs/' . basename($file)] = (string) file_get_contents($file);
		}
		return $pages;
	}

	/**
	 * @return string[] the anchors of the headings of a page, as GitHub builds them.
	 */
	private static function anchors(string $text): array
	{
		$anchors = [];
		$seen = [];
		$text = (string) preg_replace('/^```.*?^```/ms', '', $text);
		preg_match_all('/^#{1,6}\s+(.+?)\s*$/m', $text, $matches);
		foreach ($matches[1] as $heading) {
			$slug = strtolower((string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $heading));
			$slug = (string) preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $slug);
			$slug = str_replace(' ', '-', $slug);
			$count = $seen[$slug] ?? 0;
			$seen[$slug] = $count + 1;
			$anchors[] = $count === 0 ? $slug : $slug . '-' . $count;
		}
		return $anchors;
	}

	public function testApiIndex_matchesTheCode()
	{
		require_once self::root() . '/tests/test_tools/build_api_reference.php';

		$this->assertSame(
			buildApiReference(self::root()),
			(string) file_get_contents(self::root() . '/docs/api.md'),
			'docs/api.md is out of date. Run "composer docs".'
		);
	}

	public function testApiIndex_describesEveryEntry()
	{
		$missing = [];
		$class = '';
		foreach (explode("\n", (string) file_get_contents(self::root() . '/docs/api.md')) as $line) {
			if (str_starts_with($line, '### ')) {
				$class = substr($line, 4);
			} elseif (preg_match('/^\| `([^`]+)` \|(?: `[^`]*` \|)?\s*\|$/', $line, $match) === 1) {
				$missing[] = $class . '::' . $match[1];
			}
		}
		$this->assertSame([], $missing, 'These public constants and methods have no docblock description.');
	}

	public function testErrorReference_listsEveryCode()
	{
		$page = (string) file_get_contents(self::root() . '/docs/errors.md');
		preg_match_all('/^([a-z][a-z0-9_]+)\s*=/m', (string) file_get_contents(self::root() . '/src/Data/ActiveRecord/Exceptions/messages.txt'), $matches);
		$this->assertGreaterThan(50, count($matches[1]));

		$missing = array_values(array_filter($matches[1], fn ($code) => !str_contains($page, '`' . $code . '`')));
		$this->assertSame([], $missing, 'docs/errors.md lacks these codes of messages.txt.');

		preg_match_all('/`(ar_[a-z0-9_]+)`/', $page, $named);
		$unknown = array_values(array_diff(array_unique($named[1]), $matches[1], ['ar_migrations']));
		$this->assertSame([], $unknown, 'docs/errors.md names codes that messages.txt does not define.');
	}

	public function testPages_nameOnlyErrorCodesThatExist()
	{
		preg_match_all('/^([a-z][a-z0-9_]+)\s*=/m', (string) file_get_contents(self::root() . '/src/Data/ActiveRecord/Exceptions/messages.txt'), $matches);
		$unknown = [];
		foreach (self::pages() as $name => $text) {
			preg_match_all('/`(ar_[a-z0-9_]+)`/', $text, $named);
			foreach (array_diff(array_unique($named[1]), $matches[1]) as $code) {
				if (!str_starts_with($code, 'ar_migrations')) {
					$unknown[] = $name . ': ' . $code;
				}
			}
		}
		$this->assertSame([], $unknown);
	}

	public function testLinks_resolveToPagesAndHeadings()
	{
		$pages = self::pages();
		$broken = [];
		foreach ($pages as $name => $text) {
			$text = (string) preg_replace('/^```.*?^```/ms', '', $text);
			$text = (string) preg_replace('/`[^`\n]*`/', '', $text);
			preg_match_all('/\[[^\]]*\]\(([^)\s]+)\)/', $text, $matches);
			foreach (array_unique($matches[1]) as $link) {
				if (preg_match('#^(https?:|mailto:)#', $link) === 1) {
					continue;
				}
				[$path, $anchor] = array_pad(explode('#', $link, 2), 2, null);
				$target = $name;
				if ($path !== '') {
					$base = dirname($name) === '.' ? '' : dirname($name) . '/';
					$parts = [];
					foreach (explode('/', $base . $path) as $part) {
						if ($part === '..') {
							array_pop($parts);
						} elseif ($part !== '.' && $part !== '') {
							$parts[] = $part;
						}
					}
					$target = implode('/', $parts);
					if (!file_exists(self::root() . '/' . $target)) {
						$broken[] = $name . ': ' . $link . ' (no such file)';
						continue;
					}
				}
				if ($anchor !== null && $anchor !== '' && isset($pages[$target]) && !in_array($anchor, self::anchors($pages[$target]), true)) {
					$broken[] = $name . ': ' . $link . ' (no such heading)';
				}
			}
		}
		$this->assertSame([], $broken);
	}

	public function testIndex_linksEveryPage()
	{
		$index = (string) file_get_contents(self::root() . '/docs/README.md');
		$missing = [];
		foreach (array_keys(self::pages()) as $name) {
			$file = basename($name);
			if (str_starts_with($name, 'docs/') && $file !== 'README.md' && !str_contains($index, '](' . $file . ')')) {
				$missing[] = $file;
			}
		}
		$this->assertSame([], $missing, 'docs/README.md does not link these pages.');
	}

	public function testPages_startWithTheBreadcrumbAndOneTitle()
	{
		foreach (self::pages() as $name => $text) {
			if (!str_starts_with($name, 'docs/')) {
				continue;
			}
			$lines = explode("\n", $text);
			$this->assertStringStartsWith('[prado-activerecord](../README.md) -> ', $lines[0], $name);
			$this->assertSame('', $lines[1], $name);
			$this->assertStringStartsWith('# ', $lines[2], $name);
			$body = (string) preg_replace('/^```.*?^```/ms', '', $text);
			$this->assertSame(1, preg_match_all('/^# /m', $body), $name . ' has one title.');
		}
	}

	public function testExamples_arePhpThatParses()
	{
		$failures = [];
		$count = 0;
		foreach (self::pages() as $name => $text) {
			preg_match_all('/^```php\n(.*?)^```/ms', $text, $matches, PREG_OFFSET_CAPTURE);
			foreach ($matches[1] as [$code, $offset]) {
				$count++;
				$line = substr_count($text, "\n", 0, $offset) + 1;
				$error = self::parseError($code);
				if ($error !== null) {
					$failures[] = $name . ':' . $line . ' ' . $error;
				}
			}
		}
		$this->assertGreaterThan(100, $count);
		$this->assertSame([], $failures);
	}

	/**
	 * Parses an example as statements, as the members of a class, or as a method signature.
	 * @return ?string the parse error of the form that got furthest; null when one form parses.
	 */
	private static function parseError(string $code): ?string
	{
		$code = (string) preg_replace('/^\s*<\?php\b/', '', $code);
		$first = null;
		foreach (["<?php\n" . $code, "<?php\nclass DocExample\n{\n" . $code . "\n}", "<?php\nclass DocExample\n{\n" . rtrim($code) . ";\n}"] as $source) {
			try {
				token_get_all($source, TOKEN_PARSE);
				return null;
			} catch (\ParseError $e) {
				$first ??= $e->getMessage() . ' on example line ' . ($e->getLine() - 1);
			}
		}
		return $first;
	}
}
