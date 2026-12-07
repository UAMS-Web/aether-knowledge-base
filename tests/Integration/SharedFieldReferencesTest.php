<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use Statamic\Fields\Fieldset as FieldsetInstance;

/**
 * The blueprints and fieldsets reach the shared page-builder fields through the packages
 * that serve them (#62). A reference with no namespace resolves only from the site's own
 * fieldsets, so it breaks once the site deletes its copy (UAMS-Web/uams-statamic#1703);
 * the test application has no site fieldsets, which is the case under test.
 *
 * The test application's add-on manifest lists only this add-on, so the dependencies'
 * fieldset namespaces are registered here as Statamic's `bootFieldsets()` registers them in
 * a host: under the package's Statamic slug, from its installed `resources/fieldsets`.
 *
 * @command  vendor/bin/pest tests/Integration/SharedFieldReferencesTest.php
 */
beforeEach(function (): void {
    foreach (['uams-web/aether-shared', 'uams-web/aether-page-builder'] as $package) {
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
    // Find references to the two shared fieldsets with no package namespace
    $unprefixed = array_values(array_filter(
        sharedFieldReferences(),
        fn (array $ref): bool => preg_match('/^uamsweb_common(_block_footer_link)?(\.|$)/', $ref['reference']) === 1,
    ));

    // Expect none, naming any that is found
    expect(array_map(fn (array $ref): string => "{$ref['file']}:{$ref['line']} {$ref['reference']}", $unprefixed))->toBe([]);
});

it('resolves every shared field the add-on points at with only the add-on dependencies installed', function (): void {
    // Collect the references this add-on points at the shared fields: aether-shared's, and the
    // page builder's article_with_sets. The page builder's own uamsweb_common_block fieldset is
    // left out: before its v0.3.0 it references uamsweb_common.true_false with no namespace.
    $fields = array_values(array_filter(
        sharedFieldReferences(),
        fn (array $ref): bool => $ref['kind'] === 'field' && preg_match('/^(aether-shared::|aether-page-builder::article_with_sets\.)/', $ref['reference']) === 1,
    ));
    expect($fields)->toHaveCount(29);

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
