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

    public function test_it_authorizes_via_redirect_http_authorization_when_the_host_only_exposes_that(): void
    {
        // Some shared-hosting setups (seen on GoDaddy cPanel) only forward
        // the Authorization header as REDIRECT_HTTP_AUTHORIZATION after an
        // internal mod_rewrite redirect, which Symfony's getUser()/
        // getPassword() never reads — this is the fallback for that case.
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $this->withServerVariables([
            'REDIRECT_HTTP_AUTHORIZATION' => 'Basic '.base64_encode('tester:secret'),
        ])->get('/logs')->assertOk();
    }

    public function test_it_authorizes_via_a_doubly_redirected_authorization_header(): void
    {
        // On a domain whose own .htaccess redirects into a subdirectory
        // before Laravel's own .htaccess rewrites to index.php, each
        // internal Apache redirect prepends another REDIRECT_, so the
        // header can arrive as REDIRECT_REDIRECT_HTTP_AUTHORIZATION.
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $this->withServerVariables([
            'REDIRECT_REDIRECT_HTTP_AUTHORIZATION' => 'Basic '.base64_encode('tester:secret'),
        ])->get('/logs')->assertOk();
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

    public function test_entries_are_grouped_by_timestamped_line_and_shown_newest_first(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $path = storage_path('logs/laravel.log');
        file_put_contents($path, implode("\n", [
            '[2026-12-01 10:00:00] local.INFO: first event',
            '[2026-12-01 10:00:05] local.ERROR: second event',
            'Stack trace continuation line for the second event',
        ])."\n");

        $response = $this->withHeaders($this->basicAuth('tester', 'secret'))
            ->get('/logs?log=laravel')
            ->assertOk();

        $response->assertSeeInOrder(['second event', 'Stack trace continuation line for the second event', 'first event']);

        @unlink($path);
    }

    public function test_search_filters_entries_and_highlights_the_match(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $path = storage_path('logs/laravel.log');
        file_put_contents($path, implode("\n", [
            '[2026-12-01 10:00:00] local.INFO: unrelated event',
            '[2026-12-01 10:00:05] local.ERROR: payment gateway timeout',
        ])."\n");

        $this->withHeaders($this->basicAuth('tester', 'secret'))
            ->get('/logs?log=laravel&q=gateway')
            ->assertOk()
            ->assertDontSee('unrelated event')
            ->assertSee('<mark>gateway</mark>', false);

        @unlink($path);
    }

    public function test_level_filter_hides_entries_of_other_levels(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $path = storage_path('logs/laravel.log');
        file_put_contents($path, implode("\n", [
            '[2026-12-01 10:00:00] local.INFO: informational event',
            '[2026-12-01 10:00:05] local.ERROR: broken event',
        ])."\n");

        $this->withHeaders($this->basicAuth('tester', 'secret'))
            ->get('/logs?log=laravel&level=error')
            ->assertOk()
            ->assertDontSee('informational event')
            ->assertSee('broken event');

        @unlink($path);
    }

    public function test_clear_log_empties_the_selected_log_file_without_deleting_it(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $path = storage_path('logs/mobile.log');
        file_put_contents($path, "a big pile of old log lines\n");

        $this->withHeaders($this->basicAuth('tester', 'secret'))
            ->post('/logs/clear', ['log' => 'mobile'])
            ->assertRedirect('/logs?log=mobile');

        $this->assertFileExists($path);
        $this->assertSame('', file_get_contents($path));

        @unlink($path);
    }

    public function test_clear_log_rejects_a_request_with_no_credentials(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $this->post('/logs/clear', ['log' => 'laravel'])->assertUnauthorized();
    }

    public function test_clear_log_falls_back_to_the_laravel_log_on_an_unknown_key(): void
    {
        config(['logging.viewer.username' => 'tester', 'logging.viewer.password' => 'secret']);

        $this->withHeaders($this->basicAuth('tester', 'secret'))
            ->post('/logs/clear', ['log' => 'not-a-real-channel'])
            ->assertRedirect('/logs?log=laravel');
    }
}
