<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\DeadlineTask;
use App\Models\Partner;
use App\Models\User;
use App\Oidc\SessionTokens;
use App\Oidc\Settings;
use App\Tasks\SuiteTasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/**
 * "Send as a task": a contract's deadlines as tasks in other suite apps (SUITE_TASK_URLS), such as Business Checklists
 * and Employee Onboarding, through their task endpoints, and the tasks' status shown back on the contract.
 */
class SuiteTasksTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'contract-reminder';

    private const CHECKLISTS = 'https://checklists.example.test';

    private const ONBOARDING = 'https://onboarding.example.test';

    private FakeOidcProvider $provider;

    /** @var list<array{app: string, kind: string, request: Request}> */
    private array $requests = [];

    /** @var array<string, array<string, array{0: int, 1: mixed}|null>> What each app answers, by kind; null for a connection failure. */
    private array $answers = [];

    /** @var array<string, array{status: string, doneAt: string|null}> The tasks' status in the other apps, by task id. */
    private array $statuses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    private function install(bool $tasks = true): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        config(['oidc.task_urls' => $tasks ? self::CHECKLISTS.', '.self::ONBOARDING.'/' : '']);
        $this->answers = [
            'checklists' => [
                'targets' => [200, ['contract' => 1, 'app' => 'business-checklists', 'name' => 'Business Checklists', 'targets' => [
                    ['id' => 'new', 'title' => 'New one-off checklist', 'detail' => 'A checklist with the task as its only item'],
                ]]],
                'create' => [201, fn (Request $r) => ['contract' => 1, 'app' => 'business-checklists', 'task' => [
                    'id' => 'checklist-981', 'title' => $r['title'], 'url' => self::CHECKLISTS.'/checklists/981', 'assignee' => $r['assignee'],
                ]]],
                'status' => [200, fn (Request $r) => $this->statusAnswer('business-checklists', $r)],
            ],
            'onboarding' => [
                'targets' => [200, ['contract' => 1, 'app' => 'employee-onboarding', 'name' => 'Employee Onboarding', 'targets' => [
                    ['id' => 'plan:7', 'title' => 'Aino Example', 'detail' => 'Designer · Starts 1 Apr 2026'],
                ]]],
                'create' => [201, fn (Request $r) => ['contract' => 1, 'app' => 'employee-onboarding', 'task' => [
                    'id' => 'task:12', 'title' => $r['title'], 'url' => self::ONBOARDING.'/plans/7#task-12', 'assignee' => null,
                ]]],
                'status' => [200, fn (Request $r) => $this->statusAnswer('employee-onboarding', $r)],
            ],
        ];
        $this->provider->others = function (Request $request) {
            foreach ([self::CHECKLISTS => 'checklists', self::ONBOARDING => 'onboarding'] as $base => $app) {
                if (! str_starts_with($request->url(), $base.'/')) {
                    continue;
                }
                $path = (string) parse_url($request->url(), PHP_URL_PATH);
                $kind = match (true) {
                    $path === SuiteTasks::TARGETS_PATH => 'targets',
                    $path === SuiteTasks::TASKS_PATH && $request->method() === 'POST' => 'create',
                    $path === SuiteTasks::TASKS_PATH => 'status',
                    default => 'other',
                };
                $this->requests[] = ['app' => $app, 'kind' => $kind, 'request' => $request];
                $answer = $this->answers[$app][$kind] ?? null;
                if ($answer === null) {
                    return Http::failedConnection();
                }
                [$status, $body] = $answer;

                return Http::response($body instanceof \Closure ? $body($request) : $body, $status);
            }

            return null;
        };
    }

    /** @return array<string, mixed> */
    private function statusAnswer(string $app, Request $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $tasks = [];
        foreach (explode(',', (string) ($query['ids'] ?? '')) as $id) {
            if (isset($this->statuses[$id])) {
                $tasks[] = ['id' => $id, 'title' => 'Task '.$id, 'url' => 'https://tasks.example.test/'.$id, 'assignee' => null] + $this->statuses[$id];
            }
        }

        return ['contract' => 1, 'app' => $app, 'tasks' => $tasks];
    }

    /** @return list<Request> */
    private function sent(string $kind, ?string $app = null): array
    {
        return array_values(array_map(fn (array $r) => $r['request'], array_filter($this->requests, fn (array $r) => $r['kind'] === $kind && ($app === null || $r['app'] === $app))));
    }

    /** A person signed in with single sign-on, with their tokens in the session. */
    private function signedIn(User $user): static
    {
        return $this->actingAs($user)->withSession([SessionTokens::SESSION_KEY => [
            'user' => $user->id, 'access' => 'access-1', 'refresh' => 'refresh-1', 'expires' => now()->getTimestamp() + 300,
        ]]);
    }

    /** An office lease that renews automatically: notice by 30 Sep 2026, renews 1 Jan 2027, review on 1 Apr 2026. */
    private function lease(array $attributes = []): Contract
    {
        $owner = User::factory()->create(['name' => 'Olli Owner', 'email' => 'olli.owner'.(Contract::query()->count() ?: '').'@example.com']);

        return Contract::factory()->automatic('2026-12-31', 12, 3)->create($attributes + [
            'title' => 'Office lease', 'reference' => 'VS-7', 'start_date' => '2024-01-01', 'review_date' => '2026-04-01', 'owner_id' => $owner->id,
        ]);
    }

    private function send(Contract $contract, string $deadline, string $target): TestResponse
    {
        return $this->post(route('contracts.tasks.store', $contract), ['deadline' => $deadline, 'target' => $target]);
    }

    public function test_without_the_setting_or_single_sign_on_there_is_nothing_to_send(): void
    {
        $this->install(tasks: false);
        $editor = $this->editor();
        $lease = $this->lease();

        $this->signedIn($editor)->get(route('contracts.show', ['contract' => $lease, 'task' => 'notice:2026-09-30']))->assertOk()
            ->assertDontSee('data-send-task', false)->assertDontSee(__('tasks.send'));
        $this->send($lease, 'notice:2026-09-30', 'business-checklists/new')->assertNotFound();

        // The setting without single sign-on: no person's token to send.
        config(['oidc.task_urls' => self::CHECKLISTS, 'oidc.issuer' => '']);
        $this->assertFalse(Settings::tasksEnabled());
        $this->actingAs($editor)->get(route('contracts.show', $lease))->assertOk()->assertDontSee('data-send-task', false);
        $this->send($lease, 'notice:2026-09-30', 'business-checklists/new')->assertNotFound();
        $this->assertSame([], $this->requests);
        $this->assertSame(0, DeadlineTask::query()->count());
    }

    public function test_the_form_offers_the_targets_of_every_app_and_tells_which_cannot_be_asked(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);
        $lease = $this->lease();

        $page = $this->signedIn($editor)->get(route('contracts.show', $lease))->assertOk();
        // The notice deadline and the review can be sent; the renewal date follows from the notice deadline.
        $page->assertSee('data-send-task="notice:2026-09-30"', false)->assertSee('data-send-task="review:2026-04-01"', false)
            ->assertDontSee('data-send-task="renewal:2027-01-01"', false)->assertDontSee('data-send-task-panel', false)
            ->assertSee('aria-label="Send “Notice deadline 30 Sep 2026” as a task"', false);
        $this->assertSame([], $this->requests, 'Nothing is asked before the form is opened.');

        $this->answers['onboarding']['targets'] = null;
        $form = $this->get(route('contracts.show', ['contract' => $lease, 'task' => 'notice:2026-09-30']))->assertOk();
        $form->assertSee('data-send-task-panel', false)->assertSee('Business Checklists')->assertSee('New one-off checklist')
            ->assertSee('value="business-checklists/new"', false)->assertSee('onboarding.example.test is not reachable right now.')
            ->assertSee(__('tasks.finishes.other'))->assertDontSee(__('tasks.confidential'));
        $targets = $this->sent('targets');
        $this->assertCount(2, $targets);
        $this->assertSame(self::CHECKLISTS.'/api/suite/tasks/targets', $targets[0]->url());
        $this->assertSame(self::ONBOARDING.'/api/suite/tasks/targets', $this->sent('targets', 'onboarding')[0]->url());
        $this->assertSame(['Bearer access-1'], $targets[0]->header('Authorization'));
        $this->assertSame(['en'], $targets[0]->header('Accept-Language'));

        // An app where the person has no role is left out; one that answers gets its name.
        $this->answers['onboarding']['targets'] = [403, ['error' => 'forbidden']];
        $this->get(route('contracts.show', ['contract' => $lease, 'task' => 'review:2026-04-01']))->assertOk()
            ->assertSee(__('tasks.finishes.review'))->assertDontSee('Employee Onboarding')->assertDontSee('not reachable');

        // A deadline that is not in the schedule (any more).
        $this->get(route('contracts.show', ['contract' => $lease, 'task' => 'renewal:2027-01-01']))->assertOk()
            ->assertSee(__('tasks.gone'))->assertDontSee('data-send-task-panel', false);

        // Nothing for viewers, nor for an archived contract.
        $viewer = $this->viewer();
        $this->signedIn($viewer)->get(route('contracts.show', ['contract' => $lease, 'task' => 'notice:2026-09-30']))->assertOk()
            ->assertDontSee('data-send-task', false);
        $this->send($lease, 'notice:2026-09-30', 'business-checklists/new')->assertForbidden();
        $lease->forceFill(['archived_at' => now()])->save();
        $this->signedIn($editor)->get(route('contracts.show', $lease))->assertOk()->assertDontSee('data-send-task', false);
        $this->send($lease, 'notice:2026-09-30', 'business-checklists/new')->assertForbidden();
    }

    public function test_a_deadline_is_sent_as_a_task_once_and_shown_with_its_status(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en', 'name' => 'Eeva Editor']);
        $lease = $this->lease(['partner_id' => Partner::factory()->create(['name' => 'Example Properties Ltd'])->id]);
        $this->signedIn($editor)->get(route('contracts.show', ['contract' => $lease, 'task' => 'notice:2026-09-30']))->assertOk();
        $this->statuses['checklist-981'] = ['status' => 'open', 'doneAt' => null];

        $this->followingRedirects()->send($lease, 'notice:2026-09-30', 'business-checklists/new')->assertOk()
            ->assertSee('Sent as a task to Business Checklists: Decide on giving notice: Office lease.')
            ->assertSee('href="https://tasks.example.test/checklist-981"', false)
            ->assertSee('Sent as a task to Business Checklists: Task checklist-981')
            ->assertSee('data-task-status="open"', false)->assertSee('Not done yet')->assertSee('Sent 10 Mar 2026 by Eeva Editor');

        $create = $this->sent('create');
        $this->assertCount(1, $create);
        $this->assertSame(self::CHECKLISTS.'/api/suite/tasks', $create[0]->url());
        $this->assertSame(['contract-reminder:deadline:'.$lease->id.':notice:2026-09-30:business-checklists'], $create[0]->header('Idempotency-Key'));
        $this->assertSame(['Bearer access-1'], $create[0]->header('Authorization'));
        $body = $create[0]->data();
        $this->assertSame(['new', 'Decide on giving notice: Office lease', '2026-09-30', 'olli.owner@example.com'], [$body['target'], $body['title'], $body['due'], $body['assignee']]);
        $this->assertSame(
            "Notice deadline: 30 Sep 2026. Last day to give notice so that the contract does not renew.\n\nPartner: Example Properties Ltd\n\nReference: VS-7",
            $body['detail'],
        );
        $this->assertSame(['app' => 'contract-reminder', 'title' => 'Office lease', 'url' => FakeOidcProvider::BASE_URL.'/contracts/'.$lease->id], $body['source']);

        $task = DeadlineTask::query()->sole();
        $this->assertSame(['notice', '2026-09-30', 'business-checklists', 'Business Checklists', 'checklist-981', 'open', $editor->id],
            [$task->deadline_type->value, $task->deadline_on->toDateString(), $task->app, $task->app_name, $task->task_id, $task->task_status, $task->sent_by]);
        $this->assertSame([self::CHECKLISTS.'/api/suite/tasks?ids=checklist-981'], array_map(fn (Request $r) => $r->url(), $this->sent('status')));

        // Sending again to the same app gives the same task (the other app answers 200 for the repeated key).
        $this->travel(2)->hours();
        $this->answers['checklists']['create'][0] = 200;
        $this->get(route('contracts.show', ['contract' => $lease, 'task' => 'notice:2026-09-30']))->assertOk()->assertSee(__('tasks.already_sent'));
        $this->followingRedirects()->send($lease, 'notice:2026-09-30', 'business-checklists/new')->assertOk();
        $this->assertSame($this->sent('create')[0]->header('Idempotency-Key'), $this->sent('create')[1]->header('Idempotency-Key'));
        $this->assertSame(1, DeadlineTask::query()->count());
        $this->assertSame('2026-03-10 09:00', DeadlineTask::query()->sole()->sent_at->setTimezone(config('app.timezone'))->format('Y-m-d H:i'));

        // The same deadline can go to an onboarding too; that is another task.
        $this->followingRedirects()->send($lease, 'notice:2026-09-30', 'employee-onboarding/plan:7')->assertOk()
            ->assertSee('Sent as a task to Employee Onboarding: Decide on giving notice: Office lease.');
        $this->assertSame('plan:7', $this->sent('create', 'onboarding')[0]['target']);
        $this->assertSame(2, DeadlineTask::query()->count());
    }

    public function test_failures_are_told_and_nothing_is_lost(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);
        $lease = $this->lease();
        $this->signedIn($editor);
        $send = fn () => $this->followingRedirects()->send($lease, 'review:2026-04-01', 'business-checklists/new')->assertOk()
            ->assertSee('data-send-task-panel', false);

        $this->answers['checklists']['create'] = null;
        $send()->assertSee('Business Checklists is not reachable right now. Try again later.');
        $this->answers['checklists']['create'] = [500, ['error' => 'internal']];
        $send()->assertSee('Business Checklists is not reachable right now. Try again later.');
        $this->answers['checklists']['create'] = [401, ['error' => 'unauthorized']];
        $send()->assertSee(__('tasks.sign_in'))->assertSee('/auth/oidc/login?next=', false);
        $this->answers['checklists']['create'] = [403, ['error' => 'forbidden']];
        $send()->assertSee('You are not allowed to add tasks in Business Checklists.');
        $this->answers['checklists']['create'] = [404, ['error' => 'not_found']];
        $send()->assertSee('That place no longer exists in Business Checklists. Choose another one.');
        $this->answers['checklists']['create'] = [405, ''];
        $send()->assertSee('Business Checklists is not reachable right now. Try again later.');
        $this->answers['checklists']['create'] = [201, ['contract' => 1, 'app' => 'employee-onboarding', 'task' => ['id' => 'x']]];
        $send()->assertSee('Business Checklists is not reachable right now. Try again later.');
        $this->assertSame(0, DeadlineTask::query()->count());
        $this->assertSame('2026-04-01', $lease->fresh()->review_date?->toDateString(), 'The contract is as it was.');

        // No choice, an unknown app, and a session without tokens (a password sign-in).
        $this->followingRedirects()->send($lease, 'review:2026-04-01', '')->assertOk()->assertSee(__('tasks.choose'));
        $this->followingRedirects()->send($lease, 'review:2026-04-01', 'cashflow-planner/new')->assertOk()->assertSee('Cashflow Planner is not reachable right now.');
        $this->followingRedirects()->send($lease, 'renewal:2027-01-01', 'business-checklists/new')->assertOk()->assertSee(__('tasks.gone'));
        $count = count($this->requests);
        $this->actingAs($editor)->withSession([SessionTokens::SESSION_KEY => null])->followingRedirects()
            ->send($lease, 'review:2026-04-01', 'business-checklists/new')->assertOk()->assertSee(__('tasks.sign_in'));
        $this->assertCount($count, $this->requests, 'Nothing is asked without a token.');
        $this->assertSame(0, DeadlineTask::query()->count());
    }

    public function test_a_done_review_task_finishes_the_review_once_and_other_tasks_only_show_their_status(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);
        $lease = $this->lease();
        $this->signedIn($editor);
        $this->statuses['checklist-981'] = ['status' => 'open', 'doneAt' => null];
        $this->followingRedirects()->send($lease, 'review:2026-04-01', 'business-checklists/new')->assertOk();
        $this->followingRedirects()->send($lease, 'notice:2026-09-30', 'employee-onboarding/plan:7')->assertOk();
        $statusCalls = fn () => count($this->sent('status'));
        $asked = $statusCalls();

        // At most once a minute for each task.
        $this->get(route('contracts.show', $lease))->assertOk();
        $this->assertSame($asked, $statusCalls());

        $this->travel(61)->seconds();
        $this->statuses['checklist-981'] = ['status' => 'done', 'doneAt' => '2026-03-10T08:30:00.123456789Z'];
        $this->statuses['task:12'] = ['status' => 'done', 'doneAt' => '2026-03-10T07:00:00Z'];
        $page = $this->get(route('contracts.show', $lease))->assertOk();
        $this->assertSame($asked + 2, $statusCalls(), 'The apps are asked in parallel, each once.');
        $page->assertSee('The review of 1 Apr 2026 was done in Business Checklists, so the review date was removed from the contract.')
            ->assertSee('data-earlier-tasks', false)->assertSee('Done 10 Mar 2026');
        $this->assertNull($lease->fresh()->review_date);
        $notice = DeadlineTask::query()->where('app', 'employee-onboarding')->sole();
        $this->assertSame(['done', true], [$notice->task_status, $notice->done_applied]);
        $this->assertSame('active', $lease->fresh()->status->value, 'A done notice task does not record notice.');
        $this->assertSame('2026-03-10 10:30:00', DeadlineTask::query()->where('app', 'business-checklists')->sole()->task_done_at?->setTimezone(config('app.timezone'))->toDateTimeString());

        // Done tasks are not asked again, and a review date set again stays.
        $lease->refresh()->update(['review_date' => '2026-04-01']);
        $this->travel(5)->minutes();
        $this->get(route('contracts.show', $lease))->assertOk()->assertDontSee('data-review-cleared', false);
        $this->assertSame($asked + 2, $statusCalls());
        $this->assertSame('2026-04-01', $lease->fresh()->review_date?->toDateString());
    }

    public function test_a_review_date_changed_since_sending_stays_and_unknown_answers_keep_what_was_known(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'en']);
        $lease = $this->lease();
        $this->signedIn($editor);
        $this->followingRedirects()->send($lease, 'review:2026-04-01', 'business-checklists/new')->assertOk();
        $this->assertNull(DeadlineTask::query()->sole()->task_status, 'A task the app does not give keeps what was known.');

        // The status endpoint is missing or the app is down: nothing changes.
        foreach ([[404, ''], null, [200, ['contract' => 2]]] as $answer) {
            $this->travel(61)->seconds();
            $this->answers['checklists']['status'] = $answer;
            $this->get(route('contracts.show', $lease))->assertOk();
            $this->assertNull(DeadlineTask::query()->sole()->task_status);
        }

        $lease->update(['review_date' => '2026-05-15']);
        $this->travel(61)->seconds();
        $this->answers['checklists']['status'] = [200, fn (Request $r) => $this->statusAnswer('business-checklists', $r)];
        $this->statuses['checklist-981'] = ['status' => 'done', 'doneAt' => null];
        $this->get(route('contracts.show', $lease))->assertOk()->assertSee('data-task-status="done"', false)->assertDontSee('data-review-cleared', false);
        $this->assertSame('2026-05-15', $lease->fresh()->review_date?->toDateString());

        // A cancelled task is shown as cancelled. Viewers see the status but never cause a call.
        $other = $this->lease(['title' => 'Cleaning']);
        $this->statuses['checklist-981'] = ['status' => 'cancelled', 'doneAt' => '2026-03-10T07:00:00Z'];
        $this->followingRedirects()->send($other, 'notice:2026-09-30', 'business-checklists/new')->assertOk()->assertSee('data-task-status="cancelled"', false);
        $this->assertNull(DeadlineTask::query()->where('contract_id', $other->id)->sole()->task_done_at, 'doneAt only for a done task.');
        $calls = count($this->requests);
        $this->travel(61)->seconds();
        $this->signedIn($this->viewer())->get(route('contracts.show', $other))->assertOk()->assertSee('Sent as a task to Business Checklists')->assertSee('Cancelled');
        $this->signedIn($editor)->get(route('contracts.show', $other))->assertOk();
        $this->assertCount($calls, $this->requests, 'Finished tasks are not asked again, and viewers never cause a call.');
    }

    public function test_a_confidential_contract_warns_and_a_long_title_is_shortened(): void
    {
        $this->install();
        $editor = $this->editor(['locale' => 'fi']);
        $lease = $this->lease(['is_confidential' => true, 'created_by' => $editor->id, 'title' => str_repeat('Pitkä ', 30).'sopimus']);
        $this->signedIn($editor)->get(route('contracts.show', ['contract' => $lease, 'task' => 'notice:2026-09-30']))->assertOk()
            ->assertSee(__('tasks.confidential', [], 'fi'))->assertSee('Lähetä tehtäväksi');

        $this->followingRedirects()->send($lease, 'notice:2026-09-30', 'business-checklists/new')->assertOk()->assertSee('Lähetetty tehtäväksi sovellukseen Tarkistuslistat');
        $body = $this->sent('create')[0]->data();
        $this->assertSame(160, mb_strlen($body['title']));
        $this->assertStringEndsWith('…', $body['title']);
        $this->assertStringStartsWith('Päätä irtisanomisesta: Pitkä', $body['detail'], 'The whole title is in the detail.');
        $this->assertSame(['fi'], $this->sent('create')[0]->header('Accept-Language'));
    }

    public function test_answers_of_the_other_apps_are_checked(): void
    {
        app()->setLocale('en');
        $this->assertNull(SuiteTasks::parseTargets('x'));
        $this->assertNull(SuiteTasks::parseTargets(['contract' => 1, 'app' => 'Business Checklists', 'targets' => []]));
        $this->assertNull(SuiteTasks::parseTargets(['contract' => '1', 'app' => 'business-checklists', 'targets' => []]));
        $valid = ['id' => 'new', 'title' => 'New', 'detail' => 'Detail'];
        $parsed = SuiteTasks::parseTargets(['contract' => 1, 'app' => 'business-checklists', 'targets' => [
            $valid, $valid, ['id' => 'two words'] + $valid, ['title' => ''] + $valid, ['id' => 'b', 'detail' => ['x']] + $valid,
            ['id' => 'c', 'detail' => null, 'title' => "Line\nbreak\u{0007}"], 'not an object',
        ]]);
        $this->assertSame('Business Checklists', $parsed['name'], 'Without a name the app id names the app.');
        $this->assertSame([['id' => 'new', 'title' => 'New', 'detail' => 'Detail'], ['id' => 'c', 'title' => 'Line break', 'detail' => '']], $parsed['targets']);

        $this->assertNull(SuiteTasks::parseTask(['contract' => 1, 'app' => 'other', 'task' => ['id' => 'a']], 'business-checklists'));
        $this->assertNull(SuiteTasks::parseTask(['contract' => 1, 'app' => 'business-checklists', 'task' => ['id' => 'a b']], 'business-checklists'));
        $this->assertSame(['id' => '42', 'title' => null, 'url' => null],
            SuiteTasks::parseTask(['contract' => 1, 'app' => 'business-checklists', 'task' => ['id' => 42, 'title' => str_repeat('t', 201), 'url' => 'javascript:alert(1)']], 'business-checklists'));

        $this->assertNull(SuiteTasks::parseStatuses(['contract' => 1, 'app' => 'other', 'tasks' => []], 'business-checklists'));
        $statuses = SuiteTasks::parseStatuses(['contract' => 1, 'app' => 'business-checklists', 'tasks' => [
            ['id' => 'a', 'status' => 'done', 'doneAt' => 'yesterday'],
            ['id' => 'b', 'status' => 'finished'],
            ['id' => 'c', 'status' => 'open', 'doneAt' => '2026-03-10T07:00:00Z', 'url' => 'https://x.example/c'],
        ]], 'business-checklists');
        $this->assertSame(['a', 'c'], array_keys($statuses));
        $this->assertNull($statuses['a']['doneAt']);
        $this->assertNull($statuses['c']['doneAt']);
        $this->assertSame('https://x.example/c', $statuses['c']['url']);
    }

    public function test_settings_that_cannot_work_are_reported(): void
    {
        config(['oidc.task_urls' => 'http://checklists:3000, checklists']);
        $this->assertContains('SUITE_TASK_URLS must be addresses that start with https:// or http://, separated by commas.', Settings::problems());
        config(['oidc.task_urls' => ' http://checklists:3000/ ,, http://onboarding:8080,http://checklists:3000']);
        $this->assertSame(['http://checklists:3000', 'http://onboarding:8080'], Settings::taskUrls());
        $this->assertSame([], array_filter(Settings::problems(), fn (string $p) => str_contains($p, 'SUITE_TASK_URLS')));
    }

    public function test_the_idempotency_key_fits_the_contract(): void
    {
        $lease = Contract::factory()->automatic('2026-12-31')->create();
        $deadline = SuiteTasks::sendable($lease)[0];

        $this->assertSame('contract-reminder:deadline:'.$lease->id.':notice:2026-09-30:business-checklists', SuiteTasks::idempotencyKey($lease, $deadline, 'business-checklists'));
        $long = SuiteTasks::idempotencyKey($lease, $deadline, str_repeat('a', 40));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_.:-]{1,80}$/', $long);
        $this->assertSame($long, SuiteTasks::idempotencyKey($lease, $deadline, str_repeat('a', 40)));
    }
}
