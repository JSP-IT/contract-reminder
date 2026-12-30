<?php

namespace Tests\Feature;

use App\Enums\NoticeUnit;
use App\Enums\RenewalType;
use App\Enums\ValueDirection;
use App\Models\Category;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\DeadlineTask;
use App\Models\Partner;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\TrackedDocument;
use App\Models\User;
use App\Transfer\SuiteData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/export, GET and POST /api/suite/import: moving to another suite installation (integration contract 1). */
class SuiteTransferTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    /** The tables of the application, in an order in which they can be emptied. */
    private const TABLES = ['contract_deadline_tasks', 'reminder_deliveries', 'contract_documents', 'contracts', 'partners', 'categories', 'sessions', 'users', 'settings'];

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
        Mail::fake();
    }

    private function token(string $role = 'admin', string $subject = 'sub-a', string $email = 'admin@example.com'): string
    {
        return $this->provider->sign($this->provider->person($subject, $email, $role));
    }

    /** @param array<string, mixed>|null $body */
    private function api(string $method, string $path, ?string $token, ?array $body = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->json($method, $path, $body ?? [], $headers);
    }

    /** @return array<string, mixed> */
    private function export(): array
    {
        return $this->api('GET', '/api/suite/export', $this->token())->assertOk()
            ->assertHeader('Content-Type', 'application/json')->assertHeader('Cache-Control', 'no-store, private')->json();
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<array{from: string, to: string}>  $rewrites
     */
    private function import(array $document, array $rewrites = [], string $exportId = '6f1c2a52-6a39-4a4e-9d55-3c1f0f7c8e21'): TestResponse
    {
        return $this->api('POST', '/api/suite/import', $this->token(), ['contract' => 1, 'exportId' => $exportId, 'document' => $document, 'urlRewrites' => $rewrites]);
    }

    /** An installation without any data, as after a fresh start. */
    private function emptyInstallation(): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->delete();
        }
    }

    /**
     * Varied own data of every kind, with references between the records, a deactivated user, personal settings, the
     * settings and a link to another suite app. The fourth contract is a draft made from another suite app, linked to it.
     *
     * @return array{maija: User, contracts: list<Contract>}
     */
    private function fill(): array
    {
        $admin = User::query()->where('email', 'admin@example.com')->sole();
        $maija = User::factory()->create(['name' => 'Maija Virtanen', 'email' => 'Maija.Virtanen@Example.com', 'locale' => 'en', 'email_reminders' => false, 'oidc_subject' => 'sub-m']);
        $former = User::factory()->inactive()->viewer()->create(['name' => 'Former Colleague', 'email' => 'former@example.com', 'locale' => null]);

        $facilities = Category::query()->create(['name' => 'Toimitilat', 'color' => 'rose', 'description' => 'Vuokrat ja siivous']);
        $it = Category::query()->create(['name' => 'IT', 'color' => 'blue']);
        $landlord = Partner::factory()->create([
            'name' => 'Kiinteistö Oy Esimerkki', 'business_id' => '1234567-8', 'contact_person' => 'Pekka Puhakka', 'email' => 'pekka@example.com',
            'phone' => '+358 40 123 4567', 'address' => "Katu 1\n00100 Helsinki", 'website' => 'https://kiinteisto.example.com', 'notes' => '  Avaimet: aula  ',
        ]);
        // Copied from a customer of another suite app.
        $landlord->forceFill(['source_app' => 'quotation-calculator', 'source_id' => 'customer:7', 'source_title' => 'Kiinteistö Oy Esimerkki', 'source_url' => 'https://quotes.old.example/customers?edit=7'])->save();
        $cloud = Partner::factory()->create(['name' => 'Cloud Ltd']);

        $lease = Contract::factory()->automatic('2026-12-31', 12, 3, NoticeUnit::Months)->confidential()->create([
            'title' => 'Toimitilan vuokrasopimus', 'reference' => 'V-2024/7', 'partner_id' => $landlord->id, 'category_id' => $facilities->id,
            'owner_id' => $maija->id, 'created_by' => $admin->id, 'start_date' => '2024-01-01', 'reminder_days' => '90,30',
            'notify_emails' => 'talous@example.com, toimisto@example.com', 'value_amount' => '999999999999.99', 'value_currency' => 'EUR',
            'value_period' => 'monthly', 'value_vat_rate' => '25.5', 'notes' => "Indeksi\n\nkorotus", 'created_at' => '2025-01-02 08:30:00', 'updated_at' => '2025-06-30 23:59:59',
        ]);
        $backup = Contract::factory()->fixedUntil('2026-04-09')->create([
            'title' => 'Cloud backup', 'partner_id' => $cloud->id, 'category_id' => $it->id, 'owner_id' => $former->id, 'created_by' => $former->id,
            'reminder_days' => '', 'notify_emails' => 'it@example.com', 'archived_at' => '2026-02-01 12:00:00',
        ]);
        $cleaning = Contract::factory()->create([
            'title' => 'Siivous', 'renewal_type' => RenewalType::Indefinite, 'end_date' => null, 'notice_period' => 30, 'notice_unit' => NoticeUnit::Days,
            'notice_given_on' => '2026-03-01', 'status' => 'notice_given', 'review_date' => '2026-06-01', 'value_amount' => '0.50', 'value_currency' => 'EUR', 'value_period' => 'one_time',
            'value_direction' => 'income',
        ]);
        // A draft made from a quotation of another suite app, with the link back and the key of the request.
        $draft = Contract::factory()->fixedUntil('2026-06-30')->create([
            'title' => 'Toimiston remontti', 'status' => 'draft', 'partner_id' => $landlord->id, 'owner_id' => $maija->id, 'created_by' => $maija->id,
            'start_date' => '2026-04-01', 'value_amount' => '7460.00', 'value_currency' => 'EUR', 'value_period' => 'one_time',
        ]);
        $draft->forceFill([
            'source_app' => 'quotation-calculator', 'source_id' => 'quote:42', 'source_title' => 'Q-2026-0042 Toimiston remontti', 'source_url' => 'https://quotes.old.example/quotes/42',
            'idempotency_key' => 'quotation-calculator:quote:42:contract', 'idempotency_user_id' => $maija->id, 'idempotency_fingerprint' => str_repeat('ab', 32),
        ])->save();

        $lease->documents()->create(['label' => 'Sopimus', 'location' => 'https://documents.old.example/documents/5']);
        $lease->documents()->create(['label' => 'Liite', 'location' => '\\\\fileserver\\sopimukset\\vuokra.pdf']);
        $backup->documents()->create(['label' => 'Tarjous', 'location' => 'https://documents.old.example.org/x']);
        ReminderDelivery::query()->create([
            'contract_id' => $lease->id, 'user_id' => $maija->id, 'recipient' => 'maija.virtanen@example.com', 'deadline_type' => 'notice', 'deadline_on' => '2026-09-30',
            'offset_days' => 90, 'status' => ReminderDelivery::SENT, 'sent_at' => '2026-07-02 07:00:00',
        ]);
        ReminderDelivery::query()->create([
            'contract_id' => $backup->id, 'user_id' => null, 'recipient' => 'it@example.com', 'deadline_type' => 'expiry', 'deadline_on' => '2026-04-09',
            'offset_days' => 30, 'status' => ReminderDelivery::FAILED, 'attempts' => 3, 'error' => 'Connection refused', 'sent_at' => null,
        ]);
        // The notice deadline of the lease sent as a task to another suite app, done there.
        (new DeadlineTask)->forceFill([
            'contract_id' => $lease->id, 'deadline_type' => 'notice', 'deadline_on' => '2026-09-30', 'app' => 'business-checklists',
            'app_name' => 'Business Checklists', 'task_id' => 'checklist-981', 'task_title' => 'Päätä irtisanomisesta: Toimitilan vuokrasopimus',
            'task_url' => 'https://checklists.old.example/checklists/981', 'task_status' => 'done', 'task_done_at' => '2026-03-09 15:20:00',
            'status_checked_at' => '2026-03-10 08:00:00', 'done_applied' => true, 'sent_by' => $maija->id, 'sent_at' => '2026-03-02 10:00:00',
        ])->save();
        // The insurance certificate the lease requires, added to the suite app that tracks documents' expiry.
        (new TrackedDocument)->forceFill([
            'contract_id' => $lease->id, 'app' => 'document-expiry-tracker', 'document_id' => '57', 'title' => 'Vastuuvakuutustodistus',
            'url' => 'https://documents.old.example/documents/57', 'status' => 'expiring', 'expiry_on' => '2026-04-01', 'renewed_on' => '2025-04-01',
            'status_checked_at' => '2026-03-10 08:00:00', 'idempotency_key' => 'contract-reminder:document:'.$lease->id.':abcdefghij0123456789',
            'added_by' => $maija->id, 'added_at' => '2026-03-02 10:05:00',
        ])->save();
        Setting::current()->forceFill([
            'organization_name' => 'Oikea Yritys Oy', 'default_reminder_days' => '60,14', 'email_reminders_enabled' => false, 'last_reminder_run_at' => '2026-03-10 07:00:00',
        ])->save();

        return ['maija' => $maija, 'contracts' => [$lease, $backup, $cleaning, $draft]];
    }

    /**
     * The document without `exportedAt`, with every user ref replaced by the user's email address, and the users that
     * the import matched reduced to their email address.
     *
     * @param  array<string, mixed>  $document
     * @param  list<string>  $matched
     * @return array<string, mixed>
     */
    private static function canonical(array $document, array $matched): array
    {
        unset($document['exportedAt']);
        $emails = array_column($document['users'], 'email', 'ref');
        foreach (SuiteData::tables() as $table) {
            foreach ($table->fields as $field) {
                if ($field->type !== 'user') {
                    continue;
                }
                foreach ($document['data'][$table->key] as $i => $record) {
                    $document['data'][$table->key][$i][$field->key] = $record[$field->key] === null ? null : $emails[$record[$field->key]];
                }
            }
        }
        $users = array_map(fn (array $u) => in_array($u['email'], $matched, true) ? ['email' => $u['email']] : array_diff_key($u, ['ref' => true]), $document['users']);
        usort($users, fn (array $a, array $b) => $a['email'] <=> $b['email']);
        $document['users'] = $users;

        return $document;
    }

    public function test_the_endpoints_are_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->api('GET', '/api/suite/export', 'anything')->assertNotFound();
        $this->api('GET', '/api/suite/import', 'anything')->assertNotFound();
        $this->api('POST', '/api/suite/import', 'anything', ['document' => []])->assertNotFound();
    }

    public function test_only_administrators_may_export_and_import(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        foreach (['GET /api/suite/export', 'GET /api/suite/import', 'POST /api/suite/import'] as $endpoint) {
            [$method, $path] = explode(' ', $endpoint);
            $this->api($method, $path, null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
            foreach (['viewer', 'editor'] as $role) {
                $this->api($method, $path, $this->token($role, 'sub-'.$role, $role.'@example.com'), ['document' => []])
                    ->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
            }
        }
        $this->assertSame(0, Contract::query()->count());
    }

    public function test_the_round_trip_gives_the_same_document(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        ['contracts' => [$lease]] = $this->fill();
        $first = $this->export();

        $this->assertSame(1, $first['contract']);
        $this->assertSame(self::CLIENT_ID, $first['app']);
        $this->assertSame('contract-reminder-suite-export', $first['format']);
        $this->assertSame(1, $first['formatVersion']);
        $this->assertSame(trim((string) file_get_contents(base_path('VERSION'))), $first['appVersion']);
        $this->assertSame('2026-03-10T07:00:00Z', $first['exportedAt']);
        $this->assertSame(['categories' => 2, 'partners' => 2, 'contracts' => 4, 'contractDocuments' => 3, 'reminderDeliveries' => 2, 'deadlineTasks' => 1, 'trackedDocuments' => 1], $first['counts']);
        $tracked = $first['data']['trackedDocuments'][0];
        $this->assertSame(
            [$lease->id, 'document-expiry-tracker', '57', 'https://documents.old.example/documents/57', 'expiring', '2026-04-01', '2025-04-01', 'contract-reminder:document:'.$lease->id.':abcdefghij0123456789', $first['users'][1]['ref']],
            [$tracked['contractId'], $tracked['app'], $tracked['documentId'], $tracked['url'], $tracked['status'], $tracked['expiryOn'], $tracked['renewedOn'], $tracked['idempotencyKey'], $tracked['addedBy']],
        );
        $this->assertArrayNotHasKey('statusCheckedAt', $tracked, 'When the document was last asked is not exported.');
        $task = $first['data']['deadlineTasks'][0];
        $this->assertSame(
            [$lease->id, 'notice', '2026-09-30', 'business-checklists', 'checklist-981', 'https://checklists.old.example/checklists/981', 'done', '2026-03-09T13:20:00Z', true, $first['users'][1]['ref']],
            [$task['contractId'], $task['deadlineType'], $task['deadlineOn'], $task['app'], $task['taskId'], $task['taskUrl'], $task['taskStatus'], $task['taskDoneAt'], $task['doneApplied'], $task['sentBy']],
        );
        $this->assertArrayNotHasKey('statusCheckedAt', $task, 'When the task was last asked is not exported.');
        $this->assertSame(['admin@example.com', 'maija.virtanen@example.com', 'former@example.com'], array_column($first['users'], 'email'));
        $this->assertSame([true, true, false], array_column($first['users'], 'active'));
        $this->assertSame(['locale' => 'en', 'emailReminders' => false], $first['users'][1]['prefs']);
        $this->assertSame(['organizationName' => 'Oikea Yritys Oy', 'defaultReminderDays' => '60,14', 'emailRemindersEnabled' => false, 'lastReminderRunAt' => '2026-03-10T05:00:00Z'], $first['data']['settings']);
        $exported = $first['data']['contracts'][0];
        $this->assertSame($lease->id, $exported['id']);
        $this->assertSame($first['users'][1]['ref'], $exported['owner']);
        $this->assertSame($first['users'][0]['ref'], $exported['createdBy']);
        $this->assertSame(['999999999999.99', 'EUR', 'monthly', true, '2025-01-02T06:30:00Z', '2025-06-30T20:59:59Z'], [$exported['valueAmount'], $exported['valueCurrency'], $exported['valuePeriod'], $exported['isConfidential'], $exported['createdAt'], $exported['updatedAt']]);
        $this->assertSame(['cost', '25.50'], [$exported['valueDirection'], $exported['valueVatRate']]);
        $this->assertSame(['income', null], [$first['data']['contracts'][2]['valueDirection'], $first['data']['contracts'][2]['valueVatRate']]);
        $this->assertArrayNotHasKey('noticeDeadline', $exported, 'Calculated deadlines are not exported.');
        $this->assertSame('', $first['data']['contracts'][1]['reminderDays']);
        $draft = $first['data']['contracts'][3];
        $this->assertSame(
            ['draft', 'quotation-calculator', 'Q-2026-0042 Toimiston remontti', 'https://quotes.old.example/quotes/42', 'quotation-calculator:quote:42:contract', $first['users'][1]['ref'], str_repeat('ab', 32)],
            [$draft['status'], $draft['sourceApp'], $draft['sourceTitle'], $draft['sourceUrl'], $draft['idempotencyKey'], $draft['idempotencyUser'], $draft['idempotencyFingerprint']],
        );
        $this->assertNull($first['data']['contracts'][0]['sourceApp']);
        $partner = $first['data']['partners'][0];
        $this->assertSame(
            ['Kiinteistö Oy Esimerkki', 'quotation-calculator', 'Kiinteistö Oy Esimerkki', 'https://quotes.old.example/customers?edit=7'],
            [$partner['name'], $partner['sourceApp'], $partner['sourceTitle'], $partner['sourceUrl']],
        );
        $this->assertNull($first['data']['partners'][1]['sourceApp']);
        $this->assertSame(['customer:7', null, 'quote:42'], [$partner['sourceId'], $first['data']['partners'][1]['sourceId'], $draft['sourceId']]);

        // Into an empty installation, which has example data.
        $this->emptyInstallation();
        $this->api('POST', '/api/suite/demo', $this->token())->assertOk();
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()->assertJson(['empty' => true, 'demo' => true, 'blocking' => [], 'importedFrom' => null]);
        $this->import($first)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
            'contract' => 1, 'app' => self::CLIENT_ID, 'imported' => $first['counts'], 'users' => ['matched' => 1, 'created' => 2],
        ]);
        $this->assertSame(0, Contract::query()->where('demo', true)->count(), 'The import removes the example data.');
        $this->assertSame(0, User::query()->where('demo', true)->count());
        Mail::assertNothingSent();

        $second = $this->export();
        $this->assertSame(self::canonical($first, ['admin@example.com']), self::canonical($second, ['admin@example.com']));

        // The calculated deadlines are there again, the people who were not here before have no password or subject,
        // and new records get new ids.
        $this->assertSame('2026-09-30', Contract::query()->findOrFail($lease->id)->notice_deadline?->toDateString());
        $maija = User::query()->where('email', 'maija.virtanen@example.com')->sole();
        $this->assertSame([null, null, 'viewer', 'en', false], [$maija->getRawOriginal('password'), $maija->oidc_subject, $maija->role->value, $maija->locale, $maija->email_reminders]);
        $this->assertFalse(User::query()->where('email', 'former@example.com')->sole()->is_active);
        $this->assertGreaterThan(max(array_column($first['data']['contracts'], 'id')), Contract::factory()->create()->id);
        $this->assertGreaterThan(max(array_column($first['data']['categories'], 'id')), Category::query()->create(['name' => 'Uusi', 'color' => 'green'])->id);
        $this->assertGreaterThan(max(array_column($first['data']['contractDocuments'], 'id')), $lease->documents()->create(['label' => 'Uusi', 'location' => 'x'])->id);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()
            ->assertJson(['empty' => false, 'demo' => false, 'importedFrom' => '6f1c2a52-6a39-4a4e-9d55-3c1f0f7c8e21']);
    }

    public function test_the_export_leaves_out_example_data_and_references_to_it(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('POST', '/api/suite/demo', $this->token())->assertOk();
        $this->assertTrue(Setting::current()->demo);
        $demoUser = User::query()->where('demo', true)->firstOrFail();
        $demoPartner = Partner::query()->where('demo', true)->firstOrFail();
        $demoContract = Contract::query()->where('demo', true)->firstOrFail();
        $real = Contract::factory()->create(['title' => 'Real', 'owner_id' => $demoUser->id, 'created_by' => $demoUser->id, 'partner_id' => $demoPartner->id]);
        $demoContract->documents()->create(['label' => 'Added to a demo contract', 'location' => 'x']);
        ReminderDelivery::query()->create([
            'contract_id' => $real->id, 'user_id' => $demoUser->id, 'recipient' => 'a@example.com', 'deadline_type' => 'expiry', 'deadline_on' => '2026-09-10',
            'offset_days' => 30, 'status' => ReminderDelivery::SENT,
        ]);

        $document = $this->export();

        $this->assertSame(['admin@example.com'], array_column($document['users'], 'email'));
        $this->assertSame(['categories' => 0, 'partners' => 0, 'contracts' => 1, 'contractDocuments' => 0, 'reminderDeliveries' => 1, 'deadlineTasks' => 0, 'trackedDocuments' => 0], $document['counts']);
        $this->assertSame([null, null, null], [$document['data']['contracts'][0]['owner'], $document['data']['contracts'][0]['createdBy'], $document['data']['contracts'][0]['partnerId']]);
        $this->assertNull($document['data']['reminderDeliveries'][0]['user']);
        $this->assertNull($document['data']['settings']['organizationName'], 'The name the example data filled in is not exported.');
        $this->assertStringNotContainsString('demo.invalid', json_encode($document));
        $this->assertSame(['ref', 'email', 'name', 'active', 'prefs'], array_keys($document['users'][0]));
    }

    public function test_an_application_with_its_own_data_refuses_the_import(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()->assertExactJson([
            'contract' => 1, 'app' => self::CLIENT_ID, 'empty' => true, 'blocking' => [], 'demo' => false,
            'accepts' => [['format' => 'contract-reminder-suite-export', 'formatVersions' => [1]]], 'importedFrom' => null,
        ]);
        $this->assertSame('{}', json_encode($this->api('GET', '/api/suite/import', $this->token())->getData()->blocking));
        $document = $this->export();

        // Users and settings do not count.
        User::factory()->create();
        Setting::current()->update(['organization_name' => 'Oy']);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()->assertJsonPath('empty', true);

        Contract::factory()->count(2)->create();
        Partner::factory()->create();
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()->assertJson(['empty' => false, 'blocking' => ['contracts' => 2, 'partners' => 1]]);
        $this->import($document)->assertStatus(409)->assertExactJson(['error' => 'not_empty', 'blocking' => ['contracts' => 2, 'partners' => 1]]);
        $this->assertSame('Oy', Setting::current()->organization_name);
        $this->assertNull(Setting::current()->suite_import_id);
    }

    public function test_an_unsupported_or_invalid_document_changes_nothing(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        $this->fill();
        $document = $this->export();
        $this->emptyInstallation();
        $this->api('POST', '/api/suite/demo', $this->token())->assertOk();
        $before = [User::query()->count(), Contract::query()->count(), Setting::current()->toArray()];

        $this->import(['format' => 'contract-reminder-suite-export', 'formatVersion' => 2] + $document)->assertStatus(400)->assertExactJson(['error' => 'unsupported_format']);
        $this->import(['format' => 'office-booking-suite-export'] + $document)->assertStatus(400)->assertExactJson(['error' => 'unsupported_format']);

        $broken = $document;
        $broken['data']['contracts'][0]['partnerId'] = 999;
        $this->import($broken)->assertStatus(400)->assertJsonPath('error', 'invalid_document')->assertJsonPath('detail', 'data.contracts id '.$document['data']['contracts'][0]['id'].': partnerId 999 is not in data.partners');

        $invalid = [
            'an unknown user' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [0 => ['owner' => 'nobody']]]]),
            'a duplicate id' => function (array $d) {
                $d['data']['partners'][1]['id'] = $d['data']['partners'][0]['id'];

                return $d;
            },
            'a wrong type' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [0 => ['isConfidential' => 'yes']]]]),
            'a value the app refuses' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [0 => ['endDate' => '2023-01-01']]]]),
            'an invalid enum' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [0 => ['renewalType' => 'sometimes']]]]),
            'an unknown direction' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [0 => ['valueDirection' => 'out']]]]),
            'a missing direction' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [0 => ['valueDirection' => null]]]]),
            'a VAT rate over 100' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [0 => ['valueVatRate' => '100.01']]]]),
            'an invalid source app' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [3 => ['sourceApp' => 'Quotation Calculator']]]]),
            'an invalid source id' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [3 => ['sourceId' => 'quote 42']]]]),
            'an invalid source id of a partner' => fn (array $d) => array_replace_recursive($d, ['data' => ['partners' => [0 => ['sourceId' => str_repeat('1', 81)]]]]),
            'a source id without its app' => fn (array $d) => array_replace_recursive($d, ['data' => ['partners' => [1 => ['sourceId' => 'customer:1']]]]),
            'a source link that is not a web address' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [3 => ['sourceUrl' => 'javascript:alert(1)']]]]),
            'an invalid source app of a partner' => fn (array $d) => array_replace_recursive($d, ['data' => ['partners' => [0 => ['sourceApp' => 'Quotation Calculator']]]]),
            'a partner source link that is not a web address' => fn (array $d) => array_replace_recursive($d, ['data' => ['partners' => [0 => ['sourceUrl' => 'javascript:alert(1)']]]]),
            'an invalid task id' => fn (array $d) => array_replace_recursive($d, ['data' => ['deadlineTasks' => [0 => ['taskId' => 'two words']]]]),
            'a task link that is not a web address' => fn (array $d) => array_replace_recursive($d, ['data' => ['deadlineTasks' => [0 => ['taskUrl' => 'javascript:alert(1)']]]]),
            'an unknown task status' => fn (array $d) => array_replace_recursive($d, ['data' => ['deadlineTasks' => [0 => ['taskStatus' => 'maybe']]]]),
            'an invalid document id' => fn (array $d) => array_replace_recursive($d, ['data' => ['trackedDocuments' => [0 => ['documentId' => 'two words']]]]),
            'a document link that is not a web address' => fn (array $d) => array_replace_recursive($d, ['data' => ['trackedDocuments' => [0 => ['url' => 'javascript:alert(1)']]]]),
            'an unknown document status' => fn (array $d) => array_replace_recursive($d, ['data' => ['trackedDocuments' => [0 => ['status' => 'fine']]]]),
            'an invalid document key' => fn (array $d) => array_replace_recursive($d, ['data' => ['trackedDocuments' => [0 => ['idempotencyKey' => 'two words']]]]),
            'an invalid idempotency key' => fn (array $d) => array_replace_recursive($d, ['data' => ['contracts' => [3 => ['idempotencyKey' => 'two words']]]]),
            'a duplicate idempotency key' => function (array $d) {
                $d['data']['contracts'][2]['idempotencyKey'] = $d['data']['contracts'][3]['idempotencyKey'];
                $d['data']['contracts'][2]['idempotencyUser'] = $d['data']['contracts'][3]['idempotencyUser'];

                return $d;
            },
            'a duplicate email' => fn (array $d) => array_replace_recursive($d, ['users' => [1 => ['email' => 'ADMIN@example.com']]]),
            'a missing settings object' => function (array $d) {
                unset($d['data']['settings']);

                return $d;
            },
            'duplicate reminders' => function (array $d) {
                $d['data']['reminderDeliveries'][] = ['id' => 99] + $d['data']['reminderDeliveries'][0];

                return $d;
            },
        ];
        foreach ($invalid as $case => $change) {
            $this->import($change($document))->assertStatus(400)->assertJsonPath('error', 'invalid_document');
        }
        $this->api('POST', '/api/suite/import', $this->token(), ['document' => $document, 'urlRewrites' => []])->assertStatus(400)->assertJsonPath('detail', 'exportId must be a string of 1 to 100 characters');
        $this->import($document, [['from' => 'ftp://x', 'to' => 'https://y.example']])->assertStatus(400)->assertJsonPath('error', 'invalid_document');

        $this->assertSame($before, [User::query()->count(), Contract::query()->count(), Setting::current()->toArray()]);
        $this->assertSame(22, Contract::query()->where('demo', true)->count(), 'The example data stays when the import is refused.');
        $this->assertNull(Setting::current()->suite_import_id);
    }

    public function test_users_are_matched_by_email_without_regard_to_case(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        ['maija' => $maija] = $this->fill();
        $document = $this->export();
        $this->emptyInstallation();
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        $local = User::factory()->create(['name' => 'Maija V.', 'email' => 'MAIJA.virtanen@EXAMPLE.com', 'locale' => 'fi']);

        $this->import($document)->assertOk()->assertJsonPath('users', ['matched' => 2, 'created' => 1]);

        $this->assertSame(1, User::query()->whereRaw('lower(email) = ?', ['maija.virtanen@example.com'])->count());
        $this->assertSame(['Maija V.', 'fi'], [$local->fresh()->name, $local->fresh()->locale], 'A matched user keeps their own details.');
        $this->assertSame($local->id, Contract::query()->where('title', 'Toimitilan vuokrasopimus')->sole()->owner_id);
        $this->assertSame($local->id, ReminderDelivery::query()->where('recipient', 'maija.virtanen@example.com')->sole()->user_id);
        $this->assertNotSame($maija->id, $local->id);
    }

    public function test_an_export_of_an_older_version_imports_its_contracts_as_costs_with_the_vat_not_known(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        $this->fill();
        $document = $this->export();
        foreach ($document['data']['contracts'] as $i => $contract) {
            unset($document['data']['contracts'][$i]['valueDirection'], $document['data']['contracts'][$i]['valueVatRate']);
        }
        $this->emptyInstallation();

        $this->import($document)->assertOk();

        $this->assertSame([ValueDirection::Cost->value], Contract::query()->get()->map(fn (Contract $c) => $c->value_direction->value)->unique()->values()->all());
        $this->assertSame(0, Contract::query()->whereNotNull('value_vat_rate')->count());
    }

    public function test_url_rewrites_change_links_to_suite_apps_only(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        $this->fill();
        $document = $this->export();
        $this->emptyInstallation();

        $this->import($document, [
            ['from' => 'https://documents.old.example', 'to' => 'https://documents.new.example'],
            ['from' => 'https://documents.old.example/documents', 'to' => 'https://docs.new.example/d'],
            ['from' => 'https://quotes.old.example', 'to' => 'https://quotes.new.example'],
            ['from' => 'https://checklists.old.example', 'to' => 'https://checklists.new.example'],
        ])->assertOk();

        $this->assertSame('https://checklists.new.example/checklists/981', DeadlineTask::query()->sole()->task_url);
        $this->assertSame('https://docs.new.example/d/57', TrackedDocument::query()->sole()->url);

        $this->assertSame('https://quotes.new.example/quotes/42', Contract::query()->where('title', 'Toimiston remontti')->sole()->source_url);

        $this->assertSame(
            ['https://docs.new.example/d/5', '\\\\fileserver\\sopimukset\\vuokra.pdf', 'https://documents.old.example.org/x'],
            ContractDocument::query()->orderBy('id')->pluck('location')->all(),
        );
        $landlord = Partner::query()->where('name', 'Kiinteistö Oy Esimerkki')->sole();
        $this->assertSame('https://kiinteisto.example.com', $landlord->website, 'Links outside the suite stay.');
        $this->assertSame('https://quotes.new.example/customers?edit=7', $landlord->source_url);
    }

    public function test_an_export_of_a_version_without_the_ids_of_the_sources_is_still_read(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        $this->fill();
        $document = $this->export();
        foreach (['partners', 'contracts'] as $table) {
            foreach (array_keys($document['data'][$table]) as $i) {
                unset($document['data'][$table][$i]['sourceId']);
            }
        }
        $this->emptyInstallation();

        $this->import($document)->assertOk();

        $landlord = Partner::query()->where('name', 'Kiinteistö Oy Esimerkki')->sole();
        $this->assertSame(['quotation-calculator', null], [$landlord->source_app, $landlord->source_id]);
        $draft = Contract::query()->where('title', 'Toimiston remontti')->sole();
        $this->assertNull($draft->source_id);
        $this->assertSame(['app' => 'quotation-calculator', 'source' => 'quote:42'], $draft->origin(), 'The key of the request tells it.');
    }

    public function test_imported_reminders_are_not_sent_again(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        // The 30-day reminder of a contract ending in 30 days was sent before the move.
        $contract = Contract::factory()->fixedUntil('2026-04-09')->create(['reminder_days' => '30', 'notify_emails' => 'it@example.com']);
        ReminderDelivery::query()->create([
            'contract_id' => $contract->id, 'recipient' => 'it@example.com', 'deadline_type' => 'expiry', 'deadline_on' => '2026-04-09',
            'offset_days' => 30, 'status' => ReminderDelivery::SENT, 'sent_at' => now(),
        ]);
        $document = $this->export();
        $this->emptyInstallation();

        $this->import($document)->assertOk();
        $this->artisan('reminders:send')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(1, ReminderDelivery::query()->count());
    }
}
