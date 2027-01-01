<?php

namespace Tests\Feature;

use App\Enums\DeadlineType;
use App\Mail\DeadlineReminder;
use App\Mail\TestMail;
use App\Models\Contract;
use App\Models\DeadlineTask;
use App\Models\Partner;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\TrackedDocument;
use App\Models\User;
use App\Oidc\SessionTokens;
use App\Oidc\Settings;
use App\Support\OutboundRefused;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Tests\Support\SilentServer;
use Tests\TestCase;

/**
 * Isolated mode (ISOLATED_MODE=true) with every outbound setting also given: all of them lead to a local server that
 * must never hear anything.
 */
class IsolatedModeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct horse battery';

    private const SUITE_ENDPOINTS = [
        'GET' => ['summary', 'feed', 'agenda', 'notifications', 'demo', 'export', 'import', 'directory', 'customer-records', 'cashflow'],
        'POST' => ['demo', 'import', 'contract-drafts'],
        'PUT' => ['demo/links'],
        'DELETE' => ['demo'],
    ];

    private SilentServer $server;

    private mixed $mode = 'true';

    /** Starts the application with the settings, as if they came from the environment. */
    public function createApplication(): Application
    {
        $this->server ??= new SilentServer;
        $app = require Application::inferBasePath().'/bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $app['config']->set([
                'isolated.mode' => $this->mode,
                'app.url' => 'https://contracts.example.test',
                'oidc.issuer' => $this->server->url('/realms/suite'),
                'oidc.client_id' => 'contract-reminder',
                'oidc.client_secret' => 'a secret value',
                'oidc.provider_name' => 'JSP-IT Business Suite',
                'oidc.local_login' => false,
                'oidc.suite_url' => $this->server->url(),
                'oidc.suite_internal_url' => $this->server->url(),
                'oidc.directory_url' => $this->server->url().','.$this->server->url('/second'),
                'oidc.task_urls' => $this->server->url(),
                'oidc.documents_url' => $this->server->url(),
                'oidc.invoices_url' => $this->server->url(),
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => '127.0.0.1',
                'mail.mailers.smtp.port' => $this->server->port,
                'mail.mailers.smtp.password' => 'a mail password',
                'logging.channels.slack.url' => $this->server->url('/slack'),
                'logging.channels.papertrail.handler_with.host' => '127.0.0.1',
                'logging.channels.papertrail.handler_with.port' => $this->server->port,
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function restart(mixed $mode): void
    {
        $this->mode = $mode;
        $this->refreshApplication();
    }

    /** A person's session that started with single sign-on before the mode was turned on. */
    private function withTokens(User $user): self
    {
        return $this->withSession([SessionTokens::SESSION_KEY => ['user' => $user->id, 'access' => 'access', 'refresh' => 'refresh', 'expires' => now()->addHour()->getTimestamp()]]);
    }

    private function sentRecords(User $owner): Contract
    {
        $contract = Contract::factory()->fixedUntil(today()->addDays(30)->toDateString())->create(['owner_id' => $owner->id]);
        (new DeadlineTask)->forceFill([
            'contract_id' => $contract->id, 'deadline_type' => DeadlineType::Expiry, 'deadline_on' => today()->addDays(30),
            'app' => 'business-checklists', 'app_name' => 'Business Checklists', 'task_id' => 'checklist:1', 'task_title' => 'Check the end',
            'task_url' => 'https://checklists.example.test/1', 'task_status' => 'open', 'sent_at' => now()->subDay(), 'demo' => false,
        ])->save();
        (new TrackedDocument)->forceFill([
            'contract_id' => $contract->id, 'app' => 'document-expiry-tracker', 'document_id' => 'document:1', 'title' => 'Insurance certificate',
            'url' => 'https://documents.example.test/1', 'status' => 'valid', 'added_at' => now()->subDay(), 'demo' => false,
        ])->save();

        return $contract;
    }

    public function test_the_application_starts_and_people_sign_in_with_a_password(): void
    {
        $this->admin(['email' => 'admin@example.com', 'password' => self::PASSWORD]);

        $this->get(route('login'))->assertOk()->assertSee('name="password"', false)
            ->assertDontSee(route('oidc.login'))->assertDontSee('Business Suite')->assertDontSee($this->server->url());
        $this->post(route('login'), ['email' => 'admin@example.com', 'password' => self::PASSWORD])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->get('/auth/oidc/login')->assertNotFound();
        $this->get('/auth/oidc/callback?state=x&code=y')->assertNotFound();
        $this->assertFalse($this->server->wasContacted());
    }

    public function test_features_that_connect_out_are_hidden_and_never_call(): void
    {
        $admin = $this->admin();
        $contract = $this->sentRecords($admin);
        $this->actingAs($admin)->withTokens($admin);

        // The records that link to other apps keep their links; their status is not asked.
        $this->get(route('contracts.show', $contract))->assertOk()
            ->assertSee('https://checklists.example.test/1')->assertSee('https://documents.example.test/1')
            ->assertDontSee('data-add-document', false)->assertDontSee('#send-task')
            ->assertDontSee($this->server->url());
        $this->get(route('contracts.show', ['contract' => $contract, 'document' => 'add']))->assertOk()->assertDontSee('id="add-document"', false);
        $this->assertNull(DeadlineTask::query()->sole()->status_checked_at);
        $this->assertNull(TrackedDocument::query()->sole()->status_checked_at);
        $this->post(route('contracts.tasks.store', $contract), [])->assertNotFound();
        $this->post(route('contracts.tracked-documents.store', $contract), [])->assertNotFound();
        $this->get(route('partners.create', ['lookup' => 'x']))->assertOk()->assertDontSee('data-directory-lookup', false);
        $partner = Partner::factory()->create(['name' => 'Copied Oy']);
        $partner->forceFill(['source_app' => 'customer-management', 'source_id' => 'customer:12', 'source_title' => 'Copied Oy', 'source_url' => 'https://customers.example.test/customers/12'])->save();
        $this->get(route('partners.show', $partner))->assertOk()->assertSee('https://customers.example.test/customers/12')->assertDontSee('data-partner-current', false);
        $this->get(route('partners.edit', ['partner' => $partner, 'current' => 1]))->assertOk()->assertDontSee('data-partner-current', false);
        $this->get(route('partners.link', ['partner' => $partner, 'lookup' => 'x']))->assertNotFound();
        $this->put(route('partners.link.store', $partner), ['lookup' => 'x', 'from' => 'customer-management', 'pick' => 'customer:1'])->assertNotFound();
        $this->delete(route('partners.link.destroy', $partner))->assertRedirect(route('partners.show', $partner));
        $this->get(route('suite-bar'))->assertNoContent();
        $this->post(route('suite-bar.dismiss', 1))->assertNoContent();
        foreach (['en', 'fi'] as $language) {
            $this->post(route('locale', $language))->assertRedirect();
            $this->assertSame($language, auth()->user()->fresh()->locale);
        }
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertFalse($this->server->wasContacted());
    }

    public function test_the_gate_refuses_every_request_before_it_connects(): void
    {
        foreach (['get', 'post', 'delete'] as $method) {
            try {
                Http::timeout(1)->{$method}($this->server->url());
                $this->fail('The request was made.');
            } catch (OutboundRefused) {
                // As expected.
            }
        }
        $responses = Http::pool(fn (Pool $pool) => [$pool->as('one')->timeout(1)->get($this->server->url())]);
        $this->assertInstanceOf(OutboundRefused::class, $responses['one']);

        $this->assertFalse($this->server->wasContacted());
    }

    public function test_no_mailer_sends_or_logs(): void
    {
        Event::fake([MessageLogged::class]);
        foreach ([...array_keys((array) config('mail.mailers'))] as $mailer) {
            try {
                Mail::mailer($mailer)->to('someone@example.com')->send(new TestMail);
                $this->fail("The mailer {$mailer} sent.");
            } catch (OutboundRefused) {
                // As expected.
            }
        }
        // A mailer whose address is a URL is made by another way.
        $this->expectException(OutboundRefused::class);
        try {
            config(['mail.mailers.other' => ['url' => 'smtp://127.0.0.1:'.$this->server->port]]);
            Mail::mailer('other')->to('someone@example.com')->send(new TestMail);
        } finally {
            Event::assertNotDispatched(MessageLogged::class);
            $this->assertFalse($this->server->wasContacted());
        }
    }

    public function test_the_log_stays_on_this_computer(): void
    {
        foreach (['slack', 'papertrail'] as $channel) {
            $this->assertSame(['stream' => 'php://stderr'], config("logging.channels.{$channel}.handler_with"));
            $this->assertStringNotContainsString((string) $this->server->port, (string) json_encode(config("logging.channels.{$channel}")));
        }
        $this->assertSame('single', config('logging.channels.single.driver'));
    }

    public function test_reminders_are_not_sent_or_queued_and_do_not_come_later(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(7, 0));
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        Contract::factory()->fixedUntil(today()->addDays(30)->toDateString())->create(['owner_id' => $owner->id]);

        $this->artisan('reminders:send')->expectsOutputToContain('Isolated mode: no reminders are sent.')->assertSuccessful();

        $this->assertSame(0, ReminderDelivery::query()->count());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertNotNull(Setting::current()->last_reminder_run_at);
        $this->assertFalse($this->server->wasContacted());

        // Turned off again: the reminder of the isolated day stays unsent, and the next one goes as usual.
        config(['isolated.mode' => false]);
        Mail::fake();
        $this->travelTo(now()->addDays(3));
        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertNothingSent();
        $this->travelTo(now()->addDays(13));
        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertSent(DeadlineReminder::class, 1);
        $this->assertSame(14, ReminderDelivery::query()->sole()->offset_days);
    }

    public function test_the_test_email_is_off_with_the_reason(): void
    {
        $this->actingAs($this->admin(['locale' => 'en']));

        $this->get(route('settings'))->assertOk()->assertSee('Isolated mode is on: the app sends no email')
            ->assertDontSee(route('settings.test-email'));
        $this->post(route('settings.test-email'))->assertRedirect()->assertSessionHas('error');
        $this->assertFalse($this->server->wasContacted());
    }

    public function test_the_suite_endpoints_are_not_there(): void
    {
        foreach (self::SUITE_ENDPOINTS as $method => $paths) {
            foreach ($paths as $path) {
                $this->json($method, '/api/suite/'.$path, [], ['Authorization' => 'Bearer a.b.c'])->assertNotFound();
            }
        }
        $this->assertFalse($this->server->wasContacted());
    }

    public function test_the_notice_and_the_badge_are_shown_in_both_languages(): void
    {
        foreach (['fi' => ['Eristetty tila: sovellus ei ota yhteyksiä ulospäin.', '>Eristetty<'], 'en' => ['Isolated mode: this app makes no outbound connections.', '>Isolated<']] as $locale => [$notice, $badge]) {
            $this->actingAs($this->admin(['locale' => $locale]));
            $this->get(route('settings'))->assertOk()->assertSee($notice)->assertSee($badge, false)
                ->assertSee('OIDC_ISSUER')->assertDontSee('a secret value')->assertDontSee('a mail password');
            $this->get(route('contracts.index'))->assertOk()->assertSee($badge, false);
        }
        // Only administrators see the badge.
        $this->actingAs($this->editor())->get(route('dashboard'))->assertOk()->assertDontSee('data-isolated-badge', false);
    }

    public function test_the_ignored_settings_are_logged_by_name_at_start(): void
    {
        Event::fake([MessageLogged::class]);

        $this->artisan('isolated:report')->assertSuccessful();

        Event::assertDispatchedTimes(MessageLogged::class, 1);
        Event::assertDispatched(MessageLogged::class, function (MessageLogged $log): bool {
            $this->assertSame([
                'AUTH_LOCAL_LOGIN', 'LOG_SLACK_WEBHOOK_URL', 'MAIL_HOST', 'MAIL_MAILER', 'MAIL_PASSWORD', 'OIDC_CLIENT_SECRET', 'OIDC_ISSUER',
                'OIDC_PROVIDER_NAME', 'PAPERTRAIL_URL', 'SUITE_DIRECTORY_URL', 'SUITE_DOCUMENTS_URL', 'SUITE_INTERNAL_URL', 'SUITE_INVOICE_DRAFT_URL',
                'SUITE_TASK_URLS', 'SUITE_URL',
            ], $log->context['ignored']);

            return $log->level === 'info' && ! str_contains($log->message.json_encode($log->context), 'secret value');
        });
    }

    public function test_an_administrator_without_a_password_gets_one_with_the_code_from_the_log(): void
    {
        $admin = $this->admin(['email' => 'boss@example.com', 'password' => null, 'oidc_subject' => 'sub-1']);
        $this->editor(['email' => 'editor@example.com', 'password' => self::PASSWORD]);
        $code = null;
        Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$code): void {
            $code = $log->context['code'] ?? $code;
        });
        $form = ['name' => 'The Boss', 'email' => 'boss@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        // Others can sign in as usual, and the sign-in page tells about the setup.
        $this->get(route('login'))->assertOk()->assertSee(route('setup'))->assertSee('name="password"', false);
        $this->post(route('setup'), $form + ['code' => ''])->assertSessionHasErrors('code');
        $this->get(route('setup'))->assertOk()->assertSee('name="code"', false)->assertDontSee('name="organization_name"', false);
        $this->assertIsString($code);
        $this->assertStringNotContainsString($code, (string) json_encode(Cache::get('setup-code')));
        $first = $code;
        $this->get(route('setup'))->assertOk()->assertDontSee($first);
        $this->assertSame($first, $code, 'One code an hour.');
        $this->post(route('setup'), $form + ['code' => 'wrong'])->assertSessionHasErrors('code');
        $this->post(route('setup'), $form)->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('setup'), $form + ['code' => $first])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($admin->refresh());
        $this->assertTrue($admin->hasPassword());
        $this->assertSame(2, User::query()->count());
        // Closed again.
        $this->post(route('logout'));
        $this->get(route('setup'))->assertRedirect(route('login'));
        $this->post(route('setup'), ['email' => 'other@example.com', 'code' => $first] + $form)->assertRedirect(route('login'));
        $this->assertSame(2, User::query()->count());
    }

    public function test_an_example_person_never_becomes_the_administrator(): void
    {
        User::factory()->create(['email' => 'maija.virtanen@demo.invalid', 'password' => null])->forceFill(['demo' => true])->save();
        Cache::put('setup-code', hash('sha256', 'known'), 60);

        $this->post(route('setup'), ['name' => 'X', 'email' => 'maija.virtanen@demo.invalid', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'code' => 'known'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_first_administrator_needs_no_code(): void
    {
        $this->get(route('login'))->assertRedirect(route('setup'));
        $this->get(route('setup'))->assertOk()->assertDontSee('name="code"', false);
        $this->post(route('setup'), ['name' => 'Ada', 'email' => 'ada@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertRedirect(route('dashboard'));
    }

    public function test_an_administrator_gives_a_password_to_a_person_from_single_sign_on(): void
    {
        $this->actingAs($this->admin());
        $person = $this->editor(['password' => null, 'oidc_subject' => 'sub-2']);

        $this->get(route('users.edit', $person))->assertOk()->assertSee('name="password"', false);
        $this->put(route('users.update', $person), ['name' => $person->name, 'email' => $person->email, 'role' => 'editor', 'locale' => 'fi', 'is_active' => '1', 'password' => self::PASSWORD])
            ->assertRedirect(route('users.index'));
        $this->assertTrue($person->refresh()->hasPassword());
    }

    #[DataProvider('invalidValues')]
    public function test_an_invalid_value_stops_the_start(string $value): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ISOLATED_MODE must be true or false.');
        $this->restart($value);
    }

    /** @return array<string, array{string}> */
    public static function invalidValues(): array
    {
        return ['a typing error' => ['ture'], 'on' => ['on'], 'a number' => ['2']];
    }

    public function test_without_the_mode_the_connections_are_made_as_before(): void
    {
        foreach ([null, false, 'false', ''] as $mode) {
            $this->restart($mode);
            $this->assertTrue(Settings::enabled());
            $this->assertFalse(Settings::localLogin());
            $this->assertTrue(Settings::suiteBarEnabled() && Settings::directoryEnabled() && Settings::tasksEnabled() && Settings::documentsEnabled());
            $this->assertSame('slack', config('logging.channels.slack.driver'));
        }
        // The test server does notice a connection.
        try {
            Http::timeout(1)->get($this->server->url());
        } catch (ConnectionException $e) {
            $this->assertNotInstanceOf(OutboundRefused::class, $e);
        }
        $this->assertTrue($this->server->wasContacted());
    }

    /** The gate covers the Http client and the mailers, so the application must not have another way out. */
    public function test_the_code_has_no_other_way_out(): void
    {
        $ways = '/\b(curl_init|curl_exec|fsockopen|pfsockopen|stream_socket_client|dns_get_record|mail)\s*\(|new\s+\\\\?(GuzzleHttp\\\\)?Client\b|(file_get_contents|fopen|copy)\s*\(\s*[\'"]https?:/';
        foreach (Finder::create()->files()->in([app_path(), base_path('routes'), base_path('bootstrap')])->name('*.php') as $file) {
            $this->assertDoesNotMatchRegularExpression($ways, $file->getContents(), $file->getRelativePathname());
        }
    }
}
