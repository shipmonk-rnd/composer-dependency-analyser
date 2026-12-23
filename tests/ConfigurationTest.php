<?php declare(strict_types = 1);

namespace ShipMonk\ComposerDependencyAnalyser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;
use ShipMonk\ComposerDependencyAnalyser\Config\Ignore\UnusedErrorIgnore;
use ShipMonk\ComposerDependencyAnalyser\Config\Ignore\UnusedSymbolIgnore;
use ShipMonk\ComposerDependencyAnalyser\Exception\InvalidConfigException;
use ShipMonk\ComposerDependencyAnalyser\Exception\InvalidPathException;
use function realpath;
use const DIRECTORY_SEPARATOR;

class ConfigurationTest extends TestCase
{

    public function testShouldIgnore(): void
    {
        $configuration = new Configuration();
        $configuration->ignoreUnknownClasses(['Unknown\Clazz']);
        $configuration->ignoreErrors([ErrorType::UNUSED_DEPENDENCY, ErrorType::UNKNOWN_CLASS]);
        $configuration->ignoreErrorsOnPath(__DIR__ . '/data/../', [ErrorType::SHADOW_DEPENDENCY]);
        $configuration->ignoreErrorsOnExtension('ext-xml', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
        $configuration->ignoreErrorsOnPackage('my/package', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);
        $configuration->ignoreErrorsOnPackageAndPath('vendor/package', __DIR__ . '/../tests/data', [ErrorType::DEV_DEPENDENCY_IN_PROD]);

        $ignoreList = $configuration->getIgnoreList();

        self::assertTrue($ignoreList->shouldIgnoreUnknownClass('Unknown\Clazz', __DIR__));
        self::assertTrue($ignoreList->shouldIgnoreUnknownClass('Unknown\Clazz', __DIR__ . '/app'));
        self::assertTrue($ignoreList->shouldIgnoreUnknownClass('Any\Clazz', __DIR__));

        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::UNUSED_DEPENDENCY, null, null));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::UNUSED_DEPENDENCY, null, 'some/package'));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::UNUSED_DEPENDENCY, __DIR__, null));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::UNUSED_DEPENDENCY, __DIR__, 'some/package'));

        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, null, null));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, null, 'some/package'));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, __DIR__, null));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, __DIR__, 'some/package'));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, __DIR__ . DIRECTORY_SEPARATOR . 'app', null));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, __DIR__ . DIRECTORY_SEPARATOR . 'app', 'some/package'));

        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, null, null));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, null, 'ext-simplexml'));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, null, 'ext-xml'));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, __DIR__, null));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, __DIR__, 'ext-simplexml'));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, __DIR__, 'ext-xml'));

        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, null, null));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, null, 'some/package'));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, null, 'my/package'));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, __DIR__, null));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, __DIR__, 'some/package'));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV, __DIR__, 'my/package'));

        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::DEV_DEPENDENCY_IN_PROD, __DIR__, null));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::DEV_DEPENDENCY_IN_PROD, __DIR__ . DIRECTORY_SEPARATOR . 'data', null));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::DEV_DEPENDENCY_IN_PROD, __DIR__ . DIRECTORY_SEPARATOR . 'data', 'wrong/package'));
        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::DEV_DEPENDENCY_IN_PROD, __DIR__ . DIRECTORY_SEPARATOR . '..', 'vendor/package'));
        self::assertTrue($ignoreList->shouldIgnoreError(ErrorType::DEV_DEPENDENCY_IN_PROD, __DIR__ . DIRECTORY_SEPARATOR . 'data', 'vendor/package'));
    }

    public function testOverlappingUnusedIgnores(): void
    {
        $configuration = new Configuration();
        $configuration->ignoreErrors([ErrorType::SHADOW_DEPENDENCY]);
        $configuration->ignoreErrorsOnPath(__DIR__, [ErrorType::SHADOW_DEPENDENCY]);
        $configuration->ignoreErrorsOnPackage('vendor/package', [ErrorType::SHADOW_DEPENDENCY]);
        $configuration->ignoreErrorsOnPackageAndPath('vendor/package', __DIR__, [ErrorType::SHADOW_DEPENDENCY]);

        $ignoreList1 = $configuration->getIgnoreList();
        $ignoreList2 = $configuration->getIgnoreList();
        $ignoreList3 = $configuration->getIgnoreList();

        foreach ([$ignoreList1, $ignoreList2, $ignoreList3] as $ignoreList) {
            self::assertEquals([
                new UnusedErrorIgnore(ErrorType::SHADOW_DEPENDENCY, null, null),
                new UnusedErrorIgnore(ErrorType::SHADOW_DEPENDENCY, __DIR__, null),
                new UnusedErrorIgnore(ErrorType::SHADOW_DEPENDENCY, null, 'vendor/package'),
                new UnusedErrorIgnore(ErrorType::SHADOW_DEPENDENCY, __DIR__, 'vendor/package'),
            ], $ignoreList->getUnusedIgnores());
        }

        self::assertTrue($ignoreList1->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, __DIR__, 'vendor/package'));
        self::assertEquals([], $ignoreList1->getUnusedIgnores());

        self::assertTrue($ignoreList2->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, realpath(__DIR__ . '/..'), 'vendor/package')); // @phpstan-ignore-line realpath wont fail here
        self::assertEquals([
            new UnusedErrorIgnore(ErrorType::SHADOW_DEPENDENCY, __DIR__, null),
            new UnusedErrorIgnore(ErrorType::SHADOW_DEPENDENCY, __DIR__, 'vendor/package'),
        ], $ignoreList2->getUnusedIgnores());

        self::assertTrue($ignoreList3->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, __DIR__, 'another/package'));
        self::assertEquals([
            new UnusedErrorIgnore(ErrorType::SHADOW_DEPENDENCY, null, 'vendor/package'),
            new UnusedErrorIgnore(ErrorType::SHADOW_DEPENDENCY, __DIR__, 'vendor/package'),
        ], $ignoreList3->getUnusedIgnores());
    }

    public function testOverlappingUnusedIgnoresOfUnknownClass(): void
    {
        $configuration = new Configuration();
        $configuration->ignoreErrors([ErrorType::UNKNOWN_CLASS]);
        $configuration->ignoreErrorsOnPath(__DIR__, [ErrorType::UNKNOWN_CLASS]);
        $configuration->ignoreUnknownClasses(['Unknown\Clazz']);
        $configuration->ignoreUnknownClassesRegex('~^Unknown~');

        $ignoreList1 = $configuration->getIgnoreList();
        $ignoreList2 = $configuration->getIgnoreList();
        $ignoreList3 = $configuration->getIgnoreList();

        $parentDir = realpath(__DIR__ . '/..');
        self::assertNotFalse($parentDir);

        foreach ([$ignoreList1, $ignoreList2, $ignoreList3] as $ignoreList) {
            self::assertEquals([
                new UnusedErrorIgnore(ErrorType::UNKNOWN_CLASS, null, null),
                new UnusedErrorIgnore(ErrorType::UNKNOWN_CLASS, __DIR__, null),
                new UnusedSymbolIgnore('Unknown\Clazz', false, SymbolKind::CLASSLIKE),
                new UnusedSymbolIgnore('~^Unknown~', true, SymbolKind::CLASSLIKE),
            ], $ignoreList->getUnusedIgnores());
        }

        self::assertTrue($ignoreList1->shouldIgnoreUnknownClass('Unknown\Clazz', __DIR__));
        self::assertEquals([], $ignoreList1->getUnusedIgnores());

        self::assertTrue($ignoreList2->shouldIgnoreUnknownClass('Unknown\Clazz', $parentDir));
        self::assertEquals([
            new UnusedErrorIgnore(ErrorType::UNKNOWN_CLASS, __DIR__, null),
        ], $ignoreList2->getUnusedIgnores());

        self::assertTrue($ignoreList3->shouldIgnoreUnknownClass('Another\Clazz', $parentDir));
        self::assertEquals([
            new UnusedErrorIgnore(ErrorType::UNKNOWN_CLASS, __DIR__, null),
            new UnusedSymbolIgnore('Unknown\Clazz', false, SymbolKind::CLASSLIKE),
            new UnusedSymbolIgnore('~^Unknown~', true, SymbolKind::CLASSLIKE),
        ], $ignoreList3->getUnusedIgnores());
    }

    public function testShouldIgnoreUnknownFunction(): void
    {
        $configuration = new Configuration();
        $configuration->ignoreUnknownFunctions(['unknown_function']);
        $configuration->ignoreErrorsOnPath(__DIR__ . '/data/../', [ErrorType::UNKNOWN_FUNCTION]);

        $ignoreList = $configuration->getIgnoreList();

        self::assertTrue($ignoreList->shouldIgnoreUnknownFunction('unknown_function', __DIR__));
        self::assertTrue($ignoreList->shouldIgnoreUnknownFunction('unknown_function', __DIR__ . '/app'));
        self::assertTrue($ignoreList->shouldIgnoreUnknownFunction('any_function', __DIR__));
        self::assertTrue($ignoreList->shouldIgnoreUnknownFunction('any_function', __DIR__ . DIRECTORY_SEPARATOR . 'app'));
        self::assertFalse($ignoreList->shouldIgnoreUnknownFunction('any_function', '/other/path'));
    }

    public function testShouldIgnoreUnknownFunctionByRegex(): void
    {
        $configuration = new Configuration();
        $configuration->ignoreUnknownFunctionsRegex('~^opcache_~');

        $ignoreList = $configuration->getIgnoreList();

        self::assertTrue($ignoreList->shouldIgnoreUnknownFunction('opcache_reset', __DIR__));
        self::assertTrue($ignoreList->shouldIgnoreUnknownFunction('opcache_invalidate', __DIR__));
        self::assertFalse($ignoreList->shouldIgnoreUnknownFunction('other_function', __DIR__));
    }

    /**
     * @param callable(Configuration): void $configure
     */
    #[DataProvider('provideInvalidConfigs')]
    public function testInvalidConfig(
        callable $configure,
        string $exceptionMessage,
    ): void
    {
        $configuration = new Configuration();
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage($exceptionMessage);

        $configure($configuration);
    }

    /**
     * @return iterable<string, array{callable(Configuration): void, string}>
     */
    public static function provideInvalidConfigs(): iterable
    {
        yield 'invalid ignore for path #1' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPath(__DIR__, [ErrorType::SHADOW_DEPENDENCY, ErrorType::UNUSED_DEPENDENCY]);
            },
            'UNUSED_DEPENDENCY errors cannot be ignored on a path',
        ];

        yield 'invalid ignore for path #2' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPaths([__DIR__], [ErrorType::SHADOW_DEPENDENCY, ErrorType::UNUSED_DEPENDENCY]);
            },
            'UNUSED_DEPENDENCY errors cannot be ignored on a path',
        ];

        yield 'invalid ignore for path #3' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackageAndPath('my/package', __DIR__, [ErrorType::SHADOW_DEPENDENCY, ErrorType::UNUSED_DEPENDENCY]);
            },
            'UNUSED_DEPENDENCY errors cannot be ignored on a path',
        ];

        yield 'invalid ignore for path #4' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackagesAndPaths(['my/package'], [__DIR__], [ErrorType::SHADOW_DEPENDENCY, ErrorType::UNUSED_DEPENDENCY]);
            },
            'UNUSED_DEPENDENCY errors cannot be ignored on a path',
        ];

        yield 'invalid ignore for package #1' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackage('my/package', [ErrorType::UNKNOWN_CLASS, ErrorType::UNUSED_DEPENDENCY]);
            },
            'UNKNOWN_CLASS errors cannot be ignored on a package',
        ];

        yield 'invalid ignore for package #2' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackages(['my/package'], [ErrorType::UNKNOWN_CLASS, ErrorType::UNUSED_DEPENDENCY]);
            },
            'UNKNOWN_CLASS errors cannot be ignored on a package',
        ];

        yield 'invalid ignore for package #3' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackageAndPaths('my/package', [__DIR__], [ErrorType::UNKNOWN_CLASS]);
            },
            'UNKNOWN_CLASS errors cannot be ignored on a package',
        ];

        yield 'invalid ignore for package #4' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackagesAndPaths(['my/package'], [__DIR__], [ErrorType::UNKNOWN_CLASS]);
            },
            'UNKNOWN_CLASS errors cannot be ignored on a package',
        ];

        yield 'invalid package name #1' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackage('src', [ErrorType::SHADOW_DEPENDENCY]);
            },
            "Invalid package name 'src'",
        ];

        yield 'invalid package name #2' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackageAndPath('src', __DIR__, [ErrorType::SHADOW_DEPENDENCY]);
            },
            "Invalid package name 'src'",
        ];

        yield 'invalid package name #3' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackages(['src'], [ErrorType::SHADOW_DEPENDENCY]);
            },
            "Invalid package name 'src'",
        ];

        yield 'invalid package name #4' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackagesAndPaths(['src'], [__DIR__], [ErrorType::SHADOW_DEPENDENCY]);
            },
            "Invalid package name 'src'",
        ];

        yield 'invalid regex' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreUnknownClassesRegex('~[~');
            },
            "Invalid regex '~[~'",
        ];

        yield 'invalid regex to exclude' => [
            static function (Configuration $configuration): void {
                $configuration->addPathRegexToExclude('~[~');
            },
            "Invalid regex '~[~'",
        ];
    }

    /**
     * @param callable(Configuration): void $configure
     */
    #[DataProvider('provideInvalidPaths')]
    public function testInvalidPath(
        callable $configure,
        string $exceptionMessage,
    ): void
    {
        $configuration = new Configuration();
        $this->expectException(InvalidPathException::class);
        $this->expectExceptionMessage($exceptionMessage);

        $configure($configuration);
    }

    public function testIsExcludedFilepath(): void
    {
        $configuration = new Configuration();
        $configuration->addPathToExclude(__FILE__);
        $configuration->addPathRegexToExclude('{^/excluded$}');

        self::assertFalse($configuration->isExcludedFilepath(__DIR__));
        self::assertTrue($configuration->isExcludedFilepath(__FILE__));
        self::assertTrue($configuration->isExcludedFilepath('/excluded'));
        self::assertFalse($configuration->isExcludedFilepath('/excluded/not/match'));
    }

    #[DataProvider('providePathBoundaries')]
    public function testExcludedPathBoundaries(
        string $configuredPath,
        string $filePath,
        bool $expected,
    ): void
    {
        $configuration = new Configuration();
        $configuration->addPathToExclude($configuredPath);

        self::assertSame($expected, $configuration->isExcludedFilepath($filePath));
    }

    #[DataProvider('providePathBoundaries')]
    public function testIgnoredPathBoundaries(
        string $configuredPath,
        string $filePath,
        bool $expected,
    ): void
    {
        $configuration = new Configuration();
        $configuration->ignoreErrorsOnPath($configuredPath, [
            ErrorType::UNKNOWN_CLASS,
            ErrorType::UNKNOWN_FUNCTION,
            ErrorType::SHADOW_DEPENDENCY,
        ]);
        $ignoreList = $configuration->getIgnoreList();

        self::assertSame($expected, $ignoreList->shouldIgnoreUnknownClass('UnknownClass', $filePath));
        self::assertSame($expected, $ignoreList->shouldIgnoreUnknownFunction('unknown_function', $filePath));
        self::assertSame($expected, $ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, $filePath, 'vendor/package'));
        self::assertCount($expected ? 0 : 3, $ignoreList->getUnusedIgnores());
    }

    #[DataProvider('providePathBoundaries')]
    public function testIgnoredDependencyPathBoundaries(
        string $configuredPath,
        string $filePath,
        bool $expected,
    ): void
    {
        $configuration = new Configuration();
        $configuration->ignoreErrorsOnPackageAndPath('vendor/package', $configuredPath, [ErrorType::SHADOW_DEPENDENCY]);
        $ignoreList = $configuration->getIgnoreList();

        self::assertFalse($ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, $filePath, 'other/package'));
        self::assertSame($expected, $ignoreList->shouldIgnoreError(ErrorType::SHADOW_DEPENDENCY, $filePath, 'vendor/package'));
        self::assertCount($expected ? 0 : 1, $ignoreList->getUnusedIgnores());
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function providePathBoundaries(): iterable
    {
        $directory = __DIR__ . DIRECTORY_SEPARATOR . 'data';
        $child = $directory . DIRECTORY_SEPARATOR . 'autoloaded' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Clazz.php';
        $root = Path::realpath(DIRECTORY_SEPARATOR);

        yield 'exact directory' => [$directory, $directory, true];
        yield 'directory child' => [$directory, $child, true];
        yield 'trailing native separator' => [$directory . DIRECTORY_SEPARATOR, $child, true];
        yield 'trailing slash' => [$directory . '/', $child, true];
        yield 'directory sibling' => [$directory, $directory . '-sibling' . DIRECTORY_SEPARATOR . 'Clazz.php', false];
        yield 'directory suffix' => [$directory, $directory . '2' . DIRECTORY_SEPARATOR . 'Clazz.php', false];
        yield 'exact file' => [__FILE__, __FILE__, true];
        yield 'file suffix' => [__FILE__, __FILE__ . '.bak', false];
        yield 'file parent' => [__FILE__, __DIR__, false];
        yield 'filesystem root' => [$root, $root, true];
        yield 'root descendant' => [$root, __FILE__, true];
    }

    /**
     * @return iterable<string, array{callable(Configuration): void, string}>
     */
    public static function provideInvalidPaths(): iterable
    {
        yield 'invalid path' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPath('app', [ErrorType::SHADOW_DEPENDENCY]);
            },
            "'app' is not a file nor directory",
        ];

        yield 'invalid path #2' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPaths(['app'], [ErrorType::SHADOW_DEPENDENCY]);
            },
            "'app' is not a file nor directory",
        ];

        yield 'invalid path #3' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackageAndPath('my/package', 'app', [ErrorType::SHADOW_DEPENDENCY]);
            },
            "'app' is not a file nor directory",
        ];

        yield 'invalid path #4' => [
            static function (Configuration $configuration): void {
                $configuration->ignoreErrorsOnPackagesAndPaths(['my/package'], ['app'], [ErrorType::SHADOW_DEPENDENCY]);
            },
            "'app' is not a file nor directory",
        ];
    }

}
