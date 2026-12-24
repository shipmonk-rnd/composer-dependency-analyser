<?php declare(strict_types = 1);

namespace ShipMonk\ComposerDependencyAnalyser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function chdir;
use function dirname;
use function file_put_contents;
use function getenv;
use function json_encode;
use function mkdir;
use function preg_quote;
use function putenv;
use function realpath;
use function str_replace;
use function strtr;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;
use const DIRECTORY_SEPARATOR;
use const JSON_THROW_ON_ERROR;

class ComposerJsonTest extends TestCase
{

    public function testComposerJson(): void
    {
        $composerJsonPath = __DIR__ . '/data/not-autoloaded/composer/sample.json';
        $composerJson = new ComposerJson($composerJsonPath);

        self::assertSame(
            strtr(dirname($composerJsonPath) . '/custom-vendor/autoload.php', '/', DIRECTORY_SEPARATOR),
            $composerJson->composerAutoloadPath,
        );

        self::assertSame(
            [
                'nette/utils' => false,
                'phpstan/phpstan' => true,
            ],
            $composerJson->dependencies,
        );

        self::assertSame(
            [
                realpath(__DIR__ . '/data/not-autoloaded/composer/dir2/file1.php') => false,
                realpath(__DIR__ . '/data/not-autoloaded/composer/dir1') => false,
                realpath(__DIR__ . '/data/not-autoloaded/composer/dir2') => false,
                DIRECTORY_SEPARATOR . 'absolute' . DIRECTORY_SEPARATOR . 'dir' => false,
            ],
            $composerJson->autoloadPaths,
        );

        $replacements = [
            '__DIR__' => preg_quote(str_replace(DIRECTORY_SEPARATOR, '/', __DIR__), '#'),
        ];

        self::assertSame(
            [
                strtr('#^__DIR__/data/not\-autoloaded/composer/dir2/[^/]+?\.php($|/)#', $replacements) => false,
                strtr('#^__DIR__/data/not\-autoloaded/composer/dir3/.+?/file1\.php($|/)#', $replacements) => false,
                strtr('#^__DIR__/data/not\-autoloaded/composer/tests($|/)#', $replacements) => false,
                strtr('#^__DIR__/data/not\-autoloaded/composer/dir1/file1\.php($|/)#', $replacements) => true,
            ],
            $composerJson->autoloadExcludeRegexes,
        );
    }

    public function testAbsoluteCustomVendorDir(): void
    {
        $generatedComposerJson = sys_get_temp_dir() . '/custom-vendor.json';
        file_put_contents($generatedComposerJson, json_encode([
            'require' => [
                'nette/utils' => '^3.0',
            ],
            'config' => [
                'vendor-dir' => sys_get_temp_dir(),
            ],
        ]));

        $composerJson = new ComposerJson($generatedComposerJson);

        self::assertSame(
            strtr(sys_get_temp_dir() . '/autoload.php', '/', DIRECTORY_SEPARATOR),
            $composerJson->composerAutoloadPath,
        );
    }

    /**
     * @runInSeparateProcess Do not spread chdir changes
     */
    public function testUseVendorBesideGivenComposerJsonNotCwdOne(): void
    {
        self::assertDirectoryExists(__DIR__ . '/data'); // precondition

        chdir(__DIR__);

        $generatedComposerJson = sys_get_temp_dir() . '/vendor-beside/composer.json';
        @mkdir(dirname($generatedComposerJson), 0777, true); // @ - directory may already exist
        file_put_contents($generatedComposerJson, json_encode([
            'require' => [
                'nette/utils' => '^3.0',
            ],
            'config' => [
                'vendor-dir' => 'data',
            ],
        ]));

        $composerJson = new ComposerJson($generatedComposerJson);

        self::assertSame(
            strtr(sys_get_temp_dir() . '/vendor-beside/data/autoload.php', '/', DIRECTORY_SEPARATOR),
            $composerJson->composerAutoloadPath,
        );
    }

    #[DataProvider('provideVendorDirsFromEnvironment')]
    public function testVendorDirFromEnvironment(
        ?string $environmentVendorDir,
        ?string $configuredVendorDir,
        string $expectedVendorDir,
    ): void
    {
        $generatedComposerJson = tempnam(sys_get_temp_dir(), 'composer-vendor-env');
        self::assertNotFalse($generatedComposerJson);
        $previousVendorDir = getenv('COMPOSER_VENDOR_DIR');

        try {
            $data = [
                'require' => [
                    'ext-json' => '*',
                ],
            ];

            if ($configuredVendorDir !== null) {
                $data['config'] = ['vendor-dir' => $configuredVendorDir];
            }

            file_put_contents($generatedComposerJson, json_encode($data, JSON_THROW_ON_ERROR));
            self::assertTrue(putenv($environmentVendorDir === null ? 'COMPOSER_VENDOR_DIR' : 'COMPOSER_VENDOR_DIR=' . $environmentVendorDir));
            self::assertSame($environmentVendorDir ?? false, getenv('COMPOSER_VENDOR_DIR'));

            $composerJson = new ComposerJson($generatedComposerJson);

            if ($environmentVendorDir === '') {
                self::assertDirectoryExists($expectedVendorDir);
                self::assertSame(realpath($expectedVendorDir), realpath($composerJson->composerVendorDir));
            } else {
                self::assertSame(
                    strtr($expectedVendorDir, '/', DIRECTORY_SEPARATOR),
                    $composerJson->composerVendorDir,
                );
            }
            self::assertSame(
                strtr($expectedVendorDir . '/autoload.php', '/', DIRECTORY_SEPARATOR),
                $composerJson->composerAutoloadPath,
            );
        } finally {
            putenv($previousVendorDir === false ? 'COMPOSER_VENDOR_DIR' : 'COMPOSER_VENDOR_DIR=' . $previousVendorDir);
            unlink($generatedComposerJson);
        }
    }

    /**
     * @return iterable<string, array{?string, ?string, string}>
     */
    public static function provideVendorDirsFromEnvironment(): iterable
    {
        $basePath = realpath(sys_get_temp_dir());
        self::assertNotFalse($basePath);

        $absoluteVendorDir = sys_get_temp_dir() . '/absolute-vendor';

        yield 'relative override' => ['environment-vendor', 'configured-vendor', $basePath . '/environment-vendor'];
        yield 'absolute override' => [$absoluteVendorDir, 'configured-vendor', $absoluteVendorDir];
        yield 'relative override without config' => ['environment-vendor', null, $basePath . '/environment-vendor'];
        yield 'absolute override without config' => [$absoluteVendorDir, null, $absoluteVendorDir];
        yield 'zero override' => ['0', 'configured-vendor', $basePath . '/0'];
        yield 'empty override' => ['', 'configured-vendor', $basePath];
        yield 'configured fallback' => [null, 'configured-vendor', $basePath . '/configured-vendor'];
        yield 'default fallback' => [null, null, $basePath . '/vendor'];
    }

}
