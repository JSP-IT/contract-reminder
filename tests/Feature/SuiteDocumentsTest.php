<?php

namespace Tests\Feature;

use App\Documents\SuiteDocuments;
use App\Models\Contract;
use App\Models\Partner;
use App\Models\TrackedDocument;
use App\Models\User;
use App\Oidc\SessionTokens;
use App\Oidc\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/**
 * "Add a document": a document that a contract requires added to the suite app that tracks documents' expiry
 * (SUITE_DOCUMENTS_URL), normally Document Expiry Tracker, through its document endpoints, and its expiry status shown
 * back on the contract.
 */
class SuiteDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private const DOCUMENTS = 'https://documents.example.test';

    private const KEY = 'abcdefghij0123456789';

    private FakeOidcProvider $provider;

    /** @var list<array{kind: string, request: Request}> */
    private array $requests = [];

    /** @var array<string, array{0: int, 1: mixed}|null> What the app answers, by kind; null for a connection failure. */
    private array $answers = [];

    /** @var array<string, array<string, mixed>> The documents in the other app, by id. */
    private array $documents = [];

    private int $nextId = 57;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    private function install(bool $documents = true): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        config(['oidc.documents_url' => $documents ? self::DOCUMENTS : '']);
        $this->answers = [
            'targets' => [200, ['contract' => 1, 'app' => 'document-expiry-tracker', 'name' => 'Document Expiry Tracker', 'targets' => [
                ['id' => 'category:3', 'title' => 'Insurance', 'detail' => '90, 30 days before expiry'],
                ['id' => 'none', 'title' => 'No category', 'detail' => '30 days before expiry'],
            ]]],
            'create' => [201, fn (Request $r) => ['contract' => 1, 'app' => 'document-expiry-tracker', 'document' => $this->created($r)]],
            'status' => [200, fn (Request $r) => $this->statusAnswer($r)],
        ];
        $this->provider->others = function (Request $request) {
            if (! str_starts_with($request->url(), self::DOCUMENTS.'/')) {
                return null;
            }
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $kind = match (true) {
                $path === SuiteDocuments::TARGETS_PATH => 'targets',
                $path === SuiteDocuments::DOCUMENTS_PATH && $request->method() === 'POST' => 'create',
                $path === SuiteDocuments::DOCUMENTS_PATH => 'status',
                default => 'other',
            };
            $this->requests[] = ['kind' => $kind, 'request' => $request];
            $answer = $this->answers[$kind] ?? null;
            if ($answer === null) {
                return Http::failedConnection();
            }
            [$status, $body] = $answer;

            return Http::response($body instanceof \Closure ? $body($request) : $body, $status);
        };
    }

    /**
     * The document the other app makes: the same Idempotency-Key gives the same document.
     *
     * @return array<string, mixed>
     */
    private function created(Request $request): array
    {
        $key = $request->header('Idempotency-Key')[0] ?? '';
        foreach ($this->documents as $document) {
            if ($document['key'] === $key) {
                return array_diff_key($document, ['key' => true]);
            }
        }
        $id = (string) $this->nextId++;
        $this->documents[$id] = [
            'id' => $id, 'title' => $request['title'], 'category' => 'Insurance', 'identifier' => $request['identifier'], 'owner' => $request['owner'],
            'expiryDate' => $request['expiryDate'], 'status' => 'valid', 'renewedOn' => null, 'responsible' => $request['responsible'],
            'url' => self::DOCUMENTS.'/documents/'.$id, 'key' => $key,
        ];

        return array_diff_key($this->documents[$id], ['key' => true]);
    }

    /** @return array<string, mixed> */
    private function statusAnswer(Request $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $documents = [];
        foreach (explode(',', (string) ($query['ids'] ?? '')) as $id) {
            if (isset($this->documents[$id])) {
                $documents[] = array_diff_key($this->documents[$id], ['key' => true]);
            }
        }

        return ['contract' => 1, 'app' => 'document-expiry-tracker', 'documents' => $documents];
    }

    /** @return list<Request> */
    private function sent(string $kind): array
    {
        return array_values(array_map(fn (array $r) => $r['request'], array_filter($this->requests, fn (array $r) => $r['kind'] === $kind)));
    }

    /** A person signed in with single sign-on, with their tokens in the session. */
    private function signedIn(User $user): static
    {
        return $this->actingAs($user)->withSession([SessionTokens::SESSION_KEY => [
            'user' => $user->id, 'access' => 'access-1', 'refresh' => 'refresh-1', 'expires' => now()->getTimestamp() + 300,
        ]]);
    }

    private function lease(array $attributes = []): Contract
    {
        $owner = User::factory()->create(['name' => 'Olli Owner', 'email' => 'olli.owner'.(Contract::query()->count() ?: '').'@example.com']);

        return Contract::factory()->automatic('2026-12-31', 12, 3)->create($attributes + [
            'title' => 'Office lease', 'start_date' => '2024-01-01', 'owner_id' => $owner->id,
        ]);
    }

    /** @param array<string, string> $fields */
    private function add(Contract $contract, array $fields = []): TestResponse
    {
        return $this->post(route('contracts.tracked-documents.store', $contract), $fields + [
            'target' => 'category:3', 'title' => 'Liability insurance certificate', 'identifier' => 'POL-772001',
            'owner' => 'Example Properties Ltd', 'expiry_date' => '2027-03-31', 'key' => self::KEY,
        ]);
    }

    public function test_without_the_setting_or_single_sign_on_there_is_nothing_to_add(): void
    {
        $this->install(documents: false);
        $editor = $this->editor();
        $lease = $this->lease();

        $this->signedIn($editor)->get(route('contracts.show', ['contract' => $lease, 'document' => 'add']))->assertOk()
            ->assertDontSee('data-tracked-documents', false)->assertDontSee('data-add-document', false);
        $this->add($lease)->assertNotFound();

        // The setting without single sign-on: no person's token to send.
        config(['oidc.documents_url' => self::DOCUMENTS, 'oidc.issuer' => '']);
        $this->assertFalse(Settings::documentsEnabled());
        $this->actingAs($editor)->get(route('contracts.show', $lease))->assertOk()->assertDontSee('data-add-document', false);
        $this->add($lease)->assertNotFound();
        $this->assertSame([], $this->requests);
        $this->assertSame(0, TrackedDocument::query()->count());
    }

    public function test_a_document_is_added_once_and_shown_with_its_status(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en', 'name' => 'Eeva Editor']);
        $lease = $this->lease(['partner_id' => Partner::factory()->create(['name' => 'Example Properties Ltd'])->id]);

        $this->signedIn($editor)->get(route('contracts.show', $lease))->assertOk()
            ->assertSee('data-tracked-documents', false)->assertSee('Add a document to Document Expiry Tracker')
            ->assertDontSee('data-add-document-panel', false);
        $this->assertSame([], $this->requests, 'Nothing is asked before the form is opened.');

        $form = $this->get(route('contracts.show', ['contract' => $lease, 'document' => 'add']))->assertOk();
        $form->assertSee('data-add-document-panel', false)->assertSee('Insurance')->assertSee('value="category:3"', false)
            ->assertSee('value="none"', false)->assertSee('value="Example Properties Ltd"', false)->assertDontSee(__('tracked.confidential', ['app' => 'Document Expiry Tracker']));
        $this->assertMatchesRegularExpression('/name="key" value="[a-z0-9]{20}"/', $form->getContent());
        $targets = $this->sent('targets');
        $this->assertSame(self::DOCUMENTS.'/api/suite/documents/targets', $targets[0]->url());
        $this->assertSame(['Bearer access-1'], $targets[0]->header('Authorization'));
        $this->assertSame(['en'], $targets[0]->header('Accept-Language'));

        $this->followingRedirects()->add($lease)->assertOk()
            ->assertSee('Added to Document Expiry Tracker: Liability insurance certificate.')
            ->assertSee('href="https://documents.example.test/documents/57"', false)
            ->assertSee('data-document-status="valid"', false)->assertSee('Valid')->assertSee('31 Mar 2027')
            ->assertSee('Added to Document Expiry Tracker 10 Mar 2026 by Eeva Editor');

        $create = $this->sent('create');
        $this->assertCount(1, $create);
        $this->assertSame(self::DOCUMENTS.'/api/suite/documents', $create[0]->url());
        $this->assertSame(['contract-reminder:document:'.$lease->id.':'.self::KEY], $create[0]->header('Idempotency-Key'));
        $this->assertSame(['Bearer access-1'], $create[0]->header('Authorization'));
        $this->assertSame([
            'target' => 'category:3', 'title' => 'Liability insurance certificate', 'identifier' => 'POL-772001', 'owner' => 'Example Properties Ltd',
            'expiryDate' => '2027-03-31', 'responsible' => 'olli.owner@example.com',
            'source' => ['app' => 'contract-reminder', 'title' => 'Office lease', 'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$lease->id],
        ], $create[0]->data());

        $document = TrackedDocument::query()->sole();
        $this->assertSame(['document-expiry-tracker', '57', 'valid', '2027-03-31', $editor->id],
            [$document->app, $document->document_id, $document->status, $document->expiry_on?->toDateString(), $document->added_by]);

        // The same form sent again gives the same document.
        $this->travel(2)->hours();
        $this->answers['create'][0] = 200;
        $this->followingRedirects()->add($lease)->assertOk();
        $this->assertSame(1, TrackedDocument::query()->count());
        $this->assertSame('2026-03-10 09:00', TrackedDocument::query()->sole()->added_at->setTimezone(config('app.timezone'))->format('Y-m-d H:i'));

        // A new form is another document; without an expiry date and owner it is sent without them.
        $this->followingRedirects()->add($lease, ['key' => 'zzzzzzzzzz0123456789', 'title' => 'Rental permit', 'target' => 'none', 'expiry_date' => '', 'identifier' => '', 'owner' => ''])->assertOk();
        $this->assertSame(2, TrackedDocument::query()->count());
        $body = $this->sent('create')[2]->data();
        $this->assertSame(['none', 'Rental permit', '', '', null], [$body['target'], $body['title'], $body['identifier'], $body['owner'], $body['expiryDate']]);
    }

    public function test_failures_are_told_and_nothing_is_lost(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);
        $lease = $this->lease();
        $this->signedIn($editor);
        $add = fn (array $fields = []) => $this->followingRedirects()->add($lease, $fields)->assertOk()
            ->assertSee('data-add-document-panel', false);

        $this->answers['create'] = null;
        $add()->assertSee('Document Expiry Tracker is not reachable right now. Try again later; nothing was lost.')
            ->assertSee('value="Liability insurance certificate"', false)->assertSee('value="'.self::KEY.'"', false);
        $this->answers['create'] = [500, ['error' => 'internal']];
        $add()->assertSee('Document Expiry Tracker is not reachable right now.');
        $this->answers['create'] = [401, ['error' => 'invalid_token']];
        $add()->assertSee(__('tracked.sign_in'))->assertSee('/auth/oidc/login?next=', false);
        $this->answers['create'] = [403, ['error' => 'forbidden']];
        $add()->assertSee('You are not allowed to add documents in Document Expiry Tracker.');
        $this->answers['create'] = [404, ['error' => 'not_found', 'message' => 'No such target.']];
        $add()->assertSee('That category no longer exists in Document Expiry Tracker. Choose another one.');
        $this->answers['create'] = [404, ''];
        $add()->assertSee('The installed version of Document Expiry Tracker does not take documents from other apps.');
        $this->answers['create'] = [400, ['error' => 'validation', 'message' => 'Check the fields.', 'issues' => [
            ['path' => 'title', 'message' => "Too long\u{0007}"], ['path' => 'title', 'message' => 'Too long'], ['path' => 'x', 'message' => ['no']],
        ]]];
        $add()->assertSee('Document Expiry Tracker did not accept the details:')->assertSee('<li>Too long</li>', false);
        $this->answers['create'] = [201, ['contract' => 1, 'app' => 'document-expiry-tracker', 'document' => ['id' => 'two words']]];
        $add()->assertSee('Document Expiry Tracker is not reachable right now.');
        $this->assertSame(0, TrackedDocument::query()->count());

        // The form's key was used for other details: the form gets a new key.
        $this->answers['create'] = [422, ['error' => 'idempotency_key_reused', 'message' => 'Used.']];
        $add()->assertSee(__('tracked.errors.reused', ['app' => 'Document Expiry Tracker']))->assertDontSee('value="'.self::KEY.'"', false);

        // What this app checks itself is not sent.
        $creates = count($this->sent('create'));
        $add(['title' => '', 'target' => ''])->assertSee('The document field is required.')->assertSee('The category field is required.');
        $add(['expiry_date' => '31.3.2027'])->assertSee('The expiry date field must match the format Y-m-d.');
        $this->assertCount($creates, $this->sent('create'));

        // A session without tokens (a password sign-in).
        $creates = count($this->sent('create'));
        $this->actingAs($editor)->withSession([SessionTokens::SESSION_KEY => null])->followingRedirects()
            ->add($lease)->assertOk()->assertSee(__('tracked.sign_in'));
        $this->assertCount($creates, $this->sent('create'), 'Nothing is sent without a token.');
        $this->assertSame(0, TrackedDocument::query()->count());
    }

    public function test_the_status_is_asked_at_most_once_a_minute_and_unknown_answers_keep_what_was_known(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);
        $lease = $this->lease();
        $this->signedIn($editor);
        $this->followingRedirects()->add($lease)->assertOk();
        $statusCalls = fn () => count($this->sent('status'));
        $this->assertSame(0, $statusCalls(), 'The answer of adding tells the status.');

        $this->get(route('contracts.show', $lease))->assertOk();
        $this->assertSame(0, $statusCalls(), 'At most once a minute for each document.');

        // Renewed in the other app: a new expiry date and the renewal date.
        $this->travel(61)->seconds();
        $this->documents['57'] = ['status' => 'valid', 'expiryDate' => '2028-03-31', 'renewedOn' => '2026-03-10', 'title' => 'Liability insurance certificate 2027'] + $this->documents['57'];
        $this->get(route('contracts.show', $lease))->assertOk()->assertSee('31 Mar 2028')->assertSee('renewed')->assertSee('Liability insurance certificate 2027');
        $this->assertSame([self::DOCUMENTS.'/api/suite/documents?ids=57'], array_map(fn (Request $r) => $r->url(), $this->sent('status')));
        $this->assertSame(['2028-03-31', '2026-03-10'], [TrackedDocument::query()->sole()->expiry_on?->toDateString(), TrackedDocument::query()->sole()->renewed_on?->toDateString()]);

        // The status endpoint is missing, the app is down, answers something else, or no longer gives the document.
        foreach ([[404, ''], null, [200, ['contract' => 2]], [200, ['contract' => 1, 'app' => 'document-expiry-tracker', 'documents' => []]]] as $answer) {
            $this->travel(61)->seconds();
            $this->answers['status'] = $answer;
            $this->get(route('contracts.show', $lease))->assertOk()->assertSee('data-document-status="valid"', false);
        }
        $this->assertSame(5, $statusCalls());

        // Expiring and archived as the app tells; an expiry date that has passed since is shown as expired.
        $this->answers['status'] = [200, fn (Request $r) => $this->statusAnswer($r)];
        $this->travel(61)->seconds();
        $this->documents['57']['status'] = 'expiring';
        $this->get(route('contracts.show', $lease))->assertOk()->assertSee('data-document-status="expiring"', false)->assertSee('Expires soon');
        $this->travel(61)->seconds();
        $this->documents['57']['status'] = 'archived';
        $this->get(route('contracts.show', $lease))->assertOk()->assertSee('data-document-status="archived"', false);
        TrackedDocument::query()->update(['status' => 'valid', 'expiry_on' => '2026-03-01', 'status_checked_at' => now()]);
        $this->get(route('contracts.show', $lease))->assertOk()->assertSee('data-document-status="expired"', false)->assertSee('Expired');

        // Viewers see the status but never cause a call.
        $calls = count($this->requests);
        $this->travel(61)->seconds();
        $this->signedIn($this->viewer(['locale' => 'en']))->get(route('contracts.show', $lease))->assertOk()
            ->assertSee('Liability insurance certificate')->assertDontSee('data-add-document', false)
            ->assertDontSee(route('contracts.tracked-documents.destroy', [$lease, TrackedDocument::query()->sole()]), false);
        $this->assertCount($calls, $this->requests);
    }

    public function test_viewers_archived_contracts_and_removing(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);
        $lease = $this->lease(['is_confidential' => true, 'created_by' => $editor->id]);
        $this->signedIn($editor)->get(route('contracts.show', ['contract' => $lease, 'document' => 'add']))->assertOk()
            ->assertSee(__('tracked.confidential', ['app' => 'Document Expiry Tracker']));
        $this->followingRedirects()->add($lease)->assertOk();
        $document = TrackedDocument::query()->sole();

        $viewer = $this->viewer();
        $this->signedIn($viewer)->add($lease)->assertForbidden();
        $this->delete(route('contracts.tracked-documents.destroy', [$lease, $document]))->assertForbidden();

        // Another contract's document cannot be removed through this one.
        $other = $this->lease(['title' => 'Cleaning']);
        $this->signedIn($editor)->delete(route('contracts.tracked-documents.destroy', [$other, $document]))->assertNotFound();

        $this->followingRedirects()->delete(route('contracts.tracked-documents.destroy', [$lease, $document]))->assertOk()
            ->assertSee('The document was removed from this contract. It stays in Document Expiry Tracker.')->assertSee(__('tracked.empty'));
        $this->assertSame(0, TrackedDocument::query()->count());

        $lease->forceFill(['archived_at' => now()])->save();
        $this->get(route('contracts.show', ['contract' => $lease, 'document' => 'add']))->assertOk()
            ->assertDontSee('data-add-document', false)->assertDontSee('data-add-document-panel', false);
        $this->add($lease)->assertForbidden();
    }

    public function test_answers_of_the_other_app_are_checked(): void
    {
        $this->assertNull(SuiteDocuments::parseDocument('x'));
        $this->assertNull(SuiteDocuments::parseDocument(['contract' => 1, 'app' => 'Document Expiry Tracker', 'document' => ['id' => '1']]));
        $this->assertNull(SuiteDocuments::parseDocument(['contract' => 1, 'app' => 'document-expiry-tracker', 'document' => ['id' => 'a b']]));
        $this->assertSame(
            ['app' => 'document-expiry-tracker', 'id' => '42', 'title' => null, 'url' => null, 'status' => null, 'expiry' => null, 'renewed' => null],
            SuiteDocuments::parseDocument(['contract' => 1, 'app' => 'document-expiry-tracker', 'document' => [
                'id' => 42, 'title' => str_repeat('t', 201), 'url' => 'javascript:alert(1)', 'status' => 'fine', 'expiryDate' => '2027-02-30', 'renewedOn' => '2300-01-01',
            ]]),
        );

        $this->assertNull(SuiteDocuments::parseDocuments(['contract' => 1, 'app' => 'other', 'documents' => []], 'document-expiry-tracker'));
        $documents = SuiteDocuments::parseDocuments(['contract' => 1, 'app' => 'document-expiry-tracker', 'documents' => [
            ['id' => 'a', 'status' => 'expired', 'expiryDate' => '2026-03-01', 'title' => "Line\nbreak"],
            ['id' => 'a', 'status' => 'valid'],
            'not an object',
            ['id' => 'b', 'status' => 'no_expiry', 'url' => 'https://x.example/b'],
        ]], 'document-expiry-tracker');
        $this->assertSame(['a', 'b'], array_keys($documents));
        $this->assertSame(['expired', '2026-03-01', 'Line break'], [$documents['a']['status'], $documents['a']['expiry'], $documents['a']['title']]);
        $this->assertSame('https://x.example/b', $documents['b']['url']);
    }

    public function test_settings_that_cannot_work_are_reported_and_the_key_fits(): void
    {
        config(['oidc.documents_url' => 'http://documents:8080,http://other:8080']);
        $this->assertContains('SUITE_DOCUMENTS_URL takes the address of one app.', Settings::problems());
        config(['oidc.documents_url' => 'documents']);
        $this->assertContains('SUITE_DOCUMENTS_URL must start with https:// or http://.', Settings::problems());
        config(['oidc.documents_url' => 'http://documents:8080']);
        $this->assertSame([], array_filter(Settings::problems(), fn (string $p) => str_contains($p, 'SUITE_DOCUMENTS_URL')));

        $lease = Contract::factory()->create();
        $this->assertSame('contract-reminder:document:'.$lease->id.':'.self::KEY, SuiteDocuments::idempotencyKey($lease, self::KEY));
        config(['oidc.client_id' => str_repeat('a', 40)]);
        $long = SuiteDocuments::idempotencyKey($lease, self::KEY);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_.:-]{1,80}$/', $long);
        $this->assertSame($long, SuiteDocuments::idempotencyKey($lease, self::KEY));
        $this->assertMatchesRegularExpression(SuiteDocuments::FORM_KEY, SuiteDocuments::newFormKey());
    }
}
