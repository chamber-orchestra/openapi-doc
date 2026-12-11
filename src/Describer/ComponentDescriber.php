<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Describer;

use ChamberOrchestra\OpenApiDocBundle\Attribute\Extension;
use ChamberOrchestra\OpenApiDocBundle\Exception\ShortNameCollisionException;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use ReflectionClass;

class ComponentDescriber extends AbstractDescriber
{
    /** @var array<string, Component> Classes currently being described (cycle guard) */
    private array $inProgress = [];

    /** @var array<string, Component> Completed schemas by FQCN: a class is parsed once per describer */
    private array $described = [];

    /** @var array<string, string> Component id (short class name) => FQCN that owns it */
    private array $owners = [];

    public function describe(string $class): Model
    {
        // Canonical spelling first: "\Foo", "foo" and class_alias names all resolve to one class,
        // so the cycle guard, memoization and name owners must key on getName(), not the input.
        $reflection = new ReflectionClass($class);
        $class = $reflection->getName();

        if (isset($this->inProgress[$class])) {
            return $this->inProgress[$class];
        }

        if (isset($this->described[$class])) {
            return $this->described[$class];
        }

        $stub = new Component();
        $stub->id = $reflection->getShortName();
        $this->inProgress[$class] = $stub;

        try {
            $model = parent::describe($class);
        } finally {
            unset($this->inProgress[$class]);
        }

        // Collected here (not in the parsers) so #[Extension] works uniformly for
        // forms, views and plain DTOs regardless of which component parser matched.
        foreach ($reflection->getAttributes(Extension::class) as $attribute) {
            $instance = $attribute->newInstance();
            $model->extensions[$instance->name] = $instance->value;
        }

        return $this->described[$class] = $model;
    }

    protected function beforeRegister(Model $model, string $class): void
    {
        $owner = $this->owners[$model->id] ?? $class;
        if ($owner !== $class) {
            throw new ShortNameCollisionException(sprintf(
                'Classes "%s" and "%s" share the schema name "%s"; rename one of them.',
                $owner,
                $class,
                $model->id,
            ));
        }
        $this->owners[$model->id] = $class;
    }

    protected function getItemsToParse(string $class): iterable
    {
        return [new ReflectionClass($class)];
    }

    protected function getModel(): string
    {
        return Component::class;
    }
}
