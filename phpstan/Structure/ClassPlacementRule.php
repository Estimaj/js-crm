<?php

namespace Tools\Structure;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\ServiceProvider;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Checks the folder of every kind of class except enums and traits (see
 * EnumFolderRule and TraitPlacementRule).
 *
 * The kind comes from what the class extends or implements. A policy is
 * recognised by its name, and middleware by the name of its parent class.
 *
 * @implements Rule<InClassNode>
 */
final class ClassPlacementRule implements Rule
{
    /** @var array<string, string> kind => label used in the message */
    private const LABELS = [
        'model' => 'Model',
        'policy' => 'Policy',
        'rule' => 'Validation rule',
        'contract' => 'Interface',
        'controller' => 'Controller',
        'middleware' => 'Middleware',
        'request' => 'Form request',
        'provider' => 'Service provider',
    ];

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $reflection = $node->getClassReflection();
        $kind = $this->kindOf($reflection);

        if ($kind === null || FolderTable::isInFolder($scope->getFile(), $kind)) {
            return [];
        }

        $folder = FolderTable::folderFor($kind);

        return [
            RuleErrorBuilder::message(self::LABELS[$kind]." {$reflection->getName()} must live in {$folder}/.")
                ->identifier('structure.'.$kind.'Folder')
                ->build(),
        ];
    }

    private function kindOf(ClassReflection $class): ?string
    {
        if ($class->isEnum()) {
            return null;
        }

        if ($class->isInterface()) {
            return 'contract';
        }

        if (str_ends_with($class->getName(), 'Policy')) {
            return 'policy';
        }

        $parent = $class->getParentClass()?->getName();

        if ($parent !== null && str_ends_with($parent, 'Middleware')) {
            return 'middleware';
        }

        return match (true) {
            $class->isSubclassOf(Model::class) => 'model',
            $class->isSubclassOf(Controller::class) => 'controller',
            $class->isSubclassOf(FormRequest::class) => 'request',
            $class->isSubclassOf(ServiceProvider::class) => 'provider',
            $class->implementsInterface(ValidationRule::class) => 'rule',
            default => null,
        };
    }
}
