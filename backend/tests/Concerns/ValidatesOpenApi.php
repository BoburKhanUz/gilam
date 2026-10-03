<?php

namespace Tests\Concerns;

use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use stdClass;
use Symfony\Component\Yaml\Yaml;

/**
 * Phase 15 (QF4): checks a real response against docs/api/openapi.yaml —
 * the status must be documented for the operation and the body must match
 * its schema (JSON Schema 2020-12, OpenAPI 3.1): required fields, types,
 * nullability, enums, formats, arrays / objects. Test-only (opis/json-schema
 * is a dev dependency); nothing runs in production.
 */
trait ValidatesOpenApi
{
    private const SPEC_ID = 'https://api.carpet-platform.test/openapi.json';

    private static ?stdClass $spec = null;

    private static ?Validator $validator = null;

    /** @var array<string, true> "METHOD /path" → validated with a 2xx */
    protected static array $validatedSuccess = [];

    /** @var array<string, true> "METHOD /path STATUS" */
    protected static array $validatedResponses = [];

    protected static function spec(): stdClass
    {
        if (self::$spec === null) {
            self::$spec = Yaml::parseFile(dirname(__DIR__, 3).'/docs/api/openapi.yaml', Yaml::PARSE_OBJECT_FOR_MAP);
        }

        return self::$spec;
    }

    private static function validator(): Validator
    {
        if (self::$validator === null) {
            self::$validator = new Validator;
            self::$validator->parser()->setDefaultDraftVersion('2020-12');
            self::$validator->setMaxErrors(5);
            self::$validator->resolver()->registerRaw(json_decode(json_encode(self::spec())), self::SPEC_ID);
        }

        return self::$validator;
    }

    /** "/organization/orders/{order}" for a request URI, from the router. */
    protected function documentedPath(string $method, string $uri): string
    {
        $route = app('router')->getRoutes()->match(Request::create($uri, $method));

        return '/'.preg_replace('#^api/v1/#', '', $route->uri());
    }

    /**
     * Asserts the response is documented for the operation and matches its
     * schema; returns it for further assertions.
     */
    protected function assertMatchesOpenApi(TestResponse $response, string $method, string $uri): TestResponse
    {
        $path = $this->documentedPath($method, $uri);
        $verb = strtolower($method);
        $status = (string) $response->getStatusCode();
        $operation = self::spec()->paths->{$path}->{$verb} ?? null;
        $this->assertNotNull($operation, "{$method} {$path} is not documented");

        $documented = $operation->responses->{$status} ?? null;
        $this->assertNotNull($documented, "{$method} {$path} answered {$status}, which is not documented. Body: ".mb_substr((string) $response->getContent(), 0, 600));
        $pointer = '/paths/'.self::escape($path).'/'.$verb.'/responses/'.$status;
        if (isset($documented->{'$ref'})) {
            $pointer = substr($documented->{'$ref'}, 1);
            $documented = self::resolvePointer($pointer);
        }

        $type = strtok((string) $response->headers->get('Content-Type'), ';');
        $contentTypes = array_keys((array) ($documented->content ?? new stdClass));
        if ($contentTypes === []) {
            $this->assertSame('', (string) $response->getContent(), "{$method} {$path} {$status} documents no body");
        } else {
            $this->assertContains($type, $contentTypes, "{$method} {$path} {$status}: content type {$type} not documented");
        }

        if ($type === 'application/json' && isset($documented->content->{'application/json'}->schema)) {
            $data = json_decode((string) $response->getContent(), false, flags: JSON_THROW_ON_ERROR);
            // Braces in a path would read as URI-template variables: percent-encode them.
            $schema = (object) ['$ref' => self::SPEC_ID.'#'.str_replace(['{', '}'], ['%7B', '%7D'], $pointer).'/content/application~1json/schema'];
            $result = self::validator()->validate($data, $schema);
            if (! $result->isValid()) {
                $errors = json_encode((new ErrorFormatter)->format($result->error()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $this->fail("{$method} {$path} {$status} does not match openapi.yaml:\n{$errors}\nBody: ".mb_substr((string) $response->getContent(), 0, 1500));
            }
        }

        if ($type === 'application/json' && isset($documented->content->{'application/json'}->schema)) {
            $undocumented = [];
            self::collectUndocumented(json_decode((string) $response->getContent(), false), $documented->content->{'application/json'}->schema, '', $undocumented);
            $this->assertSame([], $undocumented, "{$method} {$path} {$status} returns fields openapi.yaml does not declare: ".implode(', ', $undocumented));
        }

        self::$validatedResponses["{$method} {$path} {$status}"] = true;
        if ($response->isSuccessful()) {
            self::$validatedSuccess[strtoupper($method).' '.$path] = true;
        }

        return $response;
    }

    /**
     * Fields present in the response but declared nowhere in the schema
     * (where the schema lists its properties and allows no others).
     *
     * @param  list<string>  $found
     */
    private static function collectUndocumented(mixed $data, mixed $schema, string $at, array &$found): void
    {
        $schema = self::deref($schema);
        if (! is_object($schema)) {
            return;
        }

        if (is_array($data)) {
            if (isset($schema->items)) {
                foreach ($data as $i => $item) {
                    self::collectUndocumented($item, $schema->items, "{$at}[{$i}]", $found);
                }
            }
            foreach (['allOf', 'oneOf', 'anyOf'] as $combinator) {
                foreach ($schema->{$combinator} ?? [] as $branch) {
                    self::collectUndocumented($data, $branch, $at, $found);
                }
            }

            return;
        }

        if (! is_object($data)) {
            return;
        }

        [$properties, $open] = self::declaredProperties($schema);
        if ($properties === null) {
            return;
        }

        foreach (get_object_vars($data) as $key => $value) {
            if (! array_key_exists($key, $properties)) {
                if (! $open) {
                    $found[] = ltrim("{$at}.{$key}", '.');
                }

                continue;
            }
            foreach ($properties[$key] as $propertySchema) {
                self::collectUndocumented($value, $propertySchema, "{$at}.{$key}", $found);
            }
        }
    }

    /**
     * Every property a schema declares (through allOf / oneOf / anyOf), and
     * whether it also allows undeclared ones. Null when it declares none.
     *
     * @return array{0: array<string, list<mixed>>|null, 1: bool}
     */
    private static function declaredProperties(object $schema): array
    {
        $properties = null;
        $open = isset($schema->additionalProperties) && $schema->additionalProperties !== false;
        if (isset($schema->properties)) {
            $properties = [];
            foreach (get_object_vars($schema->properties) as $name => $propertySchema) {
                $properties[$name][] = $propertySchema;
            }
        }
        foreach (['allOf', 'oneOf', 'anyOf'] as $combinator) {
            foreach ($schema->{$combinator} ?? [] as $branch) {
                [$branchProperties, $branchOpen] = self::declaredProperties(self::deref($branch));
                if ($branchProperties !== null) {
                    $properties ??= [];
                    foreach ($branchProperties as $name => $schemas) {
                        $properties[$name] = [...($properties[$name] ?? []), ...$schemas];
                    }
                }
                $open = $open || $branchOpen;
            }
        }

        return [$properties, $open];
    }

    private static function deref(mixed $schema): mixed
    {
        while (is_object($schema) && isset($schema->{'$ref'})) {
            $schema = self::resolvePointer(substr($schema->{'$ref'}, 1));
        }

        return $schema;
    }

    private static function escape(string $segment): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $segment);
    }

    private static function resolvePointer(string $pointer): mixed
    {
        $node = self::spec();
        foreach (array_slice(explode('/', $pointer), 1) as $part) {
            $part = str_replace(['~1', '~0'], ['/', '~'], $part);
            $node = is_array($node) ? $node[(int) $part] : $node->{$part};
        }

        return $node;
    }

    /** @return list<string> every documented "METHOD /path" */
    protected static function documentedOperations(): array
    {
        $operations = [];
        foreach (self::spec()->paths as $path => $item) {
            foreach (['get', 'post', 'put', 'patch', 'delete'] as $verb) {
                if (isset($item->{$verb})) {
                    $operations[] = strtoupper($verb).' '.$path;
                }
            }
        }
        sort($operations);

        return $operations;
    }
}
