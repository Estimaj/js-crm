<?php

namespace Tools\Structure;

/**
 * The single table of where each kind of class lives, relative to app/.
 *
 * Later structure-lint slices add rules by adding rows here and a rule that
 * reads them; the wiring in phpstan.neon stays the same.
 */
final class FolderTable
{
    public const ENUM = 'enum';

    /** @var array<string, string> kind => folder under app/ */
    public const FOLDERS = [
        self::ENUM => 'Enums',
        'model' => 'Models',
        'provider' => 'Providers',
        'contract' => 'Contracts',
        'policy' => 'Policies',
        'rule' => 'Rules',
        'concern' => 'Concerns',
        'service' => 'Services',
        'controller' => 'Http/Controllers',
        'middleware' => 'Http/Middleware',
        'request' => 'Http/Requests',
        'support' => 'Support',
    ];

    /**
     * The service areas, one per glossary section. A service lives in
     * app/Services/<Area>/.
     *
     * @var list<string>
     */
    public const SERVICE_AREAS = ['Agenda', 'Clients', 'Dashboard', 'Payments', 'Services', 'Stock'];

    public static function folderFor(string $kind): string
    {
        return 'app/'.self::FOLDERS[$kind];
    }

    /**
     * The path of $file relative to the project root, if it sits under an app/ folder.
     */
    public static function relativePath(string $file): ?string
    {
        $file = str_replace('\\', '/', $file);
        $position = strrpos($file, '/app/');

        return $position === false ? null : substr($file, $position + 1);
    }

    public static function isInFolder(string $file, string $kind): bool
    {
        $relative = self::relativePath($file);

        return $relative !== null && str_starts_with($relative, self::folderFor($kind).'/');
    }
}
