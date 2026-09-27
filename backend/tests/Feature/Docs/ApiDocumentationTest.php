<?php

namespace Tests\Feature\Docs;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/** Keeps docs/api in lockstep with the real routes. */
class ApiDocumentationTest extends TestCase
{
    private const DOCS = __DIR__.'/../../../../docs/api';

    /** @return list<string> e.g. "POST /api/v1/auth/login" */
    private function implementedEndpoints(): array
    {
        $endpoints = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $endpoints[] = "{$method} /{$route->uri()}";
            }
        }

        sort($endpoints);

        return $endpoints;
    }

    /** @return list<string> */
    private function documentedEndpoints(): array
    {
        $spec = Yaml::parseFile(self::DOCS.'/openapi.yaml');
        $endpoints = [];

        foreach ($spec['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $endpoints[] = strtoupper($method).' /api/v1'.$path;
            }
        }

        sort($endpoints);

        return $endpoints;
    }

    public function test_openapi_documents_exactly_the_implemented_endpoints(): void
    {
        $this->assertSame($this->implementedEndpoints(), $this->documentedEndpoints());
    }

    public function test_every_documented_operation_declares_its_error_responses(): void
    {
        $spec = Yaml::parseFile(self::DOCS.'/openapi.yaml');

        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $public = ($operation['security'] ?? null) === [];
                $expected = $public ? ['422', '429'] : ['401', '403'];

                foreach ($expected as $status) {
                    $this->assertArrayHasKey($status, $operation['responses'], "{$method} {$path} lacks {$status}");
                }
            }
        }
    }

    public function test_every_endpoint_has_a_markdown_reference(): void
    {
        $markdown = implode("\n", array_map('file_get_contents', glob(self::DOCS.'/v1/*.md')));

        foreach ($this->implementedEndpoints() as $endpoint) {
            $this->assertStringContainsString("## {$endpoint}", $markdown, "No markdown section for {$endpoint}");
        }
    }
}
