<?php

namespace Tests\Feature;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_missing_web_route_renders_animated_spider_404_page(): void
    {
        $response = $this->get('/halaman-tidak-ditemukan-uji');

        $response->assertNotFound()
            ->assertSee('OOPS , THE PAGE NOT FOUND', false)
            ->assertSee('spider-drop', false)
            ->assertSee('spider-climb', false)
            ->assertSee('gear-spin', false);
    }

    public function test_missing_api_route_returns_json_404(): void
    {
        $response = $this->getJson('/api/endpoint-tidak-ditemukan');

        $response->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_custom_error_views_render_spider_animation_and_expected_headlines(): void
    {
        $cases = [
            'errors.403' => ['ACCESS DENIED', []],
            'errors.419' => ['PAGE EXPIRED', []],
            'errors.500' => ['INTERNAL SERVER ERROR', []],
            'errors.503' => ['SERVICE UNAVAILABLE', []],
            'errors.4xx' => ['REQUEST ERROR', ['exception' => new HttpException(405)]],
            'errors.5xx' => ['SERVER ERROR', ['exception' => new HttpException(502)]],
        ];

        foreach ($cases as $view => [$headline, $data]) {
            $rendered = view($view, $data)->render();

            $this->assertStringContainsString('spider-drop', $rendered);
            $this->assertStringContainsString('spider-climb', $rendered);
            $this->assertStringContainsString('gear-spin', $rendered);
            $this->assertStringContainsString($headline, $rendered);
        }
    }
}
