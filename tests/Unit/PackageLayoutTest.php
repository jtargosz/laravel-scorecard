<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use Jtargosz\Scorecard\Compat\PackageLayout;
use PHPUnit\Framework\TestCase;

class PackageLayoutTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'scorecard-layout-'.bin2hex(random_bytes(6));
        mkdir($this->root, 0775, true);
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);

        parent::tearDown();
    }

    public function test_paths_come_from_autoload_and_the_usual_laravel_folders(): void
    {
        $this->composer([
            'name' => 'acme/widgets',
            'autoload' => [
                'psr-4' => ['Acme\\Widgets\\' => 'src/', 'Acme\\Extra\\' => ['lib/extra', './lib/more/']],
                'classmap' => ['legacy/', 'old/Helpers.php'],
            ],
            'autoload-dev' => ['psr-4' => ['Acme\\Tests\\' => 'tests/']],
        ]);

        foreach (['src', 'lib/extra', 'lib/more', 'legacy', 'old', 'config', 'routes', 'resources/views', 'tests', 'workbench'] as $directory) {
            mkdir($this->root.'/'.$directory, 0775, true);
        }

        file_put_contents($this->root.'/old/Helpers.php', "<?php\n");

        $layout = new PackageLayout($this->root);

        $this->assertSame('acme/widgets', $layout->name());
        $this->assertSame(['src', 'lib/extra', 'lib/more', 'legacy', 'old/Helpers.php', 'config', 'routes', 'resources/views'], $layout->paths());
        $this->assertContains('tests', PackageLayout::EXCLUDE);
        $this->assertContains('workbench', PackageLayout::EXCLUDE);
    }

    public function test_directories_that_do_not_exist_or_leave_the_package_are_dropped(): void
    {
        $this->composer(['autoload' => ['psr-4' => [
            'A\\' => '../outside',
            'B\\' => '/etc',
            'C\\' => 'C:\\Windows',
            'E\\' => 'missing/',
            'F\\' => 'src',
        ]]]);
        mkdir($this->root.'/src');

        $this->assertSame(['src'], (new PackageLayout($this->root))->paths());
    }

    public function test_a_package_without_autoload_directories_is_read_from_src(): void
    {
        $this->composer(['name' => 'acme/plain']);
        mkdir($this->root.'/src');

        $this->assertSame(['src'], (new PackageLayout($this->root))->paths());
    }

    public function test_code_in_the_root_of_the_package_is_scanned(): void
    {
        $this->composer(['autoload' => ['psr-4' => ['Acme\\' => '']]]);
        mkdir($this->root.'/config');

        $this->assertSame(['', 'config'], (new PackageLayout($this->root))->paths());
    }

    public function test_psr_0_directories_are_read_and_src_is_the_fallback_next_to_other_folders(): void
    {
        mkdir($this->root.'/lib');
        mkdir($this->root.'/src');
        mkdir($this->root.'/config');

        $this->composer(['autoload' => ['psr-0' => ['Acme_' => 'lib/']]]);
        $this->assertSame(['lib', 'config'], (new PackageLayout($this->root))->paths());

        $this->composer(['name' => 'acme/plain']);
        $this->assertSame(['src', 'config'], (new PackageLayout($this->root))->paths());
    }

    public function test_a_broken_composer_json_gives_no_name(): void
    {
        file_put_contents($this->root.'/composer.json', '{not json');
        mkdir($this->root.'/src');

        $layout = new PackageLayout($this->root);

        $this->assertTrue($layout->exists());
        $this->assertNull($layout->name());
        $this->assertSame(['src'], $layout->paths());
    }

    public function test_the_root_is_the_given_directory_or_the_current_one_with_a_composer_json(): void
    {
        $this->assertNull(PackageLayout::resolveRoot($this->root), 'no composer.json');

        $this->composer(['name' => 'acme/widgets']);

        $this->assertSame(realpath($this->root), PackageLayout::resolveRoot($this->root));
        $this->assertNull(PackageLayout::resolveRoot($this->root.'/missing'));

        // This package's own directory has a composer.json.
        $this->assertSame(realpath(__DIR__.'/../..'), PackageLayout::resolveRoot(__DIR__.'/../..'));
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function composer(array $json): void
    {
        file_put_contents($this->root.'/composer.json', json_encode($json));
    }

    private function remove(string $path): void
    {
        if (is_file($path) || is_link($path)) {
            @unlink($path);

            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->remove($path.DIRECTORY_SEPARATOR.$entry);
            }
        }

        @rmdir($path);
    }
}
