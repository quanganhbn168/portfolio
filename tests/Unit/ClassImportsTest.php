<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Bắt lỗi thiếu `use`: một tên class không có namespace (vd `CuratorPicker::make()`)
 * mà không được import và cũng không nằm cùng namespace thì PHP chỉ báo "Class not found"
 * lúc chạy, đúng trang nào gọi tới nó.
 */
class ClassImportsTest extends TestCase
{
    public function test_every_class_reference_in_app_resolves(): void
    {
        $problems = [];

        $root = dirname(__DIR__, 2);
        $files = $this->phpFiles($root.'/app');

        $this->assertNotEmpty($files, 'Không tìm thấy file PHP nào trong app/.');

        foreach ($files as $file) {
            foreach (self::unresolvedReferences((string) file_get_contents($file)) as [$name, $line]) {
                $relative = ltrim(str_replace('\\', '/', substr($file, strlen($root))), '/');
                $problems[] = "{$relative}:{$line} dùng `{$name}` nhưng chưa `use` và không cùng namespace";
            }
        }

        $this->assertSame([], $problems, "Thiếu import:\n".implode("\n", $problems));
    }

    public function test_the_check_flags_a_missing_import(): void
    {
        $source = <<<'PHP'
<?php

namespace App\Filament\Pages\Schemas;

use Filament\Forms\Components\TextInput;

class Broken
{
    public static function fields(): array
    {
        return [TextInput::make('a'), CuratorPicker::make('b')];
    }
}
PHP;

        $this->assertSame([['CuratorPicker', 11]], self::unresolvedReferences($source));
    }

    public function test_the_check_accepts_imports_aliases_and_group_imports(): void
    {
        $source = <<<'PHP'
<?php

namespace App\Demo;

use Filament\Forms\Components\{TextInput, Toggle as Switch};
use Awcodes\Curator\Components\Forms\CuratorPicker;

class Fine extends \stdClass
{
    public function go(): array
    {
        return [TextInput::make('a'), Switch::make('b'), CuratorPicker::make('c'), self::class, static::class, new \DateTime(), fn () => parent::class];
    }
}
PHP;

        $this->assertSame([], self::unresolvedReferences($source));
    }

    /**
     * @return list<array{0: string, 1: int}> [tên, dòng]
     */
    private static function unresolvedReferences(string $source): array
    {
        $tokens = token_get_all($source);
        $count = count($tokens);
        $namespace = '';
        $imports = [];
        $declared = [];
        $found = [];

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (! is_array($token)) {
                continue;
            }

            if ($token[0] === T_NAMESPACE) {
                $namespace = self::readName($tokens, $i + 1);

                continue;
            }

            // `use` ở cấp file (không phải closure `use (...)` hay trait trong class).
            if ($token[0] === T_USE && self::isTopLevelUse($tokens, $i)) {
                self::readUse($tokens, $i + 1, $imports);

                continue;
            }

            if (in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                $next = self::nextMeaningful($tokens, $i + 1);

                if ($next !== null && is_array($tokens[$next]) && $tokens[$next][0] === T_STRING) {
                    $declared[$tokens[$next][1]] = true;
                }
            }
        }

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (! is_array($token) || $token[0] !== T_STRING) {
                continue;
            }

            $name = $token[1];

            if (in_array(strtolower($name), ['self', 'static', 'parent', 'true', 'false', 'null'], true)) {
                continue;
            }

            $prev = self::previousMeaningful($tokens, $i - 1);
            $next = self::nextMeaningful($tokens, $i + 1);
            $prevToken = $prev === null ? null : $tokens[$prev];
            $nextToken = $next === null ? null : $tokens[$next];

            $isStaticUse = is_array($nextToken) && $nextToken[0] === T_DOUBLE_COLON;
            $isDeclaration = is_array($prevToken) && in_array($prevToken[0], [T_NEW, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF], true);

            // `Foo::class` đứng sau `->` hoặc `::` là tên thuộc tính/hằng, không phải class.
            if (is_array($prevToken) && in_array($prevToken[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NS_SEPARATOR], true)) {
                continue;
            }

            if (! $isStaticUse && ! $isDeclaration) {
                continue;
            }

            // `class Foo extends ...`: tên vừa được khai báo ngay trong file này.
            if (isset($declared[$name]) || isset($imports[strtolower($name)])) {
                continue;
            }

            if (self::exists(($namespace === '' ? '' : $namespace.'\\').$name)) {
                continue;
            }

            $found[] = [$name, $token[2]];
        }

        return $found;
    }

    private static function exists(string $class): bool
    {
        return class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class);
    }

    private static function isTopLevelUse(array $tokens, int $index): bool
    {
        $next = self::nextMeaningful($tokens, $index + 1);

        if ($next !== null && $tokens[$next] === '(') {
            return false;
        }

        $depth = 0;

        for ($i = 0; $i < $index; $i++) {
            if ($tokens[$i] === '{' || (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($tokens[$i] === '}') {
                $depth--;
            }
        }

        // Với `namespace Foo;` (không có ngoặc) `use` nằm ở depth 0; trait trong class có depth >= 1.
        return $depth === 0;
    }

    private static function readName(array $tokens, int $from): string
    {
        $name = '';

        for ($i = $from; $i < count($tokens); $i++) {
            $token = $tokens[$i];

            if (is_array($token) && in_array($token[0], [T_STRING, T_NAME_QUALIFIED], true)) {
                $name .= $token[1];
            } elseif ($token === ';' || $token === '{') {
                break;
            }
        }

        return $name;
    }

    private static function readUse(array $tokens, int $from, array &$imports): void
    {
        $prefix = '';
        $current = '';
        $alias = null;
        $expectAlias = false;
        $inGroup = false;

        $commit = function () use (&$current, &$alias, &$imports, &$prefix): void {
            $full = trim($prefix.$current, '\\');

            if ($current !== '') {
                $short = $alias ?? substr($full, (int) strrpos('\\'.$full, '\\'));
                $imports[strtolower($short)] = $full;
            }

            $current = '';
            $alias = null;
        };

        for ($i = $from; $i < count($tokens); $i++) {
            $token = $tokens[$i];

            if ($token === ';') {
                $commit();

                return;
            }

            if ($token === '{') {
                $prefix = $current;
                $prefix = rtrim($prefix, '\\').'\\';
                $current = '';
                $inGroup = true;

                continue;
            }

            if ($token === '}') {
                $commit();
                $inGroup = false;

                continue;
            }

            if ($token === ',') {
                $commit();
                $expectAlias = false;

                if (! $inGroup) {
                    $prefix = '';
                }

                continue;
            }

            if (! is_array($token)) {
                continue;
            }

            if ($token[0] === T_AS) {
                $expectAlias = true;

                continue;
            }

            if (in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR], true)) {
                if ($expectAlias) {
                    $alias = $token[1];
                    $expectAlias = false;
                } else {
                    $current .= $token[1];
                }
            }
        }
    }

    private static function nextMeaningful(array $tokens, int $from): ?int
    {
        for ($i = $from; $i < count($tokens); $i++) {
            if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $i;
        }

        return null;
    }

    private static function previousMeaningful(array $tokens, int $from): ?int
    {
        for ($i = $from; $i >= 0; $i--) {
            if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $i;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
