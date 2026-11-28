<?php

namespace Tests\Browser;

use InvalidArgumentException;

/**
 * The plan of pages the browser test screenshots, read from plan.json in the
 * runner's state folder:
 *
 *   {"pages": [{"page": "clients/history", "path": "/clients/1"}]}
 *
 * "page" labels the images; "path" is the URL path to visit.
 */
final class PagePlan
{
    /**
     * @param  list<array{page: string, path: string}>  $pages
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
            $pages[] = ['page' => $entry['page'], 'path' => $entry['path']];
        }

        return new self($pages);
    }

    /**
     * @return list<array{page: string, path: string}>
     */
    public function pages(): array
    {
        return $this->pages;
    }

    /**
     * The image name for a page at a width, for example clients-show-desktop.
     */
    public static function imageName(string $page, string $width): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($page)), '-');

        return ($slug === '' ? 'page' : $slug).'-'.$width;
    }
}
