<?php declare(strict_types = 1);

namespace ShipMonk\ComposerDependencyAnalyser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function strtr;
use const DIRECTORY_SEPARATOR;

class PathTest extends TestCase
{

    #[DataProvider('providePathsToNormalize')]
    public function testNormalize(
        string $path,
        string $expectedPath,
    ): void
    {
        self::assertSame(strtr($expectedPath, '/', DIRECTORY_SEPARATOR), Path::normalize($path));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function providePathsToNormalize(): array
    {
        return [
            'reduce to drive root' => ['C:/project/..', 'C:/'],
            'drive root with trailing separator' => ['C:\\project\\..\\', 'C:/'],
            'parent above drive root' => ['C:/..', 'C:/'],
            'file after root parent' => ['C:/../file.php', 'C:/file.php'],
            'file after repeated root parents' => ['C:/../../file.php', 'C:/file.php'],
            'mixed separators reaching drive root' => ['C:\\project/../../file.php', 'C:/file.php'],
            'lowercase drive with dot' => ['c:\\.\\..\\file.php', 'c:/file.php'],
            'drive root' => ['C:/', 'C:/'],
            'ordinary drive path' => ['C:\\project\\file.php', 'C:/project/file.php'],
            'parent below drive root' => ['C:/project/../file.php', 'C:/file.php'],
            'drive relative path' => ['C:relative', 'C:relative'],
            'empty path' => ['', ''],
            'dot path' => ['.', ''],
            'relative parent' => ['project/../file.php', 'file.php'],
            'leading relative parent' => ['../file.php', '../file.php'],
            'repeated leading relative parents' => ['../../file.php', '../../file.php'],
            'parent below Unix root' => ['/project/../file.php', '/file.php'],
            'reduce to Unix root' => ['/project/..', '/'],
            'Unix root' => ['/', '/'],
            'relative repeated separators' => ['./project//file.php', 'project/file.php'],
            'relative dot component' => ['project/./file.php', 'project/file.php'],
        ];
    }

    #[DataProvider('providePathsToResolve')]
    public function testResolve(
        string $basePath,
        string $path,
        string $expectedPath,
    ): void
    {
        self::assertSame(strtr($expectedPath, '/', DIRECTORY_SEPARATOR), Path::resolve($basePath, $path));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function providePathsToResolve(): array
    {
        return [
            'absolute drive parent ignores base' => ['D:/other', 'C:/../composer.json', 'C:/composer.json'],
            'absolute drive root ignores base' => ['/other', 'C:\\project\\..', 'C:/'],
            'relative parent on drive' => ['C:/project', '../composer.json', 'C:/composer.json'],
            'relative parent on Unix path' => ['/project', '../composer.json', '/composer.json'],
            'absolute Unix path ignores base' => ['/project', '/other/composer.json', '/other/composer.json'],
            'ordinary relative path' => ['C:/project', 'config.php', 'C:/project/config.php'],
        ];
    }

    public function testDriveRelativePathIsNotAbsolute(): void
    {
        self::assertFalse(Path::isAbsolute('C:relative'));
    }

}
