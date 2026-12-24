<?php declare(strict_types = 1);

namespace ShipMonk\ComposerDependencyAnalyser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function file_get_contents;
use function strtolower;
use const PHP_VERSION_ID;

class UsedSymbolExtractorTest extends TestCase
{

    /**
     * @param array<SymbolKind::*, array<string, list<int>>> $expectedUsages
     * @param array<string, SymbolKind::*> $extensionSymbols
     */
    #[DataProvider('provideVariants')]
    public function test(
        string $path,
        array $expectedUsages,
        array $extensionSymbols = [],
    ): void
    {
        $code = file_get_contents($path);
        self::assertNotFalse($code);

        $extractor = new UsedSymbolExtractor($code);

        self::assertSame(
            $expectedUsages,
            $extractor->parseUsedSymbols($extensionSymbols),
        );
    }

    /**
     * @return iterable<array{0: string, 1: array<SymbolKind::*, array<string, list<int>>>, 2?: array<string, SymbolKind::*>}>
     */
    public static function provideVariants(): iterable
    {
        yield 'flat function imports' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/flat-function-imports.php',
            [
                SymbolKind::FUNCTION => [
                    'strlen' => [9],
                    'trim' => [10],
                    'substr' => [11],
                    'PHPUnit\Framework\assertTrue' => [12],
                    'PHPUnit\Framework\assertFalse' => [13],
                    'PHPUnit\Framework\assertSame' => [14],
                ],
                SymbolKind::CLASSLIKE => [
                    'PHPUnit\Framework\Exception' => [15],
                    'DateTimeImmutable' => [16],
                    'stdClass' => [17],
                ],
            ],
        ];

        yield 'flat constant imports' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/flat-constant-imports.php',
            [
                SymbolKind::CONSTANT => [
                    'PHP_INT_SIZE' => [9],
                    'PHP_INT_MAX' => [10],
                    'PHP_EOL' => [11],
                    'My\Symbols\FIRST' => [12],
                    'My\Symbols\SECOND' => [13],
                    'My\Symbols\MIXED' => [14],
                ],
                SymbolKind::CLASSLIKE => [
                    'My\Symbols\SomeClass' => [15],
                    'DateTimeImmutable' => [16],
                ],
            ],
        ];

        yield 'use statements' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/use-statements.php',
            [
                SymbolKind::CLASSLIKE => [
                    'PHPUnit\Framework\Exception' => [11],
                    'PHPUnit\Framework\Warning' => [12],
                    'PHPUnit\Framework\Error' => [13],
                    'PHPUnit\Framework\OutputError' => [14],
                    'PHPUnit\Framework\Constraint\IsNan' => [15],
                    'PHPUnit\Framework\Constraint\IsFinite' => [16],
                    'PHPUnit\Framework\Constraint\DirectoryExists' => [17],
                    'PHPUnit\Framework\Constraint\FileExists' => [18],
                ],
                SymbolKind::FUNCTION => [
                    'PHPUnit\Framework\assertArrayNotHasKey' => [36],
                    'PHPUnit\Framework\assertArrayHasKey' => [37],
                    'PHPUnit\Framework\assertEquals' => [38],
                ],
            ],
        ];

        yield 'T_STRING issues' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/t-string-issues.php',
            [],
            [
                strtolower('PDO') => SymbolKind::CLASSLIKE,
                strtolower('SESSION_ID') => SymbolKind::CONSTANT,
                // https://github.com/shipmonk-rnd/composer-dependency-analyser/issues/216
                strtolower('value') => SymbolKind::FUNCTION,
                strtolower('collect') => SymbolKind::FUNCTION,
                strtolower('tap') => SymbolKind::FUNCTION,
            ],
        ];

        yield 'various usages' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/various-usages.php',
            [
                SymbolKind::CLASSLIKE => [
                    'DateTimeImmutable' => [12],
                    'DateTimeInterface' => [12],
                    'DateTime' => [12],
                    'PHPUnit\Framework\Error' => [14],
                    'LogicException' => [15, 20],
                ],
                SymbolKind::FUNCTION => [
                    'user_defined_function' => [38],
                ],
            ],
            [
                'user_defined_function' => SymbolKind::FUNCTION,
            ],
        ];

        yield 'bracket namespace' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/bracket-namespace.php',
            [
                SymbolKind::CLASSLIKE => [
                    'DateTimeImmutable' => [5],
                    'DateTime' => [11],
                ],
            ],
        ];

        yield 'other symbols' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/other-symbols.php',
            [
                SymbolKind::CONSTANT => [
                    'PHP_EOL' => [9],
                ],
                SymbolKind::CLASSLIKE => [
                    'DIRECTORY_SEPARATOR' => [10],
                ],
                SymbolKind::FUNCTION => [
                    'strlen' => [12],
                    'strpos' => [13],
                    'PHPUnit\Framework\assertArrayHasKey' => [14],
                    'PHPUnit\Framework\assertArrayNotHasKey' => [15],
                ],
            ],
        ];

        yield 'relative namespace' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/relative-namespace.php',
            [
                SymbolKind::CLASSLIKE => [
                    'DateTimeImmutable' => [10],
                ],
            ],
        ];

        yield 'global namespace' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/global-namespace.php',
            [
                SymbolKind::CLASSLIKE => [
                    'DateTimeImmutable' => [3],
                    'PHPUnit\Framework\Error' => [5],
                    'UnknownClass' => [17, 18, 19], // issue #224: unqualified static access in global scope
                    'self' => [22], // filtered by Analyser via ignoredSymbols
                    'parent' => [24], // filtered by Analyser via ignoredSymbols
                ],
                SymbolKind::FUNCTION => [
                    'PHPUnit\Framework\assertSame' => [7],
                    'user_defined_function' => [12],
                ],
            ],
            [
                strtolower('user_defined_function') => SymbolKind::FUNCTION,
            ],
        ];

        yield 'curly braces' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/curly-braces.php',
            [],
        ];

        yield 'extensions' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/extensions.php',
            [
                SymbolKind::FUNCTION => [
                    'json_encode' => [8],
                    'DDTrace\active_span' => [12],
                    'DDTrace\root_span' => [13],
                    'DDTrace\Integrations\Exec\proc_get_pid' => [16],
                    'json_decode' => [21],
                ],
                SymbolKind::CONSTANT => [
                    'LIBXML_ERR_FATAL' => [9],
                    'LIBXML_ERR_ERROR' => [10],
                    'DDTrace\DBM_PROPAGATION_FULL' => [14],
                ],
                SymbolKind::CLASSLIKE => [
                    'PDO' => [11],
                    'My\App\XMLReader' => [15],
                    'CURLOPT_SSL_VERIFYHOST' => [19],
                ],
            ],
            self::extensionSymbolsForExtensionsTestCases(),
        ];

        yield 'extensions global' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/extensions-global.php',
            [
                SymbolKind::FUNCTION => [
                    'json_encode' => [8],
                    'DDTrace\active_span' => [12],
                    'DDTrace\root_span' => [13],
                    'DDTrace\Integrations\Exec\proc_get_pid' => [16],
                    'json_decode' => [21],
                ],
                SymbolKind::CONSTANT => [
                    'LIBXML_ERR_FATAL' => [9],
                    'LIBXML_ERR_ERROR' => [10],
                    'DDTrace\DBM_PROPAGATION_FULL' => [14],
                ],
                SymbolKind::CLASSLIKE => [
                    'PDO' => [11],
                    'My\App\XMLReader' => [15],
                    'CURLOPT_SSL_VERIFYHOST' => [19],
                    'ZipArchive' => [22], // issue #224: now detected via unqualified static access
                ],
            ],
            self::extensionSymbolsForExtensionsTestCases(),
        ];

        yield 'attribute' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/attribute.php',
            [
                SymbolKind::CLASSLIKE => [
                    'SomeAttribute' => [3],
                    'Assert\NotNull' => [7],
                    'Assert\NotBlank' => [8],
                ],
            ],
        ];

        // https://github.com/shipmonk-rnd/composer-dependency-analyser/issues/256
        yield 'namespace keyword as constant' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/namespace-keyword-constant.php',
            [
                SymbolKind::CLASSLIKE => [
                    // Line 15: after "public const NAMESPACE = ..." (T_CONST case)
                    // Line 27: after "ConstClass::NAMESPACE" (T_DOUBLE_COLON case)
                    'Carbon\Carbon' => [15, 27],
                ],
            ],
        ];

        // Related to #256: CLASS/INTERFACE/TRAIT/ENUM keywords can also be constant names
        yield 'class keyword as constant' => [
            __DIR__ . '/data/not-autoloaded/used-symbols/class-keyword-constant.php',
            [
                SymbolKind::CLASSLIKE => [
                    // Line 16: after "public const TRAIT = ..." (T_CONST case)
                    // Line 37: after "Other::CLASS" and closure (T_DOUBLE_COLON case)
                    'Carbon\Carbon' => [16, 37],
                ],
            ],
        ];

        if (PHP_VERSION_ID >= 80_400) {
            yield 'property hooks' => [
                __DIR__ . '/data/not-autoloaded/used-symbols/property-hooks.php',
                [],
            ];
        }
    }

    /**
     * @return array<string, SymbolKind::*>
     */
    private static function extensionSymbolsForExtensionsTestCases(): array
    {
        return [
            strtolower('Normalizer') => SymbolKind::CLASSLIKE, // https://www.php.net/manual/en/class.normalizer.php
            strtolower('XMLReader') => SymbolKind::CLASSLIKE,
            strtolower('PDO') => SymbolKind::CLASSLIKE,
            strtolower('json_encode') => SymbolKind::FUNCTION,
            strtolower('DDTrace\active_span') => SymbolKind::FUNCTION,
            strtolower('DDTrace\root_span') => SymbolKind::FUNCTION,
            strtolower('LIBXML_ERR_FATAL') => SymbolKind::CONSTANT,
            strtolower('LIBXML_ERR_ERROR') => SymbolKind::CONSTANT,
            strtolower('DDTrace\DBM_PROPAGATION_FULL') => SymbolKind::CONSTANT,
            strtolower('DDTrace\Integrations\Exec\proc_get_pid') => SymbolKind::FUNCTION,
        ];
    }

}
