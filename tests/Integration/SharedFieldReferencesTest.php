<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Fieldset as FieldsetInstance;
use Symfony\Component\Yaml\Yaml;

/**
 * The blueprints and fieldsets reach the shared page-builder fields through the packages
 * that serve them (#62). A reference with no namespace resolves only from the site's own
 * fieldsets, so it breaks once the site deletes its copy (UAMS-Web/uams-statamic#1703);
 * the test application has no site fieldsets, which is the case under test. The SEO fieldsets come from
 * `aether-seo` the same way (#171).
 *
 * The test application's add-on manifest lists only this add-on, so the dependencies'
 * fieldset namespaces are registered here as Statamic's `bootFieldsets()` registers them in
 * a host: under the package's Statamic slug, from its installed `resources/fieldsets`.
 *
 * @command  vendor/bin/pest tests/Integration/SharedFieldReferencesTest.php
 */
beforeEach(function (): void {
    foreach (['uams-web/aether-shared', 'uams-web/aether-page-builder', 'uams-web/aether-seo'] as $package) {
        // Read the installed package's manifest, as Statamic's addon manifest does
        $directory = dirname(__DIR__, 2).'/vendor/'.$package;
        $json = json_decode((string) file_get_contents($directory.'/composer.json'), true);
        $slug = is_array($json) ? Arr::get($json, 'extra.statamic.slug') : null;

        // Register its fieldsets under its slug, falling back to the package name as Statamic does
        Fieldset::addNamespace(is_string($slug) ? $slug : Str::slug(Str::after($package, '/')), $directory.'/resources/fieldsets');
    }
});

/**
 * Every `field:` or `import:` reference under `resources/`, with the file and line it sits on.
 *
 * @return list<array{file: string, line: int, kind: string, reference: string}>
 */
function sharedFieldReferences(): array
{
    $root = dirname(__DIR__, 2).'/resources';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    $references = [];
    foreach ($files as $file) {
        // Read only the YAML blueprints and fieldsets
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'yaml') {
            continue;
        }

        // Record each field or import line by its file and line number
        $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];
        foreach ($lines as $index => $text) {
            if (preg_match('/^\s*-?\s*(field|import):\s*([A-Za-z0-9_.:-]+)\s*$/', $text, $match) === 1) {
                $references[] = [
                    'file' => substr($file->getPathname(), strlen($root) + 1),
                    'line' => $index + 1,
                    'kind' => $match[1],
                    'reference' => $match[2],
                ];
            }
        }
    }

    return $references;
}

it('finds the references it checks', function (): void {
    // Control: the scan sees the namespaced shared references, so an empty result below is not a blind scan
    $namespaced = array_filter(sharedFieldReferences(), fn (array $ref): bool => str_starts_with($ref['reference'], 'aether-shared::uamsweb_common'));

    expect($namespaced)->not->toBeEmpty();
});

it('has no unprefixed reference to a fieldset the site is deleting', function (): void {
    // Find references to the three shared fieldsets with no package namespace
    $unprefixed = array_values(array_filter(
        sharedFieldReferences(),
        fn (array $ref): bool => preg_match('/^uamsweb_common(_block_footer_link|_status)?(\.|$)/', $ref['reference']) === 1,
    ));

    // Expect none, naming any that is found
    expect(array_map(fn (array $ref): string => "{$ref['file']}:{$ref['line']} {$ref['reference']}", $unprefixed))->toBe([]);
});

it('resolves every shared field the add-on points at with only the add-on dependencies installed', function (): void {
    // Collect every field reference into aether-shared and the page builder (#64)
    $fields = array_values(array_filter(
        sharedFieldReferences(),
        fn (array $ref): bool => $ref['kind'] === 'field' && preg_match('/^aether-(shared|page-builder)::/', $ref['reference']) === 1,
    ));
    expect($fields)->toHaveCount(37);

    // Resolve each through Statamic: the fieldset by its namespaced handle, then the field in it
    $unresolved = [];
    foreach ($fields as $ref) {
        $where = "{$ref['file']}:{$ref['line']} {$ref['reference']}";
        try {
            $fieldset = Fieldset::find(Str::beforeLast($ref['reference'], '.'));
            if (! $fieldset instanceof FieldsetInstance || ! $fieldset->field(Str::afterLast($ref['reference'], '.')) instanceof Field) {
                $unresolved[] = $where;
            }
        } catch (Exception $exception) {
            // A field the fieldset itself references can be missing too; name it beside the reference
            $unresolved[] = "{$where}: {$exception->getMessage()}";
        }
    }

    expect($unresolved)->toBe([]);
});

it('reports a field reference that does not resolve', function (): void {
    // Control: a handle the shared fieldset lacks does not resolve, so the check above can fail
    $fieldset = Fieldset::find('aether-shared::uamsweb_common');

    expect($fieldset)->toBeInstanceOf(FieldsetInstance::class)
        ->and($fieldset?->field('no_such_field_handle'))->toBeNull();
});

it('imports no SEO fieldset by its bare handle', function (): void {
    // Find imports of the three SEO fieldsets with no package namespace
    $bare = array_values(array_filter(
        sharedFieldReferences(),
        fn (array $ref): bool => preg_match('/^uamsweb_entry_(seo_meta|seo_robots|sitemap)(\.|$)/', $ref['reference']) === 1,
    ));

    // Expect none, naming any that is found
    expect(array_map(fn (array $ref): string => "{$ref['file']}:{$ref['line']} {$ref['reference']}", $bare))->toBe([]);
});

it('resolves the SEO fields each blueprint imports from aether-seo', function (string $blueprint): void {
    // Take the blueprint's own import lines, leaving out the fields only a site defines
    $path = dirname(__DIR__, 2)."/resources/collection-blueprints/knowledge_bases/{$blueprint}.yaml";
    $imports = [];
    $contents = (array) Yaml::parseFile($path);
    array_walk_recursive($contents, function (mixed $value, int|string $key) use (&$imports): void {
        if ($key === 'import') {
            $imports[] = ['import' => $value];
        }
    });

    // Resolve them with no site fieldsets, so only aether-seo's can answer
    expect(array_keys(new Fields($imports)->all()->all()))->toContain('include_in_xml_sitemap');
})->with(['article', 'knowledge_base', 'topic']);
