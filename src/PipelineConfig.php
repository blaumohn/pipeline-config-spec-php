<?php

namespace PipelineConfigSpec;

use PipelineConfigSpec\Internal\ConfigCompiler;
use PipelineConfigSpec\Internal\ConfigSnapshot;
use PipelineConfigSpec\Internal\Manifest;
use Symfony\Component\Filesystem\Path;

final class PipelineConfig
{
    private string $rootPath;
    private string $configDir;
    private ?string $pipelineDir;
    private ?string $localBase;

    /**
     * @param string      $configDir   Manifest-Ordner relativ zu rootPath (manifest.yaml)
     * @param string|null $pipelineDir Ordner der <pipeline>.yaml relativ zu rootPath; leer = configDir
     * @param string|null $localBase   Site-Basisordner relativ zu rootPath (.local/<pipeline>.yaml); leer = rootPath
     */
    public function __construct(
        string $rootPath,
        string $configDir = 'pipeline-config',
        ?string $pipelineDir = null,
        ?string $localBase = null
    ) {
        $this->rootPath = Path::normalize($rootPath);
        $this->configDir = $this->normalizeConfigDir($configDir);
        $this->pipelineDir = $pipelineDir;
        $this->localBase = $localBase;
    }

    public function values(string $pipeline, string $phase, array $overrides = []): array
    {
        $snapshot = $this->resolveSnapshot($pipeline, $phase, $overrides);
        $values = $snapshot->values();
        return $values;
    }

    public function validate(string $pipeline, array $overrides = []): void
    {
        $this->compiler()->validate($pipeline, $overrides);
    }

    public function cliVarsForPhase(string $pipeline, string $phase): array
    {
        return $this->compiler()->cliVarsForPhase($pipeline, $phase);
    }

    public function compile(
        string $pipeline,
        string $phase,
        ?string $targetPath = null,
        array $overrides = []
    ): string {
        $compiler = $this->compiler();
        $path = $compiler->compile($pipeline, $phase, $targetPath, $overrides);
        return $path;
    }

    public function describe(string $pipeline, string $phase, array $overrides = []): array
    {
        $snapshot = $this->resolveSnapshot($pipeline, $phase, $overrides);
        $data = $this->describeSnapshot($pipeline, $phase, $snapshot);
        return $data;
    }

    /** @return array<string, array<string, array{desc?: ?string, notes?: ?string, example?: ?string}>> */
    public function unfilledVarsForPipeline(string $pipeline): array
    {
        $unfilled = array_flip($this->compiler()->unfilledVars($pipeline));
        $manifest = $this->manifest();
        $meta = $manifest->variableMeta();

        $result = [];
        foreach ($manifest->groupedVariableNames() as $group => $vars) {
            foreach ($vars as $var) {
                if (isset($unfilled[$var])) {
                    $result[$group][$var] = $meta[$var];
                }
            }
        }
        return $result;
    }

    private function describeSnapshot(string $pipeline, string $phase, ConfigSnapshot $snapshot): array
    {
        $contextData = [
            'pipeline' => $pipeline,
            'phase' => $phase,
        ];
        $data = [
            'context' => $contextData,
            'files' => $snapshot->loadedFiles(),
            'values' => $snapshot->values(),
            'sources' => $snapshot->sources(),
        ];
        return $data;
    }

    private function resolveSnapshot(
        string $pipeline,
        string $phase,
        array $overrides
    ): ConfigSnapshot {
        $compiler = $this->compiler();
        $snapshot = $compiler->resolve($pipeline, $phase, $overrides);
        return $snapshot;
    }

    private function compiler(): ConfigCompiler
    {
        $compiler = new ConfigCompiler(
            $this->rootPath,
            $this->configDir,
            $this->pipelineDir,
            $this->localBase
        );
        return $compiler;
    }

    private function manifest(): Manifest
    {
        return new Manifest($this->rootPath, $this->configDir);
    }

    private function normalizeConfigDir(string $configDir): string
    {
        if ($configDir === '') {
            return 'pipeline-config';
        }
        $normalized = trim(Path::normalize($configDir), '/');
        return $normalized !== '' ? $normalized : 'pipeline-config';
    }
}
