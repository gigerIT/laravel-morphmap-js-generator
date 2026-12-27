<?php

require __DIR__ . '/../vendor/autoload.php';

use gigerIT\LaravelMorphMapJsGenerator\MorphMapJsGeneratorServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Console\Application as Artisan;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;

if (class_exists(Application::class)) {
    $app = new Application($argv[1]);
    $app->instance('config', new Repository());
    $app->register(MorphMapJsGeneratorServiceProvider::class);
    $app->boot();
    $version = $app->version();
} else {
    // Without laravel/framework, only the declared illuminate packages are available.
    $app = new class($argv[1]) extends Container {
        private $basePath;

        public function __construct(string $basePath)
        {
            $this->basePath = $basePath;
        }

        public function basePath($path = '')
        {
            return $this->basePath . '/' . $path;
        }

        public function runningInConsole()
        {
            return true;
        }

        public function runningUnitTests()
        {
            return true;
        }
    };
    $app->instance('events', new Dispatcher($app));
    (new MorphMapJsGeneratorServiceProvider($app))->boot();
    $version = 'illuminate components';
}
echo "Testing with {$version} on PHP " . PHP_VERSION . PHP_EOL;
$artisan = new Artisan($app, $app['events'], $version);

$cases = [
    'matching' => ['X' => 'App\\Models\\MatchingModel'],
    'values' => ['user' => 'App\\Models\\User', 7 => 'App\\Models\\Client'],
];

foreach ($cases as $name => $map) {
    Relation::morphMap($map, false);
    $exit = $artisan->call('morphmap:generate-js', ['--ts' => true, '--path' => $name]);
    if ($exit !== 0 || !is_file($argv[1] . '/' . $name . '/morphMap.ts')) {
        throw new RuntimeException('Generation failed: ' . $artisan->output());
    }
}

Relation::morphMap($cases['values'], false);
$exit = $artisan->call('morphmap:generate-js', ['--path' => 'values-js']);
if ($exit !== 0 || !is_file($argv[1] . '/values-js/morphMap.js')) {
    throw new RuntimeException('JavaScript generation failed: ' . $artisan->output());
}

Relation::morphMap([], false);
foreach ([false, true] as $isTypeScript) {
    $path = $isTypeScript ? 'empty-ts' : 'empty-js';
    $options = ['--path' => $path];
    if ($isTypeScript) {
        $options['--ts'] = true;
    }

    if ($artisan->call('morphmap:generate-js', $options) !== 1
        || file_exists($argv[1] . '/' . $path)) {
        throw new RuntimeException('An empty morph map must fail without writing output.');
    }
}

/** Run the command and return its exit code. */
function generate(Artisan $artisan, string $path, bool $isTypeScript, bool $check = false): int
{
    return $artisan->call('morphmap:generate-js', array_filter([
        '--path' => $path,
        '--ts' => $isTypeScript,
        '--check' => $check,
    ]));
}

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$map = [
    'user' => 'App\\Models\\User',
    10 => 'App\\Models\\Invoice',
    'Team' => 'App\\Models\\Team',
    9 => 'App\\Models\\Client',
];

foreach (['morphMap.js' => false, 'morphMap.ts' => true] as $file => $isTypeScript) {
    $path = $isTypeScript ? 'check-ts' : 'check-js';
    $output = $argv[1] . '/' . $path . '/' . $file;

    Relation::morphMap($map, false);
    Carbon::setTestNow('2026-01-01 00:00:00');
    expect(generate($artisan, $path, $isTypeScript) === 0, 'Generation failed.');
    $first = file_get_contents($output);

    Relation::morphMap(array_reverse($map, true), false);
    Carbon::setTestNow('2026-01-02 12:34:56');
    expect(generate($artisan, $path, $isTypeScript) === 0, 'Generation failed.');
    expect(file_get_contents($output) === $first, "{$file} must not depend on map order or time.");

    expect(generate($artisan, $path, $isTypeScript, true) === 0, "--check must accept a current {$file}.");

    Relation::morphMap(['post' => 'App\\Models\\Post']);
    expect(generate($artisan, $path, $isTypeScript, true) === 1, "--check must reject an outdated {$file}.");
    expect(file_get_contents($output) === $first, "--check must not write {$file}.");

    expect(generate($artisan, $path . '-missing', $isTypeScript, true) === 1, "--check must reject a missing {$file}.");
    expect(!file_exists($argv[1] . '/' . $path . '-missing'), '--check must not create the output directory.');

    Relation::morphMap([], false);
    expect(generate($artisan, $path, $isTypeScript, true) === 1, '--check must reject an empty morph map.');
}
