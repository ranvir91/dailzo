<?php

namespace Tests\Feature;

use Tests\TestCase;

class LogViewerTest extends TestCase
{
    private function basicAuth(string $user, string $pass): array
    {
        return ['Authorization' => 'Basic '.base64_encode("$user:$pass")];
    }

    public function test_it_rejects_a_request_with_no_credentials(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $this->get('/logs')->assertUnauthorized();
    }

    public function test_it_rejects_wrong_credentials(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $this->withHeaders($this->basicAuth('tester', 'nope'))
            ->get('/logs')
            ->assertUnauthorized();
    }

    public function test_it_stays_locked_when_no_credentials_are_configured(): void
    {
        config(['logging.viewer.username' => null, 'logging.viewer.password' => null]);

        $this->withHeaders($this->basicAuth('', ''))
            ->get('/logs')
            ->assertUnauthorized();
    }

    public function test_correct_credentials_show_the_requested_log_tail(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $path = storage_path('logs/mobile.log');
        file_put_contents($path, "first line\nmobile crash marker\n");

        $this->withHeaders($this->basicAuth('tester', 'secret'))
            ->get('/logs?log=mobile')
            ->assertOk()
            ->assertSee('Mobile app')
            ->assertSee('mobile crash marker');

        @unlink($path);
    }

    public function test_it_defaults_to_the_laravel_log_and_falls_back_on_an_unknown_key(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $this->withHeaders($this->basicAuth('tester', 'secret'))
            ->get('/logs?log=not-a-real-channel')
            ->assertOk()
            ->assertSee('laravel.log');
    }
}
