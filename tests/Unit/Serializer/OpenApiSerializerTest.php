<?php

declare(strict_types=1);

namespace ChamberOrchestra\OpenApiDocBundle\Tests\Unit\Serializer;

use ChamberOrchestra\OpenApiDocBundle\Model\Component;
use ChamberOrchestra\OpenApiDocBundle\Model\Operation;
use ChamberOrchestra\OpenApiDocBundle\Model\Property;
use ChamberOrchestra\OpenApiDocBundle\Parser\SecurityParser;
use ChamberOrchestra\OpenApiDocBundle\Serializer\OpenApiSerializer;
use PHPUnit\Framework\TestCase;

class OpenApiSerializerTest extends TestCase
{
    private OpenApiSerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new OpenApiSerializer();
    }

    public function testNullableScalarUsesNullableSibling(): void
    {
        $p = Property::factory('n', 'integer');
        $p->nullable = true;

        self::assertSame(['type' => 'integer', 'nullable' => true], $this->serializer->propertyToArray($p));
    }

    public function testNullableEnumListsNull(): void
    {
        $p = Property::factory('n', 'string');
        $p->enum = ['a'];
        $p->nullable = true;

        self::assertSame(['type' => 'string', 'nullable' => true, 'enum' => ['a', null]], $this->serializer->propertyToArray($p));
    }

    public function testLiteralBooleanEnumIsEmitted(): void
    {
        $p = Property::factory('b', 'boolean');
        $p->enum = [false];

        self::assertSame(['type' => 'boolean', 'enum' => [false]], $this->serializer->propertyToArray($p));
    }

    public function testNullableRefHasNoNullableSiblingNextToRef(): void
    {
        $target = new Component();
        $target->id = 'Foo';
        $p = Property::factory('f', 'object');
        $p->ref = $target;
        $p->nullable = true;

        self::assertSame(
            ['anyOf' => [['$ref' => '#/components/schemas/Foo'], ['type' => 'string', 'nullable' => true, 'enum' => [null]]]],
            $this->serializer->propertyToArray($p),
        );
    }

    public function testAnyOfAndOneOfAreRenderedAsDeclared(): void
    {
        $p = Property::factory('u');
        $p->anyOf = [Property::factory('a', 'string'), Property::factory('b', 'string')];
        $p->nullable = true;
        $data = $this->serializer->propertyToArray($p);

        self::assertArrayNotHasKey('oneOf', $data);
        self::assertArrayNotHasKey('nullable', $data);
        self::assertCount(3, $data['anyOf']);
    }

    // -------------------------------------------------------------------------
    // serializeComponents
    // -------------------------------------------------------------------------

    public function testEmptyComponents(): void
    {
        self::assertSame(['schemas' => []], $this->serializer->serializeComponents([]));
    }

    public function testSimpleComponent(): void
    {
        $component             = new Component();
        $component->id         = 'UserModel';
        $component->properties = [Property::factory('name', 'string')];

        [$result] = [$this->serializer->serializeComponents([$component])];

        self::assertArrayHasKey('UserModel', $result['schemas']);
        self::assertSame('string', $result['schemas']['UserModel']['properties']['name']['type']);
    }

    public function testComponentWithRequired(): void
    {
        $component             = new Component();
        $component->id         = 'RequiredModel';
        $component->properties = [Property::factory('name', 'string')];
        $component->required   = ['name'];

        $result = $this->serializer->serializeComponents([$component]);

        self::assertSame(['name'], $result['schemas']['RequiredModel']['required']);
    }

    public function testComponentWithoutRequiredOmitsField(): void
    {
        $component             = new Component();
        $component->id         = 'OptModel';
        $component->properties = [Property::factory('x', 'string')];

        $result = $this->serializer->serializeComponents([$component]);

        self::assertArrayNotHasKey('required', $result['schemas']['OptModel']);
    }

    public function testPropertyWithRef(): void
    {
        $ref     = new Component();
        $ref->id = 'RefModel';

        $prop      = Property::factory('child', 'object');
        $prop->ref = $ref;

        $component             = new Component();
        $component->id         = 'Parent';
        $component->properties = [$prop];

        $result = $this->serializer->serializeComponents([$component]);
        $child  = $result['schemas']['Parent']['properties']['child'];

        self::assertSame('#/components/schemas/RefModel', $child['$ref']);
        self::assertArrayNotHasKey('type', $child);
    }

    public function testArrayTypeComponent(): void
    {
        $ref     = new Component();
        $ref->id = 'ItemModel';

        $itemsProp      = Property::factory('items');
        $itemsProp->ref = $ref;

        $component        = new Component();
        $component->id    = 'MyList';
        $component->type  = 'array';
        $component->items = $itemsProp;

        $result = $this->serializer->serializeComponents([$component]);
        $schema = $result['schemas']['MyList'];

        self::assertSame('array', $schema['type']);
        self::assertSame('#/components/schemas/ItemModel', $schema['items']['$ref']);
    }

    public function testPropertyWithFormat(): void
    {
        $prop             = new Component();
        $prop->id         = 'M';
        $prop->properties = [Property::factory('email', 'string', 'email')];

        $result = $this->serializer->serializeComponents([$prop]);

        self::assertSame('email', $result['schemas']['M']['properties']['email']['format']);
    }

    public function testPropertyWithEnum(): void
    {
        $p       = Property::factory('status', 'string');
        $p->enum = ['active', 'inactive'];

        $component             = new Component();
        $component->id         = 'StatusModel';
        $component->properties = [$p];

        $result = $this->serializer->serializeComponents([$component]);

        self::assertSame(['active', 'inactive'], $result['schemas']['StatusModel']['properties']['status']['enum']);
    }

    public function testPropertyWithExtraAttributes(): void
    {
        $p             = Property::factory('username', 'string');
        $p->attributes = ['minLength' => 3, 'maxLength' => 50, 'pattern' => '^[a-z]+$'];

        $component             = new Component();
        $component->id         = 'UsernameModel';
        $component->properties = [$p];

        $result = $this->serializer->serializeComponents([$component]);
        $schema = $result['schemas']['UsernameModel']['properties']['username'];

        self::assertSame(3, $schema['minLength']);
        self::assertSame(50, $schema['maxLength']);
        self::assertSame('^[a-z]+$', $schema['pattern']);
    }

    public function testExcludedComponentIsOmitted(): void
    {
        $a     = new Component();
        $a->id = 'IncludedModel';

        $b     = new Component();
        $b->id = 'ExcludedForm';

        $result = $this->serializer->serializeComponents([$a, $b], ['ExcludedForm']);

        self::assertArrayHasKey('IncludedModel', $result['schemas']);
        self::assertArrayNotHasKey('ExcludedForm', $result['schemas']);
    }

    // -------------------------------------------------------------------------
    // serializePaths
    // -------------------------------------------------------------------------

    public function testSimpleOperation(): void
    {
        $op              = new Operation();
        $op->id          = 'getUser';
        $op->path        = '/users/{id}';
        $op->method      = 'GET';
        $op->description = 'Get a user';

        [$paths] = $this->serializer->serializePaths([$op], null);

        self::assertArrayHasKey('/users/{id}', $paths);
        self::assertArrayHasKey('get', $paths['/users/{id}']);
        self::assertSame('getUser', $paths['/users/{id}']['get']['operationId']);
        self::assertSame('Get a user', $paths['/users/{id}']['get']['description']);
    }

    public function testHeaderParametersRenderedAsHeaderParams(): void
    {
        $op                   = new Operation();
        $op->id               = 'login';
        $op->path             = '/auth/login';
        $op->method           = 'POST';
        $op->headerParameters = [
            'X-Device-Id' => ['description' => 'Stable device id', 'schema' => ['type' => 'string']],
            'X-OS'        => ['schema' => ['type' => 'string', 'enum' => ['ios', 'android']]],
            'X-App'       => [],
        ];

        [$paths] = $this->serializer->serializePaths([$op], null);

        $params = $paths['/auth/login']['post']['parameters'];
        $byName = array_column($params, null, 'name');

        self::assertSame('header', $byName['X-Device-Id']['in']);
        self::assertFalse($byName['X-Device-Id']['required']);
        self::assertSame('Stable device id', $byName['X-Device-Id']['description']);
        self::assertSame(['type' => 'string'], $byName['X-Device-Id']['schema']);

        self::assertSame(['type' => 'string', 'enum' => ['ios', 'android']], $byName['X-OS']['schema']);

        // No schema supplied → defaults to string.
        self::assertSame(['type' => 'string'], $byName['X-App']['schema']);
        self::assertSame('header', $byName['X-App']['in']);
    }

    public function testOperationWithoutDescriptionOmitsField(): void
    {
        $op              = new Operation();
        $op->id          = 'list';
        $op->path        = '/items';
        $op->method      = 'GET';
        $op->description = null;

        [$paths] = $this->serializer->serializePaths([$op], null);

        self::assertArrayNotHasKey('description', $paths['/items']['get']);
    }

    public function testOperationWithComponentResponse(): void
    {
        $response         = new Component();
        $response->id     = 'UserView';
        $response->status = 200;
        $response->headers = ['Content-Type' => 'application/json'];

        $op            = new Operation();
        $op->id        = 'getUser';
        $op->path      = '/users';
        $op->method    = 'GET';
        $op->responses = [200 => $response];

        [$paths] = $this->serializer->serializePaths([$op], null);

        // ITEM is the default ResponseShape — payload is wrapped in `{"data": <entity>}`
        // matching ViewSubscriber's DataView envelope.
        $schema = $paths['/users']['get']['responses']['200']['content']['application/json']['schema'];
        self::assertSame('object', $schema['type']);
        self::assertSame('#/components/schemas/UserView', $schema['properties']['data']['$ref']);
        self::assertSame(['data'], $schema['required']);
    }

    public function testResponseShapeListWrapsEntityInArray(): void
    {
        $response         = new Component();
        $response->id     = 'PointTransactionView';
        $response->status = 200;

        $op                = new Operation();
        $op->id            = 'awardPoints';
        $op->path          = '/points';
        $op->method        = 'POST';
        $op->responses     = [200 => $response];
        $op->responseShape = \ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape::LIST;

        [$paths] = $this->serializer->serializePaths([$op], null);
        $schema = $paths['/points']['post']['responses']['200']['content']['application/json']['schema'];

        self::assertSame('object', $schema['type']);
        self::assertSame('array', $schema['properties']['data']['type']);
        self::assertSame('#/components/schemas/PointTransactionView', $schema['properties']['data']['items']['$ref']);
        self::assertSame(['data'], $schema['required']);
    }

    public function testResponseShapePaginatedListEmitsDataAndMetadataRefs(): void
    {
        $response         = new Component();
        $response->id     = 'FeedItemView';
        $response->status = 200;

        $op                = new Operation();
        $op->id            = 'feed';
        $op->path          = '/feed';
        $op->method        = 'GET';
        $op->responses     = [200 => $response];
        $op->responseShape = \ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape::PAGINATED_LIST;

        [$paths] = $this->serializer->serializePaths([$op], null, [], ['PaginationMetadata']);
        $schema = $paths['/feed']['get']['responses']['200']['content']['application/json']['schema'];

        self::assertSame('object', $schema['type']);
        self::assertSame('array', $schema['properties']['data']['type']);
        self::assertSame('#/components/schemas/FeedItemView', $schema['properties']['data']['items']['$ref']);
        self::assertSame('#/components/schemas/PaginationMetadata', $schema['properties']['metadata']['$ref']);
        self::assertSame(['data', 'metadata'], $schema['required']);
    }

    public function testResponseShapePaginatedListWithoutProtoSchemaThrows(): void
    {
        $response         = new Component();
        $response->id     = 'FeedItemView';
        $response->status = 200;

        $op                = new Operation();
        $op->id            = 'feed';
        $op->path          = '/feed';
        $op->method        = 'GET';
        $op->responses     = [200 => $response];
        $op->responseShape = \ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape::PAGINATED_LIST;

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('PaginationMetadata');

        // proto.yaml does not declare PaginationMetadata — this must fail loudly so
        // the developer adds it instead of getting a silently broken schema.
        $this->serializer->serializePaths([$op], null, [], []);
    }

    public function testPaginatedListUsesTheOperationsOwnMetadataSchema(): void
    {
        $response         = new Component();
        $response->id     = 'SavedPropertyView';
        $response->status = 200;

        $metadata     = new Component();
        $metadata->id = 'SavedListMetadataView';

        $op                 = new Operation();
        $op->id             = 'saved';
        $op->path           = '/user/likes';
        $op->method         = 'GET';
        $op->responses      = [200 => $response];
        $op->responseShape  = \ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape::PAGINATED_LIST;
        $op->metadataSchema = $metadata;

        // proto.yaml deliberately does NOT declare PaginationMetadata here: an operation
        // that brings its own metadata must not be made to depend on the shared one.
        [$paths] = $this->serializer->serializePaths([$op], null, [], []);
        $schema = $paths['/user/likes']['get']['responses']['200']['content']['application/json']['schema'];

        self::assertSame(
            '#/components/schemas/SavedListMetadataView',
            $schema['properties']['metadata']['$ref'],
        );
        // The rows are unaffected — only the metadata sibling changes.
        self::assertSame('#/components/schemas/SavedPropertyView', $schema['properties']['data']['items']['$ref']);
        self::assertSame(['data', 'metadata'], $schema['required']);
    }

    public function testPaginatedListAutoInjectsCursorParam(): void
    {
        $response          = new Component();
        $response->id      = 'FeedItemView';
        $response->status  = 200;

        $op                = new Operation();
        $op->id            = 'feed';
        $op->path          = '/feed';
        $op->method        = 'GET';
        $op->responses     = [200 => $response];
        $op->responseShape = \ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape::PAGINATED_LIST;

        [$paths] = $this->serializer->serializePaths([$op], null, [], ['PaginationMetadata']);
        $params = $paths['/feed']['get']['parameters'] ?? [];
        $names  = array_column($params, 'name');

        self::assertContains('cursor', $names, 'cursor must be auto-injected for PAGINATED_LIST');

        $cursorParam = $params[array_search('cursor', $names)];
        self::assertSame('query', $cursorParam['in']);
        self::assertFalse($cursorParam['required']);
    }

    public function testPaginatedListDoesNotAutoInjectLimit(): void
    {
        $response          = new Component();
        $response->id      = 'FeedItemView';
        $response->status  = 200;

        $op                = new Operation();
        $op->id            = 'feed';
        $op->path          = '/feed';
        $op->method        = 'GET';
        $op->responses     = [200 => $response];
        $op->responseShape = \ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape::PAGINATED_LIST;

        [$paths] = $this->serializer->serializePaths([$op], null, [], ['PaginationMetadata']);
        $names = array_column($paths['/feed']['get']['parameters'] ?? [], 'name');

        self::assertNotContains('limit', $names, 'limit must NOT be auto-injected — only auto-inject when form declares it');
    }

    public function testPaginatedListDoesNotDuplicateCursorFromForm(): void
    {
        $form             = new Component();
        $form->id         = 'FeedFilterForm';
        $form->properties = [
            Property::factory('cursor', 'string'),
            Property::factory('limit', 'integer'),
        ];
        $form->required   = [];

        $response          = new Component();
        $response->id      = 'FeedItemView';
        $response->status  = 200;

        $op                = new Operation();
        $op->id            = 'feed';
        $op->path          = '/feed';
        $op->method        = 'GET';
        $op->request       = $form;
        $op->responses     = [200 => $response];
        $op->responseShape = \ChamberOrchestra\OpenApiDocBundle\Attribute\ResponseShape::PAGINATED_LIST;

        [$paths] = $this->serializer->serializePaths([$op], null, [], ['PaginationMetadata']);
        $names = array_column($paths['/feed']['get']['parameters'] ?? [], 'name');

        self::assertCount(1, array_keys($names, 'cursor'), 'cursor must appear exactly once even if form also declares it');
    }

    public function testOperationWithStringResponse(): void
    {
        $op            = new Operation();
        $op->id        = 'createUser';
        $op->path      = '/users';
        $op->method    = 'POST';
        $op->responses = ['404' => 'NotFound'];

        [$paths] = $this->serializer->serializePaths([$op], null);

        self::assertSame('#/components/responses/NotFound', $paths['/users']['post']['responses']['404']['$ref']);
    }

    public function testOperationWithRequestBody(): void
    {
        $requestComponent     = new Component();
        $requestComponent->id = 'UserForm';

        $op          = new Operation();
        $op->id      = 'createUser';
        $op->path    = '/users';
        $op->method  = 'POST';
        $op->request = $requestComponent;

        [$paths] = $this->serializer->serializePaths([$op], null);

        self::assertSame(
            '#/components/schemas/UserForm',
            $paths['/users']['post']['requestBody']['content']['application/json']['schema']['$ref'],
        );
    }

    public function testGetRequestExpandsFormAsQueryParams(): void
    {
        $form             = new Component();
        $form->id         = 'SearchForm';
        $form->properties = [Property::factory('query', 'string')];
        $form->required   = [];

        $op          = new Operation();
        $op->id      = 'search';
        $op->path    = '/search';
        $op->method  = 'GET';
        $op->request = $form;

        [$paths, $excludedIds] = $this->serializer->serializePaths([$op], null);

        self::assertArrayNotHasKey('requestBody', $paths['/search']['get']);
        self::assertSame('query', $paths['/search']['get']['parameters'][0]['name']);
        self::assertSame('query', $paths['/search']['get']['parameters'][0]['in']);
        self::assertContains('SearchForm', $excludedIds);
    }

    public function testGetFormInjectsValidationErrorLike422(): void
    {
        $form             = new Component();
        $form->id         = 'FeedFilterForm';
        $form->properties = [Property::factory('scope', 'string')];
        $form->required   = [];

        $op          = new Operation();
        $op->id      = 'feed';
        $op->path    = '/feed';
        $op->method  = 'GET';
        $op->request = $form;
        $op->security = [SecurityParser::SECURITY_PLACEHOLDER => []];

        $auto = ['422' => 'ValidationError', '401' => 'UnauthorizedError', '403' => 'ForbiddenError'];

        [$paths] = $this->serializer->serializePaths([$op], 'BearerAuth', $auto);
        $responses = $paths['/feed']['get']['responses'];

        // GET forms can also trigger 422 when query params fail validation
        self::assertSame('#/components/responses/ValidationError', $responses['422']['$ref']);
        self::assertSame('#/components/responses/UnauthorizedError', $responses['401']['$ref']);
    }

    public function testSecurityPlaceholderResolvedToFirstScheme(): void
    {
        $op           = new Operation();
        $op->id       = 'secured';
        $op->path     = '/secured';
        $op->method   = 'GET';
        $op->security = [SecurityParser::SECURITY_PLACEHOLDER => []];

        [$paths] = $this->serializer->serializePaths([$op], 'BearerAuth');

        $security = $paths['/secured']['get']['security'];
        self::assertArrayHasKey('BearerAuth', $security[0]);
        self::assertArrayNotHasKey(SecurityParser::SECURITY_PLACEHOLDER, $security[0]);
    }

    public function testSecurityPlaceholderStrippedWhenNoScheme(): void
    {
        $op           = new Operation();
        $op->id       = 'secured';
        $op->path     = '/secured';
        $op->method   = 'GET';
        $op->security = [SecurityParser::SECURITY_PLACEHOLDER => []];

        // A protected operation must never be silently published as public (security: []).
        $this->expectException(\LogicException::class);
        $this->serializer->serializePaths([$op], null);
    }

    public function testAutoResponses4xxInjectedWhenProtoDefinesThem(): void
    {
        $form         = new Component();
        $form->id     = 'CreateThingForm';

        $op           = new Operation();
        $op->id       = 'create';
        $op->path     = '/things/{id}';
        $op->method   = 'POST';
        $op->security = [SecurityParser::SECURITY_PLACEHOLDER => []];
        $op->request  = $form;

        $auto = [
            '401' => 'UnauthorizedError',
            '403' => 'ForbiddenError',
            '404' => 'NotFoundError',
            '422' => 'ValidationError',
        ];

        [$paths] = $this->serializer->serializePaths([$op], 'BearerAuth', $auto);
        $responses = $paths['/things/{id}']['post']['responses'];

        self::assertSame('#/components/responses/UnauthorizedError', $responses['401']['$ref']);
        self::assertSame('#/components/responses/ForbiddenError',    $responses['403']['$ref']);
        self::assertSame('#/components/responses/NotFoundError',     $responses['404']['$ref']);
        self::assertSame('#/components/responses/ValidationError',   $responses['422']['$ref']);
    }

    public function testAutoResponsesSkippedForUnprotectedOpWithoutFormOrPathParam(): void
    {
        $op         = new Operation();
        $op->id     = 'health';
        $op->path   = '/health';
        $op->method = 'GET';

        $auto = [
            '401' => 'UnauthorizedError',
            '403' => 'ForbiddenError',
            '404' => 'NotFoundError',
            '422' => 'ValidationError',
        ];

        [$paths] = $this->serializer->serializePaths([$op], null, $auto);

        self::assertArrayNotHasKey('401', $paths['/health']['get']['responses']);
        self::assertArrayNotHasKey('403', $paths['/health']['get']['responses']);
        self::assertArrayNotHasKey('404', $paths['/health']['get']['responses']);
        self::assertArrayNotHasKey('422', $paths['/health']['get']['responses']);
    }

    public function testAutoResponsesNeverOverwriteExplicit4xx(): void
    {
        $op         = new Operation();
        $op->id     = 'login';
        $op->path   = '/login';
        $op->method = 'POST';
        $op->responses = ['401' => 'CustomLoginFailure'];

        [$paths] = $this->serializer->serializePaths([$op], null, ['401' => 'UnauthorizedError']);

        // Explicit ref wins; auto-injection must not clobber the developer's choice.
        self::assertSame('#/components/responses/CustomLoginFailure', $paths['/login']['post']['responses']['401']['$ref']);
    }

    public function testMethodIsLowercased(): void
    {
        $op         = new Operation();
        $op->id     = 'del';
        $op->path   = '/items/{id}';
        $op->method = 'DELETE';

        [$paths] = $this->serializer->serializePaths([$op], null);

        self::assertArrayHasKey('delete', $paths['/items/{id}']);
        self::assertArrayNotHasKey('DELETE', $paths['/items/{id}']);
    }

    public function testMissingPathThrowsLogicException(): void
    {
        $op         = new Operation();
        $op->id     = 'bad';
        $op->path   = '';
        $op->method = 'GET';

        $this->expectException(\LogicException::class);
        $this->serializer->serializePaths([$op], null);
    }
}
