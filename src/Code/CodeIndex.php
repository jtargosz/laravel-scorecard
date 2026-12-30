<?php

namespace Jtargosz\Scorecard\Code;

use Closure;
use FilesystemIterator;
use Jtargosz\Scorecard\Compat\PhpParserFactory;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use UnexpectedValueException;

/**
 * The app's own code: every PHP file is read and parsed once per run and
 * shared by all code checks. Names are resolved, so class names in the
 * AST are fully qualified.
 */
final class CodeIndex
{
    /** Generated or minified files are not worth parsing. */
    private const MAX_FILE_SIZE = 1024 * 1024;

    /** @var list<SourceFile>|null */
    private ?array $php = null;

    /** @var list<SourceFile>|null */
    private ?array $blade = null;

    /** @var list<string>|null the excluded paths, normalized once */
    private ?array $excludedPaths = null;

    /**
     * @param  list<string>  $paths  directories relative to $root
     * @param  list<string>  $exclude  directories relative to $root
     * @param  (Closure(string): void)|null  $note
     */
    public function __construct(
        private string $root,
        private array $paths,
        private array $exclude = [],
        private ?Closure $note = null,
    ) {
        $this->root = rtrim(str_replace('\\', '/', $root), '/');
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * A fresh copy that reports notes to the given callback.
     *
     * @param  Closure(string): void  $note
     */
    public function withNotes(Closure $note): self
    {
        return new self($this->root, $this->paths, $this->exclude, $note);
    }

    /**
     * Parsed PHP files, Blade templates excluded.
     *
     * @return list<SourceFile>
     */
    public function phpFiles(): array
    {
        if ($this->php === null) {
            $this->load();
        }

        return $this->php ?? [];
    }

    /**
     * @return list<SourceFile>
     */
    public function bladeFiles(): array
    {
        if ($this->blade === null) {
            $this->load();
        }

        return $this->blade ?? [];
    }

    private function load(): void
    {
        $this->php = [];
        $this->blade = [];
        $parser = PhpParserFactory::create();

        foreach ($this->files() as $relative => $file) {
            $absolute = str_replace('\\', '/', $file->getPathname());

            if ($file->getSize() > self::MAX_FILE_SIZE) {
                $this->note(sprintf('%s is larger than 1 MB and was not scanned.', $relative));

                continue;
            }

            $contents = SourceFile::normalize((string) @file_get_contents($file->getPathname()));

            if (str_ends_with($relative, '.blade.php')) {
                $this->blade[] = new SourceFile($relative, $absolute, $contents);

                continue;
            }

            $ast = $this->parse($parser, $relative, $contents);

            if ($ast === null) {
                $this->php[] = new SourceFile($relative, $absolute, $contents);

                continue;
            }

            // One pass resolves names and keeps only what the checks use;
            // the rest of the tree is freed when $ast goes out of scope.
            $index = new IndexingVisitor;
            $traverser = new NodeTraverser;
            $traverser->addVisitor(new NameResolver);
            $traverser->addVisitor($index);
            $traverser->traverse($ast);

            $this->php[] = new SourceFile($relative, $absolute, $contents, true, $index->nodes, $index->classes);
        }
    }

    /**
     * @return list<Node>|null
     */
    private function parse(Parser $parser, string $relative, string $contents): ?array
    {
        $errors = new Collecting;

        try {
            $ast = $parser->parse($contents, $errors);
        } catch (Throwable $e) {
            $this->note(sprintf('%s could not be parsed (%s), code checks skipped it.', $relative, $e->getMessage()));

            return null;
        }

        if ($errors->hasErrors()) {
            $error = $errors->getErrors()[0];
            $this->note(sprintf(
                '%s:%d could not be parsed (%s). Code checks may miss problems in this file.',
                $relative,
                max(1, $error->getStartLine()),
                $error->getRawMessage()
            ));
        }

        return $ast === null ? null : array_values($ast);
    }

    /**
     * PHP files in and under the scanned paths, keyed by their path relative to the
     * root, in a stable order. Excluded directories are never entered, which
     * matters when the whole project is scanned and vendor/ holds most files.
     *
     * @return array<string, SplFileInfo>
     */
    private function files(): array
    {
        $files = [];

        foreach ($this->paths as $path) {
            $relative = self::normalizePath($path);
            $directory = $relative === '' ? $this->root : $this->root.'/'.$relative;

            if ($relative !== '' && $this->excluded($relative)) {
                continue;
            }

            // A single file, such as a "files" autoload entry of a package.
            if (str_ends_with($relative, '.php') && is_file($directory)) {
                $files[$relative] = new SplFileInfo($directory);

                continue;
            }

            if (! is_dir($directory)) {
                continue;
            }

            try {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveCallbackFilterIterator(
                        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                        fn (mixed $entry, mixed $key, mixed $children): bool => $entry instanceof SplFileInfo
                            && $children instanceof RecursiveDirectoryIterator
                            && $this->accepts($entry, $children)
                    ),
                    RecursiveIteratorIterator::LEAVES_ONLY,
                    RecursiveIteratorIterator::CATCH_GET_CHILD
                );

                foreach ($iterator as $file) {
                    if ($file instanceof SplFileInfo) {
                        $files[$this->relative($file->getPathname())] = $file;
                    }
                }
            } catch (UnexpectedValueException) {
                // An unreadable directory has nothing to scan.
            }
        }

        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * Directories that are not hidden or excluded, and .php files. Hidden
     * entries are skipped as Symfony Finder does by default. hasChildren()
     * is false for links to directories, so they are not followed.
     */
    private function accepts(SplFileInfo $entry, RecursiveDirectoryIterator $iterator): bool
    {
        $name = $entry->getFilename();

        if ($name === '' || $name[0] === '.') {
            return false;
        }

        if ($iterator->hasChildren()) {
            return ! $this->excluded($this->relative($entry->getPathname()));
        }

        return $entry->isFile() && str_ends_with($name, '.php') && ! $this->excluded($this->relative($entry->getPathname()));
    }

    private function relative(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $this->root.'/') ? substr($path, strlen($this->root) + 1) : $path;
    }

    /**
     * "./app/", "app\\Http" and "." as "app", "app/Http" and "" (the root).
     */
    private static function normalizePath(string $path): string
    {
        $segments = array_filter(
            explode('/', str_replace('\\', '/', $path)),
            static fn (string $segment): bool => $segment !== '' && $segment !== '.'
        );

        return implode('/', $segments);
    }

    /**
     * Excluded paths are relative to the root: "vendor" is the root vendor/,
     * not resources/views/vendor.
     */
    private function excluded(string $relative): bool
    {
        $this->excludedPaths ??= array_values(array_filter(
            array_map([self::class, 'normalizePath'], $this->exclude),
            static fn (string $path): bool => $path !== ''
        ));

        foreach ($this->excludedPaths as $directory) {
            if ($relative === $directory || str_starts_with($relative, $directory.'/')) {
                return true;
            }
        }

        return false;
    }

    private function note(string $message): void
    {
        if ($this->note !== null) {
            ($this->note)($message);
        }
    }
}
