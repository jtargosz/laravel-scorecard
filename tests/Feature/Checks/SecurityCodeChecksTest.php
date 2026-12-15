<?php

namespace Jtargosz\Scorecard\Tests\Feature\Checks;

use Jtargosz\Scorecard\Checks\Check;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Security\BladeUnescapedOutput;
use Jtargosz\Scorecard\Checks\Security\CommandInjection;
use Jtargosz\Scorecard\Checks\Security\MassAssignmentRequestAll;
use Jtargosz\Scorecard\Checks\Security\SqlInjectionRaw;
use Jtargosz\Scorecard\Checks\Security\UnguardedMassAssignment;
use Jtargosz\Scorecard\Checks\Security\UnsafeUnserialize;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Compat\ComposerInfo;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Tests\TestCase;

/**
 * Each check runs on unsafe code, where every marked line must be found,
 * and on typical safe Laravel code, where nothing may be found.
 */
class SecurityCodeChecksTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/security';

    public function test_sql_injection(): void
    {
        $this->assertFindings(new SqlInjectionRaw, [
            'User::whereRaw("id = $id")->get();',
            "DB::select('select * from users where email = '.\$request->input('email'));",
            "User::query()->orderByRaw(\$sort.' desc')->get();",
            "DB::table('users')->selectRaw(\"count(*) as total, {\$request->column}\")->get();",
            "DB::statement(sprintf('drop table %s', \$request->input('table')));",
            "User::query()->whereRaw(\$request->input('filter'))->get();",
            'DB::raw("lower($sort)");',
            "->whereRaw(\"role = '\$sort'\")",
            "DB::connection('reports')->select(\"select * from orders order by {\$sort}\");",
        ]);
    }

    public function test_sql_injection_names_request_data(): void
    {
        $messages = array_map(fn ($issue) => $issue->message, $this->runOn('unsafe', new SqlInjectionRaw)->issues);

        $this->assertContains('whereRaw() runs SQL taken straight from the request.', $messages);
        $this->assertContains('DB::select() builds SQL from a variable instead of using bindings.', $messages);
    }

    public function test_mass_assignment(): void
    {
        $this->assertFindings(new MassAssignmentRequestAll, [
            'User::create($request->all());',
            '$user->update(request()->all());',
            "\$user->fill(\$request->except('role'))->save();",
            "Post::firstOrCreate(['slug' => 'x'], \$request->input());",
            'Comment::insert(\Request::all());',
        ]);
    }

    public function test_unguarded_mass_assignment(): void
    {
        $this->assertFindings(new UnguardedMassAssignment, [
            '$user->forceFill($request->all())->save();',
            'User::forceCreate(request()->all());',
            'Model::unguard();',
        ]);
    }

    public function test_command_injection(): void
    {
        $this->assertFindings(new CommandInjection, [
            "exec('convert '.\$path.' out.png');",
            'shell_exec("git log {$branch}");',
            "system(sprintf('ping -c 1 %s', \$host));",
            '$listing = `ls $dir`;',
            "Process::run('tar -czf backup.tgz '.\$request->input('dir'));",
            'Process::path(base_path())->timeout(60)->run("du -sh $dir");',
            "SymfonyProcess::fromShellCommandline('rm -rf '.\$tmp);",
            'Process::command("git checkout $branch")->run();',
        ]);
    }

    public function test_unsafe_unserialize(): void
    {
        $this->assertFindings(new UnsafeUnserialize, [
            "unserialize(\$request->cookie('cart'));",
            "unserialize(\$payload, ['allowed_classes' => true]);",
            'unserialize(base64_decode($data));',
        ]);
    }

    public function test_blade_unescaped_output(): void
    {
        $this->assertFindings(new BladeUnescapedOutput, [
            '<div class="bio">{!! $user->bio !!}</div>',
            "<p>You searched for {!! request('q') !!}</p>",
            "<p>{!! __('welcome', ['name' => \$user->name]) !!}</p>",
            "<input name=\"bio\" {!! \$user->admin ? \$user->bio : '' !!}>",
            '<script>window.settings = {!! json_encode($user->settings) !!};</script>',
            "<h2 title=\"{!! \$attributes->get('title') !!}\">{{ \$user->name }}</h2>",
            '<p>{!! $bio.$posts->links() !!}</p>',
            "<p>{!! __('Hi').\$name !!}</p>",
            '<p>{!! e($a).strip_tags($b) !!}</p>',
            "<p>{!! __('Hello '.\$name) !!}</p>",
            "<div {!! \$attributes->merge(['data-id' => \$id], false) !!}></div>",
            "<a href=\"{!! url('/search?q='.\$q) !!}\">Search again</a>",
        ]);
    }

    public function test_blade_sanitizers_need_their_package(): void
    {
        $issues = $this->runOn('safe', new BladeUnescapedOutput, installed: [])->issues;

        $this->assertSame(
            ['<div>{!! Purify::clean($exception->getMessage()) !!}</div>', "<div>{!! clean(\$post->body, 'youtube') !!}</div>"],
            array_map(fn ($issue) => $issue->snippet, $issues)
        );
    }

    public function test_blade_suppression_is_reported(): void
    {
        $result = $this->runOn('safe', new BladeUnescapedOutput);

        $this->assertCount(1, $result->suppressed);
        $this->assertSame('sanitized with HTMLPurifier when saved', $result->suppressed[0]->reason);
    }

    public function test_blade_safe_expressions_come_from_config(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/resources/views', 0775, true);
        file_put_contents($root.'/resources/views/page.blade.php', implode("\n", [
            '<p>{!! $user->bio !!}</p>',
            '<p>{!! $user->bio.$x !!}</p>',
            "<p>{!! \$user->admin ? \$user->bio : '' !!}</p>",
            '<p>{!! markdown($post->body) !!}</p>',
            '<p>{!! $a $b !!}</p>',
        ])."\n");
        $this->app->instance(CodeIndex::class, new CodeIndex($root, ['resources/views']));

        // A pattern covers one variable or call; what is around it is still checked.
        config(['scorecard.blade_safe_expressions' => ['$user->bio', 'markdown(*)']]);
        $this->assertSame(
            ['resources/views/page.blade.php:2', 'resources/views/page.blade.php:5'],
            array_map(fn ($issue) => $issue->location(), $this->runCheck(new BladeUnescapedOutput)->issues)
        );

        // An expression that does not parse is safe only when the pattern covers all of it.
        config(['scorecard.blade_safe_expressions' => ['$user->bio', 'markdown(*)', '$a $b']]);
        $this->assertSame(
            ['resources/views/page.blade.php:2'],
            array_map(fn ($issue) => $issue->location(), $this->runCheck(new BladeUnescapedOutput)->issues)
        );
    }

    public function test_code_checks_report_a_precision(): void
    {
        foreach ([new SqlInjectionRaw, new CommandInjection, new BladeUnescapedOutput] as $check) {
            $this->assertSame('medium', $check->precision(), $check->id());
        }

        foreach ([new MassAssignmentRequestAll, new UnguardedMassAssignment, new UnsafeUnserialize] as $check) {
            $this->assertSame('high', $check->precision(), $check->id());
        }
    }

    /**
     * @param  list<string>  $expected  snippets of the unsafe lines, in file order
     */
    private function assertFindings(Check $check, array $expected): void
    {
        $unsafe = $this->runOn('unsafe', $check);

        $this->assertSame(Status::Failed, $unsafe->status, $check->id().' on unsafe code');
        $this->assertSame($expected, array_map(fn ($issue) => $issue->snippet, $unsafe->issues));

        $safe = $this->runOn('safe', $check);

        $this->assertSame([], array_map(fn ($issue) => $issue->location().' '.$issue->snippet, $safe->issues), $check->id().' false positives');
        $this->assertSame(Status::Passed, $safe->status);
    }

    /**
     * @param  list<string>  $installed  Composer packages the app has; the fixtures use both HTML sanitizers
     */
    private function runOn(string $fixture, Check $check, array $installed = ['mews/purifier', 'stevebauman/purify']): CheckResult
    {
        $this->app->instance(CodeIndex::class, new CodeIndex(
            (string) realpath(self::FIXTURES.'/'.$fixture),
            ['app', 'database', 'resources/views']
        ));
        $this->app->instance(ComposerInfo::class, new ComposerInfo(false, null, null, $installed));

        return (new Runner)->run([$check], $this->context())[0]->result;
    }
}
