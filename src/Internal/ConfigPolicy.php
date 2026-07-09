<?php

namespace PipelineConfigSpec\Internal;

/**
 * @internal
 */
final class ConfigPolicy
{
    /** @return list<string> */
    public function missingVars(ManifestPipeline $pipeline, ConfigSnapshot $snapshot): array
    {
        $missing = [];
        foreach ($pipeline->vars() as $var) {
            if (!array_key_exists($var, $snapshot->values())) {
                $missing[] = $var;
            }
        }
        return $missing;
    }

    /**
     * Variablen ohne nutzbaren Wert (fehlt oder leer) — fuer Vorlagen-Generierung,
     * kein Ersatz fuer die harte Pruefung in validateSnapshot() (V-01/V-02).
     * @return list<string>
     */
    public function unfilledVars(ManifestPipeline $pipeline, ConfigSnapshot $snapshot): array
    {
        $unfilled = [];
        foreach ($pipeline->vars() as $var) {
            $value = $snapshot->values()[$var] ?? null;
            if ($value === null || $value === '') {
                $unfilled[] = $var;
            }
        }
        return $unfilled;
    }

    public function validateSnapshot(ManifestPipeline $pipeline, ConfigSnapshot $snapshot): array
    {
        $errors = [];
        $pipelineVars = array_flip($pipeline->vars());
        $missingVars = array_flip($this->missingVars($pipeline, $snapshot));

        foreach ($pipeline->vars() as $var) {
            if (isset($missingVars[$var])) {
                $errors[] = "Fehlende Pflicht-Variable: {$var}";
                continue;
            }
            if ($snapshot->values()[$var] === '') {
                $errors[] = "Leerer Wert nicht erlaubt: {$var}";
            }
            $sourcePolicy = $pipeline->sourcePolicyFor($var);
            if ($sourcePolicy === []) {
                continue;
            }
            $source = (string) ($snapshot->sources()[$var] ?? '');
            $sourceType = $this->sourceType($source);
            if ($sourceType === 'default') {
                continue;
            }
            if (!in_array($sourceType, $sourcePolicy, true)) {
                $policyLabel = implode(', ', $sourcePolicy);
                $errors[] = "Variable in falscher Quelle: {$var} ({$source}, erlaubt: {$policyLabel})";
            }
        }

        foreach (array_keys($snapshot->values()) as $var) {
            if (!isset($pipelineVars[$var])) {
                $errors[] = "Überflüssige Variable: {$var}";
            }
        }

        return $errors;
    }

    private function sourceType(string $source): string
    {
        if ($source === 'cli') {
            return 'cli';
        }
        if ($source === 'default') {
            return 'default';
        }
        if ($this->isLocalPath($source)) {
            return 'local';
        }
        if ($source !== '') {
            return 'file';
        }
        return 'unknown';
    }

    private function isLocalPath(string $source): bool
    {
        if ($source === '') {
            return false;
        }
        return str_contains($source, '/.local/')
            || str_contains($source, '\\.local\\');
    }
}
