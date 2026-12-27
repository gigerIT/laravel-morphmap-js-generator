<?php

namespace gigerIT\LaravelMorphMapJsGenerator\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

class GenerateMorphMapJsCommand extends Command
{
    protected $signature = 'morphmap:generate-js
                          {--path= : The path where the JavaScript file should be generated}
                          {--ts : Generate TypeScript file instead of JavaScript}
                          {--check : Fail if the generated file is missing or outdated, without writing it}';

    protected $description = 'Generate frontend JavaScript/TypeScript constants from Laravel morph map configuration';

    public function handle()
    {
        // Get the morph map directly from Laravel's Relation class
        $morphMap = Relation::morphMap();

        if (empty($morphMap)) {
            $this->error('No morph map found! Make sure morphMap is configured in your application.');
            return 1;
        }

        $path = $this->option('path') ?? 'resources/js';
        $isTypeScript = $this->option('ts');

        $template = $this->generateTemplate($morphMap, $isTypeScript);

        $fileName = $isTypeScript ? 'morphMap.ts' : 'morphMap.js';
        $fullPath = $this->laravel->basePath($path . '/' . $fileName);

        if ($this->option('check')) {
            if (!is_file($fullPath) || file_get_contents($fullPath) !== $template) {
                $this->error("Frontend morph map constants are missing or outdated at: {$fullPath}");
                $this->line('Run this command without --check to regenerate them.');
                return 1;
            }

            $this->info("Frontend morph map constants are up to date at: {$fullPath}");
            return 0;
        }

        if (!is_dir(dirname($fullPath))) {
            mkdir(dirname($fullPath), 0755, true);
        }

        file_put_contents($fullPath, $template);

        $this->info("Frontend morph map constants generated successfully at: {$fullPath}");
        $this->table(
            ['Key', 'Model'],
            collect($morphMap)->map(fn($model, $key) => [$key, $model])->toArray()
        );
    }

    protected function generateTemplate(array $morphMap, bool $isTypeScript): string
    {
        // Sort by key so the output does not depend on registration order.
        ksort($morphMap, SORT_STRING);

        $constants = [];
        $models = [];

        foreach ($morphMap as $key => $modelClass) {
            $constantName = $this->generateConstantName($key, $modelClass);
            $modelName = class_basename($modelClass);

            if (is_numeric($key)) {
                $constants[] = "  {$constantName}: {$key}";
            } else {
                $constants[] = "  {$constantName}: '{$key}'";
            }

            $models[] = "  [MORPH_MAP.{$constantName}]: '{$modelName}'";
        }

        $typeAnnotation = $isTypeScript ? ' as const' : '';
        $parameterType = $isTypeScript ? ': MorphMapValue' : '';
        $returnType = $isTypeScript ? ': string' : '';
        $typeDeclaration = $isTypeScript ? "\n\n/**
 * Type for all possible morph map values
 */
export type MorphMapValue = typeof MORPH_MAP[keyof typeof MORPH_MAP];" : '';

        return <<<EOT
// This file is auto-generated. Do not edit it manually.
// Generated from Laravel's morphMap configuration.

/**
 * Enum for Laravel morph map types
 * @enum {string|number}
 */
export const MORPH_MAP = {
{$this->formatArray($constants)}
}{$typeAnnotation};

/**
 * Mapping of morph map values to their corresponding model names
 */
export const MORPH_MAP_MODELS = {
{$this->formatArray($models)}
}{$typeAnnotation};

/**
 * Helper function to get model name from morph map value
 */
export const getMorphMapModel = (morphMap{$parameterType}){$returnType} => {
  return MORPH_MAP_MODELS[morphMap] || 'Unknown';
};{$typeDeclaration}

EOT;
    }

    protected function generateConstantName($key, $modelClass): string
    {
        if (is_numeric($key)) {
            // For numeric keys, use the model name
            return Str::upper(Str::snake(class_basename($modelClass)));
        }

        return Str::upper(Str::snake($key));
    }

    protected function formatArray(array $items): string
    {
        return implode(",\n", $items);
    }
}
