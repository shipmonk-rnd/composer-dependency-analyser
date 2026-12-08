<?php declare(strict_types = 1);

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols
// phpcs:disable Squiz.Functions.GlobalFunction.Found

/**
 * https://github.com/composer/packagist/blob/main/src/Controller/PackageController.php#L1282
 *
 * @return list<string>
 */
function fetchDependents(string $packageName, int $page = 1): array
{
    $url = "https://packagist.org/packages/{$packageName}/dependents.json?page={$page}&requires=require-dev";
    $data = json_decode(file_get_contents($url), true);
    $packages = $data['packages'] ?? [];

    $result = [];

    foreach ($packages as $package) {
        $packageName = $package['name'];
        $downloads = $package['downloads'] ?? 0;
        $abandoned = (bool) ($package['abandoned'] ?? false);

        if ($abandoned) {
            continue;
        }

        if ($downloads < 2000) {
            continue;
        }

        $result[] = $packageName;
    }

    return $result;
}

function fetchRepository(string $packageName): string
{
    $url = "https://repo.packagist.org/p2/{$packageName}.json";
    $data = json_decode(file_get_contents($url), true);
    $packageData = $data['packages'][$packageName][0] ?? null;

    preg_match('/github\.com\/([^\/]+)\/([^\/]+).git/', $packageData['source']['url'], $matches);
    [, $owner, $repo] = $matches;

    return "$owner/$repo";
}

/**
 * @param list<array{repo: string, cdaArgs?: string, composerArgs?: string, php?: string}> $items
 */
function outputYaml(array $items): void
{
    foreach ($items as $item) {
        echo "  -\n";

        foreach ($item as $key => $value) {
            echo "    $key: " . trim($value) . "\n";
        }
    }
}

$packageName = 'shipmonk/composer-dependency-analyser';
$page = 1;
$result = [];

do {
    $dependents = fetchDependents($packageName, $page);

    foreach ($dependents as $dependent) {
        $repository = fetchRepository($dependent);
        $result[] = [
            'repo' => $repository,
        ];
    }

    $page++;
} while (count($dependents) > 0);

// manual adjustments for some repositories
$result[] = [
    'repo' => 'phpstan/phpstan-src',
    'cdaArgs' => '--config=build/composer-dependency-analyser.php',
    'php' => '8.4',
];
$result[] = [
    'repo' => 'qossmic/deptrac-src',
];

foreach ($result as $index => &$item) {
    if (strpos($item['repo'], 'oveleon') === 0) {
        $item['composerArgs'] = '--no-plugins';
    }

    if (
        strpos($item['repo'], 'oveleon') === 0
        || strpos($item['repo'], 'contao') === 0
        || strpos($item['repo'], 'numero2') === 0
    ) {
        $item['cdaArgs'] = '--config=depcheck.php';
    }

    if (
        strpos($item['repo'], 'Setono') === 0
        || $item['repo'] === 'symplify/phpstan-rules'
        || $item['repo'] === 'contao-thememanager/core'
        || $item['repo'] === 'oveleon/contao-recommendation-bundle'
        || $item['repo'] === 'numero2/contao-marketing-suite' // since 1.8.2 (shadow symfony/contracts via trigger_deprecation)
        || $item['repo'] === 'teamneusta/pimcore-testing-framework' // since 1.8.2 (shadow symfony/contracts via trigger_deprecation)
        // all of them require abandoned rector/type-perfect, which declares the same PSR-4 prefix
        // as its successor tomasvotruba/type-coverage; the successor wins autoload resolution, so
        // type-perfect is reported unused - a true positive we cannot fix from here
        || strpos($item['repo'], 'mimmi20/') === 0
        || $item['repo'] === 'oveleon/contao-company-bundle'
        || $item['repo'] === 'oveleon/contao-config-driver-bundle'
        || $item['repo'] === 'oveleon/contao-cookiebar'
        || $item['repo'] === 'oveleon/contao-glossary-bundle'
        || $item['repo'] === 'oveleon/contao-theme-compiler-bundle'
        || strpos($item['repo'], 'consistence/') === 0
        || strpos($item['repo'], 'VasekPurchart/') === 0
        || $item['repo'] === 'contao/contao'
        || $item['repo'] === 'kreait/firebase-php'
        || $item['repo'] === 'shapecode/cron-bundle'
        || $item['repo'] === 'cdn77/PhpFunctions' // uses ext-ds (Ds\Queue, Ds\Vector) which isn't installed in CI
        || $item['repo'] === 'rectorphp/rector-src' // true positives in rector-src itself, its CI does not run the analyser
    ) {
        unset($result[$index]); // failing builds
    }

    if (
        $item['repo'] === 'wallabag/wallabag'
        || $item['repo'] === 'numero2/contao-marketing-suite'
        || $item['repo'] === 'inspirum/xml-php'
        || $item['repo'] === 'inspirum/balikobot-php'
        || $item['repo'] === 'idleberg/php-vite-manifest'
        || $item['repo'] === 'phpstan/phpstan-src'
    ) {
        $item['cdaArgs'] = '--disable-ext-analysis ' . ($item['cdaArgs'] ?? '');
    }
}

usort($result, static function (array $a, array $b): int {
    return $a['repo'] <=> $b['repo'];
});

outputYaml($result);
