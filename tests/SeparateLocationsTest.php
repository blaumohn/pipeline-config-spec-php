<?php

declare(strict_types=1);

namespace PipelineConfigSpec\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PipelineConfigSpec\PipelineConfig;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Yaml\Yaml;

/**
 * Manifest-Ordner (configDir), Pipeline-Ordner (pipelineDir) und Site-Basisordner (localBase)
 * getrennt angebbar, mit echten Dateien in Temp-Ordnern.
 */
final class SeparateLocationsTest extends TestCase
{
    private const MANIFEST_DIR = 'geruest/pipeline-config';
    private const PIPELINE_DIR = 'sites/demo/pipeline-config';
    private const LOCAL_BASE = 'sites/demo';

    public function testDefaultsReadManifestPipelineFileAndLocalFromConfigDirAndRoot(): void
    {
        $root = $this->createRoot();
        $this->writeManifest($root, 'pipeline-config', $this->manifestData());
        $this->writeYaml($root, 'pipeline-config/dev.yaml', ['app' => [
            'APP_URL' => 'https://file.test',
            'APP_NAME' => 'file',
            'APP_MODE' => 'file',
        ]]);
        $this->writeYaml($root, '.local/dev.yaml', ['app' => ['APP_NAME' => 'local']]);

        $report = (new PipelineConfig($root))->describe('dev', 'runtime');

        self::assertSame('https://file.test', $report['values']['APP_URL']);
        self::assertSame('local', $report['values']['APP_NAME']);
        self::assertSame([
            Path::join($root, 'pipeline-config/dev.yaml'),
            Path::join($root, '.local/dev.yaml'),
        ], $report['files']);
    }

    public function testThreeSeparateLocationsMergeValuesInLayerOrder(): void
    {
        $root = $this->createSeparateSite();

        $config = new PipelineConfig(
            $root,
            self::MANIFEST_DIR,
            pipelineDir: self::PIPELINE_DIR,
            localBase: self::LOCAL_BASE
        );
        $values = $config->values('dev', 'runtime', ['APP_MODE' => 'cli']);

        self::assertSame([
            'APP_URL' => 'https://site.test',
            'APP_NAME' => 'site-local',
            'APP_MODE' => 'cli',
            'APP_PORT' => '8080',
        ], $this->sorted($values, ['APP_URL', 'APP_NAME', 'APP_MODE', 'APP_PORT']));
    }

    public function testPipelineDirIgnoresPipelineFileInManifestDir(): void
    {
        $root = $this->createSeparateSite();
        $this->writeYaml($root, self::MANIFEST_DIR . '/dev.yaml', ['app' => ['APP_URL' => 'https://manifest-dir.test']]);

        $report = (new PipelineConfig($root, self::MANIFEST_DIR, pipelineDir: self::PIPELINE_DIR))
            ->describe('dev', 'runtime');

        self::assertSame('https://site.test', $report['values']['APP_URL']);
        self::assertNotContains(Path::join($root, self::MANIFEST_DIR, 'dev.yaml'), $report['files']);
    }

    public function testPipelineDirStillReadsManifestFromConfigDir(): void
    {
        $root = $this->createSeparateSite();

        $report = (new PipelineConfig($root, self::MANIFEST_DIR, pipelineDir: self::PIPELINE_DIR))
            ->describe('dev', 'runtime');

        self::assertSame('8080', $report['values']['APP_PORT']);
        self::assertSame('default', $report['sources']['APP_PORT']);
    }

    public function testLocalBaseIgnoresLocalFileInRoot(): void
    {
        $root = $this->createSeparateSite();
        $this->writeYaml($root, '.local/dev.yaml', ['app' => ['APP_NAME' => 'root-local']]);

        $report = (new PipelineConfig(
            $root,
            self::MANIFEST_DIR,
            pipelineDir: self::PIPELINE_DIR,
            localBase: self::LOCAL_BASE
        ))->describe('dev', 'runtime');

        self::assertSame('site-local', $report['values']['APP_NAME']);
        self::assertNotContains(Path::join($root, '.local/dev.yaml'), $report['files']);
    }

    public function testLocalBaseOverridesPipelineFileAndCliOverridesBoth(): void
    {
        $root = $this->createSeparateSite();
        $this->writeYaml($root, self::PIPELINE_DIR . '/dev.yaml', ['app' => [
            'APP_URL' => 'https://site.test',
            'APP_NAME' => 'site-file',
            'APP_MODE' => 'file',
        ]]);
        $this->writeYaml($root, self::LOCAL_BASE . '/.local/dev.yaml', ['app' => [
            'APP_NAME' => 'site-local',
            'APP_MODE' => 'local',
        ]]);
        $config = new PipelineConfig(
            $root,
            self::MANIFEST_DIR,
            pipelineDir: self::PIPELINE_DIR,
            localBase: self::LOCAL_BASE
        );

        $report = $config->describe('dev', 'runtime', ['APP_MODE' => 'cli']);

        self::assertSame('site-local', $report['values']['APP_NAME']);
        self::assertSame(Path::join($root, self::LOCAL_BASE, '.local/dev.yaml'), $report['sources']['APP_NAME']);
        self::assertSame('cli', $report['values']['APP_MODE']);
        self::assertSame('cli', $report['sources']['APP_MODE']);
    }

    public function testDescribeNamesFullPathsInGivenLocations(): void
    {
        $root = $this->createSeparateSite();

        $report = (new PipelineConfig(
            $root,
            self::MANIFEST_DIR,
            pipelineDir: self::PIPELINE_DIR,
            localBase: self::LOCAL_BASE
        ))->describe('dev', 'runtime');

        $pipelineFile = Path::join($root, self::PIPELINE_DIR, 'dev.yaml');
        $localFile = Path::join($root, self::LOCAL_BASE, '.local', 'dev.yaml');
        self::assertSame([$pipelineFile, $localFile], $report['files']);
        self::assertSame($pipelineFile, $report['sources']['APP_URL']);
        self::assertSame($localFile, $report['sources']['APP_NAME']);
    }

    public function testLocalOnlyVariableFromLocalBasePassesValidation(): void
    {
        $root = $this->createRoot();
        $this->writeManifest($root, self::MANIFEST_DIR, $this->localOnlyManifest());
        $this->writeYaml($root, self::LOCAL_BASE . '/.local/dev.yaml', ['app' => ['APP_SECRET' => 'geheim']]);

        $config = new PipelineConfig(
            $root,
            self::MANIFEST_DIR,
            pipelineDir: self::PIPELINE_DIR,
            localBase: self::LOCAL_BASE
        );
        $config->validate('dev');

        self::assertSame(['APP_SECRET' => 'geheim'], $config->values('dev', 'runtime'));
    }

    public function testLocalOnlyVariableFromPipelineDirFailsValidation(): void
    {
        $root = $this->createRoot();
        $this->writeManifest($root, self::MANIFEST_DIR, $this->localOnlyManifest());
        $this->writeYaml($root, self::PIPELINE_DIR . '/dev.yaml', ['app' => ['APP_SECRET' => 'geheim']]);
        $config = new PipelineConfig(
            $root,
            self::MANIFEST_DIR,
            pipelineDir: self::PIPELINE_DIR,
            localBase: self::LOCAL_BASE
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'Variable in falscher Quelle: APP_SECRET ('
            . Path::join($root, self::PIPELINE_DIR, 'dev.yaml') . ', erlaubt: local)'
        );

        $config->validate('dev');
    }

    /** @return array<string, array{?string}> */
    public static function emptyDirValues(): array
    {
        return [
            'null' => [null],
            'leer' => [''],
            'slash' => ['/'],
            'punkt-slash' => ['./'],
        ];
    }

    #[DataProvider('emptyDirValues')]
    public function testEmptyPipelineDirMeansNormalizedConfigDir(?string $pipelineDir): void
    {
        $root = $this->createRoot();
        $this->writeManifest($root, 'custom/config', $this->urlOnlyManifest());
        $this->writeYaml($root, 'custom/config/dev.yaml', ['app' => ['APP_URL' => 'https://custom.test']]);
        $this->writeYaml($root, 'pipeline-config/dev.yaml', ['app' => ['APP_URL' => 'https://fallback.test']]);
        $this->writeYaml($root, 'dev.yaml', ['app' => ['APP_URL' => 'https://root.test']]);

        $report = (new PipelineConfig($root, './custom/config/', pipelineDir: $pipelineDir))
            ->describe('dev', 'runtime');

        self::assertSame('https://custom.test', $report['values']['APP_URL']);
        self::assertSame([Path::join($root, 'custom/config/dev.yaml')], $report['files']);
    }

    #[DataProvider('emptyDirValues')]
    public function testEmptyLocalBaseMeansRootPath(?string $localBase): void
    {
        $root = $this->createRoot();
        $this->writeManifest($root, 'custom', $this->urlOnlyManifest());
        $this->writeYaml($root, '.local/dev.yaml', ['app' => ['APP_URL' => 'https://root-local.test']]);
        $this->writeYaml($root, 'pipeline-config/.local/dev.yaml', ['app' => ['APP_URL' => 'https://fallback.test']]);

        $report = (new PipelineConfig($root, 'custom', localBase: $localBase))->describe('dev', 'runtime');

        self::assertSame('https://root-local.test', $report['values']['APP_URL']);
        self::assertSame([Path::join($root, '.local/dev.yaml')], $report['files']);
    }

    public function testMissingPipelineFileAndLocalFileAreSkipped(): void
    {
        $root = $this->createRoot();
        $this->writeManifest($root, self::MANIFEST_DIR, $this->manifestData());

        $report = (new PipelineConfig(
            $root,
            self::MANIFEST_DIR,
            pipelineDir: self::PIPELINE_DIR,
            localBase: self::LOCAL_BASE
        ))->describe('dev', 'runtime', ['APP_URL' => 'https://cli.test', 'APP_NAME' => 'cli', 'APP_MODE' => 'cli']);

        self::assertSame(['cli'], $report['files']);
        self::assertSame('8080', $report['values']['APP_PORT']);
    }

    public function testMissingManifestInManifestDirThrowsEvenWithManifestInPipelineDir(): void
    {
        $root = $this->createRoot();
        $this->writeManifest($root, self::PIPELINE_DIR, $this->manifestData());
        $this->writeYaml($root, self::PIPELINE_DIR . '/dev.yaml', ['app' => ['APP_URL' => 'https://site.test']]);
        $config = new PipelineConfig($root, self::MANIFEST_DIR, pipelineDir: self::PIPELINE_DIR);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'config.manifest.yaml fehlt: ' . Path::join($root, self::MANIFEST_DIR, 'manifest.yaml')
        );

        $config->values('dev', 'runtime');
    }

    private function createSeparateSite(): string
    {
        $root = $this->createRoot();
        $this->writeManifest($root, self::MANIFEST_DIR, $this->manifestData());
        $this->writeYaml($root, self::PIPELINE_DIR . '/dev.yaml', ['app' => [
            'APP_URL' => 'https://site.test',
            'APP_NAME' => 'site-file',
            'APP_MODE' => 'file',
        ]]);
        $this->writeYaml($root, self::LOCAL_BASE . '/.local/dev.yaml', ['app' => ['APP_NAME' => 'site-local']]);
        return $root;
    }

    private function manifestData(): array
    {
        return [
            'variable-groups' => ['app' => [
                'APP_URL' => [],
                'APP_NAME' => [],
                'APP_MODE' => [],
                'APP_PORT' => ['default' => '8080'],
            ]],
            'phases' => ['runtime' => ['app' => ['APP_URL', 'APP_NAME', 'APP_MODE', 'APP_PORT']]],
            'pipelines' => ['dev' => []],
        ];
    }

    private function urlOnlyManifest(): array
    {
        return [
            'variable-groups' => ['app' => ['APP_URL' => []]],
            'phases' => ['runtime' => ['app' => '*']],
            'pipelines' => ['dev' => []],
        ];
    }

    private function localOnlyManifest(): array
    {
        return [
            'variable-groups' => ['app' => ['APP_SECRET' => ['sources' => ['local']]]],
            'phases' => ['runtime' => ['app' => '*']],
            'pipelines' => ['dev' => []],
        ];
    }

    private function sorted(array $values, array $order): array
    {
        $result = [];
        foreach ($order as $key) {
            $result[$key] = $values[$key] ?? null;
        }
        self::assertSame([], array_diff_key($values, $result));
        return $result;
    }

    private function createRoot(): string
    {
        $root = Path::join(sys_get_temp_dir(), 'separate-locations-' . bin2hex(random_bytes(6)));
        if (!mkdir($root, 0775, true) && !is_dir($root)) {
            throw new \RuntimeException('Failed to create root directory.');
        }
        return $root;
    }

    private function writeManifest(string $root, string $dir, array $data): void
    {
        $this->writeFile($root, Path::join($dir, 'manifest.yaml'), Yaml::dump($data, 8, 2));
    }

    private function writeYaml(string $root, string $relPath, array $data): void
    {
        $this->writeFile($root, $relPath, Yaml::dump($data, 8, 2));
    }

    private function writeFile(string $root, string $relPath, string $content): void
    {
        $path = Path::join($root, $relPath);
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0775, true)) {
            throw new \RuntimeException('Failed to create directory.');
        }
        if (file_put_contents($path, $content) === false) {
            throw new \RuntimeException('Failed to write file.');
        }
    }
}
