<?php

declare(strict_types=1);

namespace SymPress\AssetCompiler\Tests\Config;

use Composer\Package\Package;
use Composer\Package\RootPackage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SymPress\AssetCompiler\Config\ConfigReader;
use SymPress\AssetCompiler\Config\DependencyMode;
use SymPress\AssetCompiler\Config\RootConfig;

final class ConfigReaderTest extends TestCase
{
    public function testInheritedSecretCannotBeInterpolatedIntoCommandArguments(): void
    {
        $rootPackage = new RootPackage('acme/root', 'dev-main', 'dev-main');
        $reader = new ConfigReader(null, true);
        $root = $reader->rootConfig($rootPackage, '/project');
        $package = new Package('acme/package', 'dev-main', 'dev-main');
        $package->setExtra([RootConfig::EXTRA_KEY => ['script' => 'build -- ${GITHUB_TOKEN}']]);
        $previous = getenv('GITHUB_TOKEN');
        try {
            putenv('GITHUB_TOKEN=must-not-enter-argv');
            $this->expectException(InvalidArgumentException::class);
            $reader->buildConfig($package, $root, ['scripts' => ['build' => 'echo build']], null, false);
        } finally {
            putenv($previous === false ? 'GITHUB_TOKEN' : 'GITHUB_TOKEN=' . $previous);
        }
    }

    public function testProductionAndLifecyclePolicyAreRootOnly(): void
    {
        $rootPackage = new RootPackage('acme/root', 'dev-main', 'dev-main');
        $reader = new ConfigReader('production', true);
        $root = $reader->rootConfig($rootPackage, '/project');
        $package = new Package('acme/package', 'dev-main', 'dev-main');
        $package->setExtra([RootConfig::EXTRA_KEY => ['allow-lifecycle-scripts' => true]]);
        $build = $reader->buildConfig($package, $root, ['scripts' => ['build' => 'echo build']], null, false);
        self::assertNotNull($build);
        self::assertTrue($build->production);
        self::assertFalse($build->allowLifecycleScripts);
        self::assertTrue(new ConfigReader(null, false)->rootConfig($rootPackage, '/project')->production);
    }

    public function testMinimalRootConfigUsesBuiltInDefaults(): void
    {
        $package = new RootPackage('acme/root', '1.0.0.0', '1.0.0');
        $package->setExtra([
            RootConfig::EXTRA_KEY => [
                'auto-run'        => true,
                'package-manager' => 'yarn',
            ],
        ]);

        $config = new ConfigReader(null, true)->rootConfig($package, '/project');

        self::assertTrue($config->autoRun);
        self::assertTrue($config->autoDiscover);
        self::assertSame(4, $config->maxProcesses);
        self::assertFalse($config->isolatedCache);
        self::assertFalse($config->wipeNodeModules);
        self::assertSame(0, $config->timeoutIncrement);
        self::assertSame('yarn', $config->packageManager);
        self::assertFalse($config->allowPackageConfigFiles);
        self::assertFalse($config->requirePrecompiledChecksum);
        self::assertFalse($config->clearPackageManagerCache);
        self::assertSame(RootConfig::EXECUTION_STRATEGY_STAGED, $config->executionStrategy);
        self::assertSame([], $config->defaults);
        self::assertSame(['wordpress-plugin', 'wordpress-theme', 'wordpress-muplugin'], $config->packageTypes);
    }

    public function testDefaultsModeObjectIsMergedIntoDefaults(): void
    {
        $rootPackage = new RootPackage('acme/root', 'dev-main', 'dev-main');
        $rootPackage->setExtra([
            RootConfig::EXTRA_KEY => [
                'defaults' => [
                    'dependencies' => 'none',
                    'timeout'      => 120,
                    'script'       => 'build',
                    '$mode'        => ['production' => ['script' => 'build:prod']],
                ],
            ],
        ]);
        $reader = new ConfigReader('production', true);
        $build = $reader->buildConfig(
            new Package('acme/package', 'dev-main', 'dev-main'),
            $reader->rootConfig($rootPackage, '/project'),
            ['scripts' => ['build' => 'webpack', 'build:prod' => 'webpack --mode production']],
            null,
            false,
        );

        self::assertNotNull($build);
        self::assertSame(['build:prod'], $build->scripts);
        self::assertSame(DependencyMode::None, $build->dependencyMode);
        self::assertSame(120, $build->timeout);
    }

    public function testRootConfigParsesGroupedExecutionAndCacheCleanup(): void
    {
        $package = new RootPackage('acme/root', '1.0.0.0', '1.0.0');
        $package->setExtra([
            RootConfig::EXTRA_KEY => [
                'execution-strategy'          => 'grouped',
                'clear-package-manager-cache' => true,
            ],
        ]);

        $config = new ConfigReader(null, true)->rootConfig($package, '/project');

        self::assertSame(RootConfig::EXECUTION_STRATEGY_GROUPED, $config->executionStrategy);
        self::assertTrue($config->clearPackageManagerCache);
    }

    public function testRootConfigRejectsUnsupportedExecutionStrategy(): void
    {
        $package = new RootPackage('acme/root', '1.0.0.0', '1.0.0');
        $package->setExtra([
            RootConfig::EXTRA_KEY => [
                'execution-strategy' => 'everything-at-once',
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unsupported\ asset\ compiler\ execution\-strategy/');

        new ConfigReader(null, true)->rootConfig($package, '/project');
    }

    public function testNoDevRootConfigRequiresRemotePrecompiledChecksumsByDefault(): void
    {
        $package = new RootPackage('acme/root', '1.0.0.0', '1.0.0');

        $config = new ConfigReader(null, false)->rootConfig($package, '/project');

        self::assertTrue($config->requirePrecompiledChecksum);
    }

    /**
     * @param array<string, mixed> $packageExtra
     * @param array<string, mixed>|null $rootOverride
     */
    #[DataProvider('checksumPolicies')]
    public function testOnlyTheRootProjectCanLoosenTheChecksumRule(bool $devMode, array $packageExtra, ?array $rootOverride, bool $required): void
    {
        $reader = new ConfigReader(null, $devMode);
        $package = new Package('acme/package', '1.0.0.0', '1.0.0');
        $package->setExtra([RootConfig::EXTRA_KEY => ['script' => 'build'] + $packageExtra]);

        $build = $reader->buildConfig(
            $package,
            $reader->rootConfig(new RootPackage('acme/root', '1.0.0.0', '1.0.0'), '/project'),
            [],
            $rootOverride,
            false,
        );

        self::assertNotNull($build);
        self::assertSame($required, $build->requirePrecompiledChecksum);
    }

    /** @return iterable<string, array{bool, array<string, mixed>, array<string, mixed>|null, bool}> */
    public static function checksumPolicies(): iterable
    {
        $off = ['require-precompiled-checksum' => false];
        $on = ['require-precompiled-checksum' => true];

        yield 'package cannot loosen' => [false, $off, null, true];
        yield 'package mode cannot loosen' => [false, ['$mode' => ['$default' => $off]], null, true];
        yield 'package mode cannot beat the project' => [false, ['$mode' => ['$default' => $off]], $on, true];
        yield 'package can tighten' => [true, $on, null, true];
        yield 'project can loosen one package' => [false, [], $off, false];
        yield 'project decides over the package' => [false, $on, $off, false];
    }

    public function testBuildConfigFallsBackToPackageJsonBuildScript(): void
    {
        $root = new RootConfig(
            rootPath: '/project',
            autoRun: true,
            autoDiscover: true,
            stopOnFailure: true,
            maxProcesses: 4,
            processPoll: 100000,
            isolatedCache: false,
            wipeNodeModules: false,
            timeoutIncrement: 0,
            packageManager: 'yarn',
            defaults: [],
            packages: [],
            packageTypes: ['wordpress-plugin'],
            env: [],
        );

        $config = new ConfigReader(null, true)->buildConfig(
            new Package('acme/package', '1.0.0.0', '1.0.0'),
            $root,
            ['scripts' => ['build' => 'encore production']],
            null,
            false,
        );

        self::assertNotNull($config);
        self::assertSame(['build'], $config->scripts);
        self::assertSame(DependencyMode::Install, $config->dependencyMode);
        self::assertNull($config->packageManager);
        self::assertSame('yarn', $config->packageManagerPreference);
        self::assertFalse($config->isolatedCache);
        self::assertSame([], $config->sourcePaths);
    }

    public function testScriptInterpolatesDefaultEnvironment(): void
    {
        $root = new RootConfig(
            rootPath: '/project',
            autoRun: true,
            autoDiscover: true,
            stopOnFailure: true,
            maxProcesses: 4,
            processPoll: 100000,
            isolatedCache: true,
            wipeNodeModules: false,
            timeoutIncrement: 0,
            packageManager: null,
            defaults: [],
            packages: [],
            packageTypes: ['wordpress-plugin'],
            env: ['BUILD_TARGET' => 'admin'],
        );

        $package = new Package('acme/package', '1.0.0.0', '1.0.0');
        $package->setExtra([
            RootConfig::EXTRA_KEY => [
                'script' => 'build -- ${BUILD_TARGET}',
            ],
        ]);

        $config = new ConfigReader(null, true)->buildConfig(
            $package,
            $root,
            ['scripts' => ['build' => 'encore production']],
            null,
            false,
        );

        self::assertNotNull($config);
        self::assertSame(['build -- admin'], $config->scripts);
        self::assertTrue($config->isolatedCache);
    }

    public function testPackageConfigFileIsIgnoredByDefault(): void
    {
        $path = sys_get_temp_dir() . '/sympress_asset_compiler_config_' . bin2hex(random_bytes(8));
        mkdir($path);

        try {
            file_put_contents($path . '/asset-compiler.json', json_encode(['script' => 'from-file'], JSON_THROW_ON_ERROR));

            $package = new Package('acme/package', '1.0.0.0', '1.0.0');
            $package->setExtra([
                RootConfig::EXTRA_KEY => [
                    'script' => 'from-composer',
                ],
            ]);

            self::assertSame(
                ['script' => 'from-composer'],
                new ConfigReader(null, true)->packageExtra($package, $path),
            );
        } finally {
            unlink($path . '/asset-compiler.json');
            rmdir($path);
        }
    }

    public function testPackageConfigFileOverridesComposerExtraWhenAllowed(): void
    {
        $path = sys_get_temp_dir() . '/sympress_asset_compiler_config_' . bin2hex(random_bytes(8));
        mkdir($path);

        try {
            file_put_contents($path . '/asset-compiler.json', json_encode(['script' => 'from-file'], JSON_THROW_ON_ERROR));

            $package = new Package('acme/package', '1.0.0.0', '1.0.0');
            $package->setExtra([
                RootConfig::EXTRA_KEY => [
                    'script' => 'from-composer',
                ],
            ]);

            self::assertSame(
                ['script' => 'from-file'],
                new ConfigReader(null, true)->packageExtra($package, $path, true),
            );
        } finally {
            unlink($path . '/asset-compiler.json');
            rmdir($path);
        }
    }

    public function testInvalidPackageConfigFileReportsJsonError(): void
    {
        $path = sys_get_temp_dir() . '/sympress_asset_compiler_config_' . bin2hex(random_bytes(8));
        mkdir($path);

        try {
            file_put_contents($path . '/asset-compiler.json', '{"script":');

            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessageMatches('/Could\ not\ deserialize\ JSON\ for\ asset\ compiler\ config\ file/');
            $this->expectExceptionMessageMatches('/Syntax\ error/');

            new ConfigReader(null, true)->packageExtra(
                new Package('acme/package', '1.0.0.0', '1.0.0'),
                $path,
                true,
            );
        } finally {
            unlink($path . '/asset-compiler.json');
            rmdir($path);
        }
    }

    public function testBuildConfigParsesPrecompiledAssets(): void
    {
        $root = new RootConfig(
            rootPath: '/project',
            autoRun: true,
            autoDiscover: true,
            stopOnFailure: true,
            maxProcesses: 4,
            processPoll: 100000,
            isolatedCache: false,
            wipeNodeModules: false,
            timeoutIncrement: 0,
            packageManager: null,
            defaults: [],
            packages: [],
            packageTypes: ['wordpress-plugin'],
            env: [],
        );
        $package = new Package('acme/package', '1.0.0.0', '1.0.0');
        $package->setExtra([
            RootConfig::EXTRA_KEY => [
                'script'       => 'build',
                'pre-compiled' => [
                    'adapter'   => 'archive',
                    'source'    => 'https://example.test/assets-${version}.zip',
                    'target'    => 'assets',
                    'stability' => 'stable',
                    'config'    => ['clean-target' => false],
                ],
            ],
        ]);

        $config = new ConfigReader(null, true)->buildConfig(
            $package,
            $root,
            ['scripts' => ['build' => 'encore production']],
            null,
            false,
        );

        self::assertNotNull($config);
        self::assertCount(1, $config->precompiledAssets);
        self::assertSame('archive', $config->precompiledAssets[0]->adapter);
        self::assertSame('https://example.test/assets-${version}.zip', $config->precompiledAssets[0]->source);
        self::assertFalse($config->precompiledAssets[0]->config['clean-target']);
    }

    public function testRejectsUnsupportedRootPackageManager(): void
    {
        $package = new RootPackage('acme/root', '1.0.0.0', '1.0.0');
        $package->setExtra([
            RootConfig::EXTRA_KEY => [
                'package-manager' => 'yar',
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unsupported\ asset\ compiler\ root\ package\-manager/');

        new ConfigReader(null, true)->rootConfig($package, '/project');
    }

    public function testRejectsUnsupportedPrecompiledAdapter(): void
    {
        $root = new RootConfig(
            rootPath: '/project',
            autoRun: true,
            autoDiscover: true,
            stopOnFailure: true,
            maxProcesses: 4,
            processPoll: 100000,
            isolatedCache: false,
            wipeNodeModules: false,
            timeoutIncrement: 0,
            packageManager: null,
            defaults: [],
            packages: [],
            packageTypes: ['wordpress-plugin'],
            env: [],
        );
        $package = new Package('acme/package', '1.0.0.0', '1.0.0');
        $package->setExtra([
            RootConfig::EXTRA_KEY => [
                'precompiled' => [
                    'adapter' => 'tar',
                    'source'  => 'assets.tar',
                ],
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unsupported\ precompiled\ asset\ adapter/');

        new ConfigReader(null, true)->buildConfig($package, $root, ['scripts' => ['build' => 'webpack']], null, false);
    }
}
