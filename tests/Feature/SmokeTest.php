<?php

namespace Tests\Feature;

use App\Models\Surah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_use_in_memory_sqlite(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_quran_audio_and_zakat_requests_are_intercepted_in_testing(): void
    {
        Surah::create([
            'surah_number' => 1,
            'name_arabic' => 'test',
            'name_english' => 'test',
            'name_transliteration' => 'test',
            'total_verses' => 0,
            'revelation_type' => 'Meccan',
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/quran/surah/1')->assertOk();
        $this->actingAs($user)->get('/zakat')->assertOk();

        $urls = Http::recorded()->map(fn (array $recorded) => $recorded[0]->url())->all();

        $this->assertContains('https://api.quran.com/api/v4/chapter_recitations/7/1', $urls);
        $this->assertContains('https://nisab.tahababa.com/nisab.json', $urls);
        $this->assertContains('https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/usd.json', $urls);
        $this->assertSame([], array_filter($urls, fn (string $url) => str_contains($url, 'quran.foundation')));
    }

    public function test_public_pages_render(): void
    {
        $this->get('/')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
    }

    public function test_health_endpoint_reports_ok_on_sqlite(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJson(['status' => 'ok']);
    }

    public function test_guests_are_redirected_from_protected_pages(): void
    {
        foreach (['/dashboard', '/prayers', '/quran', '/zakat', '/profile', '/leaderboard'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
    }

    public function test_user_can_log_in_and_reach_dashboard(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertRedirect('/login');

        $this->assertGuest();
    }
}
