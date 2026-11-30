<?php

namespace Tests\Browser;

use InvalidArgumentException;

/**
 * The plan of pages the browser test screenshots, read from plan.json in the
 * runner's state folder:
 *
 *   {"pages": [
 *     {"page": "obligations", "path": "/obligations"},
 *     {"page": "obligations/offer", "path": "/obligations", "states": ["demo"], "steps": [
 *       {"press": "Adicionar obrigação"},
 *       {"type": "amount", "value": "120,00"},
 *       {"press": "Guardar"},
 *       {"waitForText": "Criar despesa associada?"}
 *     ]}
 *   ]}
 *
 * "page" labels the images and "path" is the URL path to visit. "steps" are
 * optional actions run after the visit and before the screenshot, so a dialog or
 * any other state that only an interaction reaches can be seen. "states" limits
 * the page to some database states, for steps that need records only the demo
 * data creates.
 */
final class PagePlan
{
    /**
     * The database states a screenshot pass can run in: empty is the fresh database
     * with the testing login only, demo is a fresh database with the testing login
     * and DemoSeeder, so nothing the empty pass saved is left.
     */
    public const STATES = ['empty', 'demo'];

    /**
     * The step actions and whether each one takes a "value". press clicks a button by
     * its text or a selector, click clicks a CSS selector, type and select fill a field
     * by its name or a selector, and waitForText waits until the text is on the page.
     */
    public const ACTIONS = [
        'press' => false,
        'click' => false,
        'type' => true,
        'select' => true,
        'waitForText' => false,
    ];

    /**
     * @param  list<array{page: string, path: string, steps: list<array{action: string, target: string, value: ?string}>, states: list<string>}>  $pages
     */
    private function __construct(private readonly array $pages) {}

    public static function fromFile(string $file): self
    {
        if (! is_file($file)) {
            throw new InvalidArgumentException("No plan of pages at {$file}. Write plan.json there first.");
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException("The plan at {$file} is not valid JSON: ".json_last_error_msg().'.');
        }

        if (! is_array($data) || ! isset($data['pages']) || ! is_array($data['pages']) || ! array_is_list($data['pages'])) {
            throw new InvalidArgumentException("The plan at {$file} must have a \"pages\" list.");
        }

        if ($data['pages'] === []) {
            throw new InvalidArgumentException("The plan at {$file} lists no pages.");
        }

        $pages = [];
        $slugs = [];

        foreach ($data['pages'] as $index => $entry) {
            $n = $index + 1;

            if (! is_array($entry)) {
                throw new InvalidArgumentException("In the plan at {$file}, page {$n} must be an object.");
            }

            if (! isset($entry['page']) || ! is_string($entry['page']) || trim($entry['page']) === '') {
                throw new InvalidArgumentException("In the plan at {$file}, page {$n} needs a \"page\" label.");
            }

            if (! isset($entry['path']) || ! is_string($entry['path'])) {
                throw new InvalidArgumentException("In the plan at {$file}, page {$n} needs a \"path\".");
            }

            if (! str_starts_with($entry['path'], '/') || str_starts_with($entry['path'], '//')) {
                throw new InvalidArgumentException("In the plan at {$file}, page {$n} needs a \"path\" that starts with / on this app.");
            }

            $slug = self::imageName($entry['page'], 'x');

            if (isset($slugs[$slug])) {
                throw new InvalidArgumentException("In the plan at {$file}, page {$n} (\"{$entry['page']}\") would overwrite the images of page {$slugs[$slug]}. Give each page a distinct label.");
            }

            $slugs[$slug] = $n;
            $pages[] = [
                'page' => $entry['page'],
                'path' => $entry['path'],
                'steps' => self::steps($entry['steps'] ?? [], "In the plan at {$file}, page {$n}"),
                'states' => self::states($entry['states'] ?? self::STATES, "In the plan at {$file}, page {$n}"),
            ];
        }

        return new self($pages);
    }

    /**
     * Every page with its steps and states.
     *
     * @return list<array{page: string, path: string, steps: list<array{action: string, target: string, value: ?string}>, states: list<string>}>
     */
    public function pages(): array
    {
        return $this->pages;
    }

    /**
     * The pages a pass in one database state screenshots.
     *
     * @return list<array{page: string, path: string, steps: list<array{action: string, target: string, value: ?string}>, states: list<string>}>
     */
    public function pagesFor(string $state): array
    {
        return array_values(array_filter($this->pages, fn (array $page): bool => in_array($state, $page['states'], true)));
    }

    /**
     * The image name for a page at a width, for example clients-show-desktop.
     */
    public static function imageName(string $page, string $width): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($page)), '-');

        return ($slug === '' ? 'page' : $slug).'-'.$width;
    }

    /**
     * The image name for a page at a width in one database state, for example
     * demo-clients-show-desktop. The state comes first so each pass keeps its own images.
     */
    public static function screenshotName(string $state, string $page, string $width): string
    {
        if (! in_array($state, self::STATES, true)) {
            throw new InvalidArgumentException('The database state must be one of: '.implode(', ', self::STATES).'.');
        }

        return $state.'-'.self::imageName($page, $width);
    }

    /**
     * @return list<array{action: string, target: string, value: ?string}>
     */
    private static function steps(mixed $steps, string $where): array
    {
        if (! is_array($steps) || ! array_is_list($steps)) {
            throw new InvalidArgumentException("{$where} needs \"steps\" as a list.");
        }

        $out = [];

        foreach ($steps as $index => $step) {
            $s = $index + 1;
            $actions = is_array($step) ? array_values(array_intersect(array_keys($step), array_keys(self::ACTIONS))) : [];

            if (count($actions) !== 1) {
                throw new InvalidArgumentException("{$where}, step {$s} needs exactly one action: ".implode(', ', array_keys(self::ACTIONS)).'.');
            }

            $action = $actions[0];
            $extra = array_diff(array_keys($step), [$action, 'value']);

            if ($extra !== []) {
                throw new InvalidArgumentException("{$where}, step {$s} has unknown keys: ".implode(', ', $extra).'.');
            }

            if (! is_string($step[$action]) || trim($step[$action]) === '') {
                throw new InvalidArgumentException("{$where}, step {$s} needs a text for \"{$action}\".");
            }

            if (self::ACTIONS[$action] && (! isset($step['value']) || ! is_string($step['value']))) {
                throw new InvalidArgumentException("{$where}, step {$s} (\"{$action}\") needs a \"value\".");
            }

            if (! self::ACTIONS[$action] && array_key_exists('value', $step)) {
                throw new InvalidArgumentException("{$where}, step {$s} (\"{$action}\") takes no \"value\".");
            }

            $out[] = ['action' => $action, 'target' => $step[$action], 'value' => self::ACTIONS[$action] ? $step['value'] : null];
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private static function states(mixed $states, string $where): array
    {
        if (! is_array($states) || ! array_is_list($states) || $states === []
            || array_filter($states, 'is_string') !== $states
            || array_diff($states, self::STATES) !== [] || count(array_unique($states)) !== count($states)) {
            throw new InvalidArgumentException("{$where} needs \"states\" as a list of: ".implode(', ', self::STATES).'.');
        }

        return array_values(array_filter(self::STATES, fn (string $s): bool => in_array($s, $states, true)));
    }
}
