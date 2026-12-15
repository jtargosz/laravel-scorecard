<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use Jtargosz\Scorecard\Code\CodeIndex;
use Jtargosz\Scorecard\Code\SourceFile;
use PHPUnit\Framework\TestCase;

class CodeIndexTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/scorecard-index-'.bin2hex(random_bytes(6));

        foreach ([
            'app/Models/User.php',
            'app/Http/Kernel.php',
            'app/Http-Legacy/Old.php',
            'routes/web.php',
            'vendor/acme/lib/src/Lib.php',
            'storage/framework/views/compiled.php',
            'bootstrap/cache/packages.php',
            '.hidden/Secret.php',
            'resources/views/home.blade.php',
            'resources/views/vendor/mail/message.blade.php',
            'app/notes.txt',
        ] as $file) {
            @mkdir(dirname($this->root.'/'.$file), 0775, true);
            file_put_contents($this->root.'/'.$file, "<?php\n");
        }
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
    }

    public function test_the_project_root_skips_excluded_and_hidden_directories(): void
    {
        $index = new CodeIndex($this->root, ['.'], ['vendor', 'storage', 'bootstrap/cache']);

        $this->assertSame(
            ['app/Http-Legacy/Old.php', 'app/Http/Kernel.php', 'app/Models/User.php', 'routes/web.php'],
            $this->paths($index->phpFiles())
        );
        $this->assertSame(
            ['resources/views/home.blade.php', 'resources/views/vendor/mail/message.blade.php'],
            $this->paths($index->bladeFiles())
        );
    }

    public function test_an_excluded_name_only_matches_from_the_project_root(): void
    {
        // Published package views live in resources/views/vendor; "vendor" means the root vendor/.
        $index = new CodeIndex($this->root, ['app', 'resources/views'], ['vendor']);

        $this->assertContains('resources/views/vendor/mail/message.blade.php', $this->paths($index->bladeFiles()));
    }

    public function test_overlapping_paths_list_each_file_once_in_a_stable_order(): void
    {
        $index = new CodeIndex($this->root, ['routes', './app', 'app/Http', 'missing'], ['vendor', 'storage']);

        $this->assertSame(
            ['app/Http-Legacy/Old.php', 'app/Http/Kernel.php', 'app/Models/User.php', 'routes/web.php'],
            $this->paths($index->phpFiles())
        );
    }

    /**
     * @param  list<SourceFile>  $files
     * @return list<string>
     */
    private function paths(array $files): array
    {
        return array_map(static fn ($file): string => $file->path, $files);
    }
}
