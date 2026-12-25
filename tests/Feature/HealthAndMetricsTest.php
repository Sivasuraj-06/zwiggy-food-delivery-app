<?php

namespace Tests\Feature;

use App\Models\OutboxEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShop;
use Tests\TestCase;

class HealthAndMetricsTest extends TestCase
{
    use BuildsShop, RefreshDatabase;

    public function test_health_reports_ok_when_dependencies_work(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok')
            ->assertJsonPath('checks.outbox.pending', 0);
    }

    public function test_health_needs_no_authentication(): void
    {
        $this->getJson('/api/v1/health')->assertOk();
    }

    public function test_a_parked_outbox_event_degrades_health_but_keeps_serving(): void
    {
        OutboxEvent::create(['type' => 'x', 'payload' => [], 'available_at' => now(), 'failed_at' => now(), 'attempts' => 8]);

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.outbox.parked', 1);
    }

    public function test_metrics_expose_business_gauges_and_request_counters(): void
    {
        [, $item] = $this->makeShop();
        $customer = User::factory()->create();
        $this->placeOrder($customer, $item)->assertCreated();
        $this->getJson('/api/v1/restaurants')->assertOk();

        $body = $this->get('/api/v1/metrics')->assertOk()->getContent();

        $this->assertStringContainsString('zwiggy_orders{status="PLACED"} 1', $body);
        $this->assertStringContainsString('zwiggy_orders{status="DELIVERED"} 0', $body);
        $this->assertStringContainsString('zwiggy_outbox_pending 0', $body);
        $this->assertMatchesRegularExpression('/zwiggy_http_requests_total\{status_class="2xx"\} [1-9]/', $body);
        $this->assertMatchesRegularExpression('/zwiggy_http_request_duration_seconds_bucket\{le="\+Inf"\} [1-9]/', $body);
        $this->assertStringContainsString('# TYPE zwiggy_http_request_duration_seconds histogram', $body);
    }

    public function test_scraping_metrics_does_not_count_itself(): void
    {
        $this->get('/api/v1/metrics')->assertOk();
        $body = $this->get('/api/v1/metrics')->assertOk()->getContent();

        $this->assertStringContainsString('zwiggy_http_requests_total{status_class="2xx"} 0', $body);
    }

    public function test_a_configured_token_is_required_to_scrape(): void
    {
        config(['zwiggy.metrics.token' => 's3cret']);

        $this->getJson('/api/v1/metrics')->assertStatus(401);
        $this->getJson('/api/v1/metrics', ['Authorization' => 'Bearer wrong'])->assertStatus(401);
        $this->get('/api/v1/metrics', ['Authorization' => 'Bearer s3cret'])->assertOk();
    }

    public function test_metrics_are_hidden_in_production_without_a_token(): void
    {
        $this->app['env'] = 'production';

        $this->getJson('/api/v1/metrics')->assertNotFound();
    }
}
