<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/summary for the JSP-IT Business Suite dashboard (integration contract 1). */
class SuiteSummaryTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    private function summary(?string $token, ?string $language = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        if ($language !== null) {
            $headers['Accept-Language'] = $language;
        }

        return $this->get('/api/suite/summary', $headers);
    }

    /** @return array<string, array{id: string, label: string, value: int, tone: string, url: string}> */
    private function items(TestResponse $response): array
    {
        return collect($response->json('items'))->keyBy('id')->all();
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->summary('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $admin = $this->provider->person('sub-admin', 'admin@example.com', 'admin');

        $this->summary(null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')->assertHeader('Cache-Control', 'no-store, private');
        $invalid = [
            'garbage' => 'not.a.token',
            'unknown key' => $this->provider->signWithUnknownKey($admin),
            'bad signature' => $this->provider->signWithWrongKey($admin),
            'wrong issuer' => $this->provider->sign(['iss' => 'https://elsewhere.example.test/realms/suite'] + $admin),
            'wrong audience' => $this->provider->sign(['aud' => ['suite-portal', 'another-app']] + $admin),
            'expired' => $this->provider->sign(['exp' => now()->getTimestamp() - 120] + $admin),
            'no subject' => $this->provider->sign(['sub' => ''] + $admin),
        ];
        foreach ($invalid as $name => $token) {
            $response = $this->summary($token);
            $this->assertSame(401, $response->status(), $name);
            $response->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
        }
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_person_without_a_role_or_a_deactivated_user_gets_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $this->summary($this->provider->sign($this->provider->person('sub-x', 'x@example.com', 'supervisor')))->assertForbidden();

        $this->viewer(['email' => 'gone@example.com', 'is_active' => false]);
        $this->summary($this->provider->sign($this->provider->person('sub-gone', 'gone@example.com', 'viewer')))->assertForbidden();

        $this->editor(['email' => 'unverified@example.com']);
        $claims = $this->provider->person('sub-u', 'unverified@example.com', 'editor');
        $claims['email_verified'] = false;
        $this->summary($this->provider->sign($claims))->assertForbidden();
    }

    public function test_the_summary_has_translated_items_that_link_to_the_pages(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        Contract::factory()->automatic('2026-06-05', 12, 3)->create(['title' => 'Missed notice']); // Notice deadline 2026-03-05.
        Contract::factory()->automatic('2026-06-30', 12, 3)->create(['title' => 'Notice soon']); // Notice deadline 2026-03-30.
        Contract::factory()->fixedUntil('2026-03-20')->create(['title' => 'Ends soon']);
        Contract::factory()->fixedUntil('2026-09-01')->create(['title' => 'Ends later']);
        Contract::factory()->fixedUntil('2026-03-15')->create(['title' => 'Ended', 'status' => 'ended']);

        // The suite dashboard's token has several audiences.
        $claims = $this->provider->person('sub-admin', 'admin@example.com', 'admin');
        $claims['aud'] = ['suite-portal', self::CLIENT_ID, 'another-app'];
        $token = $this->provider->sign($claims);

        $response = $this->summary($token, 'fi')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([], $response->headers->getCookies(), 'The endpoint is stateless.');
        $response->assertJsonPath('contract', 1)->assertJsonPath('app', self::CLIENT_ID);
        $items = $this->items($response);
        $this->assertSame(['overdue', 'notice_due', 'due_soon', 'active_contracts'], array_keys($items));
        $this->assertSame(['Myöhässä olevat määräajat', 1, 'danger'], [$items['overdue']['label'], $items['overdue']['value'], $items['overdue']['tone']]);
        $this->assertSame([1, 'warning'], [$items['notice_due']['value'], $items['notice_due']['tone']]);
        $this->assertSame(2, $items['due_soon']['value']);
        $this->assertSame([4, 'neutral'], [$items['active_contracts']['value'], $items['active_contracts']['tone']]);
        $this->assertSame(FakeOidcProvider::BASE_URL.'/deadlines?range=30&type=notice', $items['notice_due']['url']);
        $this->assertSame(FakeOidcProvider::BASE_URL.'/contracts', $items['active_contracts']['url']);
        foreach ($items as $item) {
            $path = (string) parse_url($item['url'], PHP_URL_PATH);
            $this->assertStringStartsWith(FakeOidcProvider::BASE_URL.'/', $item['url']);
            $this->assertTrue(Route::getRoutes()->match(request()->create($path))->named('deadlines', 'contracts.index'), $item['url']);
        }

        $english = $this->items($this->summary($token, 'en-GB,en;q=0.8')->assertOk());
        $this->assertSame('Overdue deadlines', $english['overdue']['label']);
        $this->assertSame('Notice periods ending within 30 days', $english['notice_due']['label']);

        // Other languages get the application's default language.
        $this->assertSame('Myöhässä olevat määräajat', $this->items($this->summary($token, 'de-DE,de;q=0.9'))['overdue']['label']);

        // The person was created at the first call, with the role from the token.
        $this->assertSame(UserRole::Admin, User::query()->where('oidc_subject', 'sub-admin')->sole()->role);
    }

    public function test_warning_and_danger_are_used_only_for_non_zero_values(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $items = $this->items($this->summary($this->provider->sign($this->provider->person('sub-v', 'v@example.com', 'viewer')))->assertOk());

        foreach ($items as $item) {
            $this->assertSame(0, $item['value']);
            $this->assertSame('neutral', $item['tone']);
        }
    }

    public function test_the_numbers_respect_the_persons_permissions(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $owner = $this->editor(['email' => 'owner@example.com']);
        Contract::factory()->fixedUntil('2026-03-20')->create(['title' => 'Public']);
        Contract::factory()->confidential()->fixedUntil('2026-03-01')->create(['title' => 'Secret', 'owner_id' => $owner->id, 'created_by' => $owner->id]);

        $admin = $this->items($this->summary($this->provider->sign($this->provider->person('sub-a', 'admin@example.com', 'admin')))->assertOk());
        $viewer = $this->items($this->summary($this->provider->sign($this->provider->person('sub-v', 'viewer@example.com', 'viewer')))->assertOk());

        $this->assertSame([1, 1, 2], [$admin['overdue']['value'], $admin['due_soon']['value'], $admin['active_contracts']['value']]);
        $this->assertSame([0, 1, 1], [$viewer['overdue']['value'], $viewer['due_soon']['value'], $viewer['active_contracts']['value']]);
        $this->assertSame('neutral', $viewer['overdue']['tone']);

        // The owner sees their confidential contract, as on the dashboard.
        $owner->forceFill(['oidc_subject' => 'sub-o'])->save();
        $mine = $this->items($this->summary($this->provider->sign($this->provider->person('sub-o', 'owner@example.com', 'editor')))->assertOk());
        $this->assertSame(1, $mine['overdue']['value']);
        $this->actingAs($owner->refresh())->get(route('dashboard'))->assertOk()->assertSee('Secret');
    }
}
