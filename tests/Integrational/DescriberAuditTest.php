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
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Dto\SchemaValueDto;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\Enum\Priority;
use ChamberOrchestra\OpenApiDocBundle\Tests\Fixtures\View\NullableView;
use ChamberOrchestra\OpenApiDocBundle\Tests\Support\SchemaValidator;
use ChamberOrchestra\ViewBundle\Serializer\Metadata\ViewMetadataFactory;
use ChamberOrchestra\ViewBundle\Serializer\Normalizer\ViewNormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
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
            $props['objects']['anyOf'],
        );
        // overlapping alternatives (enum value is also a string, objects can satisfy both) must be anyOf
        self::assertArrayNotHasKey('oneOf', $props['enumOrString']);
        self::assertCount(2, $props['enumOrString']['anyOf']);
        self::assertArrayNotHasKey('oneOf', $props['objects']);
        self::assertSame(['type' => 'integer', 'nullable' => true], $props['plainNullable']);
        self::assertSame(['scalar', 'number', 'objects', 'enumOrString'], $schema['required']);
    }

    /** @return array{array<string, mixed>, SchemaValidator} */
    private function schemaOf(string $class): array
    {
        $this->describer->describe($class);
        $schemas = $this->schemas();

        return [$schemas[(new \ReflectionClass($class))->getShortName()], new SchemaValidator($schemas)];
    }

    private function simple(): SimpleDto
    {
        $s = new SimpleDto();
        $s->name = 'n';
        $s->count = 1;
        $s->active = true;
        $s->ratio = 0.5;

        return $s;
    }

    private function normalize(object $data): array
    {
        $view = new ViewNormalizer(new ViewMetadataFactory());
        $serializer = new Serializer([$view, new BackedEnumNormalizer(), new ObjectNormalizer()]);

        return $serializer->normalize($data);
    }

    public function testObjectSchemaMatchesRealObjectNormalizerOutput(): void
    {
        [$schema, $validator] = $this->schemaOf(SchemaValueDto::class);
        $root = ['$ref' => '#/components/schemas/SchemaValueDto'];

        $dto = new SchemaValueDto();
        $dto->objects = $this->simple();
        // null values are emitted by ObjectNormalizer, so ?T must accept them
        self::assertNull($this->normalize($dto)['count']);
        self::assertTrue($validator->isValid($this->normalize($dto), $root));

        $dto->count = 3;
        $dto->child = $this->simple();
        $dto->priority = Priority::High;
        $dto->enumOrString = Priority::Medium;   // enum value: also a string, oneOf would reject it
        $dto->literal = 'free text';
        $dto->trueOrInt = 7;
        $dto->number = 2.5;
        $dto->next = new SchemaValueDto();
        $dto->next->objects = $this->simple();
        self::assertTrue($validator->isValid($this->normalize($dto), $root));

        // arbitrary strings, integers and floats
        $dto->enumOrString = 'anything';
        $dto->number = 4;
        self::assertTrue($validator->isValid($this->normalize($dto), $root));
    }

    public function testSchemaRejectsValuesTheTypeCannotProduce(): void
    {
        [$schema, $validator] = $this->schemaOf(SchemaValueDto::class);
        $props = $schema['properties'];

        $falseBranch = ['type' => 'boolean', 'enum' => [false]];
        self::assertContains($falseBranch, $props['literal']['oneOf']);
        self::assertContains(['type' => 'boolean', 'enum' => [true]], $props['trueOrInt']['oneOf']);
        self::assertTrue($validator->isValid(false, $props['literal']));
        self::assertTrue($validator->isValid('x', $props['literal']));
        self::assertFalse($validator->isValid(true, $props['literal']));
        self::assertTrue($validator->isValid(true, $props['trueOrInt']));
        self::assertFalse($validator->isValid(false, $props['trueOrInt']));
        self::assertFalse($validator->isValid('x', $props['count']));
        self::assertFalse($validator->isValid(null, $props['optional']));
        self::assertTrue($validator->isValid(1.5, $props['number']));
        // ?Foo and ?Enum keep the $ref and add null as its own alternative (no nullable sibling beside $ref)
        self::assertArrayNotHasKey('nullable', $props['child']);
        self::assertArrayNotHasKey('$ref', $props['child']);
        self::assertTrue($validator->isValid(null, $props['child']));
        self::assertTrue($validator->isValid(null, $props['priority']));
        self::assertSame(['type' => 'string', 'nullable' => true, 'enum' => ['low', 'medium', 'high', null]], $props['priority']);
        self::assertFalse($validator->isValid('urgent', $props['priority']));
        self::assertSame(['$ref' => '#/components/schemas/SchemaValueDto'], $props['next']['anyOf'][0]);
    }

    public function testObjectSchemasDeclareTypeObjectAndRejectBadPayloads(): void
    {
        [$schema, $validator] = $this->schemaOf(SchemaValueDto::class);
        $root = ['$ref' => '#/components/schemas/SchemaValueDto'];

        self::assertSame('object', $schema['type']);
        $dto = new SchemaValueDto();
        $dto->objects = $this->simple();
        $good = $this->normalize($dto);
        self::assertTrue($validator->isValid($good, $root));

        // scalar instead of a DTO, at the root and as a nested property
        self::assertFalse($validator->isValid('scalar', $root));
        self::assertFalse($validator->isValid(5, $root));
        self::assertFalse($validator->isValid(['objects' => 'scalar'] + $good, $root));
        // wrong field type
        self::assertFalse($validator->isValid(['count' => 'x'] + $good, $root));
        // missing required
        $missing = $good;
        unset($missing['objects']);
        self::assertFalse($validator->isValid($missing, $root));
        // a schema with properties but no `type` is refused, not silently accepted
        $this->expectException(\LogicException::class);
        $validator->isValid('scalar', ['properties' => ['a' => ['type' => 'string']]]);
    }

    public function testViewSchemaMatchesRealViewNormalizerOutput(): void
    {
        [$schema, $validator] = $this->schemaOf(NullableView::class);
        $root = ['$ref' => '#/components/schemas/NullableView'];

        // the normalizer drops null fields: optional, but never a nullable value
        $view = new NullableView();
        self::assertSame(['name' => ''], $this->normalize($view));
        self::assertTrue($validator->isValid($this->normalize($view), $root));
        self::assertSame(['name'], $schema['required']);
        foreach (['count', 'child', 'id'] as $name) {
            self::assertStringNotContainsString('nullable', json_encode($schema['properties'][$name]));
        }
        self::assertFalse($validator->isValid(null, $schema['properties']['count']));

        $view->count = 2;
        $view->child = $this->simple();
        $view->id = 'abc';
        self::assertTrue($validator->isValid($this->normalize($view), $root));
    }

    public function testUnionOnViewPropertyIsOneOfAndRequired(): void
    {
        $schema = $this->serializer->serializeComponents([$this->describer->describe(UnionView::class)])['schemas']['UnionView'];

        self::assertCount(2, $schema['properties']['id']['oneOf']);
        // ViewNormalizer omits null fields: optional, not a nullable value
        self::assertCount(2, $schema['properties']['maybe']['oneOf']);
        self::assertStringNotContainsString('nullable', json_encode($schema['properties']['maybe']));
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
