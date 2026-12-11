<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Integrational;

use ChamberOrchestra\OpenApiDocBundle\Describer\OperationDescriber;
use ChamberOrchestra\OpenApiDocBundle\Exception\ShortNameCollisionException;
use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Model;
use ChamberOrchestra\OpenApiDocBundle\Parser\ComponentParserInterface;
use ChamberOrchestra\OpenApiDocBundle\Parser\OperationParser;
use ChamberOrchestra\OpenApiDocBundle\Parser\ResponseParser;
use ChamberOrchestra\OpenApiDocBundle\Parser\RouteParser;
use ChamberOrchestra\OpenApiDocBundle\Parser\SecurityParser;
use ChamberOrchestra\OpenApiDocBundle\Registry\OperationRegistry;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Granted\GrantedInvokeAction;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Collision\A;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Collision\B;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Collision\HoldsDups;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto\InternalFieldsDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto\SimpleDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto\UnionDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\CreatedView;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\HoldsCreatedView;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\NestedView;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\OkView;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\SimpleView;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\UnionView;

class DescriberAuditTest extends AbstractIntegrationTestCase
{
    /** Counts how many times a class is actually parsed (delegating to the real parsers). */
    private function countParses(string $class): object
    {
        $real = $this->parsersContainer->getArrayCopy();
        $counter = new class($class, $real) implements ComponentParserInterface {
            public int $count = 0;

            public function __construct(private string $class, private array $real)
            {
            }

            public function supports(object $item): bool
            {
                return $item instanceof \ReflectionClass && $item->getName() === $this->class;
            }

            public function parse(Model $model, object $item): Model
            {
                ++$this->count;
                foreach ($this->real as $parser) {
                    if ($parser->supports($item)) {
                        return $parser->parse($model, $item);
                    }
                }

                return $model;
            }
        };
        $this->parsersContainer->exchangeArray([$counter, ...$real]);

        return $counter;
    }

    public function testRepeatedDescribeParsesOnce(): void
    {
        $counter = $this->countParses(SimpleView::class);

        $first = $this->describer->describe(SimpleView::class);
        $second = $this->describer->describe(SimpleView::class);

        self::assertSame($first, $second);
        self::assertSame(1, $counter->count);
    }

    public function testSharedChildIsParsedOnceAcrossRoots(): void
    {
        $counter = $this->countParses(SimpleView::class);

        $this->describer->describe(NestedView::class);
        $this->describer->describe(SimpleView::class);

        self::assertSame(1, $counter->count);
    }

    public function testViewStatusDoesNotDependOnDescribeOrder(): void
    {
        $this->describer->describe(HoldsCreatedView::class);
        $created = $this->describer->describe(CreatedView::class);

        self::assertSame(201, $created->status);
    }

    public function testShortNameCollisionOfDifferentClassesFails(): void
    {
        $this->describer->describe(A\Dup::class);

        $this->expectException(ShortNameCollisionException::class);
        $this->describer->describe(B\Dup::class);
    }

    public function testShortNameCollisionIsNotSwallowedInNestedProperty(): void
    {
        $this->expectException(ShortNameCollisionException::class);
        $this->describer->describe(HoldsDups::class);
    }

    public function testLeadingSlashAndCanonicalSpellingShareOneSchema(): void
    {
        $counter = $this->countParses(SimpleDto::class);

        $first = $this->describer->describe(SimpleDto::class);
        $second = $this->describer->describe('\\'.SimpleDto::class);
        $third = $this->describer->describe(strtolower(SimpleDto::class));

        self::assertSame($first, $second);
        self::assertSame($first, $third);
        self::assertSame(1, $counter->count);
    }

    public function testClassAliasIsTheSameSchema(): void
    {
        $alias = 'ChamberOrchestra\\OpenApiDocBundle\\Tests\\Fixtures\\Dto\\AliasedSimpleDto';
        class_alias(SimpleDto::class, $alias);

        $first = $this->describer->describe(SimpleDto::class);
        $second = $this->describer->describe($alias);

        self::assertSame($first, $second);
    }

    public function testDistinctClassesWithLeadingSlashStillCollide(): void
    {
        $this->describer->describe('\\'.A\Dup::class);

        $this->expectException(ShortNameCollisionException::class);
        $this->describer->describe('\\'.B\Dup::class);
    }

    public function testUnionPropertiesUseOneOfAndStayRequired(): void
    {
        $schema = $this->serializer->serializeComponents([$this->describer->describe(UnionDto::class)])['schemas']['UnionDto'];
        $props = $schema['properties'];

        self::assertEqualsCanonicalizing([['type' => 'integer'], ['type' => 'string']], $props['scalar']['oneOf']);
        self::assertArrayNotHasKey('type', $props['scalar']);
        // OpenAPI 3.0.x: `nullable` only works next to an explicit `type`, so null is its own alternative
        self::assertEqualsCanonicalizing(
            [['type' => 'integer'], ['type' => 'string'], ['type' => 'string', 'nullable' => true, 'enum' => [null]]],
            $props['nullableScalar']['oneOf'],
        );
        self::assertArrayNotHasKey('nullable', $props['nullableScalar']);
        self::assertSame(['type' => 'number'], $props['number']);
        self::assertEqualsCanonicalizing(
            [['$ref' => '#/components/schemas/SimpleDto'], ['$ref' => '#/components/schemas/NestedDto']],
            $props['objects']['oneOf'],
        );
        self::assertCount(2, $props['enumOrString']['oneOf']);
        self::assertArrayNotHasKey('nullable', $props['plainNullable']);
        self::assertSame(['scalar', 'number', 'objects', 'enumOrString'], $schema['required']);
    }

    public function testUnionOnViewPropertyIsOneOfAndRequired(): void
    {
        $schema = $this->serializer->serializeComponents([$this->describer->describe(UnionView::class)])['schemas']['UnionView'];

        self::assertCount(2, $schema['properties']['id']['oneOf']);
        self::assertContains(['type' => 'string', 'nullable' => true, 'enum' => [null]], $schema['properties']['maybe']['oneOf']);
        self::assertArrayNotHasKey('nullable', $schema['properties']['maybe']);
        self::assertSame(['id'], $schema['required']);
    }

    public function testObjectSchemaPublishesOnlyPublicInstanceProperties(): void
    {
        $component = $this->describer->describe(InternalFieldsDto::class);

        self::assertSame(['name'], array_map(static fn ($p) => $p->name, $component->properties));
        self::assertSame(['name'], $component->required);
    }

    private function operationDescriber(): OperationDescriber
    {
        $registry = new OperationRegistry();
        $parsers = new \ArrayObject();
        $parsers->append(new RouteParser());
        $parsers->append(new OperationParser($this->describer));
        $parsers->append(new SecurityParser());
        $parsers->append(new ResponseParser($this->describer));

        return new OperationDescriber($parsers, $registry);
    }

    public function testIsGrantedOnInvokeMarksOperationProtected(): void
    {
        $operation = $this->operationDescriber()->describe(GrantedInvokeAction::class);

        self::assertArrayHasKey(SecurityParser::SECURITY_PLACEHOLDER, $operation->security);
    }

    public function testExplicitResponseStatusKeyWinsOverViewStatus(): void
    {
        $operation = $this->operationDescriber()->describe(GrantedInvokeAction::class);
        $ok = $this->describer->describe(OkView::class);
        $operation->responses = [201 => $ok];

        [$paths] = $this->serializer->serializePaths([$operation], 'Bearer');

        self::assertSame([201], array_keys($paths['/granted']['get']['responses']));
        self::assertSame(200, $ok->status);
        self::assertInstanceOf(Component::class, $ok);
    }

    public function testSameSchemaUnderTwoStatusesIsEmittedTwice(): void
    {
        $operation = $this->operationDescriber()->describe(GrantedInvokeAction::class);
        $ok = $this->describer->describe(OkView::class);
        $operation->responses = [200 => $ok, 201 => $ok];

        [$paths] = $this->serializer->serializePaths([$operation], 'Bearer');

        self::assertSame([200, 201], array_keys($paths['/granted']['get']['responses']));
        self::assertSame(200, $ok->status);
    }

    public function testProtectedOperationWithoutSecuritySchemeFails(): void
    {
        $operation = $this->operationDescriber()->describe(GrantedInvokeAction::class);

        $this->expectException(\LogicException::class);
        $this->serializer->serializePaths([$operation], null);
    }
}
