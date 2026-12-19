<?php

namespace Jtargosz\Scorecard\Engine;

use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Foundation\Application;
use Jtargosz\Scorecard\Baseline\IgnoreRule;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Code\Suppressions;
use Jtargosz\Scorecard\Compat\ComposerInfo;
use Jtargosz\Scorecard\Compat\EventDiscovery;
use Jtargosz\Scorecard\Compat\HttpMiddleware;
use Jtargosz\Scorecard\Compat\PackageLayout;
use Jtargosz\Scorecard\Compat\Routes;
use Jtargosz\Scorecard\Dependencies\AuditResult;
use Jtargosz\Scorecard\Dependencies\ComposerAudit;
use Jtargosz\Scorecard\Dependencies\ProcessComposerAudit;

final class Context
{
    private Closure $clock;

    private ?HttpMiddleware $middleware = null;

    private ?Routes $routes = null;

    private ?ComposerInfo $composer = null;

    private ?EventDiscovery $eventDiscovery = null;

    private ?CodeIndex $code = null;

    private ?AuditResult $audit = null;

    /** @var list<IgnoreRule>|null */
    private ?array $ignoreRules = null;

    private ?Suppressions $suppressions = null;

    private bool $databaseProbed = false;

    private ?string $databaseProblem = null;

    /** @var array<string, true> */
    private array $notes = [];

    /** Scanned when config/scorecard.php does not say otherwise. */
    public const DEFAULT_PATHS = ['app', 'bootstrap', 'config', 'database', 'resources/views', 'routes'];

    public const DEFAULT_EXCLUDE = ['vendor', 'node_modules', 'storage', 'bootstrap/cache'];

    /**
     * @param  array<string, mixed>  $options  command options
     * @param  (Closure(): DateTimeImmutable)|null  $clock
     */
    public function __construct(
        public readonly Application $app,
        public readonly Profile $profile = Profile::Development,
        public readonly array $options = [],
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable;
    }

    public function isOffline(): bool
    {
        return (bool) ($this->options['offline'] ?? false);
    }

    public function isCi(): bool
    {
        return (bool) ($this->options['ci'] ?? false);
    }

    /**
     * Why the default database connection does not work, or null when it
     * works. Checked once per run.
     */
    public function databaseProblem(): ?string
    {
        if (! $this->databaseProbed) {
            $this->databaseProblem = (new DatabaseProbe($this->app))->problem();
            $this->databaseProbed = true;
        }

        return $this->databaseProblem;
    }

    /**
     * Valid ignore rules from config/scorecard.php. Invalid rules become notes.
     *
     * @return list<IgnoreRule>
     */
    public function ignoreRules(): array
    {
        if ($this->ignoreRules === null) {
            [$rules, $problems] = IgnoreRule::fromConfig($this->config('scorecard.ignore', []));

            foreach ($problems as $problem) {
                $this->note($problem);
            }

            $this->ignoreRules = $rules;
        }

        return $this->ignoreRules;
    }

    public function ignoreRuleFor(string $checkId, string $file): ?IgnoreRule
    {
        foreach ($this->ignoreRules() as $rule) {
            if ($rule->matches($checkId, $file)) {
                return $rule;
            }
        }

        return null;
    }

    public function isProduction(): bool
    {
        return $this->profile === Profile::Production;
    }

    /**
     * True when the code of a package is scored and not a running app.
     */
    public function isPackage(): bool
    {
        return $this->profile === Profile::Package;
    }

    /**
     * The project that is scored: the app, or the package whose root the
     * command was given (the Testbench app lives elsewhere).
     */
    public function root(): string
    {
        $root = $this->options['root'] ?? null;

        return is_string($root) && $root !== '' ? $root : $this->app->basePath();
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return $this->app->make('config')->get($key, $default);
    }

    public function now(): DateTimeImmutable
    {
        return ($this->clock)();
    }

    /** HTTP middleware of the app, shared by all checks of one run. */
    public function middleware(): HttpMiddleware
    {
        return $this->middleware ??= new HttpMiddleware($this->app);
    }

    public function routes(): Routes
    {
        return $this->routes ??= new Routes($this->app, $this->middleware());
    }

    /**
     * The app's own code, read and parsed once per run.
     */
    public function code(): CodeIndex
    {
        if ($this->code === null) {
            $index = $this->app->bound(CodeIndex::class)
                ? $this->app->make(CodeIndex::class)
                : $this->newCodeIndex();

            $this->code = $index->withNotes(fn (string $note) => $this->note($note));
        }

        return $this->code;
    }

    private function newCodeIndex(): CodeIndex
    {
        $exclude = array_values(array_map('strval', (array) $this->config('scorecard.exclude', self::DEFAULT_EXCLUDE)));

        if ($this->isPackage()) {
            // The package's own directories, not the paths of an app.
            return new CodeIndex(
                $this->root(),
                (new PackageLayout($this->root()))->paths(),
                array_values(array_unique([...PackageLayout::EXCLUDE, ...$exclude])),
            );
        }

        return new CodeIndex(
            $this->root(),
            array_values(array_map('strval', (array) $this->config('scorecard.paths', self::DEFAULT_PATHS))),
            $exclude,
        );
    }

    public function suppressions(): Suppressions
    {
        return $this->suppressions ??= new Suppressions($this->code()->root(), fn (string $note) => $this->note($note));
    }

    /**
     * Something the user should know that is not an issue, for example a
     * file that could not be parsed.
     */
    public function note(string $note): void
    {
        $this->notes[$note] = true;
    }

    /**
     * @return list<string>
     */
    public function notes(): array
    {
        return array_keys($this->notes);
    }

    /**
     * `composer audit` of the project, run once per scorecard run.
     */
    public function composerAudit(): AuditResult
    {
        if ($this->audit === null) {
            $audit = $this->app->bound(ComposerAudit::class)
                ? $this->app->make(ComposerAudit::class)
                : new ProcessComposerAudit;

            $composer = $this->options['composer'] ?? null;
            $this->audit = $audit->audit($this->root(), is_string($composer) ? $composer : null, $this->isPackage());
        }

        return $this->audit;
    }

    public function composer(): ComposerInfo
    {
        return $this->composer ??= $this->app->bound(ComposerInfo::class)
            ? $this->app->make(ComposerInfo::class)
            : ComposerInfo::detect($this->app, $this->root());
    }

    public function eventDiscovery(): EventDiscovery
    {
        return $this->eventDiscovery ??= $this->app->bound(EventDiscovery::class)
            ? $this->app->make(EventDiscovery::class)
            : EventDiscovery::detect($this->app);
    }

    /**
     * The public directory, also when the app moved it (usePublicPath).
     */
    public function publicPath(): string
    {
        if ($this->app->bound('path.public')) {
            return (string) $this->app->make('path.public');
        }

        return $this->app->basePath('public');
    }

    /**
     * Path relative to the project root with forward slashes, so reports look
     * the same on Windows and Linux. Paths outside the project stay absolute.
     */
    public function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', $this->root()), '/').'/';

        if (stripos($path, $base) === 0) {
            return substr($path, strlen($base));
        }

        return $path;
    }
}
