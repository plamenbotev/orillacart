<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Platform\Kernel;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A web server serves the plugin's folder, and runs any PHP file in it a browser asks for by name. So a file the
 * release ships does nothing when opened that way: it only declares (a class, a function), only returns a value
 * made of literals, or stops first unless WordPress loaded it. An allow-list of what a file may hold at its top.
 * The libraries under vendor/ are their authors'; what the release takes of them is bin/vendor-files.php's.
 */
final class NothingRunsWhenOpenedTest extends TestCase
{
    private const string EXTENSIONS = 'companions/orillacart-extensions';
    /** What bin/build ships of the repository's own PHP: these files and folders. */
    private const array SHIPPED = ['orillacart.php', 'network.php', 'uninstall.php', 'src', 'config', 'migrations', 'templates', 'build', self::EXTENSIONS . '/orillacart-extensions.php', self::EXTENSIONS . '/orillacart-companion.php', self::EXTENSIONS . '/uninstall.php', self::EXTENSIONS . '/src', self::EXTENSIONS . '/config', self::EXTENSIONS . '/migrations'];

    public function testEveryShippedFileDoesNothingWhenOpenedOutsideWordPress(): void
    {
        $root = \dirname(__DIR__, 3);
        $running = [];
        foreach (self::SHIPPED as $shipped) {
            foreach (self::phpFiles($root . '/' . $shipped) as $file) {
                foreach (self::running((string) file_get_contents($file)) as $line) {
                    $running[] = substr($file, \strlen($root) + 1) . ':' . $line;
                }
            }
        }

        self::assertSame([], $running, 'these lines run when the file is opened in a browser: move them into a class or function, or start the file with defined(\'ABSPATH\') || exit;');
    }

    public function testTheGeneratedContainerDoesNothingWhenOpened(): void
    {
        $folder = sys_get_temp_dir() . '/orillacart-container-' . bin2hex(random_bytes(4));
        $builder = new ContainerBuilder();
        $builder->compile();
        Kernel::writeContainer($builder, $folder, 'CompiledContainer');
        try {
            foreach (['container.php', 'CompiledContainer.php'] as $file) {
                self::assertSame([], self::running((string) file_get_contents($folder . '/' . $file)), $file);
            }
        } finally {
            foreach (['container.php', 'CompiledContainer.php'] as $file) {
                unlink($folder . '/' . $file);
            }
            rmdir($folder);
        }
    }

    public function testTheRuleSeesWhatRuns(): void
    {
        self::assertSame([3], self::running("<?php\nnamespace A;\necho 'x';\nfinal class B {}"));
        self::assertSame([2], self::running("<?php\nreturn ['a' => foo()];"));
        self::assertSame([2, 3], self::running("<?php\ndefined('WPINC') || exit;\nfoo();"), 'only the constants WordPress defines');
        self::assertSame([], self::running("<?php\ndeclare(strict_types=1);\ndefined('ABSPATH') || exit;\nget_header();"));
        self::assertSame([], self::running("<?php\nif (!\\defined('ABSPATH')) {\n    return null;\n}\nrequire 'x.php';"));
        self::assertSame([], self::running("<?php return array('dependencies' => array('react'), 'version' => 'abc');"));
        self::assertSame([], self::running("<?php\nreturn static function (): void { run(); };"));
    }

    /**
     * The lines of what runs when the file is opened, outside WordPress.
     *
     * @return list<int>
     */
    private static function running(string $code): array
    {
        $statements = self::parser()->parse($code) ?? [];
        $statements = \count($statements) === 1 && $statements[0] instanceof Stmt\Namespace_ ? $statements[0]->stmts : $statements;
        $lines = [];
        foreach ($statements as $statement) {
            if ($statement instanceof Stmt\Namespace_) {
                foreach ($statement->stmts as $inner) {
                    if (!self::declares($inner)) {
                        $lines[] = $inner->getStartLine();
                    }
                }
            } elseif (self::stopsOutsideWordPress($statement)) {
                return $lines;
            } elseif (!self::declares($statement)) {
                $lines[] = $statement->getStartLine();
            }
        }

        return $lines;
    }

    private static function declares(Stmt $statement): bool
    {
        return $statement instanceof Stmt\Declare_ || $statement instanceof Stmt\Use_ || $statement instanceof Stmt\GroupUse
            || $statement instanceof Stmt\ClassLike || $statement instanceof Stmt\Function_ || $statement instanceof Stmt\Nop
            || ($statement instanceof Stmt\InlineHTML && trim($statement->value) === '')
            || ($statement instanceof Stmt\Return_ && $statement->expr !== null && self::literal($statement->expr));
    }

    /** A value made of literals, or a function not called. */
    private static function literal(Expr $value): bool
    {
        if ($value instanceof Expr\Closure || $value instanceof Expr\ArrowFunction || $value instanceof Node\Scalar
            || ($value instanceof Expr\ConstFetch && \in_array($value->name->toLowerString(), ['true', 'false', 'null'], true))) {
            return true;
        }
        if (!$value instanceof Expr\Array_) {
            return false;
        }
        foreach ($value->items as $item) {
            if (($item->key !== null && !self::literal($item->key)) || !self::literal($item->value)) {
                return false;
            }
        }

        return true;
    }

    /** `defined('ABSPATH') || exit;`, or `if (!defined('ABSPATH')) { return …; }`: uninstall.php's constant too. */
    private static function stopsOutsideWordPress(Stmt $statement): bool
    {
        if ($statement instanceof Stmt\Expression && $statement->expr instanceof Expr\BinaryOp\BooleanOr) {
            return self::definesWordPress($statement->expr->left) && $statement->expr->right instanceof Expr\Exit_;
        }

        return $statement instanceof Stmt\If_ && $statement->elseifs === [] && $statement->else === null
            && $statement->cond instanceof Expr\BooleanNot && self::definesWordPress($statement->cond->expr)
            && \count($statement->stmts) === 1 && $statement->stmts[0] instanceof Stmt\Return_;
    }

    private static function definesWordPress(Expr $test): bool
    {
        return $test instanceof Expr\FuncCall && $test->name instanceof Node\Name && $test->name->toLowerString() === 'defined'
            && ($test->args[0] ?? null) instanceof Node\Arg && $test->args[0]->value instanceof Node\Scalar\String_
            && \in_array($test->args[0]->value->value, ['ABSPATH', 'WP_UNINSTALL_PLUGIN'], true);
    }

    /** @return list<string> */
    private static function phpFiles(string $path): array
    {
        if (is_file($path)) {
            return [$path];
        }
        if (!is_dir($path)) {
            return [];
        }
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private static function parser(): Parser
    {
        return new ParserFactory()->createForNewestSupportedVersion();
    }
}
