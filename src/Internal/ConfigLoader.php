<?php

namespace PipelineConfigSpec\Internal;

use Symfony\Component\Filesystem\Path;
use Symfony\Component\Yaml\Yaml;

/**
 * @internal
 */
final class ConfigLoader
{
    private string $rootPath;
    private string $configDir;
    private string $localBase;

    /**
     * @param string      $configDir Ordner der <pipeline>.yaml relativ zu rootPath
     * @param string|null $localBase Site-Basisordner relativ zu rootPath (.local/<pipeline>.yaml); leer = rootPath
     */
    public function __construct(string $rootPath, string $configDir = 'pipeline-config', ?string $localBase = null)
    {
        $this->rootPath = Path::normalize($rootPath);
        $this->configDir = $this->normalizeConfigDir($configDir);
        $this->localBase = $this->normalizeLocalBase($localBase);
    }

    public function load(string $pipeline): ConfigSnapshot
    {
        $state = $this->emptyLoadState();

        foreach ($this->configFiles($pipeline) as $file) {
            $state = $this->mergeConfigFile($state, $file);
        }

        return $this->snapshotFromState($state);
    }

    public function rawFileGroups(string $pipeline): array
    {
        $result = [];
        foreach ($this->configFiles($pipeline) as $file) {
            if (!is_file($file)) {
                continue;
            }
            $result[$file] = $this->fileTopLevelKeys($file);
        }
        return $result;
    }

    private function fileTopLevelKeys(string $file): array
    {
        $parsed = Yaml::parseFile($file);
        if (!is_array($parsed)) {
            return [];
        }
        return array_values(array_filter(array_keys($parsed), 'is_string'));
    }

    public function loadOverrides(array $overrides): ConfigSnapshot
    {
        $state = $this->emptyLoadState();

        if ($overrides !== []) {
            $state = $this->mergeEntries($state, $overrides, 'cli');
            $state['loadedFiles'][] = 'cli';
        }

        return $this->snapshotFromState($state);
    }

    private function configFiles(string $pipeline): array
    {
        $files = [];
        foreach ($this->patterns($pipeline) as $pattern) {
            $files[] = Path::join($this->rootPath, $pattern);
        }
        return $files;
    }

    private function patterns(string $pipeline): array
    {
        return [
            Path::join($this->configDir, $pipeline . '.yaml'),
            Path::join($this->localBase, '.local', $pipeline . '.yaml'),
        ];
    }

    private function flattenGroups(array $data): array
    {
        $flat = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $subKey => $subValue) {
                    if (is_string($subKey)) {
                        $flat[$subKey] = $subValue;
                    }
                }
            } else {
                $flat[$key] = $value;
            }
        }
        return $flat;
    }

    private function emptyLoadState(): array
    {
        return [
            'values' => [],
            'sources' => [],
            'loadedFiles' => [],
        ];
    }

    private function mergeConfigFile(array $state, string $file): array
    {
        if (!is_file($file)) {
            return $state;
        }

        $entries = $this->loadFileEntries($file);
        $state = $this->mergeEntries($state, $entries, $file);
        $state['loadedFiles'][] = $file;

        return $state;
    }

    private function loadFileEntries(string $file): array
    {
        $parsed = Yaml::parseFile($file);
        $data = $this->assertMapping($parsed, $file);

        return $this->flattenGroups($data);
    }

    private function mergeEntries(array $state, array $entries, string $file): array
    {
        foreach ($entries as $key => $value) {
            if (!is_string($key)) {
                continue;
            }

            $state['values'][$key] = $value;
            $state['sources'][$key] = $file;
        }

        return $state;
    }

    private function snapshotFromState(array $state): ConfigSnapshot
    {
        return new ConfigSnapshot(
            $state['values'],
            $state['sources'],
            $state['loadedFiles']
        );
    }

    private function assertMapping(mixed $data, string $file): array
    {
        if ($data === null) {
            return [];
        }
        if (!is_array($data)) {
            throw new \RuntimeException("Config-Datei ungueltig: {$file}");
        }
        return $data;
    }

    private function normalizeConfigDir(string $configDir): string
    {
        if ($configDir === '') {
            return 'pipeline-config';
        }
        $normalized = trim(Path::normalize($configDir), '/');
        return $normalized !== '' ? $normalized : 'pipeline-config';
    }

    private function normalizeLocalBase(?string $localBase): string
    {
        if ($localBase === null) {
            return '';
        }
        return trim(Path::canonicalize($localBase), '/');
    }
}
