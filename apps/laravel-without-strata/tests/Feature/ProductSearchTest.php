<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProductSearchTest extends TestCase
{
    public function test_health_endpoint_returns_json_status(): void
    {
        $response = $this->getJson('/api/health');

        $this->assertContains($response->getStatusCode(), [200, 503]);
        $response->assertJsonStructure(['status', 'project']);
        $response->assertJsonPath('project', 'laravel-without-strata');
    }

    public function test_search_rejects_array_query_parameters_with_422(): void
    {
        $response = $this->getJson('/api/products/search?q[]=invalid');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['q']);
    }

    public function test_ranked_search_rejects_invalid_limit_with_422(): void
    {
        $response = $this->getJson('/api/products/search-ranked?q=keyboard&limit=999');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['limit']);
    }
}
