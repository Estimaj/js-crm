<?php

declare(strict_types=1);

namespace Lint\PHPStan;

/**
 * The folder structure the app follows, as the structure lint checks it.
 *
 * The rules in lint/PHPStan/Rules read these tables. Changing a table changes
 * what CI accepts, so record the change in the ADR that describes the lint.
 */
final class Structure
{
    /** The namespace each kind of class must live in. */
    public const FOLDERS = [
        'enum' => 'App\\Enums\\',
        'trait' => 'App\\Concerns\\',
        'interface' => 'App\\Contracts\\',
        'controller' => 'App\\Http\\Controllers\\',
        'request' => 'App\\Http\\Requests\\',
        'middleware' => 'App\\Http\\Middleware\\',
        'model' => 'App\\Models\\',
        'policy' => 'App\\Policies\\',
        'rule' => 'App\\Rules\\',
        'provider' => 'App\\Providers\\',
    ];

    /** Direct parent classes that mark a class as one of the kinds in FOLDERS. */
    public const PARENT_KINDS = [
        'Illuminate\\Routing\\Controller' => 'controller',
        'App\\Http\\Controllers\\Controller' => 'controller',
        'Illuminate\\Foundation\\Http\\FormRequest' => 'request',
        'Illuminate\\Database\\Eloquent\\Model' => 'model',
        'Illuminate\\Support\\ServiceProvider' => 'provider',
    ];

    /** Interfaces that mark a class as one of the kinds in FOLDERS. */
    public const INTERFACE_KINDS = [
        'Illuminate\\Contracts\\Validation\\ValidationRule' => 'rule',
        'Illuminate\\Contracts\\Validation\\Rule' => 'rule',
    ];

    /**
     * Service areas, named after sections of the glossary. A service lives in
     * App\Services\<Area>, and a class named after an area lives in that area.
     */
    public const SERVICE_AREAS = ['Agenda', 'Clients', 'Dashboard', 'Payments', 'Services', 'Stock'];

    /**
     * Namespace prefixes each folder must not import. Each folder sits below
     * the layers listed here, so importing them would reverse the dependency.
     */
    public const FORBIDDEN_IMPORTS = [
        'app/Services/' => ['App\\Http\\', 'Illuminate\\Http\\', 'Inertia\\'],
        'app/Support/' => ['App\\Http\\', 'App\\Models\\', 'App\\Services\\', 'App\\Policies\\', 'Illuminate\\Http\\', 'Inertia\\'],
        'app/Enums/' => ['App\\Http\\', 'App\\Models\\', 'App\\Services\\', 'App\\Support\\', 'Illuminate\\Http\\', 'Inertia\\', 'Illuminate\\Database\\'],
        'app/Models/' => ['App\\Http\\', 'App\\Services\\', 'Illuminate\\Http\\', 'Inertia\\'],
        'app/Policies/' => ['App\\Http\\', 'App\\Services\\'],
        'app/Rules/' => ['App\\Http\\', 'App\\Services\\'],
        'app/Concerns/' => ['App\\Http\\', 'App\\Services\\'],
        'app/Contracts/' => ['App\\Http\\', 'App\\Services\\'],
    ];

    /**
     * What to do instead when a folder imports a barred namespace. Each message
     * names the place the code should move to.
     */
    public const IMPORT_FIXES = [
        'app/Services/' => 'Services work with plain values, so move the HTTP work into the controller or a form request.',
        'app/Support/' => 'Support helpers stand alone, so pass plain values in or move the code into the service that needs it.',
        'app/Enums/' => 'Enums hold values and labels, so move the logic into the service that uses the enum.',
        'app/Models/' => 'Models hold relations and casts, so move the query or HTTP work into a service or the controller.',
        'app/Policies/' => 'Policies decide access from the model, so move business rules into a service and keep HTTP out.',
        'app/Rules/' => 'Validation rules check one value, so move business rules into a service and keep HTTP out.',
        'app/Concerns/' => 'Traits share behaviour, so move the HTTP or service work into the class that uses the trait.',
        'app/Contracts/' => 'Contracts describe a shape only, so move the code that needs the import into the implementation.',
    ];

    /** Controllers only do HTTP work, so these are banned there. */
    public const CONTROLLER_PATH = '/app/Http/Controllers/';

    public const DB_FACADE = 'Illuminate\\Support\\Facades\\DB';

    /** Row-lock methods that belong in a service, next to the write they guard. */
    public const ROW_LOCK_METHODS = ['lockForUpdate', 'sharedLock'];
}
